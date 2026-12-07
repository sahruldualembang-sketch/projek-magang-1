<?php

namespace App\Http\Controllers;

use App\Models\SystemDesign;
use App\Models\User;
use App\Support\MenuAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AuditController extends Controller
{
    private const SUPER_ONLY_MODULES = [
        'users',
        'authorization',
        'auth',
        'attendance_settings',
        'company_holidays',
    ];

    /** Riwayat perubahan untuk satu record, berlaku untuk semua modul. */
    public function show(Request $request, string $module, int $id): View
    {
        $module = preg_replace('/[^a-z0-9_]/i', '', $module);
        abort_unless($module !== '', 404);

        $this->authorizeModuleAccess($request->user(), $module, $id);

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

    /** Pastikan akun berhak mengakses riwayat modul dan record terkait. */
    private function authorizeModuleAccess(?User $user, string $module, int $id): void
    {
        abort_unless($user !== null, 403);

        if (MenuAccess::isSuper($user)) {
            return;
        }

        if (in_array($module, self::SUPER_ONLY_MODULES, true)) {
            abort(403, 'Anda tidak berwenang melihat riwayat modul ini.');
        }

        $isStaff = $user->role === 'staff';
        $empId = $user->employee_id ? (int) $user->employee_id : 0;

        if ($module === 'activity_reports') {
            abort_unless(MenuAccess::allowsMenu($user, 'tim1_visits'), 403);
            if ($isStaff) {
                $row = DB::table('activity_reports')->where('id', $id)->first();
                $owns = $row && (
                    (int) $row->user_id === (int) $user->id
                    || ($empId > 0 && (int) $row->employee_id === $empId)
                );
                abort_unless($owns, 403);
            }

            return;
        }

        if (in_array($module, ['work_schedules', 'employee_work_schedules'], true)) {
            abort_unless(
                MenuAccess::allowsMenu($user, 'tim1_schedules')
                    || MenuAccess::allowsMenu($user, 'tim1_schedule_approvals'),
                403
            );
            if ($isStaff) {
                $row = DB::table('employee_work_schedules')->where('id', $id)->first();
                $owns = $row && (
                    (int) $row->requested_by === (int) $user->id
                    || ($empId > 0 && (int) $row->employee_id === $empId)
                );
                abort_unless($owns, 403);
            }

            return;
        }

        if (in_array($module, ['system_design', 'system_designs'], true)) {
            abort_unless(MenuAccess::allowsMenu($user, 'system_design'), 403);
            $design = SystemDesign::find($id);
            abort_unless($design && $design->isAccessibleBy($user), 403);

            return;
        }

        if ($module === 'payrolls') {
            abort_unless(MenuAccess::allowsMenu($user, 'tim1_payroll'), 403);
            if ($isStaff) {
                $row = DB::table('payrolls')->where('id', $id)->first();
                abort_unless($row && $empId > 0 && (int) $row->employee_id === $empId, 403);
            }

            return;
        }

        if (is_array(config("simlji.$module"))) {
            abort_unless(MenuAccess::allowsMenu($user, $module), 403);
            if ($isStaff) {
                if (in_array($module, ['attendances', 'activities'], true)) {
                    $table = (string) config("simlji.$module.table");
                    $row = DB::table($table)->where('id', $id)->first();
                    abort_unless($row && $empId > 0 && (int) $row->employee_id === $empId, 403);
                } elseif ($module === 'employees') {
                    abort_unless($empId > 0 && $id === $empId, 403);
                }
            }

            return;
        }

        abort(403, 'Modul riwayat tidak dikenali.');
    }
}
