<?php

use App\Support\CodePrefixes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoices')) {
            return;
        }

        $invoices = DB::table('invoices')
            ->select('id', 'invoice_number', 'issue_date', 'created_at')
            ->orderByRaw('COALESCE(issue_date, created_at) ASC')
            ->orderBy('id')
            ->get();

        if ($invoices->isEmpty()) {
            return;
        }

        $template = CodePrefixes::prefix('invoices');
        if (! str_contains($template, '/') && ! str_contains($template, '{NO}')) {
            $template = '{NO}/INV/PT-LJI/{ROMAWI}/{TAHUN}';
        }

        $usedSeqByYear = [];
        $needsUpdate = [];

        foreach ($invoices as $inv) {
            $date = ! empty($inv->issue_date)
                ? Carbon::parse($inv->issue_date)
                : (! empty($inv->created_at) ? Carbon::parse($inv->created_at) : now());
            $year = $date->format('Y');
            $usedSeqByYear[$year] ??= [];

            $number = (string) $inv->invoice_number;
            if (preg_match('/^(\d+)\//', $number, $m)) {
                $usedSeqByYear[$year][(int) $m[1]] = true;
            } else {
                $needsUpdate[] = ['row' => $inv, 'date' => $date, 'year' => $year];
            }
        }

        foreach ($needsUpdate as $item) {
            $inv = $item['row'];
            $date = $item['date'];
            $year = $item['year'];

            $preferredSeq = null;
            if (preg_match('/-(\d+)$/', (string) $inv->invoice_number, $m)) {
                $candidate = (int) $m[1];
                if ($candidate > 0 && ! isset($usedSeqByYear[$year][$candidate])) {
                    $preferredSeq = $candidate;
                }
            }

            if ($preferredSeq === null) {
                $maxSeq = empty($usedSeqByYear[$year]) ? 0 : max(array_keys($usedSeqByYear[$year]));
                $preferredSeq = $maxSeq + 1;
                while (isset($usedSeqByYear[$year][$preferredSeq])) {
                    $preferredSeq++;
                }
            }

            $usedSeqByYear[$year][$preferredSeq] = true;
            $newNumber = CodePrefixes::renderFormat($template, $preferredSeq, $date);

            DB::table('invoices')
                ->where('id', $inv->id)
                ->update([
                    'invoice_number' => $newNumber,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Penomoran yang sudah dinormalisasi tidak dikembalikan ke format lama.
    }
};
