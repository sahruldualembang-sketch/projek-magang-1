<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UploadLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        UploadLimits::forget();
    }

    private function makeUser(string $role): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-upload-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_only_super_admin_can_access_and_update_upload_settings(): void
    {
        $admin = $this->makeUser('super_admin');
        $ops = $this->makeUser('operations');

        $this->actingAs($ops)
            ->get(route('settings.upload'))
            ->assertForbidden();

        $this->actingAs($ops)
            ->put(route('settings.upload.update'), [
                'upload_max_mb_letters' => 5,
                'upload_max_mb_documents' => 5,
                'upload_max_mb_visit_photo' => 2,
                'upload_max_mb_system_design' => 100,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('settings.attendance'))
            ->assertOk()
            ->assertSee('Ukuran Upload File');

        $this->actingAs($admin)
            ->get(route('settings.upload'))
            ->assertOk()
            ->assertSee('Pengaturan Batas Ukuran Upload')
            ->assertSee('upload_max_filesize');

        $this->actingAs($admin)
            ->put(route('settings.upload.update'), [
                'upload_max_mb_letters' => 0,
                'upload_max_mb_documents' => 2000,
                'upload_max_mb_visit_photo' => 2,
                'upload_max_mb_system_design' => 100,
            ])
            ->assertSessionHasErrors(['upload_max_mb_letters', 'upload_max_mb_documents']);

        $this->actingAs($admin)
            ->put(route('settings.upload.update'), [
                'upload_max_mb_letters' => 1,
                'upload_max_mb_documents' => 3,
                'upload_max_mb_visit_photo' => 4,
                'upload_max_mb_system_design' => 250,
            ])
            ->assertRedirect(route('settings.upload'));

        $this->assertSame(1, UploadLimits::maxMb('letters'));
        $this->assertSame(3, UploadLimits::maxMb('documents'));
        $this->assertSame(4, UploadLimits::maxMb('visit_photo'));
        $this->assertSame(250, UploadLimits::maxMb('system_design'));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'module' => 'upload_settings',
            'action' => 'updated',
        ]);
    }

    public function test_configured_upload_limits_apply_to_letters_and_documents(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin');

        $this->actingAs($admin)
            ->put(route('settings.upload.update'), [
                'upload_max_mb_letters' => 1,
                'upload_max_mb_documents' => 1,
                'upload_max_mb_visit_photo' => 2,
                'upload_max_mb_system_design' => 200,
            ])
            ->assertRedirect(route('settings.upload'));

        // Label tabel dan form mengikuti konfigurasi baru
        $this->actingAs($admin)
            ->get(route('modules.index', 'letters'))
            ->assertOk()
            ->assertSee('maks. 1 MB');

        $this->actingAs($admin)
            ->get(route('modules.create', 'letters'))
            ->assertOk()
            ->assertSee('maks. 1 MB');

        $this->actingAs($admin)
            ->get(route('modules.create', 'contracts'))
            ->assertOk()
            ->assertSee('maks. 1 MB');

        // Upload 1500 KB pada Surat ditolak (batas 1 MB = 1024 KB)
        $tooBig = UploadedFile::fake()->create('besar.pdf', 1500, 'application/pdf');
        $this->actingAs($admin)
            ->post(route('modules.store', 'letters'), [
                'letter_number' => '001/TEST/XII/2026',
                'letter_type' => 'Surat Masuk',
                'origin' => 'Instansi A',
                'destination' => 'PT LJI',
                'letter_date' => '2026-12-09',
                'attachment' => $tooBig,
            ])
            ->assertSessionHasErrors('attachment');

        // Upload 500 KB pada Surat berhasil
        $okFile = UploadedFile::fake()->create('kecil.pdf', 500, 'application/pdf');
        $this->actingAs($admin)
            ->post(route('modules.store', 'letters'), [
                'letter_number' => '002/TEST/XII/2026',
                'letter_type' => 'Surat Masuk',
                'origin' => 'Instansi A',
                'destination' => 'PT LJI',
                'letter_date' => '2026-12-09',
                'attachment' => $okFile,
            ])
            ->assertRedirect(route('modules.index', 'letters'));

        // AttachmentController juga mengikuti batas dokumen (1 MB)
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'KLN-UPL-1',
            'company_name' => 'PT Klien Upload',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-UPL-1',
            'client_id' => $clientId,
            'order_date' => '2026-12-09',
            'description' => 'Tes upload',
            'quantity' => 1,
            'unit_price' => 100000,
            'total_amount' => 100000,
            'status' => 'Draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('attachments.store', ['orders', $orderId]), [
                'file' => UploadedFile::fake()->create('lampiran-besar.pdf', 1500, 'application/pdf'),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($admin)
            ->post(route('attachments.store', ['orders', $orderId]), [
                'file' => UploadedFile::fake()->create('lampiran-ok.pdf', 500, 'application/pdf'),
            ])
            ->assertRedirect();
    }

    public function test_failed_module_update_cleans_up_newly_uploaded_orphan_file(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin');

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'KLN-ORPH-1',
            'company_name' => 'PT Klien Orphan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-ORPH-001',
            'client_id' => $clientId,
            'issue_date' => '2026-12-09',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'total_amount' => 500000,
            'amount_paid' => 400000,
            'status' => 'Sebagian Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payments')->insert([
            'payment_number' => 'PAY-ORPH-001',
            'invoice_id' => $invoiceId,
            'payment_date' => '2026-12-09',
            'amount' => 400000,
            'payment_type' => 'Cicilan',
            'is_dp' => false,
            'payment_method' => 'Transfer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->put(route('modules.update', ['invoices', $invoiceId]), [
                'invoice_number' => 'INV-ORPH-001',
                'client_id' => $clientId,
                'issue_date' => '2026-12-09',
                'subtotal' => 100000,
                'tax_amount' => 0,
                'status' => 'Sebagian Dibayar',
                'attachment' => UploadedFile::fake()->create('orphan.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('subtotal');

        $this->assertSame([], Storage::disk('local')->allFiles('invoices'));
    }
}
