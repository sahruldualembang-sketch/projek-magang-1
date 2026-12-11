<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ReportExportService;
use App\Support\DocumentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DocumentSettings::forget();
    }

    private function makeUser(string $role): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-doc-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    /** @return array<string, string> */
    private function basePayload(array $overrides = []): array
    {
        return array_merge(
            array_diff_key(DocumentSettings::defaults(), array_flip(array_values(DocumentSettings::ASSET_KEYS))),
            $overrides
        );
    }

    public function test_only_super_admin_can_access_and_update_document_settings(): void
    {
        $admin = $this->makeUser('super_admin');
        $finance = $this->makeUser('finance');

        $this->actingAs($finance)->get(route('settings.documents'))->assertForbidden();
        $this->actingAs($finance)->put(route('settings.documents.update'), $this->basePayload())->assertForbidden();

        foreach (['settings.attendance', 'settings.upload', 'settings.codes', 'settings.documents'] as $routeName) {
            $this->actingAs($admin)
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('Jam Kerja &amp; Libur', false)
                ->assertSee('Ukuran Upload File')
                ->assertSee('Format Kode')
                ->assertSee('Identitas &amp; Struk', false);
        }

        $this->actingAs($admin)
            ->get(route('settings.documents'))
            ->assertOk()
            ->assertDontSee('doc_invoice_due_days')
            ->assertDontSee('doc_default_tax_rate')
            ->assertDontSee('doc_stamp_code')
            ->assertDontSee('doc_stamp_location');

        $invalid = $this->basePayload([
            'doc_company_email' => 'bukan-email',
            'doc_company_phone' => '',
            'doc_signature_mode' => 'invalid_mode',
        ]);

        $this->actingAs($admin)
            ->from(route('settings.documents'))
            ->put(route('settings.documents.update'), $invalid)
            ->assertSessionHasErrors(['doc_company_email', 'doc_company_phone', 'doc_signature_mode']);

        $updated = $this->basePayload(['doc_company_phone' => '0811-9999-8888']);

        $this->actingAs($admin)
            ->put(route('settings.documents.update'), $updated)
            ->assertRedirect(route('settings.documents'));

        $this->assertSame('0811-9999-8888', DocumentSettings::get('doc_company_phone'));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'module' => 'document_settings',
            'action' => 'updated',
        ]);
    }

    public function test_document_settings_apply_to_invoice_receipt_order_and_exports(): void
    {
        $admin = $this->makeUser('super_admin');

        $payload = $this->basePayload([
            'doc_app_name' => 'SIM-NUSANTARA',
            'doc_app_subtitle' => 'Portal Manajemen Resmi',
            'doc_company_name' => 'PT LJI NUSANTARA',
            'doc_company_tagline' => 'Solusi Digital Modern',
            'doc_company_address' => 'Jl. Jenderal Sudirman No. 45, Makassar',
            'doc_company_phone' => '0812-3456-7890',
            'doc_company_email' => 'halo@ljinusantara.id',
            'doc_company_website' => 'www.ljinusantara.id',
            'doc_footer_slogan' => 'Inovasi Tanpa Batas',
            'doc_bank_name' => 'MANDIRI',
            'doc_bank_account_number' => '152-00-9876543-2',
            'doc_bank_account_holder' => 'PT LJI NUSANTARA',
            'doc_qris_enabled' => '0',
            'doc_qris_note' => 'QRIS Nonaktif',
            'doc_sign_city' => 'Makassar',
            'doc_sign_title' => 'Direktur Utama',
            'doc_sign_name' => 'Kalvin S.',
            'doc_signature_mode' => 'both',
            'doc_invoice_title' => 'FAKTUR TAGIHAN',
            'doc_invoice_subtitle' => 'Penjualan Resmi',
            'doc_receipt_title' => 'BUKTI PEMBAYARAN',
            'doc_invoice_notes' => "Bayar tepat waktu.\nHubungi WA {phone} atau {company}.",
            'doc_receipt_thank_you' => 'Terima kasih sudah bermitra bersama kami.',
        ]);

        $this->actingAs($admin)
            ->put(route('settings.documents.update'), $payload)
            ->assertRedirect(route('settings.documents'));

        // Login page & sidebar inherit global app/company identity, while PPN stays 0 by default.
        $this->get('/modul/orders/buat')
            ->assertOk()
            ->assertSee('SIM-NUSANTARA')
            ->assertSee('PT LJI NUSANTARA')
            ->assertSee('value="0"', false);

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-2026-8801',
            'company_name' => 'Ibu Mita Uji',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-DOC-881',
            'client_id' => $clientId,
            'order_date' => now()->toDateString(),
            'description' => 'Order Pajak & Jatuh Tempo',
            'quantity' => 1,
            'unit_price' => 2_000_000,
            'tax_amount' => 220_000,
            'total_amount' => 2_220_000,
            'status' => 'Disetujui',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post(route('invoices.from-order', $orderId))->assertRedirect();
        $invoice = DB::table('invoices')->where('order_id', $orderId)->first();
        $this->assertNotNull($invoice);
        $this->assertSame(now()->addDays(7)->toDateString(), $invoice->due_date);

        $paymentId = DB::table('payments')->insertGetId([
            'payment_number' => 'PAY-2026-881',
            'invoice_id' => $invoice->id,
            'payment_date' => '2026-12-11',
            'amount' => 2_220_000,
            'payment_type' => 'Pelunasan',
            'payment_method' => 'Transfer',
            'recorded_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('invoices.print', $invoice->id))
            ->assertOk()
            ->assertSee('FAKTUR TAGIHAN')
            ->assertSee('Penjualan Resmi')
            ->assertSee('PT LJI NUSANTARA')
            ->assertSee('Solusi Digital Modern')
            ->assertSee('Jl. Jenderal Sudirman No. 45, Makassar')
            ->assertSee('0812-3456-7890')
            ->assertSee('halo@ljinusantara.id')
            ->assertSee('www.ljinusantara.id')
            ->assertSee('Inovasi Tanpa Batas')
            ->assertSee('MANDIRI')
            ->assertSee('152-00-9876543-2')
            ->assertSee('Kalvin S.')
            ->assertSee('Direktur Utama')
            ->assertSee('>LN</text>', false)
            ->assertSee('MAKASSAR')
            ->assertSee('Hubungi WA 0812-3456-7890 atau PT LJI NUSANTARA.')
            ->assertDontSee('QRIS Nonaktif');

        $this->get(route('payments.receipt', $paymentId))
            ->assertOk()
            ->assertSee('BUKTI PEMBAYARAN')
            ->assertSee('PT LJI NUSANTARA')
            ->assertSee('0812-3456-7890')
            ->assertSee('Bank MANDIRI')
            ->assertSee('152-00-9876543-2')
            ->assertSee('Makassar, 11 Desember 2026')
            ->assertSee('Kalvin S.')
            ->assertSee('Direktur Utama')
            ->assertSee('>LN</text>', false)
            ->assertSee('Terima kasih sudah bermitra bersama kami.');

        $lines = app(ReportExportService::class)->headerLines(['title' => 'Laporan Uji']);
        $this->assertSame('PT LJI NUSANTARA', $lines[0]);

        $this->get(route('users.index'))
            ->assertOk()
            ->assertSee('pengguna SIM-NUSANTARA.')
            ->assertDontSee('pengguna SIM-LJI.');

        $this->get(route('system-design.docs'))
            ->assertOk()
            ->assertSee('Rancangan Sistem SIM-NUSANTARA')
            ->assertDontSee('Rancangan Sistem SIM-LJI');

        auth()->logout();
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Masuk ke SIM-NUSANTARA')
            ->assertDontSee('Masuk ke SIM-LJI');
    }

    public function test_logo_ttd_stempel_qris_uploads_and_signature_modes_work_safely(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin');

        // Reject unsafe SVG uploads on document image fields.
        $this->actingAs($admin)
            ->from(route('settings.documents'))
            ->put(route('settings.documents.update'), $this->basePayload([
                'signature_file' => UploadedFile::fake()->create('sig.svg', 10, 'image/svg+xml'),
            ]))
            ->assertSessionHasErrors(['signature_file']);

        $payload = $this->basePayload([
            'logo_file' => UploadedFile::fake()->image('logo.png', 100, 100),
            'signature_file' => UploadedFile::fake()->image('ttd.png', 180, 80),
            'stamp_file' => UploadedFile::fake()->image('stempel.png', 120, 120),
            'qris_file' => UploadedFile::fake()->image('qris.png', 200, 200),
            'doc_signature_mode' => 'both',
        ]);

        $this->actingAs($admin)
            ->put(route('settings.documents.update'), $payload)
            ->assertRedirect(route('settings.documents'));

        $logoUrl = DocumentSettings::assetUrl('logo');
        $sigUrl = DocumentSettings::assetUrl('signature');
        $stampUrl = DocumentSettings::assetUrl('stamp');
        $qrisUrl = DocumentSettings::assetUrl('qris');

        $this->assertNotNull($logoUrl);
        $this->assertNotNull($sigUrl);
        $this->assertNotNull($stampUrl);
        $this->assertNotNull($qrisUrl);

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-2026-8802',
            'company_name' => 'Klien Gambar Uji',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-IMG-001',
            'client_id' => $clientId,
            'issue_date' => '2026-12-11',
            'subtotal' => 1_000_000,
            'tax_amount' => 0,
            'total_amount' => 1_000_000,
            'amount_paid' => 1_000_000,
            'status' => 'Lunas',
            'payment_scheme' => 'Tunai',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $paymentId = DB::table('payments')->insertGetId([
            'payment_number' => 'PAY-IMG-001',
            'invoice_id' => $invoiceId,
            'payment_date' => '2026-12-11',
            'amount' => 1_000_000,
            'payment_type' => 'Pelunasan',
            'payment_method' => 'Transfer',
            'recorded_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Invoice & Kwitansi use the uploaded image URLs.
        $this->actingAs($admin)->get(route('invoices.print', $invoiceId))
            ->assertOk()
            ->assertSee($logoUrl, false)
            ->assertSee($sigUrl, false)
            ->assertSee($stampUrl, false)
            ->assertSee($qrisUrl, false);

        $this->actingAs($admin)->get(route('payments.receipt', $paymentId))
            ->assertOk()
            ->assertSee($logoUrl, false)
            ->assertSee($sigUrl, false)
            ->assertSee($stampUrl, false);

        // Authenticated access works for all 4 assets.
        $this->actingAs($admin)->get($sigUrl)->assertOk();
        $this->actingAs($admin)->get($stampUrl)->assertOk();
        $this->actingAs($admin)->get($qrisUrl)->assertOk();

        // Guest can load company logo (for login page) but is blocked from TTD/stamp/QRIS.
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee($logoUrl, false);
        $this->get($logoUrl)->assertOk();
        $this->get($sigUrl)->assertForbidden();
        $this->get($stampUrl)->assertForbidden();
        $this->get($qrisUrl)->assertForbidden();

        // Mode "none" hides both signature and stamp images (wet signature mode), and remove flags clean storage.
        $this->actingAs($admin)
            ->put(route('settings.documents.update'), $this->basePayload([
                'doc_signature_mode' => 'none',
                'remove_signature' => '1',
                'remove_stamp' => '1',
            ]))
            ->assertRedirect(route('settings.documents'));

        $this->assertNull(DocumentSettings::assetUrl('signature'));
        $this->assertNull(DocumentSettings::assetUrl('stamp'));

        $this->get(route('invoices.print', $invoiceId))
            ->assertOk()
            ->assertDontSee($sigUrl, false)
            ->assertDontSee($stampUrl, false)
            ->assertDontSee('id="inv-stamp-top"', false);
    }
}
