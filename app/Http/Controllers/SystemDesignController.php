<?php

namespace App\Http\Controllers;

use App\Support\MenuAccess;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Menu Rancangan Sistem (Tim 4) — dokumentasi hidup yang dibaca dari kode,
 * konfigurasi modul, katalog otorisasi, dan skema database aktual.
 */
class SystemDesignController extends Controller
{
    public function index()
    {
        $groups = MenuAccess::catalog();
        $modules = [];
        foreach (config('simlji', []) as $key => $definition) {
            if (! is_array($definition) || empty($definition['title'])) {
                continue;
            }
            $modules[] = [
                'key' => $key,
                'title' => $definition['title'],
                'table' => $definition['table'] ?? null,
                'roles' => $definition['roles'] ?? [],
                'workflow' => $definition['workflow'] ?? null,
            ];
        }

        $tables = [];
        try {
            $listing = method_exists(Schema::getFacadeRoot(), 'getTableListing')
                ? Schema::getTableListing()
                : [];
            foreach ($listing as $table) {
                $table = is_array($table) ? ($table['name'] ?? reset($table)) : $table;
                if (! is_string($table) || str_starts_with($table, 'sqlite_')) {
                    continue;
                }
                if (in_array($table, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'], true)) {
                    continue;
                }
                try {
                    $columns = Schema::getColumnListing($table);
                } catch (\Throwable) {
                    $columns = [];
                }
                $tables[$table] = $columns;
            }
        } catch (\Throwable) {
            $tables = [];
        }

        $routes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route): array => [
                'methods' => implode('|', array_diff($route->methods(), ['HEAD'])),
                'uri' => $route->uri(),
                'name' => $route->getName(),
            ])
            ->filter(fn (array $route): bool => $route['name'] !== null && preg_match(
                '/^(modules\.|reports\.|authorization\.|debts\.|activities\.|attendance\.|users\.|settings\.|profit-loss$|system-design\.|dashboard$)/',
                $route['name']
            ))
            ->sortBy('uri')
            ->values()
            ->all();

        $statusFlows = [
            'Penggajian' => [
                'alur' => 'Draft → (pengajuan) → Disetujui → Dibayar',
                'catatan' => 'Disetujui bukan berarti sudah dibayar. Persetujuan Direktur masih menjadi pekerjaan Tim 1.',
            ],
            'Pesanan' => [
                'alur' => 'Penawaran → Menunggu → Disetujui → Diproses → Selesai / Dibatalkan',
                'catatan' => 'Status pengerjaan dan durasi target masih menjadi pekerjaan Tim 2.',
            ],
            'Invoice' => [
                'alur' => 'Draft → Terkirim → Sebagian Dibayar → Lunas / Jatuh Tempo / Dibatalkan',
                'catatan' => 'Status Lunas dihitung dari transaksi pembayaran tercatat (tabel payments); Terbayar adalah label lama yang masih dikenali laporan.',
            ],
            'Pengeluaran' => [
                'alur' => 'Draft → Menunggu Persetujuan → Disetujui → Dibayar / Dibatalkan',
                'catatan' => 'Status persetujuan terpisah dari status pembayaran. Pengeluaran Diutang membuat catatan utang otomatis.',
            ],
            'Utang Uang' => [
                'alur' => 'Belum Dibayar → Dibayar Sebagian → Lunas / Jatuh Tempo / Dibatalkan',
                'catatan' => 'Setiap cicilan adalah baris pembayaran terpisah dan mengurangi sisa kewajiban.',
            ],
            'Utang Barang' => [
                'alur' => 'Penerimaan: Diterima / Sebagian / Dibatalkan; Pembayaran: Belum Dibayar → Dibayar Sebagian → Lunas / Jatuh Tempo / Dibatalkan',
                'catatan' => 'Status penerimaan barang terpisah dari status pembayaran.',
            ],
        ];

        $revisionHistory = [
            ['tanggal' => '2026-12-01', 'versi' => 'Tim 3', 'pembuat' => 'Tim 3', 'perubahan' => 'Pengeluaran, kategori, utang uang/barang, pembayaran utang, audit dan pembatalan.', 'status' => 'Selesai diimplementasikan'],
            ['tanggal' => '2026-12-02', 'versi' => 'Tim 4', 'pembuat' => 'Tim 4', 'perubahan' => 'Katalog otorisasi per akun, middleware backend, audit hak akses, Rancangan Sistem, Laporan Terpadu, Laporan Akhir, integrasi Tim 3.', 'status' => 'Selesai diimplementasikan'],
        ];

        return view('system-design.index', compact(
            'groups',
            'modules',
            'tables',
            'routes',
            'statusFlows',
            'revisionHistory'
        ));
    }
}