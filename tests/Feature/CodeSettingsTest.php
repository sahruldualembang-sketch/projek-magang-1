<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CodePrefixes;
use App\Support\IndonesianFormat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CodeSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CodePrefixes::forget();
    }

    private function makeUser(string $role): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-codes-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_only_super_admin_can_access_and_update_code_prefixes(): void
    {
        $admin = $this->makeUser('super_admin');
        $finance = $this->makeUser('finance');

        $this->actingAs($finance)->get(route('settings.codes'))->assertForbidden();
        $this->actingAs($finance)->put(route('settings.codes.update'), CodePrefixes::defaults())->assertForbidden();

        foreach (['settings.attendance', 'settings.upload', 'settings.codes'] as $routeName) {
            $this->actingAs($admin)
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('Jam Kerja &amp; Libur', false)
                ->assertSee('Ukuran Upload File')
                ->assertSee('Format Kode');
        }

        $invalidPayload = CodePrefixes::defaults();
        $invalidPayload['code_prefix_partners'] = 'MTR-BAD';
        $invalidPayload['code_prefix_invoices'] = '';

        $this->actingAs($admin)
            ->from(route('settings.codes'))
            ->put(route('settings.codes.update'), $invalidPayload)
            ->assertSessionHasErrors(['code_prefix_partners', 'code_prefix_invoices']);

        $validPayload = CodePrefixes::defaults();
        $validPayload['code_prefix_partners'] = 'mtrx';
        $validPayload['code_prefix_clients'] = 'KLIEN';
        $validPayload['code_prefix_invoices'] = 'INVLJI';
        $validPayload['code_prefix_receipts'] = 'KWT';
        $validPayload['code_prefix_money_debts'] = 'UTGU';

        $this->actingAs($admin)
            ->put(route('settings.codes.update'), $validPayload)
            ->assertRedirect(route('settings.codes'));

        $this->assertSame('MTRX', CodePrefixes::prefix('partners'));
        $this->assertSame('KLIEN', CodePrefixes::prefix('clients'));
        $this->assertSame('INVLJI', CodePrefixes::prefix('invoices'));
        $this->assertSame('KWT', CodePrefixes::prefix('receipts'));
        $this->assertSame('UTGU', CodePrefixes::prefix('money_debts'));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'module' => 'code_settings',
            'action' => 'updated',
        ]);
    }

    public function test_configured_code_prefixes_apply_across_modules_and_receipts(): void
    {
        $admin = $this->makeUser('super_admin');
        $year = now()->format('Y');

        $payload = CodePrefixes::defaults();
        $payload['code_prefix_partners'] = 'REKAN';
        $payload['code_prefix_products'] = 'PROD';
        $payload['code_prefix_clients'] = 'CLX';
        $payload['code_prefix_invoices'] = 'INVX';
        $payload['code_prefix_receipts'] = 'KWT';
        $payload['code_prefix_money_debts'] = 'DU';

        $this->actingAs($admin)->put(route('settings.codes.update'), $payload)->assertRedirect(route('settings.codes'));

        $this->get('/modul/partners/buat')->assertOk()->assertSee("REKAN-{$year}-001");
        $this->get('/modul/products/buat')->assertOk()->assertSee("PROD-{$year}-001");
        $this->get('/modul/clients/buat')->assertOk()->assertSee("CLX-{$year}-0001");
        $this->get('/modul/invoices/buat')->assertOk()->assertSee("INVX-{$year}-001");
        $this->get('/utang/buat')->assertOk()->assertSee("DU-{$year}-001");

        $this->post('/modul/partners', [
            'partner_code' => '',
            'name' => 'Mitra Prefix Baru',
            'type' => 'Kerja Sama',
            'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'partners'));
        $this->assertDatabaseHas('partners', ['partner_code' => "REKAN-{$year}-001", 'name' => 'Mitra Prefix Baru']);

        $this->post('/modul/clients', [
            'company_name' => 'Klien Prefix Baru',
            'status' => 'Aktif',
        ])->assertRedirect(route('modules.index', 'clients'));
        $this->assertDatabaseHas('clients', ['client_code' => "CLX-{$year}-0001", 'company_name' => 'Klien Prefix Baru']);

        $clientId = (int) DB::table('clients')->where('client_code', "CLX-{$year}-0001")->value('id');
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => "INVX-{$year}-001",
            'client_id' => $clientId,
            'issue_date' => '2026-12-11',
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'total_amount' => 1000000,
            'amount_paid' => 1000000,
            'status' => 'Lunas',
            'payment_scheme' => 'Tunai',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $paymentId = DB::table('payments')->insertGetId([
            'payment_number' => "PAY-{$year}-001",
            'invoice_id' => $invoiceId,
            'payment_date' => '2026-12-11',
            'amount' => 1000000,
            'payment_type' => 'Pelunasan',
            'payment_method' => 'Transfer',
            'recorded_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $expectedReceiptNo = 'KWT-20261211-' . str_pad((string) $paymentId, 3, '0', STR_PAD_LEFT);
        $this->assertSame($expectedReceiptNo, IndonesianFormat::receiptNumber((object) ['id' => $paymentId, 'payment_date' => '2026-12-11']));

        $this->get(route('payments.receipt', $paymentId))
            ->assertOk()
            ->assertSee($expectedReceiptNo);

        $this->get(route('receipts.index', ['q' => $expectedReceiptNo]))
            ->assertOk()
            ->assertSee($expectedReceiptNo)
            ->assertSee('Klien Prefix Baru');
    }
}
