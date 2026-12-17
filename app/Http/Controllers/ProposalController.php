<?php

namespace App\Http\Controllers;

use App\Support\DocumentSettings;
use App\Support\MenuAccess;
use App\Support\UploadLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProposalController extends Controller
{
    public const STATUSES = [
        'Draft',
        'Review',
        'Disetujui',
        'Terkirim',
        'Negosiasi',
        'Menang',
        'Kalah',
        'Batal',
    ];

    public const TYPES = ['Draft Proposal', 'Proposal Fix'];

    public const SERVICE_TYPES = [
        'Aplikasi Pemerintah Daerah',
        'Website & Portal',
        'Aplikasi Web / Mobile Custom',
        'Pengadaan Perangkat IT',
        'Maintenance & Dukungan Teknis',
        'Lainnya',
    ];

    /** @return array<string, array<string, string>> */
    public static function templates(): array
    {
        return [
            'pemda' => [
                'label' => 'Aplikasi Pemerintah Daerah',
                'service_type' => 'Aplikasi Pemerintah Daerah',
                'background' => 'Dalam rangka mendukung transformasi digital tata kelola pemerintahan yang cepat, transparan, dan terintegrasi, dibutuhkan sistem informasi yang andal dan mudah digunakan oleh seluruh unit kerja.',
                'objective' => 'Menyediakan sistem informasi berbasis web yang terintegrasi untuk mempercepat pelayanan, pelaporan, serta pengawasan data secara real-time.',
                'scope' => 'Analisis kebutuhan, perancangan UI/UX dan basis data, pengembangan modul utama, pengujian (UAT), instalasi server, serta pelatihan admin dan operator.',
                'features' => "- Manajemen pengguna & hak akses bertingkat\n- Dashboard ringkasan & statistik real-time\n- Input & verifikasi data operasional\n- Cetak laporan resmi (PDF/Excel) & log audit",
                'methodology' => 'Pengembangan dilakukan secara bertahap (Agile/Iteratif) dengan evaluasi rutin bersama tim teknis instansi di setiap akhir fase.',
                'timeline' => 'Minggu 1-2: Analisis & Desain | Minggu 3-6: Pengembangan | Minggu 7: UAT & Revisi | Minggu 8: Deployment & Pelatihan.',
                'team_info' => '1 Project Manager, 1 UI/UX Designer, 2 Fullstack Developer, 1 QA & Trainer.',
                'warranty' => 'Garansi perbaikan bug selama 3 bulan setelah serah terima (BAST) serta pendampingan teknis operasional.',
                'closing' => 'Demikian proposal penawaran ini kami sampaikan. Besar harapan kami untuk dapat bekerja sama dalam mewujudkan sistem yang optimal.',
                'payment_terms' => 'Termin 1: DP 30% | Termin 2: UAT 40% | Pelunasan: BAST 30%',
            ],
            'website' => [
                'label' => 'Website & Portal Perusahaan',
                'service_type' => 'Website & Portal',
                'background' => 'Kehadiran digital melalui website resmi sangat penting untuk meningkatkan kredibilitas perusahaan, memudahkan informasi layanan, dan menjangkau calon klien lebih luas.',
                'objective' => 'Membangun website resmi yang modern, responsif di desktop maupun ponsel, cepat diakses, dan mudah dikelola mandiri.',
                'scope' => 'Desain antarmuka, halaman profil, katalog layanan/produk, formulir kontak, panel admin CMS, optimasi SEO dasar, dan konfigurasi domain/SSL.',
                'features' => "- Desain responsif (Mobile & Desktop)\n- Panel Admin CMS untuk kelola artikel & layanan\n- Formulir kontak & integrasi WhatsApp\n- Optimasi kecepatan & keamanan SSL",
                'methodology' => 'Desain mockup disepakati terlebih dahulu sebelum implementasi kode dan migrasi konten.',
                'timeline' => 'Minggu 1: Mockup & Konten | Minggu 2-3: Pengembangan & CMS | Minggu 4: Uji coba & Go-Live.',
                'team_info' => '1 UI/UX Designer, 1 Web Developer, 1 QA.',
                'warranty' => 'Garansi pemeliharaan dan perbaikan teknis selama 2 bulan setelah Go-Live.',
                'closing' => 'Terima kasih atas perhatian dan kepercayaannya. Kami siap membantu menyukseskan pengembangan website Anda.',
                'payment_terms' => 'DP 50% di awal, Pelunasan 50% setelah website live.',
            ],
            'hardware' => [
                'label' => 'Pengadaan Perangkat IT',
                'service_type' => 'Pengadaan Perangkat IT',
                'background' => 'Untuk menunjang kelancaran operasional dan keandalan infrastruktur kerja, diperlukan pengadaan perangkat keras dan jaringan sesuai spesifikasi standar.',
                'objective' => 'Menyediakan perangkat IT resmi bergaransi lengkap dengan instalasi, pengujian fungsi, dan serah terima.',
                'scope' => 'Pengadaan unit perangkat sesuai rincian, pengiriman ke lokasi, instalasi dasar, pengujian nyala, dan serah terima berita acara.',
                'features' => "- Unit baru & segel resmi\n- Kartu garansi distributor resmi\n- Instalasi & uji fungsi di lokasi",
                'methodology' => 'Verifikasi stok, pengiriman terjadwal, instalasi, serta uji terima bersama pihak penerima.',
                'timeline' => 'Hari 1-3: Pengadaan & QC | Hari 4-5: Pengiriman, Instalasi & BAST.',
                'team_info' => '1 Koordinator Pengadaan, 2 Teknisi Lapangan.',
                'warranty' => 'Garansi resmi distributor/pabrikan sesuai masing-masing perangkat (1-3 tahun).',
                'closing' => 'Besar harapan kami penawaran pengadaan perangkat ini dapat memenuhi kebutuhan perusahaan/instansi Anda.',
                'payment_terms' => 'DP 50% saat PO diterbitkan, Pelunasan 50% saat BAST.',
            ],
            'custom' => [
                'label' => 'Sistem Aplikasi Custom',
                'service_type' => 'Aplikasi Web / Mobile Custom',
                'background' => 'Setiap perusahaan memiliki alur bisnis unik yang membutuhkan sistem khusus agar pencatatan, operasional, dan pelaporan berjalan efisien tanpa proses manual berulang.',
                'objective' => 'Merancang dan membangun aplikasi khusus yang disesuaikan 100% dengan kebutuhan operasional perusahaan.',
                'scope' => 'Pemetaan alur bisnis, pengembangan backend & frontend, integrasi modul, pengujian menyeluruh, dokumentasi, dan pelatihan pengguna.',
                'features' => "- Alur kerja sesuai SOP perusahaan\n- Manajemen peran & hak akses\n- Laporan & ekspor data otomatis",
                'methodology' => 'Pengembangan iteratif dengan demo berkala setiap akhir sprint.',
                'timeline' => 'Disesuaikan dengan cakupan modul yang disepakati.',
                'team_info' => 'Tim Engineering & QA terdedikasi.',
                'warranty' => 'Garansi perbaikan bug selama 3 bulan pasca serah terima.',
                'closing' => 'Kami siap berdiskusi lebih lanjut untuk menyesuaikan spesifikasi teknis dan anggaran terbaik bagi Anda.',
                'payment_terms' => 'DP 30%, Termin Progress 40%, Pelunasan 30% setelah selesai.',
            ],
        ];
    }

    public function index(Request $r): View
    {
        $user = auth()->user();
        abort_unless(MenuAccess::allowsMenu($user, 'proposals'), 403);

        $type = in_array($r->query('proposal_type'), self::TYPES, true) ? (string) $r->query('proposal_type') : '';
        $status = in_array($r->query('status'), self::STATUSES, true) ? (string) $r->query('status') : '';
        $clientId = $r->filled('client_id') ? (int) $r->query('client_id') : null;
        $authorId = $r->filled('author_id') ? (int) $r->query('author_id') : null;
        $year = $r->filled('year') ? (int) $r->query('year') : null;
        $showArchived = $r->boolean('archived');
        $q = trim((string) $r->query('q', ''));

        $baseQuery = DB::table('proposals')->where('is_archived', $showArchived);

        $rows = (clone $baseQuery)
            ->leftJoin('clients', 'clients.id', '=', 'proposals.client_id')
            ->leftJoin('users as authors', 'authors.id', '=', 'proposals.author_id')
            ->select(
                'proposals.*',
                'clients.company_name as client_company',
                'authors.name as author_name'
            )
            ->when($type !== '', fn ($qry) => $qry->where('proposals.proposal_type', $type))
            ->when($status !== '', fn ($qry) => $qry->where('proposals.status', $status))
            ->when($clientId, fn ($qry) => $qry->where('proposals.client_id', $clientId))
            ->when($authorId, fn ($qry) => $qry->where('proposals.author_id', $authorId))
            ->when($year, fn ($qry) => $qry->whereYear('proposals.proposal_date', $year))
            ->when($q !== '', function ($qry) use ($q): void {
                $like = '%' . $q . '%';
                $qry->where(function ($sub) use ($like): void {
                    $sub->where('proposals.proposal_number', 'like', $like)
                        ->orWhere('proposals.title', 'like', $like)
                        ->orWhere('proposals.prospect_name', 'like', $like)
                        ->orWhere('proposals.service_type', 'like', $like)
                        ->orWhere('clients.company_name', 'like', $like);
                });
            })
            ->orderByDesc('proposals.proposal_date')
            ->orderByDesc('proposals.id')
            ->paginate(15)
            ->withQueryString();

        // Ringkasan statistik (laporan ringkas)
        $allActive = DB::table('proposals')->where('is_archived', false)->get(['status', 'total_amount']);
        $totalCount = $allActive->count();
        $wonCount = $allActive->where('status', 'Menang')->count();
        $decidedCount = $allActive->whereIn('status', ['Menang', 'Kalah'])->count();
        $winRate = $decidedCount > 0 ? round(($wonCount / $decidedCount) * 100, 1) : ($totalCount > 0 ? round(($wonCount / $totalCount) * 100, 1) : 0.0);
        $summary = [
            'total' => $totalCount,
            'won' => $wonCount,
            'win_rate' => $winRate,
            'total_value' => (float) $allActive->whereNotIn('status', ['Kalah', 'Batal'])->sum('total_amount'),
            'by_status' => $allActive->groupBy('status')->map->count()->all(),
        ];

        $clients = DB::table('clients')->orderBy('company_name')->pluck('company_name', 'id');
        $authors = DB::table('users')->where('is_active', true)->orderBy('name')->pluck('name', 'id');

        return view('proposals.index', [
            'rows' => $rows,
            'type' => $type,
            'status' => $status,
            'clientId' => $clientId,
            'authorId' => $authorId,
            'year' => $year,
            'showArchived' => $showArchived,
            'q' => $q,
            'summary' => $summary,
            'clients' => $clients,
            'authors' => $authors,
            'statuses' => self::STATUSES,
        ]);
    }

    public function create(Request $r): View
    {
        $this->ensureAction('create');
        $defaultType = in_array($r->query('proposal_type'), self::TYPES, true)
            ? (string) $r->query('proposal_type')
            : 'Draft Proposal';

        return view('proposals.form', [
            'proposal' => null,
            'items' => [],
            'defaultNumber' => app(ModuleController::class)->generateNumber('proposals'),
            'defaultType' => $defaultType,
            'clients' => DB::table('clients')->orderBy('company_name')->get(['id', 'company_name', 'contact_name', 'phone', 'email']),
            'products' => DB::table('products')->where('status', 'Aktif')->orderBy('name')->get(['id', 'product_code', 'name', 'unit', 'price']),
            'templates' => self::templates(),
            'statuses' => self::STATUSES,
            'serviceTypes' => self::SERVICE_TYPES,
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $this->ensureAction('create');
        $data = $this->validatedProposal($r, null);

        $id = DB::transaction(function () use ($data): int {
            $now = now();
            $proposalId = DB::table('proposals')->insertGetId($this->proposalColumns($data, true) + [
                'author_id' => auth()->id(),
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->syncItems($proposalId, $data['items']);
            $this->recordVersion($proposalId, 1, $data, 'Pembuatan awal proposal');

            return $proposalId;
        });

        $this->audit('created', $id, null, ['proposal_number' => $data['proposal_number'], 'title' => $data['title'], 'status' => $data['status']]);

        return redirect()->route('proposals.show', $id)
            ->with('success', 'Proposal ' . $data['proposal_number'] . ' berhasil disimpan.');
    }

    public function show(int $id): View
    {
        abort_unless(MenuAccess::allowsMenu(auth()->user(), 'proposals'), 403);

        $proposal = DB::table('proposals')
            ->leftJoin('clients', 'clients.id', '=', 'proposals.client_id')
            ->leftJoin('users as authors', 'authors.id', '=', 'proposals.author_id')
            ->leftJoin('users as approvers', 'approvers.id', '=', 'proposals.approved_by')
            ->select(
                'proposals.*',
                'clients.company_name as client_company',
                'authors.name as author_name',
                'approvers.name as approver_name'
            )
            ->where('proposals.id', $id)
            ->first();
        abort_unless($proposal, 404);

        $items = DB::table('proposal_items')->where('proposal_id', $id)->orderBy('id')->get();
        $versions = DB::table('proposal_versions')
            ->leftJoin('users', 'users.id', '=', 'proposal_versions.changed_by')
            ->select('proposal_versions.*', 'users.name as editor_name')
            ->where('proposal_id', $id)
            ->orderByDesc('version')
            ->get();

        $convertedOrder = $proposal->converted_order_id
            ? DB::table('orders')->where('id', $proposal->converted_order_id)->first(['id', 'order_number', 'status'])
            : null;

        return view('proposals.show', [
            'proposal' => $proposal,
            'items' => $items,
            'versions' => $versions,
            'convertedOrder' => $convertedOrder,
            'statuses' => self::STATUSES,
        ]);
    }

    public function edit(int $id): View
    {
        $this->ensureAction('update');
        $proposal = DB::table('proposals')->where('id', $id)->first();
        abort_unless($proposal, 404);

        return view('proposals.form', [
            'proposal' => $proposal,
            'items' => DB::table('proposal_items')->where('proposal_id', $id)->orderBy('id')->get(),
            'defaultNumber' => $proposal->proposal_number,
            'defaultType' => $proposal->proposal_type,
            'clients' => DB::table('clients')->orderBy('company_name')->get(['id', 'company_name', 'contact_name', 'phone', 'email']),
            'products' => DB::table('products')->where('status', 'Aktif')->orderBy('name')->get(['id', 'product_code', 'name', 'unit', 'price']),
            'templates' => self::templates(),
            'statuses' => self::STATUSES,
            'serviceTypes' => self::SERVICE_TYPES,
        ]);
    }

    public function update(Request $r, int $id): RedirectResponse
    {
        $this->ensureAction('update');
        $before = DB::table('proposals')->where('id', $id)->first();
        abort_unless($before, 404);

        $data = $this->validatedProposal($r, $id, $before);
        $nextVersion = ((int) ($before->version ?? 1)) + 1;

        DB::transaction(function () use ($id, $data, $nextVersion, $before): void {
            DB::table('proposals')->where('id', $id)->update($this->proposalColumns($data, false, $before) + [
                'version' => $nextVersion,
                'updated_at' => now(),
            ]);

            DB::table('proposal_items')->where('proposal_id', $id)->delete();
            $this->syncItems($id, $data['items']);
            $this->recordVersion($id, $nextVersion, $data, 'Pembaruan data proposal (v' . $nextVersion . ')');
        });

        $this->audit('updated', $id, ['version' => $before->version, 'status' => $before->status, 'title' => $before->title], ['version' => $nextVersion, 'status' => $data['status'], 'title' => $data['title']]);

        return redirect()->route('proposals.show', $id)
            ->with('success', 'Proposal diperbarui (versi v' . $nextVersion . ').');
    }

    public function duplicate(int $id): RedirectResponse
    {
        $this->ensureAction('create');
        $source = DB::table('proposals')->where('id', $id)->first();
        abort_unless($source, 404);
        $items = DB::table('proposal_items')->where('proposal_id', $id)->orderBy('id')->get();

        $newId = DB::transaction(function () use ($source, $items): int {
            $now = now();
            $newNumber = app(ModuleController::class)->generateNumber('proposals');
            $newProposalId = DB::table('proposals')->insertGetId([
                'proposal_number' => $newNumber,
                'proposal_type' => 'Draft Proposal',
                'title' => $source->title . ' (Salinan)',
                'service_type' => $source->service_type,
                'client_id' => $source->client_id,
                'prospect_name' => $source->prospect_name,
                'client_contact' => $source->client_contact,
                'proposal_date' => $now->toDateString(),
                'status' => 'Draft',
                'author_id' => auth()->id(),
                'template_key' => $source->template_key,
                'description' => $source->description,
                'background' => $source->background,
                'objective' => $source->objective,
                'scope' => $source->scope,
                'features' => $source->features,
                'methodology' => $source->methodology,
                'timeline' => $source->timeline,
                'team_info' => $source->team_info,
                'warranty' => $source->warranty,
                'closing' => $source->closing,
                'valid_until' => $source->valid_until,
                'payment_terms' => $source->payment_terms,
                'subtotal' => $source->subtotal,
                'discount_amount' => $source->discount_amount,
                'tax_rate' => $source->tax_rate,
                'tax_amount' => $source->tax_amount,
                'total_amount' => $source->total_amount,
                'version' => 1,
                'is_archived' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($items as $it) {
                DB::table('proposal_items')->insert([
                    'proposal_id' => $newProposalId,
                    'product_id' => $it->product_id,
                    'item_type' => $it->item_type,
                    'product_name' => $it->product_name,
                    'description' => $it->description,
                    'unit' => $it->unit,
                    'quantity' => $it->quantity,
                    'unit_price' => $it->unit_price,
                    'discount' => $it->discount,
                    'total' => $it->total,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $newProposalId;
        });

        $this->audit('duplicated', $newId, ['source_id' => $id], ['title' => $source->title . ' (Salinan)']);

        return redirect()->route('proposals.edit', $newId)
            ->with('success', 'Proposal berhasil diduplikasi sebagai Draft Proposal baru.');
    }

    public function transition(Request $r, int $id): RedirectResponse
    {
        $this->ensureAction('update');
        $proposal = DB::table('proposals')->where('id', $id)->first();
        abort_unless($proposal, 404);

        $validated = $r->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'revision_note' => ['nullable', 'string', 'max:1000'],
            'follow_up_date' => ['nullable', 'date'],
            'follow_up_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $newStatus = $validated['status'];
        if ($newStatus === 'Disetujui') {
            abort_unless(auth()->user()->hasRole(['super_admin', 'director', 'operations', 'finance']), 403);
        }

        $update = [
            'status' => $newStatus,
            'updated_at' => now(),
        ];

        if (array_key_exists('revision_note', $validated) && $validated['revision_note'] !== null) {
            $update['revision_note'] = $validated['revision_note'];
        }
        if (array_key_exists('follow_up_date', $validated)) {
            $update['follow_up_date'] = $validated['follow_up_date'] ?: null;
        }
        if (array_key_exists('follow_up_notes', $validated) && $validated['follow_up_notes'] !== null) {
            $update['follow_up_notes'] = $validated['follow_up_notes'];
        }
        if ($newStatus === 'Disetujui') {
            $update['approved_by'] = auth()->id();
            $update['approved_at'] = now();
        }
        if ($newStatus === 'Terkirim' && empty($proposal->sent_at)) {
            $update['sent_at'] = now();
        }

        DB::table('proposals')->where('id', $id)->update($update);
        $this->audit('status_changed', $id, ['status' => $proposal->status], ['status' => $newStatus, 'revision_note' => $validated['revision_note'] ?? null]);

        return back()->with('success', 'Status proposal diperbarui menjadi ' . $newStatus . '.');
    }

    public function promoteToFix(int $id): RedirectResponse
    {
        $this->ensureAction('update');
        $proposal = DB::table('proposals')->where('id', $id)->first();
        abort_unless($proposal, 404);

        DB::table('proposals')->where('id', $id)->update([
            'proposal_type' => 'Proposal Fix',
            'updated_at' => now(),
        ]);
        $this->audit('promoted_to_fix', $id, ['proposal_type' => $proposal->proposal_type], ['proposal_type' => 'Proposal Fix']);

        return back()->with('success', 'Proposal dipindahkan ke kategori Proposal Fix.');
    }

    public function convertToOrder(int $id): RedirectResponse
    {
        $this->ensureAction('update');
        abort_unless(MenuAccess::allowsAction(auth()->user(), 'orders', 'create'), 403);

        $proposal = DB::table('proposals')->where('id', $id)->first();
        abort_unless($proposal, 404);

        if ($proposal->converted_order_id) {
            return redirect()->route('modules.edit', ['orders', $proposal->converted_order_id])
                ->with('info', 'Proposal ini sudah dikonversi menjadi pesanan.');
        }

        $items = DB::table('proposal_items')->where('proposal_id', $id)->orderBy('id')->get();
        if ($items->isEmpty()) {
            return back()->with('error', 'Proposal belum memiliki rincian item harga untuk dijadikan Pesanan.');
        }

        $orderId = DB::transaction(function () use ($proposal, $items): int {
            $now = now();
            $moduleCtrl = app(ModuleController::class);
            $clientId = $proposal->client_id;

            if (! $clientId) {
                $clientName = trim((string) ($proposal->prospect_name ?: $proposal->title));
                $clientCode = 'KLN-' . strtoupper(substr(md5($clientName . $now->timestamp), 0, 6));
                $clientId = DB::table('clients')->insertGetId([
                    'client_code' => $clientCode,
                    'company_name' => $clientName,
                    'contact_name' => $proposal->client_contact ?: null,
                    'status' => 'Aktif',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $orderNumber = $moduleCtrl->generateNumber('orders');
            $qtyTotal = round((float) $items->sum('quantity'), 3);
            $subtotal = round((float) $proposal->subtotal, 2);
            $total = round((float) $proposal->total_amount, 2);
            $unitEffective = $qtyTotal > 0 ? round($subtotal / $qtyTotal, 2) : 0.0;

            $newOrderId = DB::table('orders')->insertGetId([
                'order_number' => $orderNumber,
                'client_id' => $clientId,
                'order_date' => $now->toDateString(),
                'description' => $proposal->title . ($proposal->description ? "\n" . $proposal->description : ''),
                'quantity' => $qtyTotal,
                'unit_price' => $unitEffective,
                'order_discount' => (float) $proposal->discount_amount,
                'tax_rate' => (float) $proposal->tax_rate,
                'tax_amount' => (float) $proposal->tax_amount,
                'additional_fee' => 0,
                'total_amount' => $total,
                'payment_scheme' => 'Kredit',
                'payment_terms' => $proposal->payment_terms,
                'status' => 'Disetujui',
                'progress' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($items as $it) {
                DB::table('order_items')->insert([
                    'order_id' => $newOrderId,
                    'product_id' => $it->product_id,
                    'item_type' => $it->item_type ?? 'Jasa',
                    'product_name' => $it->product_name,
                    'description' => $it->description,
                    'unit' => $it->unit,
                    'quantity' => $it->quantity,
                    'unit_price' => $it->unit_price,
                    'discount' => $it->discount,
                    'total' => $it->total,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('proposals')->where('id', $proposal->id)->update([
                'converted_order_id' => $newOrderId,
                'status' => 'Menang',
                'proposal_type' => 'Proposal Fix',
                'updated_at' => $now,
            ]);

            return $newOrderId;
        });

        $this->audit('converted_to_order', $id, ['status' => $proposal->status], ['order_id' => $orderId]);

        return redirect()->route('modules.edit', ['orders', $orderId])
            ->with('success', 'Pesanan berhasil dibuat dari Proposal.');
    }

    public function archive(int $id): RedirectResponse
    {
        $this->ensureAction('update');
        $proposal = DB::table('proposals')->where('id', $id)->first();
        abort_unless($proposal, 404);

        $next = ! (bool) $proposal->is_archived;
        DB::table('proposals')->where('id', $id)->update([
            'is_archived' => $next,
            'updated_at' => now(),
        ]);
        $this->audit($next ? 'archived' : 'restored', $id, ['is_archived' => ! $next], ['is_archived' => $next]);

        return back()->with('success', $next ? 'Proposal diarsipkan.' : 'Proposal dipulihkan dari arsip.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->ensureAction('delete');
        $proposal = DB::table('proposals')->where('id', $id)->first();
        abort_unless($proposal, 404);

        DB::table('proposals')->where('id', $id)->delete();
        if (! empty($proposal->file_path)) {
            Storage::disk('local')->delete($proposal->file_path);
        }
        $this->audit('deleted', $id, ['proposal_number' => $proposal->proposal_number, 'title' => $proposal->title], null);

        return redirect()->route('proposals.index')
            ->with('success', 'Proposal berhasil dihapus.');
    }

    public function print(int $id): View
    {
        abort_unless(MenuAccess::allowsMenu(auth()->user(), 'proposals'), 403);

        $proposal = DB::table('proposals')
            ->leftJoin('clients', 'clients.id', '=', 'proposals.client_id')
            ->leftJoin('users as authors', 'authors.id', '=', 'proposals.author_id')
            ->leftJoin('users as approvers', 'approvers.id', '=', 'proposals.approved_by')
            ->select(
                'proposals.*',
                'clients.company_name as client_company',
                'clients.address as client_address',
                'authors.name as author_name',
                'approvers.name as approver_name'
            )
            ->where('proposals.id', $id)
            ->first();
        abort_unless($proposal, 404);

        $items = DB::table('proposal_items')->where('proposal_id', $id)->orderBy('id')->get();
        $company = DocumentSettings::all();

        return view('proposals.print', [
            'proposal' => $proposal,
            'items' => $items,
            'company' => $company,
        ]);
    }

    private function ensureAction(string $action): void
    {
        $u = auth()->user();
        abort_unless(
            $u && $u->role !== 'staff' && MenuAccess::allowsMenu($u, 'proposals') && MenuAccess::allowsAction($u, 'proposals', $action),
            403
        );
    }

    /** @return array<string, mixed> */
    private function validatedProposal(Request $r, ?int $id, ?object $before = null): array
    {
        $maxKb = UploadLimits::maxKb('documents');

        $validated = $r->validate([
            'proposal_number' => ['nullable', 'string', 'max:100', Rule::unique('proposals', 'proposal_number')->ignore($id)],
            'proposal_type' => ['required', Rule::in(self::TYPES)],
            'title' => ['required', 'string', 'max:180'],
            'service_type' => ['nullable', 'string', 'max:120'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'prospect_name' => ['nullable', 'string', 'max:180'],
            'client_contact' => ['nullable', 'string', 'max:150'],
            'proposal_date' => ['required', 'date'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'template_key' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:2000'],
            'background' => ['nullable', 'string', 'max:5000'],
            'objective' => ['nullable', 'string', 'max:5000'],
            'scope' => ['nullable', 'string', 'max:5000'],
            'features' => ['nullable', 'string', 'max:5000'],
            'methodology' => ['nullable', 'string', 'max:5000'],
            'timeline' => ['nullable', 'string', 'max:5000'],
            'team_info' => ['nullable', 'string', 'max:3000'],
            'warranty' => ['nullable', 'string', 'max:3000'],
            'closing' => ['nullable', 'string', 'max:3000'],
            'valid_until' => ['nullable', 'date'],
            'payment_terms' => ['nullable', 'string', 'max:180'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'follow_up_date' => ['nullable', 'date'],
            'follow_up_notes' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:' . $maxKb],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['nullable', 'exists:products,id'],
            'items.*.product_name' => ['nullable', 'string', 'max:180'],
            'items.*.item_type' => ['nullable', Rule::in(['Produk', 'Jasa'])],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $validated['status'] = $validated['status'] ?? ($before->status ?? 'Draft');
        $products = DB::table('products')->get(['id', 'name', 'unit', 'price'])->keyBy('id');
        $items = collect($validated['items'] ?? [])
            ->map(function ($item) use ($products) {
                $productId = ! empty($item['product_id']) ? (int) $item['product_id'] : null;
                $product = $productId ? $products->get($productId) : null;
                $name = trim((string) ($item['product_name'] ?? ''));
                if ($name === '' && $product) {
                    $name = $product->name;
                }
                if ($name === '') {
                    return null;
                }

                $qty = max((float) ($item['quantity'] ?? 1), 0);
                $price = max((float) ($item['unit_price'] ?? ($product->price ?? 0)), 0);
                $discount = max((float) ($item['discount'] ?? 0), 0);
                $lineTotal = round(max(($qty * $price) - $discount, 0), 2);

                return [
                    'product_id' => $productId,
                    'item_type' => in_array($item['item_type'] ?? 'Jasa', ['Produk', 'Jasa'], true) ? ($item['item_type'] ?? 'Jasa') : 'Jasa',
                    'product_name' => $name,
                    'description' => $item['description'] ?? null,
                    'unit' => ($item['unit'] ?? '') !== '' ? $item['unit'] : ($product->unit ?? 'Paket'),
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'discount' => $discount,
                    'total' => $lineTotal,
                ];
            })
            ->filter()
            ->values();

        $subtotal = round((float) $items->sum('total'), 2);
        $discountAmount = round(max((float) ($validated['discount_amount'] ?? 0), 0), 2);
        $taxRate = round(max((float) ($validated['tax_rate'] ?? 0), 0), 2);
        $taxable = max($subtotal - $discountAmount, 0);
        $taxAmount = round($taxable * $taxRate / 100, 2);
        $totalAmount = round($taxable + $taxAmount, 2);

        $number = trim((string) ($validated['proposal_number'] ?? ''));
        if ($number === '') {
            $number = $before->proposal_number ?? app(ModuleController::class)->generateNumber('proposals');
        }

        $fileData = [];
        if ($r->hasFile('attachment')) {
            $file = $r->file('attachment');
            $fileData = [
                'file_path' => $file->store('proposals', 'local'),
                'file_name' => $file->getClientOriginalName(),
                'file_mime' => $file->getClientMimeType(),
                'file_size' => $file->getSize(),
            ];
            if ($before && ! empty($before->file_path)) {
                Storage::disk('local')->delete($before->file_path);
            }
        }

        return [
            'proposal_number' => $number,
            'proposal_type' => $validated['proposal_type'],
            'title' => $validated['title'],
            'service_type' => $validated['service_type'] ?? null,
            'client_id' => ! empty($validated['client_id']) ? (int) $validated['client_id'] : null,
            'prospect_name' => $validated['prospect_name'] ?? null,
            'client_contact' => $validated['client_contact'] ?? null,
            'proposal_date' => $validated['proposal_date'],
            'status' => $validated['status'],
            'template_key' => $validated['template_key'] ?? null,
            'description' => $validated['description'] ?? null,
            'background' => $validated['background'] ?? null,
            'objective' => $validated['objective'] ?? null,
            'scope' => $validated['scope'] ?? null,
            'features' => $validated['features'] ?? null,
            'methodology' => $validated['methodology'] ?? null,
            'timeline' => $validated['timeline'] ?? null,
            'team_info' => $validated['team_info'] ?? null,
            'warranty' => $validated['warranty'] ?? null,
            'closing' => $validated['closing'] ?? null,
            'valid_until' => $validated['valid_until'] ?? null,
            'payment_terms' => $validated['payment_terms'] ?? null,
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'follow_up_date' => $validated['follow_up_date'] ?? null,
            'follow_up_notes' => $validated['follow_up_notes'] ?? null,
            'items' => $items->all(),
        ] + $fileData;
    }

    /** @return array<string, mixed> */
    private function proposalColumns(array $data, bool $isCreate, ?object $before = null): array
    {
        $cols = $data;
        unset($cols['items']);
        if ($isCreate && ($cols['status'] ?? '') === 'Disetujui') {
            $cols['approved_by'] = auth()->id();
            $cols['approved_at'] = now();
        } elseif (! $isCreate && $before && ($before->status ?? '') !== 'Disetujui' && ($cols['status'] ?? '') === 'Disetujui') {
            $cols['approved_by'] = auth()->id();
            $cols['approved_at'] = now();
        }
        return $cols;
    }

    private function syncItems(int $proposalId, array $items): void
    {
        $now = now();
        foreach ($items as $it) {
            DB::table('proposal_items')->insert($it + [
                'proposal_id' => $proposalId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function recordVersion(int $proposalId, int $version, array $data, string $note): void
    {
        DB::table('proposal_versions')->insert([
            'proposal_id' => $proposalId,
            'version' => $version,
            'snapshot' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'note' => $note,
            'changed_by' => auth()->id(),
            'created_at' => now(),
        ]);
    }

    private function audit(string $action, int $recordId, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'module' => 'proposals',
            'action' => $action,
            'record_id' => $recordId,
            'before_data' => $before ? json_encode($before, JSON_UNESCAPED_UNICODE) : null,
            'after_data' => $after ? json_encode($after, JSON_UNESCAPED_UNICODE) : null,
            'ip_address' => request()->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
