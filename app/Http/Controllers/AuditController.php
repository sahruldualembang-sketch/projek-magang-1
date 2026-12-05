<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AuditController extends Controller
{
    /** Riwayat perubahan untuk satu record, berlaku untuk semua modul. */
    public function show(Request $request, string $module, int $id): View
    {
        $module = preg_replace('/[^a-z0-9_]/i', '', $module);
        abort_unless($module !== '', 404);

        $rows = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->where('audit_logs.module', $module)
            ->where('audit_logs.record_id', $id)
            ->orderByDesc('audit_logs.created_at')
            ->orderByDesc('audit_logs.id')
            ->select('audit_logs.*', 'users.name as actor_name')
            ->get();

        return view('audit.show', [
            'module' => $module,
            'recordId' => $id,
            'rows' => $rows,
        ]);
    }
}
