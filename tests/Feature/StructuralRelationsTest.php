<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StructuralRelationsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-rel-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_contract_links_to_order(): void
    {
        $admin = $this->makeUser('super_admin');
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-REL-01',
            'company_name' => 'PT Klien Kontrak',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-KON-01',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'Order kontrak',
            'quantity' => 1,
            'unit_price' => 5000000,
            'total_amount' => 5000000,
            'status' => 'Disetujui',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('modules.store', 'contracts'), [
            'contract_number' => 'KON-REL-01',
            'client_id' => $clientId,
            'order_id' => $orderId,
            'title' => 'Kontrak Proyek Relasi',
            'start_date' => '2026-12-01',
            'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'contracts'));

        $this->assertDatabaseHas('contracts', [
            'contract_number' => 'KON-REL-01',
            'order_id' => $orderId,
        ]);

        $this->actingAs($admin)->get(route('modules.index', 'contracts'))
            ->assertOk()
            ->assertSee('ORD-KON-01');
    }

    public function test_visit_report_links_client_partner_and_activity_and_autofills_company(): void
    {
        $admin = $this->makeUser('super_admin');
        $empId = DB::table('employees')->insertGetId([
            'employee_code' => 'KRY-VIS-01',
            'name' => 'Pelapor Relasi',
            'employment_status' => 'Tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $actId = DB::table('activities')->insertGetId([
            'employee_id' => $empId,
            'title' => 'Implementasi Lapangan',
            'activity_date' => '2026-12-02',
            'progress' => 50,
            'status' => 'Proses',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-VIS-01',
            'company_name' => 'PT Klien Kunjungan',
            'contact_name' => 'Pak Andi',
            'phone' => '08123456789',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('tim1.visits.store'), [
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-03',
            'client_id' => $clientId,
            'activity_id' => $actId,
            'visited_name' => 'Pak Andi',
            'purpose' => 'Survei implementasi',
            'submit_action' => 'draft',
        ])->assertRedirect();

        $reportId = (int) DB::table('activity_reports')->max('id');
        $this->assertDatabaseHas('activity_reports', [
            'id' => $reportId,
            'client_id' => $clientId,
            'activity_id' => $actId,
            'company_name' => 'PT Klien Kunjungan',
            'phone' => '08123456789',
        ]);

        $this->actingAs($admin)->get(route('tim1.visits.show', $reportId))
            ->assertOk()
            ->assertSee('PT Klien Kunjungan')
            ->assertSee('Implementasi Lapangan');
    }

    public function test_employee_pic_and_asset_holder_sync_and_cascade_on_employee_rename(): void
    {
        $admin = $this->makeUser('super_admin');
        $empId = DB::table('employees')->insertGetId([
            'employee_code' => 'KRY-PIC-01',
            'name' => 'Raka Awal',
            'employment_status' => 'Tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('modules.store', 'assets'), [
            'asset_code' => 'AST-PIC-01',
            'name' => 'MacBook Pro',
            'asset_condition' => 'Baik',
            'assigned_employee_id' => $empId,
            'status' => 'Dipakai',
        ])->assertRedirect(route('modules.index', 'assets'));

        $this->actingAs($admin)->post(route('modules.store', 'partners'), [
            'partner_code' => 'MTR-PIC-01',
            'name' => 'PT Mitra PIC',
            'type' => 'Teknologi',
            'pic_employee_id' => $empId,
            'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'partners'));

        $this->actingAs($admin)->post(route('modules.store', 'expenses'), [
            'expense_date' => '2026-12-03',
            'recipient' => 'Vendor PIC',
            'pic_employee_id' => $empId,
            'description' => 'Biaya operasional PIC',
            'amount' => 150000,
            'obligation_status' => 'Dibayar Langsung',
        ])->assertRedirect(route('modules.index', 'expenses'));

        $this->assertDatabaseHas('assets', ['asset_code' => 'AST-PIC-01', 'assigned_to' => 'Raka Awal']);
        $this->assertDatabaseHas('partners', ['partner_code' => 'MTR-PIC-01', 'internal_pic' => 'Raka Awal']);
        $this->assertDatabaseHas('expenses', ['recipient' => 'Vendor PIC', 'pic_name' => 'Raka Awal']);

        // Rename karyawan -> ketiga modul ikut tersinkron otomatis
        $this->actingAs($admin)->put(route('modules.update', ['employees', $empId]), [
            'employee_code' => 'KRY-PIC-01',
            'name' => 'Raka Baru',
            'employment_status' => 'Tetap',
        ])->assertRedirect(route('modules.index', 'employees'));

        $this->assertDatabaseHas('assets', ['asset_code' => 'AST-PIC-01', 'assigned_to' => 'Raka Baru']);
        $this->assertDatabaseHas('partners', ['partner_code' => 'MTR-PIC-01', 'internal_pic' => 'Raka Baru']);
        $this->assertDatabaseHas('expenses', ['recipient' => 'Vendor PIC', 'pic_name' => 'Raka Baru']);
    }

    public function test_creditor_due_amount_syncs_across_debt_lifecycle_and_expense_flow(): void
    {
        $admin = $this->makeUser('super_admin');
        $creditorId = DB::table('utang')->insertGetId([
            'creditor_code' => 'UTG-SYNC-01',
            'name' => 'Bank Kreditur Sinkron',
            'due_amount' => 0,
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Tambah Utang Uang tertaut kreditur
        $this->actingAs($admin)->post(route('debts.store'), [
            'debt_type' => 'money_debts',
            'creditor_id' => $creditorId,
            'principal' => 1000000,
            'transaction_date' => '2026-12-01',
            'status' => 'Belum Dibayar',
        ])->assertRedirect();

        $debtId = (int) DB::table('money_debts')->max('id');
        $this->assertDatabaseHas('money_debts', [
            'id' => $debtId,
            'creditor_id' => $creditorId,
            'creditor' => 'Bank Kreditur Sinkron',
        ]);
        $this->assertDatabaseHas('utang', ['id' => $creditorId, 'due_amount' => 1000000.0]);

        // 2. Pengeluaran Diutang dengan creditor_id mewariskan creditor_id & menambah due_amount saat disetujui
        $this->actingAs($admin)->post(route('modules.store', 'expenses'), [
            'expense_date' => '2026-12-02',
            'creditor_id' => $creditorId,
            'recipient' => 'Bank Kreditur Sinkron',
            'pic_name' => 'Andi',
            'description' => 'Pengeluaran kreditur',
            'amount' => 500000,
            'obligation_status' => 'Diutang',
        ])->assertRedirect();
        $expId = (int) DB::table('expenses')->max('id');
        $this->actingAs($admin)->post(route('modules.submit', ['expenses', $expId]))->assertRedirect();
        $this->actingAs($admin)->post(route('modules.approve', ['expenses', $expId]))->assertRedirect();

        $this->assertDatabaseHas('utang', ['id' => $creditorId, 'due_amount' => 1500000.0]);

        // 3. Bayar sebagian utang pertama -> due_amount berkurang
        $this->actingAs($admin)->post(route('debts.payment.store', ['money_debts', $debtId]), [
            'amount' => 400000,
            'payment_date' => '2026-12-04',
            'method' => 'Transfer',
        ])->assertRedirect();

        $this->assertDatabaseHas('utang', ['id' => $creditorId, 'due_amount' => 1100000.0]);

        // 4. Kembalikan pengeluaran ke Draft -> utang kedua dibatalkan -> due_amount turun ke sisa utang pertama
        $this->actingAs($admin)->post(route('modules.return', ['expenses', $expId]), [
            'reason' => 'Revisi nominal',
        ])->assertRedirect();

        $this->assertDatabaseHas('utang', ['id' => $creditorId, 'due_amount' => 600000.0]);
    }

    public function test_demo_data_seeder_populates_all_structural_foreign_keys(): void
    {
        (new DemoDataSeeder())->run();

        $this->assertGreaterThan(0, DB::table('contracts')->whereNotNull('order_id')->count());
        $this->assertGreaterThan(0, DB::table('contracts')->whereNotNull('partner_id')->count());
        $this->assertGreaterThan(0, DB::table('assets')->whereNotNull('assigned_employee_id')->count());
        $this->assertGreaterThan(0, DB::table('partners')->whereNotNull('pic_employee_id')->count());
        $this->assertGreaterThan(0, DB::table('expenses')->whereNotNull('pic_employee_id')->count());
        $this->assertSame(0, DB::table('money_debts')->whereNull('creditor_id')->count());
        $this->assertSame(0, DB::table('system_designs')->whereNull('order_id')->count());
        $this->assertGreaterThan(0, DB::table('activities')->whereNotNull('order_id')->count());
        $this->assertGreaterThan(0, DB::table('activities')->whereNotNull('system_design_id')->count());
        $this->assertGreaterThan(0, DB::table('activity_reports')->whereNotNull('client_id')->count());
        $this->assertGreaterThan(0, DB::table('activity_reports')->whereNotNull('partner_id')->count());
        $this->assertGreaterThan(0, DB::table('activity_reports')->whereNotNull('activity_id')->count());

        $this->assertDatabaseHas('utang', ['creditor_code' => 'DEMO-UTG-001', 'due_amount' => 12000000.0]);
        $this->assertDatabaseHas('utang', ['creditor_code' => 'DEMO-UTG-002', 'due_amount' => 15000000.0]);
    }

    public function test_demo_seeder_produces_zero_cross_table_inconsistencies(): void
    {
        (new DemoDataSeeder())->run();

        foreach (DB::table('orders')->get() as $order) {
            if ($order->status === 'Selesai') {
                $this->assertSame(100, (int) $order->progress, "Order {$order->order_number} Selesai harus 100%.");
            }

            $acts = DB::table('activities')->where('order_id', $order->id)->get();
            if ($acts->isNotEmpty() && $order->status !== 'Dibatalkan') {
                $avg = (int) round((float) $acts->avg('progress'));
                $allDone = $acts->every(fn ($a): bool => $a->status === 'Selesai');
                $anyActive = $acts->contains(fn ($a): bool => in_array($a->status, ['Proses', 'Selesai'], true));
                $allTertunda = $acts->every(fn ($a): bool => $a->status === 'Tertunda');

                $expectedStatus = $allDone ? 'Selesai' : ($anyActive || $avg > 0 ? 'Diproses' : ($allTertunda ? 'Menunggu' : $order->status));
                $expectedProgress = $allDone ? 100 : ($anyActive || $avg > 0 ? min(99, max(1, $avg)) : 0);

                $this->assertSame($expectedStatus, $order->status, "Order {$order->order_number} status tidak cocok dengan aktivitas.");
                $this->assertSame($expectedProgress, (int) $order->progress, "Order {$order->order_number} progres tidak cocok dengan aktivitas.");
            }
        }

        foreach (DB::table('activities')->get() as $act) {
            if (in_array($act->status, ['Belum Dimulai', 'Tertunda'], true)) {
                $this->assertSame(0, (int) $act->progress);
            } elseif ($act->status === 'Selesai') {
                $this->assertSame(100, (int) $act->progress);
            } elseif ($act->status === 'Proses') {
                $this->assertGreaterThan(0, (int) $act->progress);
                $this->assertLessThan(100, (int) $act->progress);
            }
        }

        foreach (DB::table('utang')->get() as $u) {
            $sum = (float) DB::table('money_debts')->where('creditor_id', $u->id)->where('status', '!=', 'Dibatalkan')->sum('remaining_amount')
                + (float) DB::table('goods_debts')->where('creditor_id', $u->id)->where('payment_status', '!=', 'Dibatalkan')->sum('remaining_amount');
            $this->assertEqualsWithDelta($sum, (float) $u->due_amount, 0.01);
        }
    }
}
