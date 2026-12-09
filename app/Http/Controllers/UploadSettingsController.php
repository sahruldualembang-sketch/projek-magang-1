<?php

namespace App\Http\Controllers;

use App\Support\UploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UploadSettingsController extends Controller
{
    public function edit(): View
    {
        abort_unless(auth()->user()?->hasRole(['super_admin']), 403);

        return view('settings.upload', [
            'limits' => UploadLimits::allMb(),
            'defaults' => UploadLimits::defaults(),
            'phpLimits' => UploadLimits::phpIniLimits(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(['super_admin']), 403);

        $min = UploadLimits::MIN_MB;
        $max = UploadLimits::MAX_MB;

        $validated = $request->validate([
            'upload_max_mb_letters' => ['required', 'integer', "min:{$min}", "max:{$max}"],
            'upload_max_mb_documents' => ['required', 'integer', "min:{$min}", "max:{$max}"],
            'upload_max_mb_visit_photo' => ['required', 'integer', "min:{$min}", "max:{$max}"],
            'upload_max_mb_system_design' => ['required', 'integer', "min:{$min}", "max:{$max}"],
        ]);

        $before = UploadLimits::allMb();
        $after = array_map('intval', $validated);

        UploadLimits::save($after);

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()->id,
            'module' => 'upload_settings',
            'action' => 'updated',
            'record_id' => 1,
            'before_data' => json_encode($before),
            'after_data' => json_encode($after),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('settings.upload')
            ->with('success', 'Pengaturan batas ukuran upload file berhasil disimpan.');
    }
}
