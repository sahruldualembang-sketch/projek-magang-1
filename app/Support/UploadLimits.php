<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan batas ukuran maksimal upload file (dalam MB / KB).
 *
 * Nilai tersimpan pada tabel `system_settings` dan di-cache agar perubahan
 * oleh Super Admin di halaman Pengaturan langsung berlaku pada seluruh
 * modul tanpa ubah kode, dengan fallback aman ke nilai bawaan.
 */
class UploadLimits
{
    public const CACHE_KEY = 'system_settings:upload_limits';

    public const MIN_MB = 1;

    public const MAX_MB = 1024;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return [
            'upload_max_mb_letters' => 10,
            'upload_max_mb_documents' => 10,
            'upload_max_mb_visit_photo' => max(1, (int) ceil((int) config('tim1.visit.max_photo_kb', 2048) / 1024)),
            'upload_max_mb_system_design' => 500,
        ];
    }

    /** @return array<string, int> */
    public static function allMb(): array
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
            $val = isset($stored[$key]) ? (int) $stored[$key] : $default;
            $resolved[$key] = ($val >= self::MIN_MB && $val <= self::MAX_MB) ? $val : $default;
        }

        return $resolved;
    }

    public static function maxMb(string $bucket): int
    {
        $all = self::allMb();
        $key = self::bucketKey($bucket);

        return $all[$key] ?? self::defaults()[$key] ?? 10;
    }

    public static function maxKb(string $bucket): int
    {
        return self::maxMb($bucket) * 1024;
    }

    public static function bucketForModule(string $module): string
    {
        return $module === 'letters' ? 'letters' : 'documents';
    }

    public static function maxMbForModule(string $module): int
    {
        return self::maxMb(self::bucketForModule($module));
    }

    public static function maxKbForModule(string $module): int
    {
        return self::maxKb(self::bucketForModule($module));
    }

    public static function formatFieldLabel(string $label, string $module): string
    {
        $mb = self::maxMbForModule($module);

        return preg_replace('/maks\.\s*\d+\s*MB/i', "maks. {$mb} MB", $label) ?? $label;
    }

    /** @param array<string, int> $values */
    public static function save(array $values): void
    {
        $now = now();
        $defaults = self::defaults();

        DB::transaction(function () use ($values, $defaults, $now): void {
            foreach ($defaults as $key => $default) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }
                $mb = max(self::MIN_MB, min(self::MAX_MB, (int) $values[$key]));
                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => (string) $mb, 'updated_at' => $now, 'created_at' => $now]
                );
            }
        });

        self::forget();
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Informasi batas server PHP aktif (ini_get) untuk membantu admin
     * mendeteksi jika batas aplikasi melebihi batas upload PHP.
     *
     * @return array{upload_max_filesize: string, post_max_size: string, effective_max_mb: float|null}
     */
    public static function phpIniLimits(): array
    {
        $uploadRaw = (string) (ini_get('upload_max_filesize') ?: '2M');
        $postRaw = (string) (ini_get('post_max_size') ?: '8M');

        $uploadBytes = self::parseIniBytes($uploadRaw);
        $postBytes = self::parseIniBytes($postRaw);
        $effectiveBytes = null;

        if ($uploadBytes > 0 && $postBytes > 0) {
            $effectiveBytes = min($uploadBytes, $postBytes);
        } elseif ($uploadBytes > 0) {
            $effectiveBytes = $uploadBytes;
        } elseif ($postBytes > 0) {
            $effectiveBytes = $postBytes;
        }

        return [
            'upload_max_filesize' => $uploadRaw,
            'post_max_size' => $postRaw,
            'effective_max_mb' => $effectiveBytes !== null ? round($effectiveBytes / 1048576, 2) : null,
        ];
    }

    public static function phpLimitNoteForBucket(string $bucket): ?string
    {
        $configuredMb = self::maxMb($bucket);
        $php = self::phpIniLimits();
        $effectiveMb = $php['effective_max_mb'];

        if ($effectiveMb === null || $configuredMb <= $effectiveMb) {
            return null;
        }

        return "Batas server PHP saat ini {$effectiveMb} MB; file di atas {$effectiveMb} MB akan ditolak server sampai php.ini dinaikkan.";
    }

    public static function phpLimitNoteForModule(string $module): ?string
    {
        return self::phpLimitNoteForBucket(self::bucketForModule($module));
    }

    private static function bucketKey(string $bucket): string
    {
        return match ($bucket) {
            'letters' => 'upload_max_mb_letters',
            'visit_photo' => 'upload_max_mb_visit_photo',
            'system_design' => 'upload_max_mb_system_design',
            default => 'upload_max_mb_documents',
        };
    }

    private static function parseIniBytes(string $raw): int
    {
        $raw = trim($raw);
        if ($raw === '' || $raw === '0' || $raw === '-1') {
            return 0;
        }

        $unit = strtolower(substr($raw, -1));
        $num = (float) $raw;

        return (int) match ($unit) {
            'g' => $num * 1073741824,
            'm' => $num * 1048576,
            'k' => $num * 1024,
            default => $num,
        };
    }
}
