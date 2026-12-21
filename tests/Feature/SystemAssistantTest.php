<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_query_workflows_locations_and_live_database_records(): void
    {
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin.assistant@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-ASST-01',
            'company_name' => 'PT Uji Asisten',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('invoices')->insert([
            'invoice_number' => 'INV-2026-901',
            'client_id' => $clientId,
            'issue_date' => now()->toDateString(),
            'subtotal' => 2500000,
            'tax_amount' => 0,
            'total_amount' => 2500000,
            'amount_paid' => 500000,
            'payment_scheme' => 'Tunai',
            'status' => 'Sebagian Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Alur payroll bagaimana?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Penggajian']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Di mana pembayaran masuk?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Pembayaran Masuk']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Cek INV-2026-901'])
            ->assertOk()
            ->assertJsonPath('answer', 'Invoice INV-2026-901 (PT Uji Asisten) berstatus Sebagian Dibayar.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Apakah PT Uji Asisten sudah lunas?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Klien PT Uji Asisten belum lunas: 1 dari 1 invoice masih ada sisa tagihan Rp 2.000.000.')
            ->assertJsonFragment(['label' => 'Detail INV-2026-901']);

        DB::table('expenses')->insert([
            'expense_number' => 'EXP-2026-901',
            'expense_date' => now()->year . '-10-12',
            'category' => 'Operasional',
            'description' => 'Listrik Oktober',
            'amount' => 750000,
            'status' => 'Dibayar',
            'payment_status' => 'Dibayar',
            'obligation_status' => 'Dibayar Langsung',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa pengeluaran bulan oktober?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Total pengeluaran diakui + gaji bulan Oktober ' . now()->year . ': Rp 750.000.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa pemasukan bulan oktober?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Pemasukan (penerimaan kas) bulan Oktober ' . now()->year . ': Rp 0.');

        // Cek pertanyaan nama karyawan yang belum ada vs ada (nama depan)
        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Apakah ada karyawan bernama Naufal?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Tidak ada karyawan bernama "Naufal" di database saat ini.');

        DB::table('employees')->insert([
            'employee_code' => 'KRY-ASST-02',
            'name' => 'Naufal Pratama',
            'department' => 'IT',
            'position' => 'Developer',
            'employment_status' => 'Tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Apakah ada karyawan bernama Naufal?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Ya, ada karyawan bernama Naufal Pratama (Tetap).');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Siapa saja karyawan tetap?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Ada 1 karyawan berstatus Tetap.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa laba rugi bulan ini?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Laporan Laba/Rugi']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Invoice jatuh tempo?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Piutang & Aging']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Bandingkan pengeluaran Oktober dan November'])
            ->assertOk()
            ->assertJsonPath('answer', 'Perbandingan pengeluaran Oktober ' . now()->year . ' vs November ' . now()->year . ': selisih -Rp 750.000.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa biaya operasional bulan oktober?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Pengeluaran kategori Operasional (bulan Oktober ' . now()->year . '): Rp 750.000 (1 transaksi Disetujui/Dibayar).');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Siapa saja karyawan departemen IT?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Ada 1 karyawan di departemen IT.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Pengajuan apa saja yang menunggu persetujuan?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Total pengajuan yang menunggu persetujuan saat ini: 0 item.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Bagaimana kondisi keuangan bulan ini?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Laporan Terpadu']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Utang yang sudah jatuh tempo?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Pusat Utang']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Apakah ada mitra bernama CV Maju?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Tidak ada mitra bernama "Cv Maju" di database saat ini.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Apakah ada produk bernama Website?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Tidak ada produk bernama "Website" di database saat ini.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Hak akses saya apa saja?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Profil Saya']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Siapa klien terbesar?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Daftar klien dengan nilai tagihan terbesar:');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Riwayat sistem terbaru?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Pengguna & Otorisasi']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Contoh pertanyaan'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Dashboard']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Batas ukuran upload file?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Pengaturan Upload']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Gaji yang belum dibayar?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Penggajian']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Total nilai aset perusahaan?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Inventaris Perusahaan']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Siapa yang paling sering terlambat?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Data Absensi']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa rata-rata gaji bulan ini?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Penggajian']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Siapa saja karyawan yang paling aktif?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Aktivitas Karyawan']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Invoice terbesar?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Data Invoice']);
    }

    public function test_admin_can_query_company_info_and_relative_periods(): void
    {
        $admin = User::create([
            'name' => 'Admin Test 2',
            'email' => 'admin2.assistant@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Nomor rekening perusahaan?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Pengaturan Dokumen']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Siapa saja anak magang?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Ada 0 karyawan berstatus Magang.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa pengeluaran bulan lalu?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Daftar Pengeluaran']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Bagaimana alur pengeluaran?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Pengeluaran Perusahaan']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Cara cetak laporan PDF dan Excel?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Laporan Terpadu']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Produk termahal?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Data Produk']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa omzet bulan ini?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Pembayaran Masuk']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Total pajak invoice bulan ini?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Data Invoice']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Siapa yang telat hari ini?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Data Absensi']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Di mana menu data produk?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Data Produk']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Siapa klien dengan piutang terbanyak?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Piutang & Aging']);
    }

    public function test_staff_cannot_query_unauthorized_financial_data_via_assistant(): void
    {
        $empId = DB::table('employees')->insertGetId([
            'employee_code' => 'KRY-ASST-01',
            'name' => 'Staff Uji',
            'employment_status' => 'Tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $staff = User::create([
            'name' => 'Staff Test',
            'email' => 'staff.assistant@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'employee_id' => $empId,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa invoice belum lunas?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Akun Anda tidak memiliki izin akses untuk melihat Data Invoice.')
            ->assertJsonPath('links', []);

        foreach ([
            'Berapa pengeluaran bulan oktober?' => 'Pengeluaran Perusahaan',
            'Berapa pemasukan bulan oktober?' => 'Pemasukan / Penerimaan Kas',
            'Berapa laba rugi bulan ini?' => 'Laporan Laba/Rugi',
        ] as $q => $deniedLabel) {
            $this->actingAs($staff)
                ->postJson(route('assistant.ask'), ['question' => $q])
                ->assertOk()
                ->assertJsonPath('answer', "Akun Anda tidak memiliki izin akses untuk melihat {$deniedLabel}.")
                ->assertJsonPath('links', []);
        }

        $this->actingAs($staff)
            ->postJson(route('assistant.ask'), ['question' => 'Apakah ada karyawan bernama Naufal?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Sebagai akun staff, Anda hanya dapat melihat data profil dan absensi pribadi Anda sendiri.');
    }
}
