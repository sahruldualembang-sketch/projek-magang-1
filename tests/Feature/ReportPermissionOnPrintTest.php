<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuAccess;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tampilan cetak (?print=1) menghasilkan dokumen resmi lengkap: kop
 * perusahaan, periode, dan waktu cetak. Karena itu aksesnya mengikuti izin
 * ekspor, bukan sekadar izin membuka menu Laporan.
 *
 * Sebelum perbaikan, tombol "Cetak / Simpan PDF" tidak dijaga izin ekspor,
 * sehingga pengguna yang hanya boleh melihat laporan tetap dapat menyimpan
 * PDF lengkap lewat URL langsung.
 */
class ReportPermissionOnPrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new DemoDataSeeder())->run();
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => 'Penguji ' . $role,
            'email' => $role . '-' . uniqid() . '@cetak.test',
            'password' => bcrypt('rahasia12345'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_tampilan_cetak_butuh_izin_ekspor(): void
    {
        $pengguna = $this->user('finance');

        // Boleh melihat halaman laporan...
        $this->actingAs($pengguna)
            ->get(route('reports.index', ['type' => 'laba-rugi', 'start' => '2026-01-01', 'end' => '2026-12-31']))
            ->assertOk();

        // ...dan tombol cetak tampil selama izin ekspor masih ada.
        $this->actingAs($pengguna)
            ->get(route('reports.index', ['type' => 'laba-rugi', 'start' => '2026-01-01', 'end' => '2026-12-31']))
            ->assertSee('Cetak / Simpan PDF');

        // Cabut izin ekspor saja.
        $sisa = array_values(array_diff(MenuAccess::permissions($pengguna), ['action:reports.export']));
        MenuAccess::sync($pengguna, $sisa, $pengguna->id);

        // Halaman biasa tetap terbuka, tetapi tombol hilang.
        $this->actingAs($pengguna)
            ->get(route('reports.index', ['type' => 'laba-rugi', 'start' => '2026-01-01', 'end' => '2026-12-31']))
            ->assertOk()
            ->assertDontSee('Cetak / Simpan PDF');

        // URL cetak langsung ditolak backend, bukan hanya tombolnya disembunyikan.
        $this->actingAs($pengguna)
            ->get(route('reports.index', [
                'type' => 'laba-rugi',
                'start' => '2026-01-01',
                'end' => '2026-12-31',
                'print' => 1,
            ]))
            ->assertForbidden();

        // Ekspor juga tetap tertutup di sisi server.
        $this->actingAs($pengguna)
            ->get(route('reports.export', ['type' => 'laba-rugi', 'start' => '2026-01-01', 'end' => '2026-12-31']))
            ->assertForbidden();
    }

    public function test_super_admin_tetap_bisa_mencetak(): void
    {
        $this->actingAs($this->user('super_admin'))
            ->get(route('reports.index', [
                'type' => 'laba-rugi',
                'start' => '2026-01-01',
                'end' => '2026-12-31',
                'print' => 1,
            ]))
            ->assertOk();
    }
}
