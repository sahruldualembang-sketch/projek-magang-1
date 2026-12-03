<?php

namespace App\Http\Controllers;

use App\Support\MenuAccess;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Akhir seluruh pekerjaan (Tim 4).
 * Isi laporan berasal dari config/laporan_akhir.php agar dapat diperbarui
 * tanpa mengubah tampilan, ditambah daftar migration aktual.
 */
class FinalReportController extends Controller
{
    public function index()
    {
        $teams = config('laporan_akhir.teams', []);
        $qa = config('laporan_akhir.qa', []);
        $risks = config('laporan_akhir.risks', []);
        $integration = config('laporan_akhir.integration', []);
        $updatedAt = config('laporan_akhir.updated_at');

        $migrations = collect(glob(database_path('migrations/*.php')))
            ->map(fn (string $path): array => [
                'file' => basename($path),
                'team' => str_contains(basename($path), '2026_12_01') ? 'Tim 3' : (str_contains(basename($path), '2026_12_02') ? 'Tim 4' : 'Dasar'),
            ])
            ->sortBy('file')
            ->values()
            ->all();

        $stats = [
            'modules' => count(array_filter(config('simlji', []), fn ($definition): bool => is_array($definition) && ! empty($definition['table']))),
            'permissions' => count(MenuAccess::allPermissionKeys()),
            'audits' => DB::table('audit_logs')->count(),
            'migrations' => count($migrations),
        ];

        return view('reports.final', compact(
            'teams',
            'qa',
            'risks',
            'integration',
            'updatedAt',
            'migrations',
            'stats'
        ));
    }
}