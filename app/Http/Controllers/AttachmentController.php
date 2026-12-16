<?php

namespace App\Http\Controllers;

use App\Support\MenuAccess;
use App\Support\UploadLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    private const TYPE_MAP = [
        'orders' => ['module' => 'orders', 'table' => 'orders'],
        'order' => ['module' => 'orders', 'table' => 'orders'],
        'contracts' => ['module' => 'contracts', 'table' => 'contracts'],
        'contract' => ['module' => 'contracts', 'table' => 'contracts'],
        'kontrak' => ['module' => 'contracts', 'table' => 'contracts'],
        'partners' => ['module' => 'partners', 'table' => 'partners'],
        'partner' => ['module' => 'partners', 'table' => 'partners'],
        'invoices' => ['module' => 'invoices', 'table' => 'invoices'],
        'letters' => ['module' => 'letters', 'table' => 'letters'],
        'letter' => ['module' => 'letters', 'table' => 'letters'],
        'proposals' => ['module' => 'proposals', 'table' => 'proposals'],
        'proposal' => ['module' => 'proposals', 'table' => 'proposals'],
    ];

    /** @return array{module: string, table: string} */
    private function resolveType(string $type): array
    {
        abort_unless(isset(self::TYPE_MAP[$type]), 404);

        return self::TYPE_MAP[$type];
    }

    private function authorizeModuleAction(string $module, string $operation): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        if ($operation === 'download') {
            abort_unless(MenuAccess::allowsAction($user, $module, 'download'), 403);

            return;
        }

        if ($operation === 'store') {
            abort_unless(
                MenuAccess::allowsMenu($user, $module)
                    && (MenuAccess::allowsAction($user, $module, 'create') || MenuAccess::allowsAction($user, $module, 'update')),
                403
            );

            return;
        }

        abort_unless(
            MenuAccess::allowsMenu($user, $module)
                && (MenuAccess::allowsAction($user, $module, 'update') || MenuAccess::allowsAction($user, $module, 'delete')),
            403
        );
    }

    public function store(Request $request, string $type, int $id)
    {
        $meta = $this->resolveType($type);
        $this->authorizeModuleAction($meta['module'], 'store');
        abort_unless(DB::table($meta['table'])->where('id', $id)->exists(), 404);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:' . UploadLimits::maxKb('documents')],
            'category' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $file = $request->file('file');
        $path = $file->store('attachments/' . $type . '/' . $id, 'local'); // privat

        DB::table('attachments')->insert([
            'attachable_type' => $type,
            'attachable_id' => $id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => auth()->id(),
            'category' => $validated['category'] ?? null,
            'note' => $validated['note'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Lampiran diunggah.');
    }

    public function download(int $attachment)
    {
        $row = DB::table('attachments')->where('id', $attachment)->first();
        abort_unless($row, 404);

        $meta = $this->resolveType((string) $row->attachable_type);
        $this->authorizeModuleAction($meta['module'], 'download');

        abort_unless(Storage::disk($row->disk ?: 'local')->exists($row->path), 404);

        return Storage::disk($row->disk ?: 'local')->download($row->path, $row->original_name ?: basename($row->path));
    }

    public function destroy(int $attachment)
    {
        $row = DB::table('attachments')->where('id', $attachment)->first();
        abort_unless($row, 404);

        $meta = $this->resolveType((string) $row->attachable_type);
        $this->authorizeModuleAction($meta['module'], 'destroy');

        Storage::disk($row->disk ?: 'local')->delete($row->path);
        DB::table('attachments')->where('id', $attachment)->delete();

        return back()->with('success', 'Lampiran dihapus.');
    }
}
