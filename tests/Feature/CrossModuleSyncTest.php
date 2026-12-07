<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrossModuleSyncTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, ?int $employeeId = null): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-sync-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);
    }

    private function makeEmployee(string $name = 'Budi Karyawan'): int
    {
        return DB::table('employees')->insertGetId([
            'employee_code' => 'KRY-SYNC-' . uniqid(),
            'name' => $name,
            'employment_status' => 'Tetap',
            'base_salary' => 5000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeClient(): int
    {
        return DB::table('clients')->insertGetId([
            'client_code' => 'CL-SYNC-' . uniqid(),
            'company_name' => 'PT Klien Sinkron',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_multi_activity_order_sync_does_not_overwrite_sibling_and_completes_only_when_all_done(): void
    {
        $admin = $this->makeUser('super_admin');
        $empId = $this->makeEmployee();
        $clientId = $this->makeClient();

        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-SYNC-001',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'start_date' => '2026-12-01',
            'description' => 'Order multi-aktivitas',
            'quantity' => 1,
            'unit_price' => 1000000,
            'total_amount' => 1000000,
            'status' => 'Pesanan Baru',
            'progress' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actA = DB::table('activities')->insertGetId([
            'employee_id' => $empId,
            'order_id' => $orderId,
            'title' => 'Task A',
            'activity_date' => '2026-12-02',
            'progress' => 20,
            'status' => 'Proses',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $actB = DB::table('activities')->insertGetId([
            'employee_id' => $empId,
            'order_id' => $orderId,
            'title' => 'Task B',
            'activity_date' => '2026-12-02',
            'progress' => 10,
            'status' => 'Proses',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Selesaikan Task A -> Task B tidak boleh tertimpa, Order harus Diproses (rata-rata = 55%)
        $this->actingAs($admin)->put(route('activities.progress.update', $actA), [
            'progress' => 100,
            'status' => 'Selesai',
        ])->assertRedirect(route('modules.index', 'activities'));

        $this->assertDatabaseHas('activities', [
            'id' => $actB,
            'status' => 'Proses',
            'progress' => 10,
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'Diproses',
            'progress' => 55,
        ]);
        $this->assertDatabaseHas('order_status_history', [
            'order_id' => $orderId,
            'to_status' => 'Diproses',
            'progress' => 55,
        ]);

        // Selesaikan Task B -> Order jadi Selesai 100%, actual_end_date & duration_days terisi
        $this->actingAs($admin)->put(route('activities.progress.update', $actB), [
            'progress' => 100,
            'status' => 'Selesai',
        ])->assertRedirect(route('modules.index', 'activities'));

        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame('Selesai', $order->status);
        $this->assertSame(100, (int) $order->progress);
        $this->assertNotNull($order->actual_end_date);
        $this->assertNotNull($order->duration_days);
    }

    public function test_changing_activity_order_id_recalculates_both_old_and_new_orders(): void
    {
        $admin = $this->makeUser('super_admin');
        $empId = $this->makeEmployee();
        $clientId = $this->makeClient();

        $oldOrderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-OLD-001',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'Old',
            'quantity' => 1,
            'unit_price' => 500000,
            'total_amount' => 500000,
            'status' => 'Diproses',
            'progress' => 60,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $newOrderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-NEW-001',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'New',
            'quantity' => 1,
            'unit_price' => 500000,
            'total_amount' => 500000,
            'status' => 'Pesanan Baru',
            'progress' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $doneOldAct = DB::table('activities')->insertGetId([
            'employee_id' => $empId,
            'order_id' => $oldOrderId,
            'title' => 'Done on old',
            'activity_date' => '2026-12-02',
            'progress' => 100,
            'status' => 'Selesai',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $movedAct = DB::table('activities')->insertGetId([
            'employee_id' => $empId,
            'order_id' => $oldOrderId,
            'title' => 'Moved task',
            'activity_date' => '2026-12-02',
            'progress' => 20,
            'status' => 'Proses',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Pindahkan movedAct dari oldOrderId ke newOrderId
        $this->actingAs($admin)->put(route('modules.update', ['activities', $movedAct]), [
            'employee_id' => $empId,
            'order_id' => $newOrderId,
            'title' => 'Moved task',
            'activity_date' => '2026-12-02',
            'progress' => 50,
            'status' => 'Proses',
        ])->assertRedirect(route('modules.index', 'activities'));

        $this->assertDatabaseHas('orders', ['id' => $oldOrderId, 'status' => 'Selesai', 'progress' => 100]);
        $this->assertDatabaseHas('orders', ['id' => $newOrderId, 'status' => 'Diproses', 'progress' => 50]);
    }

    public function test_paying_linked_debt_in_debt_hub_marks_originating_expense_as_paid(): void
    {
        $operations = $this->makeUser('operations');
        $finance = $this->makeUser('finance');

        $this->actingAs($operations)->post(route('modules.store', 'expenses'), [
            'expense_date' => '2026-12-02',
            'recipient' => 'Vendor Sinkron',
            'pic_name' => 'Andi',
            'description' => 'Tagihan diutang',
            'amount' => 750000,
            'obligation_status' => 'Diutang',
        ])->assertRedirect();

        $expenseId = (int) DB::table('expenses')->max('id');
        $this->actingAs($operations)->post(route('modules.submit', ['expenses', $expenseId]))->assertRedirect();
        $this->actingAs($finance)->post(route('modules.approve', ['expenses', $expenseId]))->assertRedirect();

        $expense = DB::table('expenses')->where('id', $expenseId)->first();
        $this->assertSame('money_debts', $expense->debt_module);
        $this->assertNotNull($expense->debt_id);

        // Cicil sebagian -> pengeluaran belum lunas
        $this->actingAs($finance)->post(route('debts.payment.store', ['money_debts', $expense->debt_id]), [
            'amount' => 250000,
            'payment_date' => '2026-12-03',
            'method' => 'Transfer',
        ])->assertRedirect();

        $this->assertDatabaseHas('expenses', [
            'id' => $expenseId,
            'status' => 'Disetujui',
            'payment_status' => 'Belum Dibayar',
        ]);

        // Pelunasan sisa -> pengeluaran otomatis menjadi Dibayar
        $this->actingAs($finance)->post(route('debts.payment.store', ['money_debts', $expense->debt_id]), [
            'amount' => 500000,
            'payment_date' => '2026-12-04',
            'method' => 'Transfer',
            'reference' => 'LUNAS-01',
        ])->assertRedirect();

        $this->assertDatabaseHas('money_debts', [
            'id' => $expense->debt_id,
            'status' => 'Lunas',
            'remaining_amount' => 0,
        ]);
        $this->assertDatabaseHas('expenses', [
            'id' => $expenseId,
            'status' => 'Dibayar',
            'payment_status' => 'Dibayar',
            'payment_reference' => 'LUNAS-01',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'expenses',
            'action' => 'paid_from_debt',
            'record_id' => $expenseId,
        ]);
    }

    public function test_returning_diutang_expense_to_draft_cancels_unpaid_debt_and_blocks_if_paid(): void
    {
        $operations = $this->makeUser('operations');
        $finance = $this->makeUser('finance');

        $this->actingAs($operations)->post(route('modules.store', 'expenses'), [
            'expense_date' => '2026-12-02',
            'recipient' => 'Vendor Return',
            'pic_name' => 'Budi',
            'description' => 'Pengeluaran return',
            'amount' => 400000,
            'obligation_status' => 'Diutang',
        ])->assertRedirect();

        $expenseId = (int) DB::table('expenses')->max('id');
        $this->actingAs($operations)->post(route('modules.submit', ['expenses', $expenseId]))->assertRedirect();
        $this->actingAs($finance)->post(route('modules.approve', ['expenses', $expenseId]))->assertRedirect();

        $debtId = (int) DB::table('expenses')->where('id', $expenseId)->value('debt_id');

        // Kembalikan ke Draft sebelum ada pembayaran -> utang terkait dibatalkan & dilepas
        $this->actingAs($finance)->post(route('modules.return', ['expenses', $expenseId]), [
            'reason' => 'Nominal salah',
        ])->assertRedirect();

        $this->assertDatabaseHas('expenses', [
            'id' => $expenseId,
            'status' => 'Draft',
            'debt_module' => null,
            'debt_id' => null,
        ]);
        $this->assertDatabaseHas('money_debts', [
            'id' => $debtId,
            'status' => 'Dibatalkan',
            'remaining_amount' => 0,
        ]);

        // Jika di-approve lagi dan sudah dibayar sebagian, kembalikan ke Draft harus 409
        $this->actingAs($operations)->post(route('modules.submit', ['expenses', $expenseId]))->assertRedirect();
        $this->actingAs($finance)->post(route('modules.approve', ['expenses', $expenseId]))->assertRedirect();
        $newDebtId = (int) DB::table('expenses')->where('id', $expenseId)->value('debt_id');

        $this->actingAs($finance)->post(route('debts.payment.store', ['money_debts', $newDebtId]), [
            'amount' => 100000,
            'payment_date' => '2026-12-05',
            'method' => 'Tunai',
        ])->assertRedirect();

        $this->actingAs($finance)->post(route('modules.return', ['expenses', $expenseId]), [
            'reason' => 'Coba kembalikan setelah cicil',
        ])->assertStatus(409);
    }

    public function test_editing_debt_principal_recalculates_remaining_and_rejects_below_paid(): void
    {
        $finance = $this->makeUser('finance');

        $debtId = DB::table('money_debts')->insertGetId([
            'debt_number' => 'UTU-EDIT-01',
            'creditor' => 'Bank Edit',
            'principal' => 1000000,
            'transaction_date' => '2026-12-01',
            'paid_amount' => 400000,
            'remaining_amount' => 600000,
            'status' => 'Dibayar Sebagian',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Principal lebih kecil dari yang sudah dibayar ditolak
        $this->actingAs($finance)->from('/modul/money_debts/' . $debtId . '/ubah')->put(route('modules.update', ['money_debts', $debtId]), [
            'debt_number' => 'UTU-EDIT-01',
            'creditor' => 'Bank Edit',
            'principal' => 300000,
            'transaction_date' => '2026-12-01',
            'status' => 'Dibayar Sebagian',
        ])->assertSessionHasErrors('principal');

        // Principal dinaikkan jadi 1.500.000 -> remaining_amount otomatis 1.100.000
        $this->actingAs($finance)->put(route('modules.update', ['money_debts', $debtId]), [
            'debt_number' => 'UTU-EDIT-01',
            'creditor' => 'Bank Edit',
            'principal' => 1500000,
            'transaction_date' => '2026-12-01',
            'status' => 'Belum Dibayar',
        ])->assertRedirect(route('debts.index', ['jenis' => 'money_debts']));

        $this->assertDatabaseHas('money_debts', [
            'id' => $debtId,
            'principal' => 1500000,
            'remaining_amount' => 1100000,
            'status' => 'Dibayar Sebagian',
        ]);
    }

    public function test_cancelled_debt_is_excluded_from_report_summary_and_debt_totals(): void
    {
        $finance = $this->makeUser('finance');

        DB::table('money_debts')->insert([
            'debt_number' => 'UTU-BATAL-01',
            'creditor' => 'Kreditur Batal',
            'principal' => 2000000,
            'transaction_date' => '2026-12-05',
            'paid_amount' => 0,
            'remaining_amount' => 2000000,
            'status' => 'Dibatalkan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($finance)
            ->get(route('reports.index', ['type' => 'utang', 'start' => '2026-12-01', 'end' => '2026-12-31']))
            ->assertOk();

        // Utang Dibatalkan dikeluarkan dari Total Sisa Utang, Total Nilai Utang, maupun Jumlah Utang
        $response->assertSee('Total Sisa Utang')
            ->assertViewHas('summary', fn (array $summary): bool => (float) $summary['debts'] === 0.0 && (int) $summary['debtMoneyCount'] === 0)
            ->assertViewHas('report', fn (array $report): bool => ($report['totals'][0]['display'] ?? '') === 'Rp 0'
                && ($report['totals'][1]['display'] ?? '') === 'Rp 0'
                && ($report['totals'][3]['display'] ?? '') === '0'
                && ($report['rows'][0]['sisa'] ?? -1) === 0.0);
    }

    public function test_payment_on_cancelled_invoice_is_rejected(): void
    {
        $finance = $this->makeUser('finance');
        $clientId = $this->makeClient();

        $invId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-BATAL-01',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'total_amount' => 1000000,
            'amount_paid' => 0,
            'status' => 'Dibatalkan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($finance)->from('/modul/payments/buat')->post(route('modules.store', 'payments'), [
            'invoice_id' => $invId,
            'payment_date' => '2026-12-02',
            'amount' => 500000,
            'payment_type' => 'Cicilan',
            'payment_method' => 'Transfer',
        ])->assertSessionHasErrors('invoice_id');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_create_from_order_prevents_duplicate_and_cancelled_order(): void
    {
        $finance = $this->makeUser('finance');
        $clientId = $this->makeClient();

        $activeOrderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-DUP-01',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'Order aktif',
            'quantity' => 1,
            'unit_price' => 1000000,
            'total_amount' => 1000000,
            'status' => 'Disetujui',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($finance)->post(route('invoices.from-order', $activeOrderId))
            ->assertRedirect(route('modules.index', 'invoices'));
        $this->assertSame(1, DB::table('invoices')->where('order_id', $activeOrderId)->count());

        $invoiceId = (int) DB::table('invoices')->where('order_id', $activeOrderId)->value('id');

        // Pemanggilan kedua tidak membuat invoice ganda
        $this->actingAs($finance)->post(route('invoices.from-order', $activeOrderId))
            ->assertRedirect(route('invoices.detail', $invoiceId))
            ->assertSessionHas('error');
        $this->assertSame(1, DB::table('invoices')->where('order_id', $activeOrderId)->count());

        $cancelledOrderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-CNL-01',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'Order batal',
            'quantity' => 1,
            'unit_price' => 500000,
            'total_amount' => 500000,
            'status' => 'Dibatalkan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($finance)->post(route('invoices.from-order', $cancelledOrderId))
            ->assertRedirect(route('modules.edit', ['orders', $cancelledOrderId]))
            ->assertSessionHas('error');
        $this->assertSame(0, DB::table('invoices')->where('order_id', $cancelledOrderId)->count());
    }

    public function test_renaming_expense_and_asset_categories_cascades_to_records(): void
    {
        $admin = $this->makeUser('super_admin');

        $expCatId = DB::table('expense_categories')->insertGetId([
            'name' => 'Listrik Lama',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $expId = DB::table('expenses')->insertGetId([
            'expense_number' => 'EXP-CAT-01',
            'expense_date' => '2026-12-01',
            'expense_category_id' => $expCatId,
            'category' => 'Listrik Lama',
            'recipient' => 'PLN',
            'pic_name' => 'Andi',
            'description' => 'Tagihan listrik',
            'amount' => 200000,
            'status' => 'Draft',
            'obligation_status' => 'Dibayar Langsung',
            'payment_status' => 'Belum Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->put(route('modules.update', ['expense_categories', $expCatId]), [
            'name' => 'Utilitas Baru',
        ])->assertRedirect(route('modules.index', 'expense_categories'));

        $this->assertDatabaseHas('expenses', ['id' => $expId, 'category' => 'Utilitas Baru']);

        $assetCatId = DB::table('asset_categories')->insertGetId([
            'name' => 'Laptop Lama',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $assetId = DB::table('assets')->insertGetId([
            'asset_code' => 'AST-CAT-01',
            'name' => 'ThinkPad',
            'asset_category_id' => $assetCatId,
            'category' => 'Laptop Lama',
            'asset_condition' => 'Baik',
            'status' => 'Tersedia',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->put(route('modules.update', ['asset_categories', $assetCatId]), [
            'name' => 'Perangkat Komputasi',
        ])->assertRedirect(route('modules.index', 'asset_categories'));

        $this->assertDatabaseHas('assets', ['id' => $assetId, 'category' => 'Perangkat Komputasi']);
    }

    public function test_final_report_counts_late_and_payroll_report_shows_incentive_and_dashboard_syncs(): void
    {
        $admin = $this->makeUser('super_admin');
        $empId = $this->makeEmployee('Siti Terlambat');
        $clientId = $this->makeClient();

        DB::table('attendances')->insert([
            'employee_id' => $empId,
            'attendance_date' => '2026-12-03',
            'check_in' => '09:30:00',
            'status' => 'Terlambat',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payrolls')->insert([
            'employee_id' => $empId,
            'payroll_period' => '2026-12',
            'basic_salary' => 5000000,
            'allowance' => 500000,
            'total_incentive' => 750000,
            'deduction' => 100000,
            'gross_salary' => 6250000,
            'net_salary' => 6150000,
            'status' => 'Disetujui Direktur',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('reports.final', ['start' => '2026-12-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Terlambat')
            ->assertSee('1 terlambat');

        $this->actingAs($admin)->get(route('reports.index', ['type' => 'penggajian', 'start' => '2026-12-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Insentif')
            ->assertSee('Rp 750.000');

        // Dashboard: order Dibatalkan tidak dihitung dalam nilai penjualan bulanan; invoice Sebagian Dibayar dihitung pending
        DB::table('orders')->insert([
            'order_number' => 'ORD-DASH-CNL',
            'client_id' => $clientId,
            'order_date' => now()->toDateString(),
            'description' => 'Batal',
            'quantity' => 1,
            'unit_price' => 9990000,
            'total_amount' => 9990000,
            'status' => 'Dibatalkan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('invoices')->insert([
            'invoice_number' => 'INV-DASH-PART',
            'client_id' => $clientId,
            'issue_date' => now()->toDateString(),
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'total_amount' => 1000000,
            'amount_paid' => 200000,
            'status' => 'Sebagian Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('stats', function (array $stats): bool {
                return ($stats['monthly_order_value'] ?? -1) === 0.0
                    && ($stats['pending_invoices'] ?? 0) === 1;
            });

        // MenuAccess: jika menu orders dicabut dari finance, dashboard tidak memuat recentOrders
        $finance = $this->makeUser('finance');
        MenuAccess::sync($finance, ['menu:invoices']);
        $this->actingAs($finance)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('hasOrders', false);
    }
}
