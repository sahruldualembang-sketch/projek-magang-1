<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LettersModuleTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-letters-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_letters_menu_appears_for_authorized_roles_and_blocks_staff(): void
    {
        $operations = $this->makeUser('operations');
        $staffEmpId = DB::table('employees')->insertGetId([
            'employee_code' => 'STAFF-LTR-1',
            'name' => 'Staff Surat',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $staff = User::create([
            'name' => 'Staff User',
            'email' => 'staff-letters@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'employee_id' => $staffEmpId,
            'is_active' => true,
        ]);

        $this->actingAs($operations)
            ->get(route('modules.index', 'letters'))
            ->assertOk()
            ->assertSee('Surat Masuk &amp; Keluar', false)
            ->assertSee('Semua Surat')
            ->assertSee('Surat Masuk')
            ->assertSee('Surat Keluar');

        $this->actingAs($staff)
            ->get(route('modules.index', 'letters'))
            ->assertForbidden();

        $this->assertArrayHasKey('letters', MenuAccess::items());
    }

    public function test_crud_upload_download_filter_and_delete_letters(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin');

        $incomingFile = UploadedFile::fake()->create('undangan-rapat.pdf', 120, 'application/pdf');
        $this->actingAs($admin)
            ->post(route('modules.store', 'letters'), [
                'letter_number' => '012/DISKOMINFO/XII/2026',
                'letter_type' => 'Surat Masuk',
                'origin' => 'Dinas Kominfo Kota Makassar',
                'destination' => 'Direktur PT Liny Jaya Informatika',
                'letter_date' => '2026-12-08',
                'description' => 'Undangan rapat koordinasi akhir tahun.',
                'attachment' => $incomingFile,
            ])
            ->assertRedirect(route('modules.index', 'letters'));

        $outgoingFile = UploadedFile::fake()->create('penawaran-sistem.pdf', 90, 'application/pdf');
        $this->actingAs($admin)
            ->post(route('modules.store', 'letters'), [
                'letter_number' => '045/LJI/OUT/XII/2026',
                'letter_type' => 'Surat Keluar',
                'origin' => 'PT Liny Jaya Informatika',
                'destination' => 'PT Cakrawala Digital Nusantara',
                'letter_date' => '2026-12-09',
                'description' => 'Surat pengantar proposal sistem.',
                'attachment' => $outgoingFile,
            ])
            ->assertRedirect(route('modules.index', 'letters'));

        $incoming = DB::table('letters')->where('letter_number', '012/DISKOMINFO/XII/2026')->first();
        $this->assertNotNull($incoming);
        $this->assertSame('Surat Masuk', $incoming->letter_type);
        $this->assertSame('Dinas Kominfo Kota Makassar', $incoming->origin);
        $this->assertSame('Direktur PT Liny Jaya Informatika', $incoming->destination);
        $this->assertSame('2026-12-08', $incoming->letter_date);
        $this->assertSame('undangan-rapat.pdf', $incoming->file_name);
        Storage::disk('local')->assertExists($incoming->file_path);

        // Download file surat
        $this->actingAs($admin)
            ->get(route('modules.file', ['letters', $incoming->id]))
            ->assertOk();

        // Di tab Semua Surat, filter Jenis Surat tampil
        $this->actingAs($admin)
            ->get(route('modules.index', 'letters'))
            ->assertOk()
            ->assertSee('<select name="letter_type">', false)
            ->assertSee('012/DISKOMINFO/XII/2026')
            ->assertSee('045/LJI/OUT/XII/2026');

        // Filter Surat Masuk vs Surat Keluar + tidak ada dropdown Jenis Surat ganda saat tab aktif
        $this->actingAs($admin)
            ->get(route('modules.index', ['module' => 'letters', 'letter_type' => 'Surat Masuk']))
            ->assertOk()
            ->assertSee('012/DISKOMINFO/XII/2026')
            ->assertDontSee('045/LJI/OUT/XII/2026')
            ->assertDontSee('<select name="letter_type">', false)
            ->assertSee('Tambah Surat Masuk');

        $this->actingAs($admin)
            ->get(route('modules.index', ['module' => 'letters', 'q' => 'Cakrawala']))
            ->assertOk()
            ->assertSee('045/LJI/OUT/XII/2026')
            ->assertDontSee('012/DISKOMINFO/XII/2026');

        // Form tambah dari tab Surat Keluar mengunci jenis surat tanpa dropdown ulang
        $this->actingAs($admin)
            ->get(route('modules.create', ['module' => 'letters', 'letter_type' => 'Surat Keluar']))
            ->assertOk()
            ->assertSee('Tambah Surat Keluar')
            ->assertSee('<input type="hidden" name="letter_type" value="Surat Keluar">', false)
            ->assertDontSee('<select id="letter_type"', false);

        // Update surat dan ganti file -> file lama terhapus
        $oldPath = $incoming->file_path;
        $replacementFile = UploadedFile::fake()->create('revisi-undangan.pdf', 150, 'application/pdf');
        $this->actingAs($admin)
            ->put(route('modules.update', ['letters', $incoming->id]), [
                'letter_number' => '012/DISKOMINFO/XII/2026',
                'letter_type' => 'Surat Masuk',
                'origin' => 'Dinas Kominfo Provinsi',
                'destination' => 'Direktur PT Liny Jaya Informatika',
                'letter_date' => '2026-12-08',
                'description' => 'Undangan rapat revisi jadwal.',
                'attachment' => $replacementFile,
            ])
            ->assertRedirect(route('modules.index', 'letters'));

        $updated = DB::table('letters')->where('id', $incoming->id)->first();
        $this->assertSame('Dinas Kominfo Provinsi', $updated->origin);
        $this->assertSame('revisi-undangan.pdf', $updated->file_name);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($updated->file_path);

        // Hapus surat -> record dan file terhapus
        $this->actingAs($admin)
            ->delete(route('modules.destroy', ['letters', $incoming->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('letters', ['id' => $incoming->id]);
        Storage::disk('local')->assertMissing($updated->file_path);
    }

    public function test_download_requires_letter_download_permission(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin');
        $hr = $this->makeUser('hr');

        $file = UploadedFile::fake()->create('surat-rahasia.pdf', 50, 'application/pdf');
        $this->actingAs($admin)
            ->post(route('modules.store', 'letters'), [
                'letter_number' => '099/HR/XII/2026',
                'letter_type' => 'Surat Keluar',
                'origin' => 'HRD',
                'destination' => 'Karyawan',
                'letter_date' => '2026-12-09',
                'description' => 'Surat edaran.',
                'attachment' => $file,
            ])
            ->assertRedirect(route('modules.index', 'letters'));

        $letterId = DB::table('letters')->where('letter_number', '099/HR/XII/2026')->value('id');

        // Cabut izin action:letters.download dari akun HR
        $remaining = array_values(array_filter(
            MenuAccess::permissions($hr),
            fn (string $p): bool => $p !== 'action:letters.download'
        ));
        MenuAccess::sync($hr, $remaining, $admin->id);

        $this->actingAs($hr->fresh())
            ->get(route('modules.file', ['letters', $letterId]))
            ->assertForbidden();

        // Cabut create/update/delete/download -> tombol aksi tidak dirender pada tabel
        $viewOnly = array_values(array_filter(
            $remaining,
            fn (string $p): bool => ! str_starts_with($p, 'action:letters.')
        ));
        MenuAccess::sync($hr, $viewOnly, $admin->id);

        $this->actingAs($hr->fresh())
            ->get(route('modules.index', 'letters'))
            ->assertOk()
            ->assertDontSee('Tambah Surat')
            ->assertDontSee('Unduh file ↗')
            ->assertSee('Terlampir')
            ->assertDontSee('Yakin ingin menghapus data ini?')
            ->assertDontSee(route('modules.edit', ['letters', $letterId]));

        // Error rentang tanggal pada tab Surat Masuk tetap mempertahankan tab Surat Masuk
        $this->actingAs($admin)
            ->get(route('modules.index', [
                'module' => 'letters',
                'letter_type' => 'Surat Masuk',
                'tanggal_mulai' => '2026-12-10',
                'tanggal_akhir' => '2026-12-01',
            ]))
            ->assertRedirect(route('modules.index', [
                'module' => 'letters',
                'letter_type' => 'Surat Masuk',
            ]));
    }
}
