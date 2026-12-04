<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Team4AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $suffix = ''): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . ' ' . $sequence,
            'email' => $role . '-' . $sequence . ($suffix ? '-' . $suffix : '') . '@tim4.test',
            'password' => bcrypt('rahasia12345'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function permissionsWithout(User $user, array $remove): array
    {
        return array_values(array_diff(MenuAccess::permissions($user), $remove));
    }

    public function test_default_permissions_are_seeded_from_role(): void
    {
        $hr = $this->user('hr');

        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $hr->id,
            'permission' => 'menu:employees',
        ]);
        $this->assertTrue(MenuAccess::allowsMenu($hr, 'employees'));
        $this->assertTrue(MenuAccess::allowsAction($hr, 'payrolls', 'create'));
        $this->assertFalse(MenuAccess::allowsMenu($hr, 'clients'));
    }

    public function test_unchecked_menu_is_hidden_and_rejected_by_backend(): void
    {
        $admin = $this->user('super_admin');
        $finance = $this->user('finance');

        // Awalnya finance boleh membuka menu Klien.
        $this->actingAs($finance)->get('/modul/clients')->assertOk();

        $this->actingAs($admin)
            ->put(route('authorization.update', $finance), [
                'permissions' => $this->permissionsWithout($finance, ['menu:clients']),
            ])
            ->assertRedirect(route('authorization.edit', $finance));

        // Menu hilang dari sidebar dan URL langsung ditolak backend.
        $this->actingAs($finance)->get('/')->assertOk()->assertDontSee('Data Klien');
        $this->actingAs($finance)->get('/modul/clients')->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'module' => 'authorization',
            'action' => 'permissions_updated',
            'record_id' => $finance->id,
        ]);
    }

    public function test_permission_can_be_granted_to_an_account(): void
    {
        $admin = $this->user('super_admin');
        $finance = $this->user('finance');

        // PRD Modul Perancang Sistem: menu Rancangan Sistem kini diberikan
        // ke semua peran secara default, jadi cabut dulu izinnya agar
        // skenario pemberian izin tetap dapat diuji.
        MenuAccess::sync($finance, array_values(array_diff(
            MenuAccess::permissions($finance),
            ['menu:system_design']
        )), $admin->id);

        $this->actingAs($finance)->get('/rancangan-sistem')->assertForbidden();

        $this->actingAs($admin)
            ->put(route('authorization.update', $finance), [
                'permissions' => array_merge(MenuAccess::permissions($finance), ['menu:system_design']),
            ])
            ->assertRedirect();

        $this->actingAs($finance)->get('/rancangan-sistem')->assertOk();
    }

    public function test_action_permission_is_separate_from_menu_permission(): void
    {
        $admin = $this->user('super_admin');
        $finance = $this->user('finance');

        // Tetap punya menu & peran finance, tetapi hak Setujui dicabut.
        $this->actingAs($admin)
            ->put(route('authorization.update', $finance), [
                'permissions' => $this->permissionsWithout($finance, [
                    'action:expenses.approve',
                    'action:expenses.pay',
                ]),
            ])->assertRedirect();

        $expenseId = DB::table('expenses')->insertGetId([
            'expense_number' => 'EXP-2026-777',
            'expense_date' => now()->toDateString(),
            'category' => 'Operasional',
            'description' => 'Uji pemisahan izin',
            'amount' => 100000,
            'status' => 'Menunggu Persetujuan',
            'payment_status' => 'Belum Dibayar',
            'obligation_status' => 'Dibayar Langsung',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($finance)
            ->post(route('modules.approve', ['expenses', $expenseId]))
            ->assertForbidden();

        // Setelah izin tindakan diberikan, approval dapat dilakukan.
        $this->actingAs($admin)
            ->put(route('authorization.update', $finance), [
                'permissions' => array_merge(MenuAccess::permissions($finance), ['action:expenses.approve']),
            ])->assertRedirect();

        $this->actingAs($finance)
            ->post(route('modules.approve', ['expenses', $expenseId]))
            ->assertRedirect();

        $this->assertDatabaseHas('expenses', [
            'id' => $expenseId,
            'status' => 'Disetujui',
        ]);
    }

    public function test_tim3_debt_payment_action_is_checked_in_backend(): void
    {
        $admin = $this->user('super_admin');
        $finance = $this->user('finance');

        $debtId = DB::table('money_debts')->insertGetId([
            'debt_number' => 'UTU-2026-777',
            'creditor' => 'Kreditur Uji',
            'principal' => 500000,
            'transaction_date' => now()->toDateString(),
            'paid_amount' => 0,
            'remaining_amount' => 500000,
            'status' => 'Belum Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->put(route('authorization.update', $finance), [
                'permissions' => $this->permissionsWithout($finance, ['action:money_debts.pay']),
            ])->assertRedirect();

        $this->actingAs($finance)->post(route('debts.payment.store', ['money_debts', $debtId]), [
            'amount' => 100000,
            'payment_date' => now()->toDateString(),
            'method' => 'Transfer',
        ])->assertForbidden();
    }

    public function test_authorization_page_is_super_admin_only_and_self_edit_is_blocked(): void
    {
        $admin = $this->user('super_admin');
        $finance = $this->user('finance');

        $this->actingAs($finance)->get(route('authorization.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('authorization.index'))->assertOk()->assertSee($finance->email);
        $this->actingAs($admin)->get(route('authorization.edit', $finance))->assertOk();

        $this->actingAs($admin)
            ->put(route('authorization.update', $admin), [
                'permissions' => ['menu:reports'],
            ])
            ->assertStatus(422);
    }

    public function test_changing_role_resets_permissions_to_new_role_defaults(): void
    {
        $finance = $this->user('finance');
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->put(route('authorization.update', $finance), [
            'permissions' => $this->permissionsWithout($finance, ['menu:expenses']),
        ])->assertRedirect();
        $this->assertFalse(MenuAccess::allowsMenu($finance->fresh(), 'expenses'));

        $finance->update(['role' => 'operations']);

        $this->assertTrue(MenuAccess::allowsMenu($finance->fresh(), 'expenses'));
        $this->assertTrue(MenuAccess::allowsAction($finance->fresh(), 'activities', 'create'));
    }

    public function test_reports_system_design_and_final_report_are_available(): void
    {
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->get(route('reports.index'))->assertOk()
            ->assertSee('Pusat Laporan Terpadu')
            ->assertSee('Piutang Berjalan');

        $this->actingAs($admin)->get(route('reports.index', ['type' => 'pengeluaran']))->assertOk()
            ->assertSee('Laporan Pengeluaran Perusahaan');

        $this->actingAs($admin)->get(route('reports.export', ['type' => 'pengeluaran']))->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // PRD Modul Perancang Sistem: index kini daftar proyek perancangan,
        // dokumentasi hidup pindah ke sub-halaman /rancangan-sistem/dokumentasi.
        $this->actingAs($admin)->get(route('system-design.index'))->assertOk()
            ->assertSee('Perancangan Sistem')
            ->assertSee('Daftar Perancangan');

        $this->actingAs($admin)->get(route('system-design.docs'))->assertOk()
            ->assertSee('Rancangan Sistem SIM-LJI')
            ->assertSee('user_permissions');

        $this->actingAs($admin)->get(route('reports.final'))->assertOk()
            ->assertSee('Laporan Akhir Aktivitas Karyawan')
            ->assertSee('Rekap per Karyawan');
    }

    public function test_reports_require_menu_permission(): void
    {
        $admin = $this->user('super_admin');
        $director = $this->user('director');

        $this->actingAs($admin)->put(route('authorization.update', $director), [
            'permissions' => $this->permissionsWithout($director, ['menu:reports']),
        ])->assertRedirect();

        $this->actingAs($director)->get(route('reports.index'))->assertForbidden();
    }
}