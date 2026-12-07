<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\Payroll;
use App\Models\SystemDesign;
use App\Models\SystemDesignFile;
use App\Models\User;
use App\Services\MapsLinkResolver;
use App\Support\MenuAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ComprehensiveAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, ?int $employeeId = null): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-auditfix-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);
    }

    private function makeEmployee(string $name = 'Karyawan Uji'): Employee
    {
        return Employee::create([
            'employee_code' => 'KRY-AUD-' . uniqid(),
            'name' => $name,
            'employment_status' => 'Tetap',
            'base_salary' => 5000000,
        ]);
    }

    public function test_system_design_upload_xss_preview_access_bypass_and_docs_are_blocked(): void
    {
        Storage::fake('local');

        $admin = $this->makeUser('super_admin');
        $empA = $this->makeEmployee('Staff Designer');
        $staffA = $this->makeUser('staff', $empA->id);
        $empB = $this->makeEmployee('Other Staff');
        $staffB = $this->makeUser('staff', $empB->id);

        $design = SystemDesign::create([
            'title' => 'Sistem Audit',
            'client_info' => 'PT Uji',
            'modules' => [],
            'created_by' => $admin->id,
        ]);
        $design->users()->sync([$admin->id, $staffA->id]);

        // 1. HTML disamarkan sebagai .png ditolak (422)
        $fakePng = UploadedFile::fake()->createWithContent('xss.png', '<script>alert(1)</script>');
        $this->actingAs($staffA)->post(route('system-design.design.store', $design), [
            'file' => $fakePng,
        ])->assertStatus(422);

        // 2. Upload PNG asli berhasil dan preview mengirim CSP sandbox + Content-Type aman
        $realPng = UploadedFile::fake()->image('mockup.png', 20, 20);
        $this->actingAs($staffA)->post(route('system-design.design.store', $design), [
            'file' => $realPng,
        ])->assertRedirect();

        $file = SystemDesignFile::where('system_design_id', $design->id)->firstOrFail();
        $preview = $this->actingAs($admin)->get(route('system-design.file.preview', $file))->assertOk();
        $preview->assertHeader('Content-Security-Policy', 'sandbox');
        $preview->assertHeader('Content-Type', 'image/png');

        // 3. javascript: external_url ditolak
        $this->actingAs($staffA)->post(route('system-design.design.store', $design), [
            'external_url' => 'javascript:alert(document.cookie)',
        ])->assertSessionHasErrors('external_url');

        // 4. Non-manager (staffA) tidak bisa mengubah user_ids lewat PUT update
        $this->actingAs($staffA)->put(route('system-design.update', $design), [
            'title' => 'Sistem Audit Diedit',
            'client_info' => 'PT Uji',
            'user_ids' => [$staffB->id],
        ])->assertRedirect(route('system-design.show', $design));

        $design->refresh();
        $this->assertTrue($design->isAccessibleBy($staffA));
        $this->assertFalse($design->isAccessibleBy($staffB));

        // 5. Staff ditolak membuka dokumentasi teknis sistem (/rancangan-sistem/dokumentasi)
        $this->actingAs($staffA)->get(route('system-design.docs'))->assertForbidden();
    }

    public function test_maps_link_resolver_blocks_redirect_to_disallowed_or_internal_host(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/latest/meta-data/']),
        ]);

        $resolved = app(MapsLinkResolver::class)->resolve('https://maps.app.goo.gl/evil');
        $this->assertNull($resolved);

        // Redirect tidak pernah diikuti ke 127.0.0.1
        Http::assertNotSent(fn ($req) => str_contains($req->url(), '127.0.0.1'));
    }

    public function test_module_controller_history_idor_attendances_store_and_super_admin_protection(): void
    {
        $admin = $this->makeUser('super_admin');
        $hr = $this->makeUser('hr');
        $empAdmin = $this->makeEmployee('Admin Pegawai');
        $adminLinked = User::create([
            'name' => 'Super Linked',
            'email' => 'super-linked@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'super_admin',
            'employee_id' => $empAdmin->id,
            'is_active' => true,
        ]);

        $empA = $this->makeEmployee('Staff A');
        $empB = $this->makeEmployee('Staff B');
        $staffA = $this->makeUser('staff', $empA->id);

        $actOther = DB::table('activities')->insertGetId([
            'employee_id' => $empB->id,
            'activity_date' => '2026-12-05',
            'title' => 'Aktivitas B',
            'progress' => 50,
            'status' => 'Proses',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Staff tidak bisa membuka riwayat aktivitas atau karyawan milik orang lain
        $this->actingAs($staffA)->get(route('modules.history', ['activities', $actOther]))->assertNotFound();
        $this->actingAs($staffA)->get(route('modules.history', ['employees', $empB->id]))->assertNotFound();

        // 2. POST /modul/attendances ditolak untuk semua peran
        $this->actingAs($hr)->post(route('modules.store', 'attendances'), [
            'employee_id' => $empA->id,
            'attendance_date' => '2026-12-05',
            'status' => 'Hadir',
        ])->assertForbidden();

        // 3. HR tidak bisa menonaktifkan akun super_admin lewat update karyawan
        $this->actingAs($hr)->put(route('modules.update', ['employees', $empAdmin->id]), [
            'employee_code' => $empAdmin->employee_code,
            'name' => $empAdmin->name,
            'employment_status' => 'Nonaktif',
            'base_salary' => 5000000,
        ])->assertForbidden();
        $this->assertTrue($adminLinked->fresh()->is_active);
    }

    public function test_invoice_debt_utang_due_amount_and_order_activity_sync_integrity(): void
    {
        $admin = $this->makeUser('super_admin');
        $finance = $this->makeUser('finance');

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-INT-1',
            'company_name' => 'PT Integritas',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Invoice yang sudah terbayar 400k tidak boleh diubah subtotal menjadi 200k atau Dibatalkan
        $invId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-INT-01',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'total_amount' => 1000000,
            'amount_paid' => 400000,
            'status' => 'Sebagian Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payments')->insert([
            'payment_number' => 'PAY-INT-01',
            'invoice_id' => $invId,
            'payment_date' => '2026-12-02',
            'amount' => 400000,
            'payment_type' => 'DP',
            'is_dp' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($finance)->put(route('modules.update', ['invoices', $invId]), [
            'invoice_number' => 'INV-INT-01',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'subtotal' => 200000,
            'tax_amount' => 0,
            'status' => 'Sebagian Dibayar',
        ])->assertSessionHasErrors('subtotal');

        $this->actingAs($finance)->put(route('modules.update', ['invoices', $invId]), [
            'invoice_number' => 'INV-INT-01',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'status' => 'Dibatalkan',
        ])->assertSessionHasErrors('status');

        // 2. Utang tidak boleh diubah manual menjadi Lunas saat sisa > 0
        $creditorId = DB::table('utang')->insertGetId([
            'creditor_code' => 'UTG-INT-01',
            'name' => 'Bank Integritas',
            'status' => 'Aktif',
            'due_amount' => 1000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $debtId = DB::table('money_debts')->insertGetId([
            'debt_number' => 'UTU-INT-01',
            'creditor_id' => $creditorId,
            'creditor' => 'Bank Integritas',
            'principal' => 1000000,
            'transaction_date' => '2026-12-01',
            'paid_amount' => 0,
            'remaining_amount' => 1000000,
            'status' => 'Belum Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($finance)->put(route('modules.update', ['money_debts', $debtId]), [
            'debt_number' => 'UTU-INT-01',
            'creditor_id' => $creditorId,
            'principal' => 1000000,
            'transaction_date' => '2026-12-01',
            'status' => 'Lunas',
        ])->assertSessionHasErrors('status');

        // 3. utang.due_amount tidak dapat ditimpa manual via PUT /modul/utang/{id}
        $this->actingAs($admin)->put(route('modules.update', ['utang', $creditorId]), [
            'creditor_code' => 'UTG-INT-01',
            'name' => 'Bank Integritas Updated',
            'status' => 'Aktif',
            'due_amount' => 0,
        ])->assertRedirect();
        $this->assertDatabaseHas('utang', ['id' => $creditorId, 'due_amount' => 1000000.0]);

        // 4. updateOrder rutin tidak menimpa progres aktivitas karyawan
        $emp = $this->makeEmployee('Worker Order');
        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-SYN-1',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'Order rutin',
            'quantity' => 1,
            'unit_price' => 1000000,
            'total_amount' => 1000000,
            'status' => 'Diproses',
            'progress' => 50,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $actId = DB::table('activities')->insertGetId([
            'employee_id' => $emp->id,
            'order_id' => $orderId,
            'activity_date' => '2026-12-02',
            'title' => 'Aktivitas 80%',
            'progress' => 80,
            'status' => 'Proses',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->put(route('modules.update', ['orders', $orderId]), [
            'order_number' => 'ORD-SYN-1',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'Order rutin catatan baru',
            'status' => 'Diproses',
            'progress' => 50,
            'items' => [
                ['item_type' => 'Produk', 'product_name' => 'Jasa', 'quantity' => 1, 'unit_price' => 1000000, 'discount' => 0],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('activities', ['id' => $actId, 'progress' => 80, 'status' => 'Proses']);
    }

    public function test_debt_hub_hides_debts_from_operations_and_menu_utang_revocation_works(): void
    {
        $admin = $this->makeUser('super_admin');
        $ops = $this->makeUser('operations');
        $finance = $this->makeUser('finance');

        DB::table('money_debts')->insert([
            'debt_number' => 'UTU-SEC-01',
            'creditor' => 'Kreditur Rahasia',
            'principal' => 4000000,
            'transaction_date' => '2026-12-01',
            'paid_amount' => 0,
            'remaining_amount' => 4000000,
            'status' => 'Belum Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Operations tidak boleh melihat daftar atau angka money_debts/goods_debts di /utang
        $this->actingAs($ops)->get(route('debts.index'))
            ->assertOk()
            ->assertDontSee('UTU-SEC-01')
            ->assertDontSee('Kreditur Rahasia');

        // Mencabut menu:utang dari finance harus memblokir /modul/utang meski finance masih punya money_debts
        $withoutUtang = array_values(array_diff(MenuAccess::permissions($finance), ['menu:utang']));
        MenuAccess::sync($finance, $withoutUtang, $admin->id);

        $this->actingAs($finance->fresh())->get(route('modules.index', 'utang'))->assertForbidden();
    }

    public function test_tim1_submit_permissions_holiday_auth_visit_activity_idor_payroll_and_csv(): void
    {
        $admin = $this->makeUser('super_admin');
        $hr = $this->makeUser('hr');
        $ops = $this->makeUser('operations');
        $empA = $this->makeEmployee('Staf Tim 1 A');
        $empB = $this->makeEmployee('Staf Tim 1 B');
        $staffA = $this->makeUser('staff', $empA->id);

        // Cabut action:*.submit dari penguji
        $hrNoSubmit = array_values(array_diff(MenuAccess::permissions($hr), ['action:tim1_payroll.submit']));
        MenuAccess::sync($hr, $hrNoSubmit, $admin->id);
        $staffNoSubmit = array_values(array_diff(MenuAccess::permissions($staffA), ['action:tim1_schedules.submit', 'action:tim1_visits.submit']));
        MenuAccess::sync($staffA, $staffNoSubmit, $admin->id);

        // 1. Bypass submit di Payroll, Schedule, VisitReport ditolak 403
        $this->actingAs($hr->fresh())->post(route('tim1.payroll.store'), [
            'employee_id' => $empA->id,
            'payroll_period' => '2026-12',
            'action' => 'submit',
        ])->assertForbidden();

        $this->actingAs($staffA->fresh())->post(route('tim1.schedules.store'), [
            'start_at' => '2026-12-15 09:00',
            'end_at' => '2026-12-15 17:00',
            'reason' => 'Coba bypass submit',
            'submit_action' => 'submit',
        ])->assertForbidden();

        $this->actingAs($staffA->fresh())->post(route('tim1.visits.store'), [
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-05',
            'visited_name' => 'Pak Uji',
            'submit_action' => 'submit',
        ])->assertForbidden();

        // Pulihkan hak submit staffA
        MenuAccess::resetToRoleDefaults($staffA);
        MenuAccess::resetToRoleDefaults($hr);

        // 2. Holiday bug: staff tidak bisa self-authorize is_holiday_authorized=1, dan approve tanpa centang tetap false
        DB::table('company_holidays')->insert([
            'holiday_date' => '2026-12-25',
            'description' => 'Natal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($staffA->fresh())->post(route('tim1.schedules.store'), [
            'start_at' => '2026-12-25 09:00',
            'end_at' => '2026-12-25 14:00',
            'reason' => 'Masuk hari libur',
            'is_holiday_authorized' => 1,
            'submit_action' => 'submit',
        ])->assertRedirect();

        $holidaySched = EmployeeWorkSchedule::where('employee_id', $empA->id)->latest('id')->firstOrFail();
        $this->assertFalse((bool) $holidaySched->is_holiday_authorized);

        $this->actingAs($ops)->post(route('tim1.schedules.approve', $holidaySched), [
            'change_note' => 'Setuju jam saja',
            'is_holiday_authorized' => 0,
        ])->assertRedirect();

        $this->assertFalse((bool) $holidaySched->fresh()->is_holiday_authorized);

        // 3. VisitReport IDOR activity_id: staffA ditolak memakai aktivitas empB
        $otherAct = DB::table('activities')->insertGetId([
            'employee_id' => $empB->id,
            'activity_date' => '2026-12-05',
            'title' => 'Aktivitas Rahasia B',
            'progress' => 20,
            'status' => 'Proses',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($staffA->fresh())->post(route('tim1.visits.store'), [
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-05',
            'visited_name' => 'Pak Budi',
            'activity_id' => $otherAct,
            'submit_action' => 'draft',
        ])->assertSessionHasErrors('activity_id');

        // 4. Payroll items[foo] tidak 500, dan deduction > gross ditolak (validasi)
        $this->actingAs($hr->fresh())->post(route('tim1.payroll.store'), [
            'employee_id' => $empA->id,
            'payroll_period' => '2026-11',
            'items' => [
                'foo' => ['component_type' => 'allowance', 'name' => 'Tunjangan Kunci String', 'amount' => 100000],
            ],
        ])->assertRedirect();
        $this->assertDatabaseHas('payrolls', ['employee_id' => $empA->id, 'payroll_period' => '2026-11']);

        $this->actingAs($hr->fresh())->post(route('tim1.payroll.store'), [
            'employee_id' => $empB->id,
            'payroll_period' => '2026-11',
            'items' => [
                ['component_type' => 'deduction', 'name' => 'Potongan Ekstrem', 'amount' => 9000000],
            ],
        ])->assertSessionHasErrors('items');

        // 5. HR tidak bisa mengoreksi absensinya sendiri + CSV formula injection disterilkan
        $empHr = $this->makeEmployee('HR Pegawai');
        $hrLinked = User::create([
            'name' => 'HR Linked',
            'email' => 'hr-linked@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'hr',
            'employee_id' => $empHr->id,
            'is_active' => true,
        ]);
        $hrAttId = DB::table('attendances')->insertGetId([
            'employee_id' => $empHr->id,
            'attendance_date' => '2026-12-04',
            'status' => 'Alpha',
            'notes' => '=CMD|calc!A0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($hrLinked)->put(route('attendance.correction.update', $hrAttId), [
            'check_in' => '08:00',
            'status' => 'Hadir',
            'reason' => 'Koreksi diri sendiri',
        ])->assertForbidden();

        $csvResponse = $this->actingAs($admin)->get(route('modules.index', ['module' => 'attendances', 'export' => 'csv']));
        $csvResponse->assertOk();
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=CMD|calc!A0", $csv);
    }
}
