<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Ekspor laporan utama ke Excel (.xlsx) dan PDF.
 *
 * Memakai PhpSpreadsheet dan Dompdf yang diinstal lewat Composer (bukan
 * berkas teks yang diganti ekstensi), supaya berkas yang diunduh benar-benar
 * dibuka Excel dan penampil PDF. Format masukan sama dengan yang dipakai
 * ReportController::build(): ['title','note','columns'=>[['key','label',
 * 'money'=>bool]],'rows'=>[...]].
 *
 * Sejak 2026-12-05 setiap berkas ekspor memuat blok identitas: nama
 * perusahaan, judul laporan, periode, dan waktu cetak. Tanpa itu berkas
 * arsip keuangan tidak bisa dibuktikan mencakup rentang waktu mana.
 * Identitas dikirim pemanggil lewat argumen kedua $meta:
 *   ['company' => string, 'period_label' => string, 'generated_at' => string]
 */
class ReportExportService
{
    /** Nama badan usaha pada dokumen cetak. */
    private const DEFAULT_COMPANY = 'PT LINY JAYA INFORMATIKA';

    public static function xlsxAvailable(): bool
    {
        return class_exists(Spreadsheet::class);
    }

    public static function pdfAvailable(): bool
    {
        return class_exists(Dompdf::class);
    }

    /**
     * Baris identitas dokumen yang dipakai semua format ekspor.
     *
     * @return array<int, string>
     */
    public function headerLines(array $report, array $meta = []): array
    {
        $lines = [
            (string) ($meta['company'] ?? \App\Support\DocumentSettings::companyName() ?: self::DEFAULT_COMPANY),
            (string) ($report['title'] ?? 'Laporan'),
        ];

        if (! empty($meta['period_label'])) {
            $lines[] = 'Periode: ' . $meta['period_label'];
        }
        if (! empty($meta['generated_at'])) {
            $lines[] = 'Dicetak: ' . $meta['generated_at'];
        }

        return $lines;
    }

    public function toXlsx(array $report, array $meta = []): string
    {
        if (! self::xlsxAvailable()) {
            throw new RuntimeException('Ekspor Excel belum tersedia: pustaka PhpSpreadsheet belum terinstal.');
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        // Judul sheet Excel tidak boleh mengandung [ ] : * ? / \ dan
        // maksimal 31 karakter (mis. "Laporan Penjualan / Pesanan").
        $sheetTitle = preg_replace('/[\\[\\]:*?\/\\\\]/', '-', $report['title'] ?? 'Laporan');
        $sheetTitle = trim(mb_substr((string) $sheetTitle, 0, 31)) ?: 'Laporan';
        $sheet->setTitle($sheetTitle);

        // Blok identitas di atas tabel, supaya berkas yang tersimpan lama
        // tetap menyebut periode dan waktu pembuatannya.
        $rowNumber = 1;
        foreach ($this->headerLines($report, $meta) as $index => $line) {
            $sheet->setCellValue('A' . $rowNumber, $line);
            if ($index === 0) {
                $sheet->getStyle('A' . $rowNumber)->getFont()->setBold(true)->setSize(13);
            }
            $rowNumber++;
        }
        $rowNumber++; // satu baris kosong pemisah

        $columns = $report['columns'] ?? [];
        $labels = array_map(fn ($column) => $column['label'] ?? $column['key'], $columns);
        $headerRow = $rowNumber;
        $sheet->fromArray($labels, null, 'A' . $headerRow);
        $sheet->getStyle('A' . $headerRow . ':' . $sheet->getHighestColumn() . $headerRow)
            ->getFont()->setBold(true);

        $rowNumber = $headerRow + 1;
        foreach ($report['rows'] ?? [] as $row) {
            $colNumber = 1;
            foreach ($columns as $column) {
                $value = $row[$column['key']] ?? '';
                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($colNumber) . $rowNumber);
                if (! empty($column['money']) && is_numeric($value)) {
                    $cell->setValue((float) $value);
                    $cell->getStyle()->getNumberFormat()->setFormatCode('#,##0');
                } else {
                    $cell->setValue($value);
                }
                $colNumber++;
            }
            $rowNumber++;
        }

        foreach (range(1, count($columns)) as $colNumber) {
            $sheet->getColumnDimensionByColumn($colNumber)->setAutoSize(true);
        }
        // Baris judul pelaporan tetap terlihat saat daftar digulir.
        $sheet->freezePane('A' . ($headerRow + 1));

        $path = tempnam(sys_get_temp_dir(), 'simlji-xlsx-');
        (new Xlsx($spreadsheet))->save($path);
        $contents = file_get_contents($path);
        @unlink($path);
        $spreadsheet->disconnectWorksheets();

        if ($contents === false) {
            throw new RuntimeException('Gagal menulis berkas Excel.');
        }

        return $contents;
    }

