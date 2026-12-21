<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class IndonesianFormat
{
    private const BULAN = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public static function tanggal(string|\DateTimeInterface|null $date): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        $carbon = $date instanceof \DateTimeInterface
            ? Carbon::instance($date)
            : Carbon::parse($date);

        $bulan = self::BULAN[(int) $carbon->format('n')] ?? $carbon->format('F');

        return $carbon->format('d') . ' ' . $bulan . ' ' . $carbon->format('Y');
    }

    public static function terbilangRupiah(int|float $amount): string
    {
        $rounded = (int) round(abs((float) $amount));
        if ($rounded === 0) {
            return 'Nol Rupiah';
        }

        $words = trim(self::terbilangAngka($rounded));
        $prefix = $amount < 0 ? 'Minus ' : '';

        return $prefix . $words . ' Rupiah';
    }

    public static function receiptNumber(object $payment): string
    {
        $prefix = CodePrefixes::prefix('receipts') ?: 'KWI';
        $carbon = ! empty($payment->payment_date)
            ? Carbon::parse($payment->payment_date)
            : now();
        $seqPart = str_pad((string) ((int) ($payment->id ?? 1)), 3, '0', STR_PAD_LEFT);

        if (strtoupper($prefix) === 'KWI') {
            $romanMonths = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
            $romanMonth = $romanMonths[(int) $carbon->format('n')] ?? 'I';

            return "{$seqPart}/KWI/PT-LJI/{$romanMonth}/" . $carbon->format('Y');
        }

        return "{$prefix}-" . $carbon->format('Ymd') . "-{$seqPart}";
    }

    private static function terbilangAngka(int $n): string
    {
        $satuan = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

        if ($n < 12) {
            return $satuan[$n];
        }
        if ($n < 20) {
            return self::terbilangAngka($n - 10) . ' Belas';
        }
        if ($n < 100) {
            $puluh = intdiv($n, 10);
            $sisa = $n % 10;

            return $satuan[$puluh] . ' Puluh' . ($sisa > 0 ? ' ' . self::terbilangAngka($sisa) : '');
        }
        if ($n < 200) {
            $sisa = $n - 100;

            return 'Seratus' . ($sisa > 0 ? ' ' . self::terbilangAngka($sisa) : '');
        }
        if ($n < 1000) {
            $ratus = intdiv($n, 100);
            $sisa = $n % 100;

            return $satuan[$ratus] . ' Ratus' . ($sisa > 0 ? ' ' . self::terbilangAngka($sisa) : '');
        }
        if ($n < 2000) {
            $sisa = $n - 1000;

            return 'Seribu' . ($sisa > 0 ? ' ' . self::terbilangAngka($sisa) : '');
        }
        if ($n < 1_000_000) {
            $ribu = intdiv($n, 1000);
            $sisa = $n % 1000;

            return self::terbilangAngka($ribu) . ' Ribu' . ($sisa > 0 ? ' ' . self::terbilangAngka($sisa) : '');
        }
        if ($n < 1_000_000_000) {
            $juta = intdiv($n, 1_000_000);
            $sisa = $n % 1_000_000;

            return self::terbilangAngka($juta) . ' Juta' . ($sisa > 0 ? ' ' . self::terbilangAngka($sisa) : '');
        }
        if ($n < 1_000_000_000_000) {
            $miliar = intdiv($n, 1_000_000_000);
            $sisa = $n % 1_000_000_000;

            return self::terbilangAngka($miliar) . ' Miliar' . ($sisa > 0 ? ' ' . self::terbilangAngka($sisa) : '');
        }

        $triliun = intdiv($n, 1_000_000_000_000);
        $sisa = $n % 1_000_000_000_000;

        return self::terbilangAngka($triliun) . ' Triliun' . ($sisa > 0 ? ' ' . self::terbilangAngka($sisa) : '');
    }
}
