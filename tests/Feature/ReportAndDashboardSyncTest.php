<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportAndDashboardSyncTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-rptsyn-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_partner_report_shows_internal_pic_from_employee_not_external_contact(): void
    {
        $admin = $this->makeUser('super_admin');
        $empId = DB::table('employees')->insertGetId([
            'employee_code' => 'KRY-MTR-1',
            'name' => 'Rina PIC Internal',
            'employment_status' => 'Tetap',
            'base_salary' => 5000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('partners')->insert([
            'partner_code' => 'MTR-PIC-1',
            'name' => 'PT Mitra Contoh',
            'type' => 'Teknologi',
            'contact_name' => 'Kontak Eksternal Mitra',
            'internal_pic' => 'Teks PIC Lama',
            'pic_employee_id' => $empId,
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->get(route('reports.index', ['type' => 'mitra']))
            ->assertOk();

        $response->assertSee('Rina PIC Internal')
            ->assertDontSee('Kontak Eksternal Mitra');
    }

    public function test_cancelled_orders_are_excluded_from_sales_report_and_dashboard(): void
    {
        $admin = $this->makeUser('super_admin');
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-ORD-CAN',
            'company_name' => 'PT Klien Sales',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $today = now()->toDateString();
        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();

        DB::table('orders')->insert([
            [
                'order_number' => 'ORD-AKTIF-1',
                'client_id' => $clientId,
                'order_date' => $today,
                'description' => 'Pesanan Aktif',
                'quantity' => 1,
                'unit_price' => 3000000,
                'total_amount' => 3000000,
                'status' => 'Disetujui',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'order_number' => 'ORD-BATAL-1',
                'client_id' => $clientId,
                'order_date' => $today,
                'description' => 'Pesanan Dibatalkan',
                'quantity' => 1,
                'unit_price' => 9000000,
                'total_amount' => 9000000,
                'status' => 'Dibatalkan',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $report = $this->actingAs($admin)
            ->get(route('reports.index', ['type' => 'penjualan', 'start' => $start, 'end' => $end]))
            ->assertOk();

        $report->assertSee('ORD-AKTIF-1')
            ->assertDontSee('ORD-BATAL-1')
            ->assertViewHas('summary', fn (array $s): bool => (float) $s['orderValue'] === 3000000.0 && (int) $s['orders'] === 1);

        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => (int) $stats['monthly_orders'] === 1 && (float) $stats['monthly_order_value'] === 3000000.0);
    }

    public function test_paid_and_cancelled_diutang_expenses_are_excluded_from_owed_and_total_expenses(): void
    {
        $finance = $this->makeUser('finance');

        DB::table('expenses')->insert([
            [
                'expense_number' => 'EXP-UNPAID-1',
                'expense_date' => '2026-12-05',
                'category' => 'Operasional',
                'description' => 'Masih diutang',
                'amount' => 1000000,
                'obligation_status' => 'Diutang',
                'status' => 'Disetujui',
                'payment_status' => 'Belum Dibayar',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'expense_number' => 'EXP-PAID-1',
                'expense_date' => '2026-12-05',
                'category' => 'Operasional',
                'description' => 'Sudah lunas dari utang',
                'amount' => 2000000,
                'obligation_status' => 'Diutang',
                'status' => 'Dibayar',
                'payment_status' => 'Dibayar',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'expense_number' => 'EXP-CAN-1',
                'expense_date' => '2026-12-05',
                'category' => 'Operasional',
                'description' => 'Dibatalkan',
                'amount' => 5000000,
                'obligation_status' => 'Diutang',
                'status' => 'Dibatalkan',
                'payment_status' => 'Belum Dibayar',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->actingAs($finance)
            ->get(route('reports.index', ['type' => 'pengeluaran', 'start' => '2026-12-01', 'end' => '2026-12-31']))
            ->assertOk();

        $response->assertViewHas('summary', fn (array $s): bool =>
            (float) $s['expenses'] === 3000000.0
            && (float) $s['expensesAll'] === 3000000.0
            && (int) $s['expensesCount'] === 2
            && (float) $s['expensesOwed'] === 1000000.0
        );
    }

    public function test_receivables_jatuh_tempo_filter_matches_only_due_today(): void
    {
        $finance = $this->makeUser('finance');
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-PIU-1',
            'company_name' => 'PT Piutang Filter',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $today = now()->toDateString();
        $future = now()->addDays(10)->toDateString();
        $past = now()->subDays(5)->toDateString();

        DB::table('invoices')->insert([
            [
                'invoice_number' => 'INV-DUE-TODAY',
                'client_id' => $clientId,
                'issue_date' => $today,
                'due_date' => $today,
                'subtotal' => 1000000,
                'tax_amount' => 0,
                'total_amount' => 1000000,
                'amount_paid' => 0,
                'status' => 'Terkirim',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'invoice_number' => 'INV-NOT-DUE',
                'client_id' => $clientId,
                'issue_date' => $today,
                'due_date' => $future,
                'subtotal' => 2000000,
                'tax_amount' => 0,
                'total_amount' => 2000000,
                'amount_paid' => 0,
                'status' => 'Terkirim',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'invoice_number' => 'INV-OVERDUE',
                'client_id' => $clientId,
                'issue_date' => $past,
                'due_date' => $past,
                'subtotal' => 3000000,
                'tax_amount' => 0,
                'total_amount' => 3000000,
                'amount_paid' => 0,
                'status' => 'Jatuh Tempo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($finance)->get(route('piutang', ['filter' => 'jatuh_tempo']))
            ->assertOk()
            ->assertSee('INV-DUE-TODAY')
            ->assertDontSee('INV-NOT-DUE')
            ->assertDontSee('INV-OVERDUE');

        $this->actingAs($finance)->get(route('piutang', ['filter' => 'belum_jatuh_tempo']))
            ->assertOk()
            ->assertSee('INV-NOT-DUE')
            ->assertDontSee('INV-DUE-TODAY')
            ->assertDontSee('INV-OVERDUE');
    }

    public function test_dashboard_profit_loss_banner_follows_menu_access(): void
    {
        $admin = $this->makeUser('super_admin');
        $finance = $this->makeUser('finance');

        $this->actingAs($finance)->get('/')
            ->assertOk()
            ->assertSee('Catatan laporan keuangan');

        $withoutReports = array_values(array_diff(MenuAccess::permissions($finance), ['menu:reports']));
        MenuAccess::sync($finance, $withoutReports, $admin->id);

        $this->actingAs($finance->fresh())->get('/')
            ->assertOk()
            ->assertDontSee('Catatan laporan keuangan');
    }
}
