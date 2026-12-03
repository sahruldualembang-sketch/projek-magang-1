<?php

namespace App\Http\Controllers;

use App\Services\ProfitLossReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProfitLossController extends Controller
{
    public function __construct(private readonly ProfitLossReportService $profitLossService) {}

    public function index(Request $request)
    {
        abort_unless(auth()->user()->hasRole(['super_admin', 'director', 'finance']), 403);

        $filters = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
            'print' => ['sometimes', 'boolean'],
        ]);
        $isPrint = $request->boolean('print');

        $start = $filters['start'] ?? now()->startOfMonth()->toDateString();
        $end = $filters['end'] ?? now()->endOfMonth()->toDateString();

        if ($end < $start) {
            throw ValidationException::withMessages([
                'end' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            ]);
        }

        return view('modules.profit-loss', $this->profitLossService->build($start, $end, $isPrint));
    }
}
