<?php

namespace App\Http\Controllers;

use App\Services\FinalActivityReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Laporan Akhir Aktivitas Karyawan.
 *
 * Rekap akhir aktivitas karyawan pada satu periode: kehadiran, aktivitas,
 * dan kunjungan lapangan. Semua angka dihitung dari data yang benar-benar
 * tercatat (absensi, aktivitas, laporan kunjungan); tidak ada angka karangan.
 */
class FinalReportController extends Controller
{
    public function __construct(private readonly FinalActivityReportService $service) {}

    public function index(Request $request)
    {
        [$start, $end] = $this->filters($request);
        $data = $this->service->build($start, $end);

        return view('reports.final', $data);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $start = $validated['start'] ?? now()->startOfMonth()->toDateString();
        $end = $validated['end'] ?? now()->endOfMonth()->toDateString();
        if ($end < $start) {
            throw ValidationException::withMessages([
                'end' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            ]);
        }

        return [$start, $end];
    }
}