    /**
     * Potongan HTML untuk PDF. Dipisah dari toPdf() agar isi dokumen bisa
     * diuji langsung — Dompdf mengompresi content stream, sehingga teks
     * hasil render tidak dapat dicari apa adanya di dalam berkas biner.
     */
    public function toPdfHtml(array $report, array $meta = []): string
    {
        $columns = $report['columns'] ?? [];
        $rows = $report['rows'] ?? [];
        $lines = $this->headerLines($report, $meta);
        $note = e($report['note'] ?? '');

        // Baris pertama = nama perusahaan, kedua = judul laporan.
        $company = e($lines[0] ?? self::DEFAULT_COMPANY);
        $title = e($lines[1] ?? 'Laporan');
        $period = e($meta['period_label'] ?? '');
        $generated = e($meta['generated_at'] ?? '');

        $header = '';
        foreach ($columns as $column) {
            $header .= '<th>' . e($column['label'] ?? $column['key']) . '</th>';
        }
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($columns as $column) {
                $value = $row[$column['key']] ?? '';
                $body .= '<td>' . e(! empty($column['money']) && is_numeric($value)
                    ? 'Rp ' . number_format((float) $value, 0, ',', '.')
                    : (string) $value) . '</td>';
            }
            $body .= '</tr>';
        }
        if ($body === '') {
            $body = '<tr><td colspan="' . max(1, count($columns)) . '">Tidak ada data pada periode ini.</td></tr>';
        }

        $metaHtml = '';
        if ($period !== '') {
            $metaHtml .= "<p class=\"meta\">Periode: <strong>{$period}</strong></p>";
        }
        if ($generated !== '') {
            $metaHtml .= "<p class=\"meta\">Dicetak: {$generated}</p>";
        }

        return <<<HTML
            <!DOCTYPE html><html><head><meta charset="utf-8">
            <style>
                body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
                .company { font-size: 13px; font-weight: bold; margin: 0 0 2px; letter-spacing: .5px; }
                h1 { font-size: 15px; margin: 0 0 4px; }
                p { margin: 0 0 10px; color: #444; }
                p.meta { margin: 0 0 2px; font-size: 9px; color: #333; }
                .meta-block { border-bottom: 2px solid #222; padding-bottom: 6px; margin-bottom: 10px; }
                table { width: 100%; border-collapse: collapse; }
                th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; }
                th { background: #eee; }
            </style></head><body>
            <div class="meta-block">
                <div class="company">{$company}</div>
                <h1>{$title}</h1>
                {$metaHtml}
            </div>
            <p>{$note}</p>
            <table><thead><tr>{$header}</tr></thead><tbody>{$body}</tbody></table>
            </body></html>
            HTML;
    }

    public function toPdf(array $report, array $meta = []): string
    {
        if (! self::pdfAvailable()) {
            throw new RuntimeException('Ekspor PDF belum tersedia: pustaka Dompdf belum terinstal.');
        }

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->loadHtml($this->toPdfHtml($report, $meta));
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
