<?php

namespace App\Http\Controllers;

use App\Models\SystemDesign;
use App\Models\SystemDesignFile;
use App\Models\User;
use App\Support\MenuAccess;
use App\Support\UploadLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Menu Rancangan Sistem — PRD Modul Perancang Sistem (System Designer).
 *
 * Pusat kolaborasi proyek pesanan klien: spesifikasi perancangan,
 * desain UI/UX, dan arsip source code / backup, dengan isolasi hak
 * akses per proyek di sisi server (bukan sekadar menyembunyikan menu).
 *
 * Dokumentasi hidup rancangan sistem tetap tersedia di
 * halaman /rancangan-sistem/dokumentasi.
 */
class SystemDesignController extends Controller
{
    /** Batas unggah validasi: 500 MB sesuai target PRD. */
    private const MAX_UPLOAD_KB = 512000;

    private const DESIGN_EXTENSIONS = ['fig', 'pdf', 'zip', 'png', 'jpg', 'jpeg'];

    private const BACKUP_EXTENSIONS = ['zip', 'rar', 'gz'];

    // ------------------------------------------------------------------
    // Daftar & detail perancangan (Epic 1 & 2)
    // ------------------------------------------------------------------

    public function index()
    {
        $user = auth()->user();

        $designs = SystemDesign::visibleTo($user)
            ->with(['users:id,name', 'creator:id,name', 'order:id,order_number'])
            ->withCount(['designFiles', 'backupFiles'])
            ->latest('updated_at')
            ->get();

        $stats = [
            'total' => $designs->count(),
            'desain' => (int) $designs->sum('design_files_count'),
            'backup' => (int) $designs->sum('backup_files_count'),
        ];

        return view('system-design.index', compact('designs', 'stats'));
    }

