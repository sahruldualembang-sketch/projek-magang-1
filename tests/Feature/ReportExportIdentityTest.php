<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Mengunci blok identitas pada setiap berkas ekspor laporan.
 *
 * Sebelum perbaikan, berkas ekspor hanya berisi tabel sehingga berkas arsip
 * keuangan tidak bisa dibuktikan mencakup rentang waktu mana. Setiap format
 * yang tersedia (Excel dan PDF) kini memuat nama perusahaan, judul, periode,
 * dan waktu cetak.
 *
 * CSV dihapus 2026-12-05 karena isinya identik dengan Excel; test ini juga
 * memastikan format itu tidak lagi diterima.
 *
 * Penjagaan izin pada tampilan cetak diuji terpisah di
 * ReportPermissionOnPrintTest.
 */
class ReportExportIdentityTest extends TestCase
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
            'email' => $role . '-' . uniqid() . '@ekspor.test',
            'password' => bcrypt('rahasia12345'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_ekspor_csv_sudah_tidak_diterima(): void
    {
        // CSV dihapus: meminta format itu harus ditolak validasi, bukan
        // diam-diam dialihkan ke format lain.
        $this->actingAs($this->user('super_admin'))
            ->getJson(route('reports.export', [
                'type' => 'laba-rugi',
                'start' => '2026-01-01',
                'end' => '2026-12-31',
                'format' => 'csv',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('format');
    }

    public function test_ekspor_tanpa_format_default_ke_excel(): void
    {
        // Dulu default-nya CSV. Kini Excel, agar perilaku default dan tombol
        // yang ditampilkan konsisten.
        $response = $this->actingAs($this->user('super_admin'))
            ->get(route('reports.export', [
                'type' => 'laba-rugi',
                'start' => '2026-01-01',
                'end' => '2026-12-31',
            ]))
            ->assertOk();

        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertSame('PK', substr($response->getContent(), 0, 2));
    }

    public function test_ekspor_pdf_memuat_periode_dan_nama_perusahaan(): void
    {
        if (! \App\Services\ReportExportService::pdfAvailable()) {
            $this->markTestSkipped('Dompdf belum terinstal pada environment ini.');
        }

        $response = $this->actingAs($this->user('super_admin'))
            ->get(route('reports.export', [
                'type' => 'laba-rugi',
                'start' => '2026-01-01',
                'end' => '2026-12-31',
                'format' => 'pdf',
            ]))
            ->assertOk();

        $this->assertSame('%PDF', substr($response->getContent(), 0, 4));

        // Dompdf mengompresi content stream, sehingga teks tidak bisa dicari
        // langsung di biner. Isi HTML-nya diuji terpisah.
        $service = new \App\Services\ReportExportService();
        $html = $service->toPdfHtml(
            ['title' => 'Laporan Laba/Rugi Manajerial', 'note' => 'catatan', 'columns' => [], 'rows' => []],
            [
                'period_label' => '01/01/2026 s/d 31/12/2026',
                'generated_at' => '05 Desember 2026 14:06',
            ]
        );

        $this->assertStringContainsString('PT LINY JAYA INFORMATIKA', $html);
        $this->assertStringContainsString('Laporan Laba/Rugi Manajerial', $html);
        $this->assertStringContainsString('01/01/2026 s/d 31/12/2026', $html);
        $this->assertStringContainsString('Dicetak: 05 Desember 2026 14:06', $html);
    }

    public function test_ekspor_xlsx_memuat_identitas_dokumen(): void
    {
        if (! \App\Services\ReportExportService::xlsxAvailable()) {
            $this->markTestSkipped('PhpSpreadsheet belum terinstal pada environment ini.');
        }

        $response = $this->actingAs($this->user('super_admin'))
            ->get(route('reports.export', [
                'type' => 'laba-rugi',
                'start' => '2026-01-01',
                'end' => '2026-12-31',
                'format' => 'xlsx',
            ]))
            ->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'uji-xlsx-');
        file_put_contents($path, $response->getContent());

        $sheet = IOFactory::load($path)->getActiveSheet();
        @unlink($path);

        // Baca kolom A sampai ketemu header tabel.
        $lines = [];
        foreach ($sheet->toArray(null, true, false) as $row) {
            $lines[] = (string) ($row[0] ?? '');
        }
        $flat = implode("\n", $lines);

        $this->assertStringContainsString('PT LINY JAYA INFORMATIKA', $flat, 'XLSX harus memuat nama perusahaan.');
        $this->assertStringContainsString('Laporan Laba/Rugi Manajerial', $flat, 'XLSX harus memuat judul laporan.');
        $this->assertStringContainsString('Periode: 01/01/2026 s/d 31/12/2026', $flat, 'XLSX harus memuat periode.');
        $this->assertStringContainsString('Kelompok', $flat, 'Header tabel harus tetap ada di bawah blok identitas.');
    }
}
