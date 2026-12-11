<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pengaturan identitas perusahaan, logo, rekening bank, QRIS, tanda tangan,
 * stempel, serta parameter dokumen cetak (Invoice, Kwitansi, Slip Gaji, Laporan).
 */
class DocumentSettings
{
    public const CACHE_KEY = 'system_settings:document_settings';

    /** @var array<string, string> */
    public const ASSET_KEYS = [
        'logo' => 'doc_logo_path',
        'signature' => 'doc_signature_path',
        'stamp' => 'doc_stamp_path',
        'qris' => 'doc_qris_path',
    ];

    /** @var array<int, string> */
    public const SIGNATURE_MODES = ['both', 'stamp_only', 'signature_only', 'none'];

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            'doc_app_name' => 'SIM-LJI',
            'doc_app_subtitle' => 'Sistem Manajemen Perusahaan',
            'doc_company_name' => 'PT LINY JAYA INFORMATIKA',
            'doc_company_tagline' => 'Software Solution for a Better Future',
            'doc_company_address' => 'Jl. Poros Makale - Rantepao, Tana Toraja',
            'doc_company_phone' => '0882-4671-6200',
            'doc_company_email' => 'info@linyjaya.id',
            'doc_company_website' => 'www.linyjaya.id',
            'doc_footer_slogan' => 'Bersama, Menuju Transformasi Digital',
            'doc_bank_name' => 'BCA',
            'doc_bank_account_number' => '1234 5678 90',
            'doc_bank_account_holder' => 'PT LINY JAYA INFORMATIKA',
            'doc_qris_enabled' => '1',
            'doc_qris_note' => 'Atau dapat melakukan pembayaran melalui QRIS',
            'doc_sign_city' => 'Makale',
            'doc_sign_title' => 'Direktur',
            'doc_sign_name' => '',
            'doc_signature_mode' => 'both',
            'doc_invoice_title' => 'INVOICE',
            'doc_invoice_subtitle' => 'Faktur Penjualan',
            'doc_receipt_title' => 'KWITANSI PEMBAYARAN',
            'doc_invoice_notes' => "Mohon melakukan pembayaran sesuai dengan nominal dan jatuh tempo yang telah ditentukan.\nPembayaran dapat dikonfirmasi melalui WhatsApp: {phone}.\nTerima kasih atas kepercayaan Anda kepada {company}.",
            'doc_receipt_thank_you' => 'Terima Kasih Atas Kepercayaannya Menggunakan Layanan Kami',
            'doc_logo_path' => '',
            'doc_signature_path' => '',
            'doc_stamp_path' => '',
            'doc_qris_path' => '',
        ];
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

        $optionalEmptyKeys = [
            'doc_sign_name',
            'doc_logo_path',
            'doc_signature_path',
            'doc_stamp_path',
            'doc_qris_path',
        ];

        $resolved = [];
        foreach ($defaults as $key => $default) {
            if (! array_key_exists($key, $stored)) {
                $resolved[$key] = $default;

                continue;
            }

            $val = trim((string) $stored[$key]);
            if ($key === 'doc_qris_enabled') {
                $resolved[$key] = $val === '0' ? '0' : '1';
            } elseif ($key === 'doc_signature_mode') {
                $resolved[$key] = in_array($val, self::SIGNATURE_MODES, true) ? $val : 'both';
            } elseif (in_array($key, $optionalEmptyKeys, true)) {
                $resolved[$key] = $val;
            } else {
                $resolved[$key] = $val !== '' ? $val : $default;
            }
        }

        return $resolved;
    }

    public static function get(string $key): string
    {
        $all = self::all();

        return $all[$key] ?? self::defaults()[$key] ?? '';
    }

    public static function companyName(): string
    {
        return self::get('doc_company_name');
    }

    public static function assetUrl(string $kind): ?string
    {
        if (! isset(self::ASSET_KEYS[$kind])) {
            return null;
        }

        $path = self::get(self::ASSET_KEYS[$kind]);
        if ($path === '' || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return route('document-assets.show', ['kind' => $kind, 'v' => substr(md5($path), 0, 10)]);
    }

    public static function logoUrl(): string
    {
        return self::assetUrl('logo') ?? asset('assets/logo.webp');
    }

    public static function stampFallbackCode(string $companyName): string
    {
        $words = preg_split('/\s+/', strtoupper(trim($companyName))) ?: [];
        $ignored = ['PT', 'PT.', 'CV', 'CV.', 'UD', 'UD.', 'TBK', 'TBK.', 'FA', 'PERSERO'];
        $letters = '';
        foreach ($words as $word) {
            if ($word === '' || in_array($word, $ignored, true)) {
                continue;
            }
            $letters .= substr($word, 0, 1);
            if (strlen($letters) >= 4) {
                break;
            }
        }

        return $letters !== '' ? $letters : 'CAP';
    }

    /** @return array<int, string> */
    public static function invoiceNotes(?array $settings = null): array
    {
        $s = $settings ?? self::all();
        $raw = $s['doc_invoice_notes'] ?? self::defaults()['doc_invoice_notes'];
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '') {
                continue;
            }
            $out[] = strtr($trimmed, [
                '{phone}' => $s['doc_company_phone'] ?? '',
                '{company}' => $s['doc_company_name'] ?? '',
                '{email}' => $s['doc_company_email'] ?? '',
                '{website}' => $s['doc_company_website'] ?? '',
            ]);
        }

        return $out;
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
                $val = trim((string) ($values[$key] ?? ''));
                if ($key === 'doc_qris_enabled') {
                    $val = $val === '0' ? '0' : '1';
                }
                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $val, 'updated_at' => $now, 'created_at' => $now]
                );
            }
        });

        self::forget();
    }

    public static function saveUpload(string $kind, UploadedFile $file): string
    {
        $key = self::ASSET_KEYS[$kind];
        $oldPath = self::get($key);
        $newPath = $file->store('company-assets', 'local');

        self::save([$key => $newPath]);

        if ($oldPath !== '' && $oldPath !== $newPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return $newPath;
    }

    public static function removeUpload(string $kind): void
    {
        $key = self::ASSET_KEYS[$kind];
        $oldPath = self::get($key);

        self::save([$key => '']);

        if ($oldPath !== '') {
            Storage::disk('local')->delete($oldPath);
        }
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
