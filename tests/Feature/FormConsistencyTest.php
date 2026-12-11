<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FormConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Super Admin',
            'email' => 'form-consistency@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    public function test_invoice_create_hides_paid_at_and_paid_statuses(): void
    {
        $this->actingAs($this->admin());

        $response = $this->get('/modul/invoices/buat');
        $response->assertOk()
            ->assertDontSee('name="paid_at"', false)
            ->assertDontSee('<option value="Sebagian Dibayar"', false)
            ->assertDontSee('<option value="Lunas"', false)
            ->assertSee('<option value="Draft"', false)
            ->assertSee('<option value="Terkirim"', false)
            ->assertSee('Terisi otomatis oleh sistem saat menambah data. Boleh diubah bila diperlukan.');
    }

    public function test_debt_create_locks_initial_status_to_belum_dibayar(): void
    {
        $this->actingAs($this->admin());

        $response = $this->get('/utang/buat');
        $response->assertOk()
            ->assertSee('id="money_status" type="text" value="Belum Dibayar" readonly', false)
            ->assertSee('name="status" value="Belum Dibayar"', false)
            ->assertSee('id="payment_status" type="text" value="Belum Dibayar" readonly', false)
            ->assertSee('name="payment_status" value="Belum Dibayar"', false)
            ->assertDontSee('<select id="money_status"', false)
            ->assertDontSee('<select id="payment_status"', false)
            ->assertDontSee('<option value="Dibayar Sebagian"', false)
            ->assertDontSee('<option value="Lunas"', false);
    }

    public function test_client_code_is_readonly_on_create_and_edit(): void
    {
        $this->actingAs($this->admin());

        $this->get('/modul/clients/buat')
            ->assertOk()
            ->assertSee('name="client_code"', false)
            ->assertSee('readonly', false)
            ->assertSee('Kode klien dibuat otomatis oleh sistem dan tidak dapat diubah manual.');

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-2026-0001',
            'company_name' => 'PT Klien Uji',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get("/modul/clients/{$clientId}/ubah")
            ->assertOk()
            ->assertSee('name="client_code" value="CL-2026-0001"', false)
            ->assertSee('readonly', false);
    }

    public function test_employee_create_hides_nonaktif_but_edit_keeps_it(): void
    {
        $this->actingAs($this->admin());

        $this->get('/modul/employees/buat')
            ->assertOk()
            ->assertDontSee('<option value="Nonaktif"', false)
            ->assertSee('<option value="Tetap"', false);

        $employeeId = DB::table('employees')->insertGetId([
            'employee_code' => 'KRY-2026-001',
            'name' => 'Budi Uji',
            'employment_status' => 'Tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get("/modul/employees/{$employeeId}/ubah")
            ->assertOk()
            ->assertSee('<option value="Nonaktif"', false);
    }

    public function test_order_create_hides_dibatalkan_but_edit_keeps_it(): void
    {
        $this->actingAs($this->admin());

        $this->get('/modul/orders/buat')
            ->assertOk()
            ->assertDontSee('<option value="Dibatalkan"', false)
            ->assertSee('<option value="Pesanan Baru"', false);

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-2026-0002',
            'company_name' => 'PT Order Klien',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-2026-001',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'Order Uji',
            'quantity' => 1,
            'unit_price' => 1000000,
            'total_amount' => 1000000,
            'status' => 'Pesanan Baru',
            'progress' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get("/modul/orders/{$orderId}/ubah")
            ->assertOk()
            ->assertSee('<option value="Dibatalkan"', false);
    }

    public function test_expenses_draft_form_hides_payment_execution_fields_and_index_renders_pay_modal(): void
    {
        $this->actingAs($this->admin());

        $this->get('/modul/expenses/buat')
            ->assertOk()
            ->assertDontSee('name="paid_account"', false)
            ->assertDontSee('name="payment_reference"', false)
            ->assertDontSee('name="payment_note"', false)
            ->assertSee('Jika memilih karyawan, kolom nama non-karyawan di bawah tidak perlu diisi.')
            ->assertSee('Isi hanya jika penanggung jawab bukan karyawan terdaftar.')
            ->assertSee('Terisi otomatis oleh sistem saat menambah data. Boleh diubah bila diperlukan.');

        $catId = DB::table('expense_categories')->insertGetId([
            'name' => 'Operasional Uji',
            'description' => 'Kategori uji',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $expenseId = DB::table('expenses')->insertGetId([
            'expense_number' => 'EXP-2026-001',
            'expense_date' => '2026-12-01',
            'expense_category_id' => $catId,
            'category' => 'Operasional Uji',
            'item_name' => 'Biaya Uji',
            'recipient' => 'Vendor Uji',
            'pic_name' => 'PIC Uji',
            'description' => 'Uraian biaya uji',
            'amount' => 250000,
            'payment_method' => 'Transfer',
            'obligation_status' => 'Langsung',
            'status' => 'Disetujui',
            'payment_status' => 'Belum Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/modul/expenses')
            ->assertOk()
            ->assertSee("pay-expense-dialog-{$expenseId}", false)
            ->assertSee('name="paid_account"', false)
            ->assertSee('name="payment_reference"', false)
            ->assertSee('name="payment_note"', false);
    }

    public function test_auto_number_hints_present_for_contracts_payments_and_partner_pic_hint(): void
    {
        $this->actingAs($this->admin());

        $this->get('/modul/contracts/buat')
            ->assertOk()
            ->assertSee('Terisi otomatis oleh sistem saat menambah data. Boleh diubah bila diperlukan.');

        $this->get('/modul/payments/buat')
            ->assertOk()
            ->assertSee('Terisi otomatis oleh sistem saat menambah data. Boleh diubah bila diperlukan.');

        $this->get('/modul/partners/buat')
            ->assertOk()
            ->assertSee('Jika memilih karyawan, nama PIC otomatis mengikuti karyawan yang dipilih.');

        $this->get('/modul/orders/buat')
            ->assertOk()
            ->assertSee('Terisi otomatis oleh sistem saat menambah data. Boleh diubah atau dikosongkan untuk dibuat otomatis.');

        $this->get('/modul/expenses/buat')
            ->assertOk()
            ->assertSee('Master Kreditur (opsional, untuk status Diutang)')
            ->assertSee('Dipakai hanya jika Status Kewajiban = Diutang, untuk menautkan kewajiban ke Master Kreditur.');
    }

    public function test_debt_edit_hides_unallowed_statuses_based_on_balance(): void
    {
        $this->actingAs($this->admin());

        $unpaidId = DB::table('money_debts')->insertGetId([
            'debt_number' => 'UTU-2026-901',
            'creditor' => 'Bank A',
            'principal' => 1000000,
            'transaction_date' => '2026-12-01',
            'paid_amount' => 0,
            'remaining_amount' => 1000000,
            'status' => 'Belum Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get("/modul/money_debts/{$unpaidId}/ubah")
            ->assertOk()
            ->assertDontSee('<option value="Lunas"', false)
            ->assertSee('<option value="Belum Dibayar"', false)
            ->assertSee('Terisi otomatis oleh sistem saat menambah data. Boleh diubah bila diperlukan.');

        $partialId = DB::table('goods_debts')->insertGetId([
            'debt_number' => 'UTB-2026-901',
            'supplier' => 'Supplier B',
            'item_name' => 'Kertas A4',
            'quantity' => 2,
            'unit_price' => 500000,
            'total_value' => 1000000,
            'received_date' => '2026-12-01',
            'paid_amount' => 400000,
            'remaining_amount' => 600000,
            'receipt_status' => 'Diterima',
            'payment_status' => 'Dibayar Sebagian',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resp = $this->get("/modul/goods_debts/{$partialId}/ubah")->assertOk();
        $html = $resp->getContent();
        $this->assertMatchesRegularExpression('/<select id="payment_status"[\s\S]*?<\/select>/', $html);
        preg_match('/<select id="payment_status"[\s\S]*?<\/select>/', $html, $matches);
        $paymentSelect = $matches[0] ?? '';

        $this->assertStringNotContainsString('value="Lunas"', $paymentSelect);
        $this->assertStringNotContainsString('value="Belum Dibayar"', $paymentSelect);
        $this->assertStringNotContainsString('value="Dibatalkan"', $paymentSelect);
        $this->assertStringContainsString('value="Dibayar Sebagian"', $paymentSelect);
    }

    public function test_invoice_edit_locks_payment_managed_statuses_and_blocks_cancel_when_paid(): void
    {
        $this->actingAs($this->admin());

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-2026-0099',
            'company_name' => 'PT Invoice Edit',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $unpaidInvoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-2026-901',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'total_amount' => 1000000,
            'amount_paid' => 0,
            'status' => 'Terkirim',
            'payment_scheme' => 'Tunai',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get("/modul/invoices/{$unpaidInvoiceId}/ubah")
            ->assertOk()
            ->assertDontSee('<option value="Sebagian Dibayar"', false)
            ->assertDontSee('<option value="Lunas"', false)
            ->assertSee('<option value="Dibatalkan"', false);

        $paidInvoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-2026-902',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'total_amount' => 1000000,
            'amount_paid' => 250000,
            'status' => 'Sebagian Dibayar',
            'payment_scheme' => 'Kredit',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get("/modul/invoices/{$paidInvoiceId}/ubah")
            ->assertOk()
            ->assertSee('<option value="Sebagian Dibayar"', false)
            ->assertDontSee('<option value="Lunas"', false)
            ->assertDontSee('<option value="Dibatalkan"', false);
    }

    public function test_demo_data_seeder_syncs_expense_payment_status(): void
    {
        (new \Database\Seeders\DemoDataSeeder())->run();

        $this->assertSame(0, DB::table('expenses')
            ->where(function ($q): void {
                $q->where('status', 'Dibayar')->where('payment_status', '!=', 'Dibayar');
            })
            ->orWhere(function ($q): void {
                $q->where('status', 'Dibatalkan')->where('payment_status', '!=', 'Dibatalkan');
            })
            ->count());
    }
}
