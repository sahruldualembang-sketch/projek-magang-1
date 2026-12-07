<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeatureConsolidationTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-cons-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_sidebar_is_consolidated_without_duplicate_submenus(): void
    {
        $admin = $this->makeUser('super_admin');
        $content = $this->actingAs($admin)->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Aktivitas &amp; Kunjungan', $content);
        $this->assertStringContainsString('Relasi Bisnis', $content);
        $this->assertStringContainsString('Dokumen &amp; Legal', $content);
        $this->assertStringContainsString('Tagihan &amp; Piutang', $content);
        $this->assertStringContainsString('Pengguna &amp; Otorisasi', $content);

        // Sub-menu yang sudah digabung menjadi tab tidak lagi menduplikasi sidebar
        $this->assertStringNotContainsString('<span>Persetujuan Jadwal</span>', $content);
        $this->assertStringNotContainsString('<span>Kategori Aset</span>', $content);
        $this->assertStringNotContainsString('<span>Kategori Pengeluaran</span>', $content);
        $this->assertStringNotContainsString('<span>Laporan Akhir</span>', $content);
        $this->assertStringNotContainsString('<span>Manajemen Otorisasi</span>', $content);
        $this->assertStringNotContainsString('<span>Transaksi Pembayaran</span>', $content);
        $this->assertStringNotContainsString('<span>Piutang</span>', $content);
        $this->assertStringNotContainsString('<span>Legalitas Perusahaan</span>', $content);
        $this->assertStringNotContainsString('<span>Mitra Kerja Sama</span>', $content);
        $this->assertStringNotContainsString('<span>Laporan Kunjungan</span>', $content);
    }

    public function test_inline_tabs_render_and_respect_menu_access(): void
    {
        $admin = $this->makeUser('super_admin');
        $operations = $this->makeUser('operations');

        // Jadwal Kerja <-> Antrean Persetujuan
        $this->actingAs($admin)->get(route('tim1.schedules.index'))
            ->assertOk()
            ->assertSee('Jadwal &amp; Kalender', false)
            ->assertSee(route('tim1.schedules.approvals'), false);

        // Tagihan & Piutang tabs
        $this->actingAs($admin)->get(route('modules.index', 'invoices'))
            ->assertOk()
            ->assertSee('Piutang &amp; Aging', false)
            ->assertSee('Pembayaran Masuk', false);

        $this->actingAs($admin)->get(route('piutang'))
            ->assertOk()
            ->assertSee(route('modules.index', 'invoices'), false)
            ->assertSee(route('modules.index', 'payments'), false);

        // Dokumen & Legal: super_admin melihat kedua tab, operations hanya Arsip Kontrak
        $this->actingAs($admin)->get(route('modules.index', 'contracts'))
            ->assertOk()
            ->assertSee('Legalitas Perusahaan');

        $this->actingAs($operations)->get(route('modules.index', 'contracts'))
            ->assertOk()
            ->assertDontSee('Legalitas Perusahaan');
    }

    public function test_final_activity_report_exports_xlsx_and_pdf_in_reports_hub(): void
    {
        (new DemoDataSeeder())->run();
        $admin = $this->makeUser('super_admin');

        $this->actingAs($admin)
            ->get(route('reports.export', ['type' => 'karyawan', 'start' => '2026-12-01', 'end' => '2026-12-31', 'format' => 'xlsx']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($admin)
            ->get(route('reports.export', ['type' => 'karyawan', 'start' => '2026-12-01', 'end' => '2026-12-31', 'format' => 'pdf']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_users_index_shows_permission_summary_and_direct_authorization_link(): void
    {
        $admin = $this->makeUser('super_admin');
        $finance = $this->makeUser('finance');

        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()
            ->assertSee('Hak Akses')
            ->assertSee('Atur hak akses')
            ->assertSee(route('authorization.edit', $finance), false)
            ->assertSee(route('authorization.index'), false);
    }

    public function test_invoice_direct_pay_link_prefills_invoice_id(): void
    {
        $finance = $this->makeUser('finance');
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-PAY-01',
            'company_name' => 'PT Bayar Langsung',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-PREFILL-01',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'subtotal' => 1000000,
            'tax_amount' => 0,
            'total_amount' => 1000000,
            'amount_paid' => 0,
            'status' => 'Terkirim',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($finance)->get(route('modules.index', 'invoices'))
            ->assertOk()
            ->assertSee(route('modules.create', ['payments', 'invoice_id' => $invoiceId]), false);

        $this->actingAs($finance)->get(route('modules.create', ['payments', 'invoice_id' => $invoiceId]))
            ->assertOk()
            ->assertSee('value="' . $invoiceId . '" selected', false);
    }
}