    public function create()
    {
        $user = auth()->user();
        $canManage = true;
        $canOrders = MenuAccess::allowsMenu($user, 'orders');
        $users = User::with('employee:id,name')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'role', 'employee_id']);
        $orders = $canOrders
            ? DB::table('orders')->orderBy('order_number')->get(['id', 'order_number', 'description'])
            : collect();
        $selectedOrderId = $canOrders ? (request()->integer('order_id') ?: null) : null;

        return view('system-design.form', compact('users', 'orders', 'selectedOrderId', 'canManage', 'canOrders') + ['design' => null]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateDesign($request);
        $canOrders = MenuAccess::allowsMenu($request->user(), 'orders');

        $design = DB::transaction(function () use ($validated, $request, $canOrders): SystemDesign {
            $orderId = $canOrders ? ($validated['order_id'] ?? null) : null;
            $clientInfo = trim((string) ($validated['client_info'] ?? ''));
            if ($clientInfo === '' && $orderId !== null) {
                $clientInfo = $this->clientInfoFromOrder($orderId) ?? '';
            }

            $design = SystemDesign::create([
                'title' => $validated['title'],
                'client_info' => $clientInfo !== '' ? $clientInfo : null,
                'order_id' => $orderId,
                'modules' => $this->normalizeModules($validated['modules'] ?? []),
                'specifications' => $validated['specifications'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $design->users()->sync($this->normalizeAssignments($request, $design->created_by ? (int) $design->created_by : null));

            return $design;
        });

        $this->audit('created', $design->id, null, ['title' => $design->title]);

        return redirect()->route('system-design.show', $design)
            ->with('success', 'Perancangan "' . $design->title . '" berhasil dibuat.');
    }

    public function show(SystemDesign $design)
    {
        $this->authorizeDesign($design);

        $design->load([
            'users:id,name,email,role,employee_id',
            'users.employee:id,name',
            'creator:id,name',
            'order:id,order_number,client_id',
            'designFiles.uploader:id,name',
            'backupFiles.uploader:id,name',
        ]);

        $history = DB::table('audit_logs')
            ->where('module', 'system_design')
            ->where('record_id', $design->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $canManage = $this->canManage($design);

        return view('system-design.show', compact('design', 'history', 'canManage'));
    }

    public function edit(SystemDesign $design)
    {
        $this->authorizeDesign($design);

        $user = auth()->user();
        $canManage = $this->canManage($design);
        $canOrders = MenuAccess::allowsMenu($user, 'orders');

        $users = $canManage
            ? User::with('employee:id,name')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'role', 'employee_id'])
            : collect();
        $orders = $canOrders
            ? DB::table('orders')->orderBy('order_number')->get(['id', 'order_number', 'description'])
            : collect();
        $selectedOrderId = (int) $design->order_id;

        return view('system-design.form', compact('design', 'users', 'orders', 'selectedOrderId', 'canManage', 'canOrders'));
    }

    public function update(Request $request, SystemDesign $design)
    {
        $this->authorizeDesign($design);

        $validated = $this->validateDesign($request);
        $before = ['title' => $design->title, 'client_info' => $design->client_info];
        $canManage = $this->canManage($design);
        $canOrders = MenuAccess::allowsMenu($request->user(), 'orders');
        $accessChanged = null;

        DB::transaction(function () use ($validated, $request, $design, $canManage, $canOrders, &$accessChanged): void {
            $orderId = $canOrders ? ($validated['order_id'] ?? null) : $design->order_id;
            $clientInfo = trim((string) ($validated['client_info'] ?? ''));
            if ($clientInfo === '' && $canOrders && $orderId !== null) {
                $clientInfo = $this->clientInfoFromOrder($orderId) ?? '';
            }

            $design->update([
                'title' => $validated['title'],
                'client_info' => $clientInfo !== '' ? $clientInfo : null,
                'order_id' => $orderId,
                'modules' => $this->normalizeModules($validated['modules'] ?? []),
                'specifications' => $validated['specifications'] ?? null,
            ]);

            if ($canManage && $request->has('user_ids')) {
                $beforeUsers = $design->users()->pluck('users.id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
                $newUsers = $this->normalizeAssignments($request, $design->created_by ? (int) $design->created_by : null);
                sort($newUsers);
                $design->users()->sync($newUsers);
                if ($beforeUsers !== $newUsers) {
                    $accessChanged = ['before' => $beforeUsers, 'after' => $newUsers];
                }
            }
        });

        $this->audit('updated', $design->id, $before, ['title' => $design->title]);
        if ($accessChanged !== null) {
            $this->audit('access_updated', $design->id, ['user_ids' => $accessChanged['before']], ['user_ids' => $accessChanged['after']]);
        }

        return redirect()->route('system-design.show', $design)
            ->with('success', 'Perancangan berhasil diperbarui.');
    }

    public function destroy(SystemDesign $design)
    {
        $this->authorizeManage($design);

        $paths = $design->files()->whereNotNull('file_path')->pluck('file_path')->all();
        $title = $design->title;
        $designId = $design->id;

        DB::transaction(function () use ($design, $designId, $title, $paths): void {
            $design->delete();
            $this->audit('deleted', $designId, ['title' => $title], null);

            DB::afterCommit(function () use ($paths): void {
                foreach ($paths as $path) {
                    Storage::disk('local')->delete($path);
                }
            });
        });

        return redirect()->route('system-design.index')
            ->with('success', 'Perancangan "' . $title . '" berhasil dihapus.');
    }

    // ------------------------------------------------------------------
    // Pengaturan hak akses per proyek (Epic 1)
    // ------------------------------------------------------------------

    public function editAccess(SystemDesign $design)
    {
        $this->authorizeManage($design);

        $users = User::with('employee:id,name')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'role', 'employee_id']);
        $assignedIds = $design->users()->pluck('users.id')->all();

        return view('system-design.access', compact('design', 'users', 'assignedIds'));
    }

    public function updateAccess(Request $request, SystemDesign $design)
    {
        $this->authorizeManage($design);

        $validated = $request->validate([
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $before = $design->users()->pluck('users.id')->all();
        $userIds = array_values(array_unique(array_map('intval', $validated['user_ids'] ?? [])));
        // Pembuat selalu memiliki akses ke perancangannya sendiri.
        if ($design->created_by !== null && ! in_array((int) $design->created_by, $userIds, true)) {
            $userIds[] = (int) $design->created_by;
        }

        $design->users()->sync($userIds);

        $this->audit('access_updated', $design->id, ['user_ids' => $before], ['user_ids' => $userIds]);

        return redirect()->route('system-design.show', $design)
            ->with('success', 'Hak akses perancangan berhasil diperbarui.');
    }

    // ------------------------------------------------------------------
    // Unggah desain UI/UX (Epic 3) dan source code / backup (Epic 4)
    // ------------------------------------------------------------------

    public function storeDesign(Request $request, SystemDesign $design)
    {
        $this->authorizeDesign($design);

        $validated = $request->validate([
            'file' => ['nullable', 'file', 'max:' . UploadLimits::maxKb('system_design')],
            'external_url' => ['nullable', 'url:http,https', 'max:1000'],
        ]);

        $file = $this->storeAsset($request, $design, 'design', $validated, self::DESIGN_EXTENSIONS);

        $this->audit('design_uploaded', $design->id, null, [
            'file_id' => $file->id,
            'name' => $file->displayName(),
        ]);

        return back()->with('success', 'Desain UI/UX berhasil diunggah.');
    }

    public function storeBackup(Request $request, SystemDesign $design)
    {
        $this->authorizeDesign($design);

        $validated = $request->validate([
            'file' => ['nullable', 'file', 'max:' . UploadLimits::maxKb('system_design')],
            'external_url' => ['nullable', 'url:http,https', 'max:1000'],
            'version' => ['nullable', 'string', 'max:50'],
            'release_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $file = $this->storeAsset($request, $design, 'backup', $validated, self::BACKUP_EXTENSIONS, [
            'version' => $validated['version'] ?? null,
            'release_notes' => $validated['release_notes'] ?? null,
        ]);

        $this->audit('backup_uploaded', $design->id, null, [
            'file_id' => $file->id,
            'name' => $file->displayName(),
            'version' => $file->version,
        ]);

        return back()->with('success', 'Source code / backup berhasil diunggah.');
    }

    public function download(SystemDesignFile $file)
    {
        $this->authorizeDesign($file->design);

        if ($file->external_url && ! $file->file_path) {
            abort_unless($this->isSafeHttpUrl($file->external_url), 400, 'Tautan eksternal tidak valid.');

            return redirect()->away($file->external_url);
        }

        abort_unless($file->file_path && Storage::disk('local')->exists($file->file_path), 404);

        return Storage::disk('local')->download($file->file_path, $file->original_name ?: basename($file->file_path));
    }

    public function preview(SystemDesignFile $file)
    {
        $this->authorizeDesign($file->design);

        if ($file->external_url && ! $file->file_path) {
            abort_unless($this->isSafeHttpUrl($file->external_url), 400, 'Tautan eksternal tidak valid.');

            return redirect()->away($file->external_url);
        }

        abort_unless($file->file_path && Storage::disk('local')->exists($file->file_path), 404);

        if (! $file->isPreviewable()) {
            return $this->download($file);
        }

        $safeName = str_replace(["\r", "\n", '"'], '_', $file->original_name ?: basename($file->file_path));
        $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
        $mimeMap = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'pdf' => 'application/pdf',
        ];
        if (! isset($mimeMap[$ext])) {
            return $this->download($file);
        }

        return Storage::disk('local')->response(
            $file->file_path,
            $safeName,
            [
                'Content-Type' => $mimeMap[$ext],
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $safeName, preg_replace('/[^\x20-\x7E]/', '_', $safeName) ?: 'preview'),
                'Content-Security-Policy' => 'sandbox',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function destroyFile(SystemDesignFile $file)
    {
        $design = $file->design;
        $this->authorizeDesign($design);

        $user = auth()->user();
        abort_unless(
            $user->role === 'super_admin'
                || (int) $design->created_by === (int) $user->id
                || (int) $file->uploaded_by === (int) $user->id,
            403,
            'Hanya Super Admin, pembuat perancangan, atau pengunggah yang boleh menghapus file ini.'
        );

        $path = $file->file_path;
        $name = $file->displayName();
        $designId = $design->id;

        DB::transaction(function () use ($file, $designId, $name, $path): void {
            $file->delete();
            $this->audit('file_deleted', $designId, ['name' => $name], null);

            if ($path) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($path));
            }
        });

        return back()->with('success', 'File "' . $name . '" berhasil dihapus.');
    }

    // ------------------------------------------------------------------
    // Dokumentasi hidup rancangan sistem (halaman lama)
    // ------------------------------------------------------------------

    public function docs()
    {
        $user = auth()->user();
        abort_unless(
            MenuAccess::isSuper($user) || $user->hasRole(['director', 'operations']),
            403,
            'Anda tidak memiliki izin mengakses dokumentasi teknis sistem.'
        );
        $groups = MenuAccess::catalog();
        $modules = [];
        foreach (config('simlji', []) as $key => $definition) {
            if (! is_array($definition) || empty($definition['title'])) {
                continue;
            }
            $modules[] = [
                'key' => $key,
                'title' => $definition['title'],
                'table' => $definition['table'] ?? null,
                'roles' => $definition['roles'] ?? [],
                'workflow' => $definition['workflow'] ?? null,
            ];
        }

        $tables = [];
        try {
            $listing = method_exists(Schema::getFacadeRoot(), 'getTableListing')
                ? Schema::getTableListing()
                : [];
            foreach ($listing as $table) {
                $table = is_array($table) ? ($table['name'] ?? reset($table)) : $table;
                if (! is_string($table) || str_starts_with($table, 'sqlite_')) {
                    continue;
                }
                if (in_array($table, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'], true)) {
                    continue;
                }
                try {
                    $columns = Schema::getColumnListing($table);
                } catch (\Throwable) {
                    $columns = [];
                }
                $tables[$table] = $columns;
            }
        } catch (\Throwable) {
            $tables = [];
        }

        $routes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route): array => [
                'methods' => implode('|', array_diff($route->methods(), ['HEAD'])),
                'uri' => $route->uri(),
                'name' => $route->getName(),
            ])
            ->filter(fn (array $route): bool => $route['name'] !== null && preg_match(
                '/^(modules\.|reports\.|authorization\.|debts\.|activities\.|attendance\.|users\.|settings\.|profit-loss$|system-design\.|dashboard$)/',
                $route['name']
            ))
            ->sortBy('uri')
            ->values()
            ->all();

        $statusFlows = [
            'Penggajian' => [
                'alur' => 'Draft → (pengajuan) → Disetujui → Dibayar',
                'catatan' => 'Disetujui bukan berarti sudah dibayar. Persetujuan Direktur dilakukan pada modul Penggajian.',
            ],
            'Pesanan' => [
                'alur' => 'Pesanan Baru / Penawaran → Menunggu → Disetujui → Diproses → Selesai / Dibatalkan',
                'catatan' => 'Pesanan Baru: klien langsung memesan. Penawaran: kita mengajukan penawaran harga dulu ke calon klien. Progres pengerjaan 0–100% dicatat beserta riwayat perubahan status.',
            ],
            'Invoice' => [
                'alur' => 'Draft → Terkirim → Sebagian Dibayar → Lunas / Jatuh Tempo / Dibatalkan',
                'catatan' => 'Status Lunas dihitung dari transaksi pembayaran tercatat (tabel payments); Terbayar adalah label lama yang masih dikenali laporan.',
            ],
            'Pengeluaran' => [
                'alur' => 'Draft → Menunggu Persetujuan → Disetujui → Dibayar / Dibatalkan',
                'catatan' => 'Status persetujuan terpisah dari status pembayaran. Pengeluaran Diutang membuat catatan utang otomatis.',
            ],
            'Utang Uang' => [
                'alur' => 'Belum Dibayar → Dibayar Sebagian → Lunas / Jatuh Tempo / Dibatalkan',
                'catatan' => 'Setiap cicilan adalah baris pembayaran terpisah dan mengurangi sisa kewajiban.',
            ],
            'Utang Barang' => [
                'alur' => 'Penerimaan: Diterima / Sebagian / Dibatalkan; Pembayaran: Belum Dibayar → Dibayar Sebagian → Lunas / Jatuh Tempo / Dibatalkan',
                'catatan' => 'Status penerimaan barang terpisah dari status pembayaran.',
            ],
        ];

        $revisionHistory = [
            ['tanggal' => '2026-12-01', 'versi' => '1.0', 'pembuat' => 'Pengembang', 'perubahan' => 'Pengeluaran, kategori, utang uang/barang, pembayaran utang, audit dan pembatalan.', 'status' => 'Selesai diimplementasikan'],
            ['tanggal' => '2026-12-02', 'versi' => '1.1', 'pembuat' => 'Pengembang', 'perubahan' => 'Katalog otorisasi per akun, middleware backend, audit hak akses, Rancangan Sistem, Laporan Terpadu, Laporan Akhir, integrasi modul keuangan.', 'status' => 'Selesai diimplementasikan'],
            ['tanggal' => '2026-12-04', 'versi' => 'PRD 1.0', 'pembuat' => 'Modul Perancang Sistem', 'perubahan' => 'Perancangan proyek pesanan klien dengan hak akses per proyek, desain UI/UX, dan arsip source code / backup.', 'status' => 'Selesai diimplementasikan'],
        ];

        return view('system-design.docs', compact(
            'groups',
            'modules',
            'tables',
            'routes',
            'statusFlows',
            'revisionHistory'
        ));
    }

    // ------------------------------------------------------------------
    // Pembantu internal
    // ------------------------------------------------------------------

    /** 403 bila pengguna tidak memiliki akses ke perancangan ini. */
    private function authorizeDesign(SystemDesign $design): void
    {
        abort_unless(
            $design->isAccessibleBy(auth()->user()),
            403,
            'Anda tidak memiliki akses ke perancangan ini.'
        );
    }

    /** Hanya Super Admin atau pembuat perancangan yang boleh mengelola akses / menghapus. */
    private function canManage(SystemDesign $design): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->role === 'super_admin' || (int) $design->created_by === (int) $user->id);
    }

    private function authorizeManage(SystemDesign $design): void
    {
        abort_unless(
            $this->canManage($design),
            403,
            'Hanya Super Admin atau pembuat perancangan yang boleh melakukan tindakan ini.'
        );
    }

    /** Ambil informasi klien dari pesanan yang dipilih. */
    private function clientInfoFromOrder(?int $orderId): ?string
    {
        if (! $orderId) {
            return null;
        }

        $client = DB::table('clients')
            ->join('orders', 'orders.client_id', '=', 'clients.id')
            ->where('orders.id', $orderId)
            ->select('clients.company_name', 'clients.contact_name')
            ->first();

        if (! $client) {
            return null;
        }

        return trim(($client->company_name ?? '') . ($client->contact_name ? ' — ' . $client->contact_name : '')) ?: null;
    }

    private function validateDesign(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'order_id' => ['nullable', 'exists:orders,id'],
            'client_info' => ['nullable', 'string', 'max:1000'],
            'modules' => ['nullable', 'array'],
            // Nama boleh kosong per baris; baris kosong dibuang di
            // normalizeModules() agar form bisa menambah baris dinamis.
            'modules.*.name' => ['nullable', 'string', 'max:120'],
            'modules.*.description' => ['nullable', 'string', 'max:2000'],
            'specifications' => ['nullable', 'string', 'max:20000'],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);
    }

    /** Buang baris modul yang kosong dan normalisasi struktur. */
    private function normalizeModules(array $modules): array
    {
        $normalized = [];

        foreach ($modules as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $normalized[] = [
                'name' => $name,
                'description' => trim((string) ($row['description'] ?? '')),
            ];
        }

        return $normalized;
    }

    /** Daftar id pengguna yang ditugaskan; pembuat selalu ikut. */
    private function normalizeAssignments(Request $request, ?int $creatorId): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array) $request->input('user_ids', [])),
            fn (int $id): bool => $id > 0
        )));

        if ($creatorId !== null && $creatorId > 0 && ! in_array($creatorId, $ids, true)) {
            $ids[] = $creatorId;
        }

        return $ids;
    }

    private function isSafeHttpUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }

    /**
     * Simpan satu aset (desain atau backup). Wajib ada file ATAU tautan
     * eksternal; ekstensi file diperiksa manual karena .fig dan .tar.gz
     * tidak selalu dikenali aturan mimes bawaan.
     */
    private function storeAsset(Request $request, SystemDesign $design, string $kind, array $validated, array $allowedExtensions, array $extra = []): SystemDesignFile
    {
        $uploaded = $request->file('file');
        $externalUrl = $validated['external_url'] ?? null;

        if ($uploaded === null && blank($externalUrl)) {
            abort(422, 'Unggah file atau isi tautan eksternal.');
        }

        $data = [
            'system_design_id' => $design->id,
            'kind' => $kind,
            'external_url' => $externalUrl,
            'uploaded_by' => auth()->id(),
        ] + $extra;

        if ($uploaded !== null) {
            $extension = strtolower($uploaded->getClientOriginalExtension());
            $name = $uploaded->getClientOriginalName();

            // Arsip .tar.gz hanya diperbolehkan untuk cadangan/source code.
            $isTarGz = $kind === 'backup' && str_ends_with(strtolower($name), '.tar.gz');
            abort_unless(
                $isTarGz || in_array($extension, $allowedExtensions, true),
                422,
                'Ekstensi file tidak diizinkan. Yang diizinkan: ' . implode(', ', $allowedExtensions) . ($kind === 'backup' ? ' (atau .tar.gz)' : '') . '.'
            );

            $detectedMime = strtolower((string) $uploaded->getMimeType());
            $blockedMimes = [
                'text/html', 'application/xhtml+xml', 'image/svg+xml',
                'application/javascript', 'text/javascript',
                'application/x-httpd-php', 'text/x-php',
                'text/xml', 'application/xml',
            ];
            abort_if(in_array($detectedMime, $blockedMimes, true), 422, 'Tipe konten file tidak diizinkan.');

            $realPath = $uploaded->getRealPath();
            $head = $realPath && is_file($realPath) ? strtolower((string) file_get_contents($realPath, false, null, 0, 512)) : '';
            if (in_array($extension, ['png', 'jpg', 'jpeg', 'pdf'], true) && $head !== '') {
                abort_if(
                    str_contains($head, '<script') || str_contains($head, '<html') || str_contains($head, '<!doctype') || str_contains($head, '<svg') || str_contains($head, '<?php'),
                    422,
                    'Isi file tidak sesuai dengan ekstensi yang diizinkan.'
                );
            }

            $data['file_path'] = $uploaded->store('system-designs/' . $design->id, 'local');
            $data['original_name'] = $name;
            $data['mime'] = $uploaded->getMimeType();
            $data['size'] = $uploaded->getSize();
        }

        return SystemDesignFile::create($data);
    }

    private function audit(string $action, int $recordId, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'module' => 'system_design',
            'action' => $action,
            'record_id' => $recordId,
            'before_data' => $before === null ? null : json_encode($before),
            'after_data' => $after === null ? null : json_encode($after),
            'ip_address' => request()->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
