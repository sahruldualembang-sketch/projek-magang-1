<?php

namespace App\Http\Controllers;

use App\Support\CodePrefixes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CodeSettingsController extends Controller
{
    public function edit(): View
    {
        abort_unless(auth()->user()?->hasRole(['super_admin']), 403);

        return view('settings.codes', [
            'catalog' => CodePrefixes::catalog(),
            'prefixes' => CodePrefixes::all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(['super_admin']), 403);

        $catalog = CodePrefixes::catalog();
        $normalizedInput = [];
        $rules = [];
        $messages = [];

        foreach ($catalog as $module => $meta) {
            $key = $meta['key'];
            if ($request->has($key)) {
                $normalizedInput[$key] = strtoupper(trim((string) $request->input($key)));
            }

            if (in_array($module, ['invoices', 'receipts'], true)) {
                $rules[$key] = ['required', 'string', 'max:60', 'regex:' . CodePrefixes::CUSTOM_FORMAT_PATTERN];
                $messages["{$key}.regex"] = "{$meta['label']}: hanya boleh huruf, angka, /, -, atau placeholder {NO} {ROMAWI} {BULAN} {TAHUN}.";
            } else {
                $rules[$key] = ['required', 'string', 'max:12', 'regex:' . CodePrefixes::PATTERN];
                $messages["{$key}.regex"] = "{$meta['label']}: awalan hanya boleh huruf & angka (1–12 karakter), tanpa spasi atau tanda hubung.";
            }
            $messages["{$key}.required"] = "{$meta['label']}: awalan kode wajib diisi.";
        }

        if ($normalizedInput !== []) {
            $request->merge($normalizedInput);
        }

        $validated = $request->validate($rules, $messages);

        $before = CodePrefixes::all();
        $after = array_map(fn ($v) => strtoupper(trim((string) $v)), $validated);

        CodePrefixes::save($after);

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()->id,
            'module' => 'code_settings',
            'action' => 'updated',
            'record_id' => 1,
            'before_data' => json_encode($before),
            'after_data' => json_encode($after),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('settings.codes')
            ->with('success', 'Pengaturan awalan format kode otomatis berhasil disimpan.');
    }
}
