<?php

namespace App\Http\Controllers;

use App\Support\DocumentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentSettingsController extends Controller
{
    public function edit(): View
    {
        abort_unless(auth()->user()?->hasRole(['super_admin']), 403);

        return view('settings.documents', [
            'settings' => DocumentSettings::all(),
            'defaults' => DocumentSettings::defaults(),
            'assets' => [
                'logo' => DocumentSettings::assetUrl('logo'),
                'signature' => DocumentSettings::assetUrl('signature'),
                'stamp' => DocumentSettings::assetUrl('stamp'),
                'qris' => DocumentSettings::assetUrl('qris'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(['super_admin']), 403);

        $validated = $request->validate([
            'doc_app_name' => ['required', 'string', 'max:40'],
            'doc_app_subtitle' => ['required', 'string', 'max:100'],
            'doc_company_name' => ['required', 'string', 'max:120'],
            'doc_company_tagline' => ['required', 'string', 'max:180'],
            'doc_company_address' => ['required', 'string', 'max:250'],
            'doc_company_phone' => ['required', 'string', 'max:40'],
            'doc_company_email' => ['required', 'email', 'max:120'],
            'doc_company_website' => ['required', 'string', 'max:120'],
            'doc_footer_slogan' => ['required', 'string', 'max:150'],
            'doc_bank_name' => ['required', 'string', 'max:60'],
            'doc_bank_account_number' => ['required', 'string', 'max:60'],
            'doc_bank_account_holder' => ['required', 'string', 'max:120'],
            'doc_qris_enabled' => ['required', 'in:0,1'],
            'doc_qris_note' => ['required', 'string', 'max:150'],
            'doc_sign_city' => ['required', 'string', 'max:80'],
            'doc_sign_title' => ['required', 'string', 'max:80'],
            'doc_sign_name' => ['nullable', 'string', 'max:120'],
            'doc_stamp_code' => ['required', 'string', 'max:10'],
            'doc_stamp_location' => ['required', 'string', 'max:40'],
            'doc_signature_mode' => ['required', Rule::in(DocumentSettings::SIGNATURE_MODES)],
            'doc_invoice_title' => ['required', 'string', 'max:40'],
            'doc_invoice_subtitle' => ['required', 'string', 'max:80'],
            'doc_receipt_title' => ['required', 'string', 'max:60'],
            'doc_invoice_due_days' => ['required', 'integer', 'min:0', 'max:365'],
            'doc_default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'doc_invoice_notes' => ['required', 'string', 'max:1500'],
            'doc_receipt_thank_you' => ['required', 'string', 'max:200'],
            'logo_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'signature_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'stamp_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'qris_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_signature' => ['nullable', 'boolean'],
            'remove_stamp' => ['nullable', 'boolean'],
            'remove_qris' => ['nullable', 'boolean'],
        ]);

        $before = DocumentSettings::all();

        $textKeys = array_filter(
            array_keys(DocumentSettings::defaults()),
            fn (string $key): bool => ! in_array($key, array_values(DocumentSettings::ASSET_KEYS), true)
        );

        $afterText = [];
        foreach ($textKeys as $key) {
            $afterText[$key] = trim((string) ($validated[$key] ?? ''));
        }
        $afterText['doc_stamp_location'] = strtoupper($afterText['doc_stamp_location']);
        $afterText['doc_stamp_code'] = strtoupper($afterText['doc_stamp_code']);
        $afterText['doc_invoice_due_days'] = (string) ((int) $validated['doc_invoice_due_days']);
        $afterText['doc_default_tax_rate'] = rtrim(rtrim(number_format((float) $validated['doc_default_tax_rate'], 2, '.', ''), '0'), '.') ?: '0';

        DocumentSettings::save($afterText);

        foreach (array_keys(DocumentSettings::ASSET_KEYS) as $kind) {
            if ($request->boolean("remove_{$kind}")) {
                DocumentSettings::removeUpload($kind);
            }
            if ($request->hasFile("{$kind}_file")) {
                DocumentSettings::saveUpload($kind, $request->file("{$kind}_file"));
            }
        }

        $after = DocumentSettings::all();

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()->id,
            'module' => 'document_settings',
            'action' => 'updated',
            'record_id' => 1,
            'before_data' => json_encode($before),
            'after_data' => json_encode($after),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('settings.documents')
            ->with('success', 'Pengaturan identitas perusahaan, TTD/stempel, logo, QRIS, dan dokumen berhasil disimpan.');
    }

    public function showAsset(string $kind): BinaryFileResponse
    {
        abort_unless(isset(DocumentSettings::ASSET_KEYS[$kind]), 404);
        abort_if($kind !== 'logo' && ! auth()->check(), 403);

        $path = DocumentSettings::get(DocumentSettings::ASSET_KEYS[$kind]);
        abort_unless($path !== '' && Storage::disk('local')->exists($path), 404);

        $mime = Storage::disk('local')->mimeType($path) ?: 'application/octet-stream';
        abort_unless(in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $kind === 'logo' ? 'public, max-age=3600' : 'private, max-age=3600',
        ]);
    }
}
