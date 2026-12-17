<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan awalan (prefix) kode & nomor otomatis seluruh modul.
 *
 * Nilai tersimpan pada tabel `system_settings` dan di-cache agar perubahan
 * oleh Super Admin di halaman Pengaturan langsung berlaku pada penomoran
 * otomatis berikutnya dengan fallback aman ke nilai bawaan.
 */
class CodePrefixes
{
    public const CACHE_KEY = 'system_settings:code_prefixes';

    public const PATTERN = '/^[A-Z0-9]{1,12}$/';

    /**
     * @return array<string, array{key: string, label: string, default: string, suffix: string, group: string}>
     */
    public static function catalog(): array
    {
        return [
            'employees' => [
                'key' => 'code_prefix_employees',
                'label' => 'Kode Karyawan',
                'default' => 'KRY',
                'suffix' => '-YYYY-001',
                'group' => 'SDM & Operasional',
            ],
            'assets' => [
                'key' => 'code_prefix_assets',
                'label' => 'Kode Aset',
                'default' => 'AST',
                'suffix' => '-YYYY-001',
                'group' => 'SDM & Operasional',
            ],
            'clients' => [
                'key' => 'code_prefix_clients',
                'label' => 'Kode Klien',
                'default' => 'CL',
                'suffix' => '-YYYY-0001',
                'group' => 'Bisnis & Penjualan',
            ],
            'partners' => [
                'key' => 'code_prefix_partners',
                'label' => 'Kode Mitra',
                'default' => 'MTR',
                'suffix' => '-YYYY-001',
                'group' => 'Bisnis & Penjualan',
            ],
            'products' => [
                'key' => 'code_prefix_products',
                'label' => 'Kode Produk',
                'default' => 'PRD',
                'suffix' => '-YYYY-001',
                'group' => 'Bisnis & Penjualan',
            ],
            'orders' => [
                'key' => 'code_prefix_orders',
                'label' => 'Nomor Pesanan',
                'default' => 'ORD',
                'suffix' => '-YYYY-001',
                'group' => 'Bisnis & Penjualan',
            ],
            'contracts' => [
                'key' => 'code_prefix_contracts',
                'label' => 'Nomor Kontrak',
                'default' => 'KON',
                'suffix' => '-YYYY-001',
                'group' => 'Bisnis & Penjualan',
            ],
            'proposals' => [
                'key' => 'code_prefix_proposals',
                'label' => 'Nomor Proposal',
                'default' => 'PRP',
                'suffix' => '-YYYY-001',
                'group' => 'Bisnis & Penjualan',
            ],
            'administrative_documents' => [
                'key' => 'code_prefix_administrative_documents',
                'label' => 'Nomor Dokumen Administrasi',
                'default' => 'ADM',
                'suffix' => '-YYYY-001',
                'group' => 'SDM & Operasional',
            ],
            'invoices' => [
                'key' => 'code_prefix_invoices',
                'label' => 'Nomor Invoice',
                'default' => 'INV',
                'suffix' => '-YYYY-001',
                'group' => 'Keuangan & Dokumen Pembayaran',
            ],
            'payments' => [
                'key' => 'code_prefix_payments',
                'label' => 'Nomor Pembayaran',
                'default' => 'PAY',
                'suffix' => '-YYYY-001',
                'group' => 'Keuangan & Dokumen Pembayaran',
            ],
            'receipts' => [
                'key' => 'code_prefix_receipts',
                'label' => 'Nomor Kwitansi Pembayaran',
                'default' => 'KWI',
                'suffix' => '-YYYYMMDD-001',
                'group' => 'Keuangan & Dokumen Pembayaran',
            ],
            'expenses' => [
                'key' => 'code_prefix_expenses',
                'label' => 'Nomor Pengeluaran',
                'default' => 'EXP',
                'suffix' => '-YYYY-001',
                'group' => 'Keuangan & Dokumen Pembayaran',
            ],
            'utang' => [
                'key' => 'code_prefix_utang',
                'label' => 'Kode Kreditur / Master Utang',
                'default' => 'UTG',
                'suffix' => '-YYYY-001',
                'group' => 'Utang Perusahaan',
            ],
            'money_debts' => [
                'key' => 'code_prefix_money_debts',
                'label' => 'Nomor Utang Uang',
                'default' => 'UTU',
                'suffix' => '-YYYY-001',
                'group' => 'Utang Perusahaan',
            ],
            'goods_debts' => [
                'key' => 'code_prefix_goods_debts',
                'label' => 'Nomor Utang Barang',
                'default' => 'UTB',
                'suffix' => '-YYYY-001',
                'group' => 'Utang Perusahaan',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::catalog() as $meta) {
            $out[$meta['key']] = $meta['default'];
        }

        return $out;
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        $defaults = self::defaults();

        try {
            $stored = Cache::remember(self::CACHE_KEY, now()->addMinutes(30), function () use ($defaults): array {
                return DB::table('system_settings')
                    ->whereIn('key', array_keys($defaults))
                    ->pluck('value', 'key')
                    ->all();
            });
        } catch (\Throwable) {
            return $defaults;
        }

        $resolved = [];
        foreach ($defaults as $key => $default) {
            $val = isset($stored[$key]) ? strtoupper(trim((string) $stored[$key])) : $default;
            $resolved[$key] = preg_match(self::PATTERN, $val) ? $val : $default;
        }

        return $resolved;
    }

    public static function prefix(string $module): string
    {
        $catalog = self::catalog();
        if (! isset($catalog[$module])) {
            return '';
        }

        $key = $catalog[$module]['key'];

        return self::all()[$key] ?? $catalog[$module]['default'];
    }

    /** @param array<string, string> $values */
    public static function save(array $values): void
    {
        $now = now();
        $defaults = self::defaults();

        DB::transaction(function () use ($values, $defaults, $now): void {
            foreach ($defaults as $key => $default) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }
                $normalized = strtoupper(trim((string) $values[$key]));
                if (! preg_match(self::PATTERN, $normalized)) {
                    $normalized = $default;
                }

                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $normalized, 'updated_at' => $now, 'created_at' => $now]
                );
            }
        });

        self::forget();
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
