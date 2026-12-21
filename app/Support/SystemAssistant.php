<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Asisten Sistem ERP LJI (Lokal, Tanpa API Eksternal).
 *
 * Menjawab pertanyaan alur kerja dan mengambil data/lokasi menu secara
 * langsung dari basis data dengan tetap menegakkan MenuAccess dan isolasi
 * data peran staff.
 */
class SystemAssistant
{
    /** @return array{answer: string, items: array<int, string>, links: array<int, array{label: string, url: string}>} */
    public static function answer(User $user, string $question): array
    {
        $q = trim($question);
        $lower = mb_strtolower($q);

        // 1. Cari nomor kode/dokumen spesifik (mis. INV-2026-005, 001/INV/PT-LJI/XII/2026, ORD-2026-002, PAY-2026-004, KRY-..., PRP-..., ADM-...)
        if (preg_match('/\b(\d{3}\/INV\/[A-Z0-9-]+\/[IVX]+\/\d{4})\b/i', $q, $mInv)) {
            $found = self::lookupByCode($user, strtoupper($mInv[1]));
            if ($found !== null) {
                return $found;
            }
        }
        if (preg_match('/\b((?:DEMO-)?(?:INV|ORD|PAY|EXP|PRP|ADM|KON|KRY|MTR|PRD|UTG|UTU|UTB)-\d{4}-\d{1,5}(?:\/\d{4})?)\b/i', $q, $m)) {
            $found = self::lookupByCode($user, strtoupper($m[1]));
            if ($found !== null) {
                return $found;
            }
        }

        // 2. Cari berdasarkan nama Klien / Mitra / Karyawan yang disebut di pertanyaan
        $byName = self::lookupByEntityName($user, $lower);
        if ($byName !== null) {
            return $byName;
        }

        // 2. Pertanyaan lokasi menu ("di mana ...", "lihat ... di mana", "cari menu ...")
        if (preg_match('/\b(di\s*mana|dimana|letak|lokasi|menu\s+apa|akses\s+di)\b/u', $lower)) {
            $loc = self::locateMenu($user, $lower);
            if ($loc !== null) {
                return $loc;
            }
        }

        // 3. Pertanyaan alur kerja ("alur", "cara", "proses", "bagaimana", "kenapa tidak bisa hapus")
        if (preg_match('/\b(alur|cara|proses|workflow|tahap|bagaimana|kenapa|mengapa)\b/u', $lower)) {
            $flow = self::explainWorkflow($user, $lower);
            if ($flow !== null) {
                return $flow;
            }
        }

        // 4. Pertanyaan data live dari database
        $live = self::queryLiveData($user, $lower);
        if ($live !== null) {
            return $live;
        }

        // 5. Fallback: coba cocokkan lokasi menu atau alur meskipun tanpa kata kunci "dimana"/"alur"
        $loc = self::locateMenu($user, $lower);
        if ($loc !== null) {
            return $loc;
        }

        $flow = self::explainWorkflow($user, $lower);
        if ($flow !== null) {
            return $flow;
        }

        return [
            'answer' => 'Saya bisa membantu menjelaskan alur sistem, menunjukkan letak menu, atau mengecek data langsung dari database sesuai hak akses Anda.',
            'items' => [
                'Tanya alur: "Alur penggajian bagaimana?" atau "Alur pemesanan sampai invoice?"',
                'Tanya lokasi: "Di mana pembayaran masuk?" atau "Di mana atur TTD & stempel?"',
                'Tanya data live: "Berapa invoice belum lunas?", "Utang belum lunas?", atau sebutkan nomor seperti INV-2026-005.',
            ],
            'links' => [
                ['label' => 'Dashboard', 'url' => route('dashboard')],
                ['label' => 'Profil Saya', 'url' => route('profile.show')],
            ],
        ];
    }

    private static function lookupByCode(User $user, string $code): ?array
    {
        $prefix = str_contains($code, '/INV/')
            ? 'INV'
            : strtoupper(explode('-', str_replace('DEMO-', '', $code))[0] ?? '');

        if ($prefix === 'INV') {
            if (! MenuAccess::allowsMenu($user, 'invoices')) {
                return self::denied('Data Invoice');
            }
            $row = DB::table('invoices')->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
                ->where('invoices.invoice_number', $code)
                ->first(['invoices.*', 'clients.company_name']);
            if (! $row) {
                return ['answer' => "Invoice {$code} tidak ditemukan di database.", 'items' => [], 'links' => [['label' => 'Buka Data Invoice', 'url' => route('modules.index', 'invoices')]]];
            }
            $remaining = max((float) $row->total_amount - (float) $row->amount_paid, 0);

            return [
                'answer' => "Invoice {$row->invoice_number} ({$row->company_name}) berstatus {$row->status}.",
                'items' => [
                    'Total Tagihan: Rp ' . number_format((float) $row->total_amount, 0, ',', '.'),
                    'Sudah Dibayar: Rp ' . number_format((float) $row->amount_paid, 0, ',', '.'),
                    'Sisa Tagihan: Rp ' . number_format($remaining, 0, ',', '.'),
                ],
                'links' => [
                    ['label' => 'Detail Invoice', 'url' => route('invoices.detail', $row->id)],
                    ['label' => 'Riwayat Invoice', 'url' => route('modules.history', ['invoices', $row->id])],
                ],
            ];
        }

        if ($prefix === 'PAY') {
            if (! MenuAccess::allowsMenu($user, 'payments')) {
                return self::denied('Pembayaran Masuk');
            }
            $row = DB::table('payments')->leftJoin('invoices', 'invoices.id', '=', 'payments.invoice_id')
                ->where('payments.payment_number', $code)
                ->first(['payments.*', 'invoices.invoice_number']);
            if (! $row) {
                return ['answer' => "Pembayaran {$code} tidak ditemukan.", 'items' => [], 'links' => [['label' => 'Buka Pembayaran Masuk', 'url' => route('modules.index', 'payments')]]];
            }

            return [
                'answer' => "Pembayaran {$row->payment_number} untuk Invoice " . ($row->invoice_number ?? '—') . '.',
                'items' => [
                    'Nominal: Rp ' . number_format((float) $row->amount, 0, ',', '.'),
                    'Jenis / Metode: ' . ($row->payment_type ?? '—') . ' · ' . ($row->payment_method ?? '—'),
                    'Tanggal: ' . $row->payment_date,
                ],
                'links' => [
                    ['label' => 'Riwayat Pembayaran', 'url' => route('modules.history', ['payments', $row->id])],
                    ['label' => 'Daftar Pembayaran Masuk', 'url' => route('modules.index', 'payments')],
                ],
            ];
        }

        if ($prefix === 'ORD') {
            if (! MenuAccess::allowsMenu($user, 'orders')) {
                return self::denied('Pemesanan / Penjualan');
            }
            $row = DB::table('orders')->leftJoin('clients', 'clients.id', '=', 'orders.client_id')
                ->where('orders.order_number', $code)
                ->first(['orders.*', 'clients.company_name']);
            if (! $row) {
                return ['answer' => "Pesanan {$code} tidak ditemukan.", 'items' => [], 'links' => [['label' => 'Buka Pemesanan', 'url' => route('modules.index', 'orders')]]];
            }

            return [
                'answer' => "Pesanan {$row->order_number} ({$row->company_name}) berstatus {$row->status} ({$row->progress}%).",
                'items' => [
                    'Total: Rp ' . number_format((float) $row->total_amount, 0, ',', '.'),
                    'Tanggal Pesanan: ' . $row->order_date,
                ],
                'links' => [
                    ['label' => 'Riwayat Pesanan', 'url' => route('modules.history', ['orders', $row->id])],
                    ['label' => 'Daftar Pemesanan', 'url' => route('modules.index', 'orders')],
                ],
            ];
        }

        $map = [
            'KRY' => ['module' => 'employees', 'table' => 'employees', 'col' => 'employee_code', 'label' => 'Data Karyawan'],
            'EXP' => ['module' => 'expenses', 'table' => 'expenses', 'col' => 'expense_number', 'label' => 'Pengeluaran'],
            'PRP' => ['module' => 'proposals', 'table' => 'proposals', 'col' => 'proposal_number', 'label' => 'Proposal'],
            'ADM' => ['module' => 'administrative_documents', 'table' => 'administrative_documents', 'col' => 'document_number', 'label' => 'Dokumen Administrasi'],
            'KON' => ['module' => 'contracts', 'table' => 'contracts', 'col' => 'contract_number', 'label' => 'Kontrak'],
            'MTR' => ['module' => 'partners', 'table' => 'partners', 'col' => 'partner_code', 'label' => 'Mitra Kerja Sama'],
            'PRD' => ['module' => 'products', 'table' => 'products', 'col' => 'product_code', 'label' => 'Produk'],
            'UTG' => ['module' => 'utang', 'table' => 'utang', 'col' => 'creditor_code', 'label' => 'Master Utang'],
        ];

        if (isset($map[$prefix])) {
            $m = $map[$prefix];
            if (! MenuAccess::allowsMenu($user, $m['module'])) {
                return self::denied($m['label']);
            }
            if ($user->role === 'staff' && $m['module'] === 'employees') {
                $row = DB::table($m['table'])->where($m['col'], $code)->where('id', $user->employee_id)->first();
            } else {
                $row = DB::table($m['table'])->where($m['col'], $code)->first();
            }
            if (! $row) {
                return ['answer' => "Data {$code} tidak ditemukan pada {$m['label']}.", 'items' => [], 'links' => [['label' => "Buka {$m['label']}", 'url' => route('modules.index', $m['module'])]]];
            }
            $title = $row->title ?? $row->name ?? $row->document_name ?? $code;
            $url = $m['module'] === 'proposals' ? route('proposals.show', $row->id) : route('modules.history', [$m['module'], $row->id]);

            return [
                'answer' => "Ditemukan pada {$m['label']}: {$code} — {$title}.",
                'items' => array_values(array_filter([
                    isset($row->status) ? "Status: {$row->status}" : null,
                    isset($row->employment_status) ? "Status Kepegawaian: {$row->employment_status}" : null,
                ])),
                'links' => [
                    ['label' => 'Lihat Detail / Riwayat', 'url' => $url],
                    ['label' => "Daftar {$m['label']}", 'url' => route('modules.index', $m['module'])],
                ],
            ];
        }

        return null;
    }

    private static function lookupByEntityName(User $user, string $lower): ?array
    {
        // Cocokkan nama klien (company_name atau contact_name) yang disebut dalam pertanyaan
        if (MenuAccess::allowsMenu($user, 'invoices') || MenuAccess::allowsMenu($user, 'orders') || MenuAccess::allowsMenu($user, 'clients')) {
            $clients = DB::table('clients')->get(['id', 'client_code', 'company_name', 'contact_name']);
            $matchedClient = $clients->first(function (object $c) use ($lower): bool {
                $company = mb_strtolower(trim((string) ($c->company_name ?? '')));
                $contact = mb_strtolower(trim((string) ($c->contact_name ?? '')));

                return ($company !== '' && mb_strlen($company) >= 3 && str_contains($lower, $company))
                    || ($contact !== '' && mb_strlen($contact) >= 3 && str_contains($lower, $contact));
            });

            if ($matchedClient) {
                if (! MenuAccess::allowsMenu($user, 'invoices') && ! MenuAccess::allowsMenu($user, 'orders')) {
                    return self::denied('Tagihan & Pesanan Klien');
                }

                $invoices = MenuAccess::allowsMenu($user, 'invoices')
                    ? DB::table('invoices')
                        ->where('client_id', $matchedClient->id)
                        ->orderByDesc('issue_date')
                        ->orderByDesc('id')
                        ->get(['id', 'invoice_number', 'total_amount', 'amount_paid', 'status', 'due_date'])
                    : collect();

                $unpaid = $invoices->filter(fn ($i) => ! in_array($i->status, ['Lunas', 'Terbayar', 'Dibatalkan'], true));
                $remaining = $unpaid->sum(fn ($i) => max((float) $i->total_amount - (float) $i->amount_paid, 0));

                if ($invoices->isEmpty()) {
                    $ordersCount = DB::table('orders')->where('client_id', $matchedClient->id)->count();

                    return [
                        'answer' => "Klien {$matchedClient->company_name} ({$matchedClient->client_code}) belum memiliki tagihan invoice ({$ordersCount} pesanan tercatat).",
                        'items' => [],
                        'links' => array_values(array_filter([
                            MenuAccess::allowsMenu($user, 'clients') ? ['label' => 'Data Klien', 'url' => route('modules.index', 'clients', ['q' => $matchedClient->company_name])] : null,
                            MenuAccess::allowsMenu($user, 'orders') ? ['label' => 'Pemesanan', 'url' => route('modules.index', 'orders')] : null,
                        ])),
                    ];
                }

                $summary = $unpaid->isEmpty()
                    ? "Semua tagihan klien {$matchedClient->company_name} sudah Lunas ({$invoices->count()} invoice)."
                    : "Klien {$matchedClient->company_name} belum lunas: {$unpaid->count()} dari {$invoices->count()} invoice masih ada sisa tagihan Rp " . number_format($remaining, 0, ',', '.') . '.';

                $items = $invoices->take(6)->map(function ($i): string {
                    $sisa = max((float) $i->total_amount - (float) $i->amount_paid, 0);

                    return "{$i->invoice_number} · Status: {$i->status} · Total Rp " . number_format((float) $i->total_amount, 0, ',', '.')
                        . ($sisa > 0 ? ' · Sisa Rp ' . number_format($sisa, 0, ',', '.') : '');
                })->all();

                $links = [];
                if ($unpaid->isNotEmpty()) {
                    $links[] = ['label' => 'Detail ' . $unpaid->first()->invoice_number, 'url' => route('invoices.detail', $unpaid->first()->id)];
                } else {
                    $links[] = ['label' => 'Detail ' . $invoices->first()->invoice_number, 'url' => route('invoices.detail', $invoices->first()->id)];
                }
                $links[] = ['label' => 'Semua Invoice', 'url' => route('modules.index', 'invoices')];

                return [
                    'answer' => $summary,
                    'items' => $items,
                    'links' => $links,
                ];
            }

            $queriedClient = self::extractEntitySearchName($lower, ['klien', 'pelanggan']);
            if ($queriedClient !== null) {
                $display = ucwords($queriedClient);

                return [
                    'answer' => "Tidak ada klien bernama \"{$display}\" di database saat ini.",
                    'items' => [],
                    'links' => MenuAccess::allowsMenu($user, 'clients') ? [['label' => 'Buka Data Klien', 'url' => route('modules.index', 'clients')]] : [],
                ];
            }
        }

        // Cocokkan nama mitra/vendor jika ditanyakan eksplisit
        $queriedPartner = self::extractEntitySearchName($lower, ['mitra', 'vendor']);
        if ($queriedPartner !== null) {
            if (! MenuAccess::allowsMenu($user, 'partners')) {
                return self::denied('Mitra Kerja Sama');
            }
            $partners = DB::table('partners')->get(['id', 'partner_code', 'name', 'type', 'status']);
            $matchedPartners = $partners->filter(fn ($p) => str_contains(mb_strtolower((string) $p->name), $queriedPartner))->values();
            if ($matchedPartners->isEmpty()) {
                $display = ucwords($queriedPartner);

                return [
                    'answer' => "Tidak ada mitra bernama \"{$display}\" di database saat ini.",
                    'items' => [],
                    'links' => [['label' => 'Buka Mitra Kerja Sama', 'url' => route('modules.index', 'partners')]],
                ];
            }

            return [
                'answer' => 'Ditemukan ' . $matchedPartners->count() . ' mitra yang cocok:',
                'items' => $matchedPartners->take(5)->map(fn ($p) => "{$p->partner_code} · {$p->name} ({$p->status})")->all(),
                'links' => [['label' => 'Buka Mitra Kerja Sama', 'url' => route('modules.index', 'partners')]],
            ];
        }

        // Cocokkan nama produk/layanan jika ditanyakan eksplisit
        $queriedProduct = self::extractEntitySearchName($lower, ['produk', 'layanan', 'jasa']);
        if ($queriedProduct !== null) {
            if (! MenuAccess::allowsMenu($user, 'products')) {
                return self::denied('Data Produk');
            }
            $products = DB::table('products')->get(['id', 'product_code', 'name', 'price', 'status']);
            $matchedProducts = $products->filter(fn ($p) => str_contains(mb_strtolower((string) $p->name), $queriedProduct))->values();
            if ($matchedProducts->isEmpty()) {
                $display = ucwords($queriedProduct);

                return [
                    'answer' => "Tidak ada produk bernama \"{$display}\" di database saat ini.",
                    'items' => [],
                    'links' => [['label' => 'Buka Data Produk', 'url' => route('modules.index', 'products')]],
                ];
            }

            return [
                'answer' => 'Ditemukan ' . $matchedProducts->count() . ' produk yang cocok:',
                'items' => $matchedProducts->take(5)->map(fn ($p) => "{$p->product_code} · {$p->name} (Rp " . number_format((float) $p->price, 0, ',', '.') . " · {$p->status})")->all(),
                'links' => [['label' => 'Buka Data Produk', 'url' => route('modules.index', 'products')]],
            ];
        }

        // Cocokkan nama karyawan (non-staff)
        if ($user->role !== 'staff' && MenuAccess::allowsMenu($user, 'employees')) {
            $employees = DB::table('employees')->get(['id', 'employee_code', 'name', 'department', 'position', 'employment_status']);
            $queriedEmpName = self::extractEntitySearchName($lower, ['karyawan', 'pegawai', 'staf', 'staff']);

            $matchedEmployees = $employees->filter(function (object $e) use ($lower, $queriedEmpName): bool {
                $name = mb_strtolower(trim((string) ($e->name ?? '')));
                if ($name === '') {
                    return false;
                }
                if ($queriedEmpName !== null) {
                    return str_contains($name, $queriedEmpName);
                }
                if (mb_strlen($name) >= 3 && str_contains($lower, $name)) {
                    return true;
                }
                // Cocokkan kata nama (minimal 4 huruf agar tidak bentrok kata umum)
                foreach (preg_split('/\s+/u', $name) ?: [] as $part) {
                    if (mb_strlen($part) >= 4 && preg_match('/\b' . preg_quote($part, '/') . '\b/u', $lower)) {
                        return true;
                    }
                }

                return false;
            })->values();

            if ($matchedEmployees->isNotEmpty()) {
                $first = $matchedEmployees->first();
                $latestAtt = DB::table('attendances')->where('employee_id', $first->id)->orderByDesc('attendance_date')->first();
                if ($matchedEmployees->count() === 1) {
                    $items = [
                        'Kode / Status: ' . $first->employee_code . ' · ' . $first->employment_status,
                        'Jabatan / Dept: ' . ($first->position ?: '—') . ' · ' . ($first->department ?: '—'),
                    ];
                    if ($latestAtt) {
                        $items[] = 'Absensi Terakhir: ' . $latestAtt->attendance_date . ' (' . $latestAtt->status . ')';
                    }

                    return [
                        'answer' => "Ya, ada karyawan bernama {$first->name} ({$first->employment_status}).",
                        'items' => $items,
                        'links' => [
                            ['label' => 'Riwayat Karyawan', 'url' => route('modules.history', ['employees', $first->id])],
                            ['label' => 'Daftar Karyawan', 'url' => route('modules.index', 'employees')],
                        ],
                    ];
                }

                return [
                    'answer' => 'Ditemukan ' . $matchedEmployees->count() . ' karyawan yang cocok:',
                    'items' => $matchedEmployees->take(6)->map(fn ($e) => "{$e->employee_code} · {$e->name} ({$e->employment_status} · " . ($e->position ?: '—') . ')')->all(),
                    'links' => [['label' => 'Daftar Karyawan', 'url' => route('modules.index', 'employees')]],
                ];
            }

            if ($queriedEmpName !== null) {
                $display = ucwords($queriedEmpName);

                return [
                    'answer' => "Tidak ada karyawan bernama \"{$display}\" di database saat ini.",
                    'items' => [],
                    'links' => [['label' => 'Buka Data Karyawan', 'url' => route('modules.index', 'employees')]],
                ];
            }
        }

        return null;
    }

    /** @param array<int, string> $entityKeywords */
    private static function extractEntitySearchName(string $lower, array $entityKeywords): ?string
    {
        $kw = implode('|', array_map(fn ($k) => preg_quote($k, '/'), $entityKeywords));
        if (preg_match('/\b(?:' . $kw . ')\s+(?:yang\s+)?(?:bernama|namanya|atas\s+nama|nama)\s+([a-z0-9\s\.\-]{2,40})/u', $lower, $m)) {
            $candidate = trim((string) preg_replace('/\b(tidak|nggak|gak|kah|ya|di\s+sistem|di\s+sini|ada)\b.*$/u', '', $m[1]));

            return mb_strlen($candidate) >= 2 ? $candidate : null;
        }
        if (preg_match('/\b(?:apakah\s+ada|ada\s+tidak|adakah|cari(?:kan)?)\s+(?:' . $kw . ')\s+(?:bernama\s+|namanya\s+)?([a-z0-9\s\.\-]{2,40})/u', $lower, $m)) {
            $candidate = trim((string) preg_replace('/\b(tidak|nggak|gak|kah|ya|di\s+sistem|di\s+sini|ada)\b.*$/u', '', $m[1]));
            $skip = ['tetap', 'tidak tetap', 'kontrak', 'magang', 'nonaktif', 'aktif', 'baru', 'hari ini'];
            if (mb_strlen($candidate) >= 2 && ! in_array($candidate, $skip, true)) {
                return $candidate;
            }
        }

        return null;
    }

    private static function locateMenu(User $user, string $lower): ?array
    {
        $places = [
            ['keywords' => ['pembayaran masuk', 'bayar invoice', 'input pembayaran', 'pelunasan'], 'menu' => 'payments', 'answer' => 'Menu Pembayaran Masuk ada di sidebar **Tagihan & Piutang** → tab **Pembayaran Masuk**.', 'label' => 'Buka Pembayaran Masuk', 'url' => fn () => route('modules.index', 'payments')],
            ['keywords' => ['kwitansi'], 'menu' => 'payments', 'answer' => 'Menu Kwitansi Pembayaran ada di sidebar **DOKUMEN & KEUANGAN → Kwitansi Pembayaran** (atau di tab **Kwitansi Pembayaran** pada Tagihan & Piutang).', 'label' => 'Buka Kwitansi Pembayaran', 'url' => fn () => route('receipts.index')],
            ['keywords' => ['piutang', 'aging'], 'menu' => 'piutang', 'answer' => 'Menu Piutang & Aging ada di sidebar **Tagihan & Piutang** → tab **Piutang & Aging**.', 'label' => 'Buka Piutang & Aging', 'url' => fn () => route('piutang')],
            ['keywords' => ['invoice', 'tagihan'], 'menu' => 'invoices', 'answer' => 'Menu Data Invoice ada di sidebar **DOKUMEN & KEUANGAN → Tagihan & Piutang**.', 'label' => 'Buka Tagihan & Piutang', 'url' => fn () => route('modules.index', 'invoices')],
            ['keywords' => ['utang', 'cicilan'], 'menu' => 'utang', 'answer' => 'Menu Utang (Utang Uang, Utang Barang, Master Utang) ada di sidebar **DOKUMEN & KEUANGAN → Utang**.', 'label' => 'Buka Pusat Utang', 'url' => fn () => route('debts.index')],
            ['keywords' => ['pengeluaran', 'biaya', 'listrik', 'air'], 'menu' => 'expenses', 'answer' => 'Menu Pengeluaran Perusahaan dan Kategori Pengeluaran ada di sidebar **DOKUMEN & KEUANGAN → Pengeluaran Perusahaan**.', 'label' => 'Buka Pengeluaran', 'url' => fn () => route('modules.index', 'expenses')],
            ['keywords' => ['dokumen administrasi', 'kategori dokumen'], 'menu' => 'administrative_documents', 'answer' => 'Menu Dokumen Administrasi dan tab Kategori Dokumen ada di sidebar **DOKUMEN & KEUANGAN → Dokumen Administrasi**.', 'label' => 'Buka Dokumen Administrasi', 'url' => fn () => route('modules.index', 'administrative_documents')],
            ['keywords' => ['proposal'], 'menu' => 'proposals', 'answer' => 'Menu Proposal (Draft Proposal, Proposal Fix, dan Arsip) ada di sidebar **DOKUMEN & KEUANGAN → Proposal**.', 'label' => 'Buka Proposal', 'url' => fn () => route('proposals.index')],
            ['keywords' => ['surat'], 'menu' => 'letters', 'answer' => 'Menu Surat Masuk & Keluar ada di sidebar **DOKUMEN & KEUANGAN → Surat Masuk & Keluar**.', 'label' => 'Buka Surat', 'url' => fn () => route('modules.index', 'letters')],
            ['keywords' => ['kontrak', 'legal'], 'menu' => 'contracts', 'answer' => 'Menu Kontrak dan Legalitas Perusahaan ada di sidebar **DOKUMEN & KEUANGAN → Dokumen & Legal**.', 'label' => 'Buka Dokumen & Legal', 'url' => fn () => route('modules.index', 'contracts')],
            ['keywords' => ['ttd', 'tanda tangan', 'stempel', 'qris', 'kop'], 'menu' => 'settings', 'answer' => 'Pengaturan Kop, Logo, QRIS, dan 1 gambar TTD & Stempel Gabungan ada di **Pengaturan → Pengaturan Dokumen**.', 'label' => 'Buka Pengaturan Dokumen', 'url' => fn () => route('settings.documents')],
            ['keywords' => ['ukuran upload', 'batas upload', 'kapasitas file'], 'menu' => 'settings', 'answer' => 'Pengaturan batas ukuran upload file ada di **Pengaturan → Ukuran Upload File**.', 'label' => 'Buka Pengaturan Upload', 'url' => fn () => route('settings.upload')],
            ['keywords' => ['pengaturan kode', 'prefix', 'awalan kode'], 'menu' => 'settings', 'answer' => 'Pengaturan awalan nomor otomatis ada di **Pengaturan → Pengaturan Kode**.', 'label' => 'Buka Pengaturan Kode', 'url' => fn () => route('settings.codes')],
            ['keywords' => ['otorisasi', 'hak akses'], 'menu' => 'authorization', 'answer' => 'Pengaturan hak akses menu dan aksi per akun ada di **Pengguna & Otorisasi → tab Manajemen Otorisasi**.', 'label' => 'Buka Manajemen Otorisasi', 'url' => fn () => route('authorization.index')],
            ['keywords' => ['pengguna', 'buat akun', 'nonaktif akun'], 'menu' => 'users', 'answer' => 'Pengelolaan akun login pengguna ada di sidebar **PENGELOLAAN SISTEM → Pengguna & Otorisasi**.', 'label' => 'Buka Daftar Pengguna', 'url' => fn () => route('users.index')],
            ['keywords' => ['profil', 'kata sandi', 'password'], 'menu' => null, 'answer' => 'Profil Saya dan Ubah Kata Sandi bisa diakses langsung dari dropdown nama akun di pojok kanan atas header.', 'label' => 'Buka Profil Saya', 'url' => fn () => route('profile.show')],
            ['keywords' => ['laporan akhir'], 'menu' => 'final_report', 'answer' => 'Laporan Akhir Karyawan ada di **Laporan Terpadu → Laporan Akhir**.', 'label' => 'Buka Laporan Akhir', 'url' => fn () => route('reports.final')],
            ['keywords' => ['laporan', 'laba rugi', 'rugi laba'], 'menu' => 'reports', 'answer' => 'Laporan Penjualan, Penerimaan Kas, Piutang, Pengeluaran, Utang, Penggajian, dan Laba/Rugi ada di sidebar **ANALISIS & LAPORAN → Laporan Terpadu**.', 'label' => 'Buka Laporan Terpadu', 'url' => fn () => route('reports.index')],
            ['keywords' => ['karyawan', 'pegawai'], 'menu' => 'employees', 'answer' => 'Menu Data Karyawan ada di sidebar **SUMBER DAYA MANUSIA → Data Karyawan** (khusus non-staff).', 'label' => 'Buka Data Karyawan', 'url' => fn () => route('modules.index', 'employees')],
            ['keywords' => ['absen', 'kehadiran'], 'menu' => 'attendances', 'answer' => 'Menu Absensi ada di sidebar **SUMBER DAYA MANUSIA → Data Absensi / Absensi Saya**.', 'label' => 'Buka Absensi', 'url' => fn () => route('modules.index', 'attendances')],
            ['keywords' => ['gaji', 'payroll', 'slip gaji'], 'menu' => 'tim1_payroll', 'answer' => 'Menu Penggajian dan Slip Gaji ada di sidebar **SUMBER DAYA MANUSIA → Penggajian**.', 'label' => 'Buka Penggajian', 'url' => fn () => route('tim1.payroll.index')],
            ['keywords' => ['jadwal', 'shift', 'lembur'], 'menu' => 'tim1_schedules', 'answer' => 'Menu Jadwal Kerja ada di sidebar **SUMBER DAYA MANUSIA → Jadwal Kerja**.', 'label' => 'Buka Jadwal Kerja', 'url' => fn () => route('tim1.schedules.index')],
            ['keywords' => ['kunjungan'], 'menu' => 'tim1_visits', 'answer' => 'Menu Laporan Kunjungan ada di sidebar **OPERASIONAL → Laporan Kunjungan**.', 'label' => 'Buka Laporan Kunjungan', 'url' => fn () => route('tim1.visits.index')],
            ['keywords' => ['aktivitas'], 'menu' => 'activities', 'answer' => 'Menu Aktivitas Karyawan ada di sidebar **OPERASIONAL → Aktivitas Karyawan**.', 'label' => 'Buka Aktivitas Karyawan', 'url' => fn () => route('modules.index', 'activities')],
            ['keywords' => ['pesanan', 'order', 'penjualan'], 'menu' => 'orders', 'answer' => 'Menu Pemesanan / Penjualan ada di sidebar **OPERASIONAL → Pemesanan**.', 'label' => 'Buka Pemesanan', 'url' => fn () => route('modules.index', 'orders')],
            ['keywords' => ['rancangan', 'desain sistem'], 'menu' => 'system_design', 'answer' => 'Menu Rancangan Sistem ada di sidebar **OPERASIONAL → Rancangan Sistem**.', 'label' => 'Buka Rancangan Sistem', 'url' => fn () => route('system-design.index')],
            ['keywords' => ['produk', 'layanan', 'jasa'], 'menu' => 'products', 'answer' => 'Menu Data Produk ada di sidebar **DATA MASTER → Data Produk**.', 'label' => 'Buka Data Produk', 'url' => fn () => route('modules.index', 'products')],
            ['keywords' => ['klien', 'pelanggan'], 'menu' => 'clients', 'answer' => 'Menu Data Klien ada di sidebar **DATA MASTER → Data Klien**.', 'label' => 'Buka Data Klien', 'url' => fn () => route('modules.index', 'clients')],
            ['keywords' => ['mitra', 'vendor'], 'menu' => 'partners', 'answer' => 'Menu Mitra Kerja Sama ada di sidebar **DATA MASTER → Mitra Kerja Sama**.', 'label' => 'Buka Mitra Kerja Sama', 'url' => fn () => route('modules.index', 'partners')],
            ['keywords' => ['aset', 'inventaris'], 'menu' => 'assets', 'answer' => 'Menu Inventaris Perusahaan ada di sidebar **DATA MASTER → Inventaris Perusahaan**.', 'label' => 'Buka Inventaris Perusahaan', 'url' => fn () => route('modules.index', 'assets')],
            ['keywords' => ['dashboard', 'beranda', 'halaman utama'], 'menu' => null, 'answer' => 'Ringkasan utama ada di menu **Dashboard** paling atas di sidebar.', 'label' => 'Buka Dashboard', 'url' => fn () => route('dashboard')],
        ];

        foreach ($places as $p) {
            foreach ($p['keywords'] as $kw) {
                if (str_contains($lower, $kw)) {
                    if ($p['menu'] !== null && ! MenuAccess::allowsMenu($user, $p['menu'])) {
                        return self::denied($p['label']);
                    }

                    return [
                        'answer' => $p['answer'],
                        'items' => [],
                        'links' => [['label' => $p['label'], 'url' => ($p['url'])()]],
                    ];
                }
            }
        }

        return null;
    }

    private static function explainWorkflow(User $user, string $lower): ?array
    {
        if (str_contains($lower, 'payroll') || str_contains($lower, 'gaji')) {
            return [
                'answer' => 'Alur Penggajian (Payroll) di sistem berjalan bertahap sesuai pemisahan peran:',
                'items' => [
                    '1. HR / Super Admin membuat Draft Payroll (satuan atau Generate Batch) lalu klik Ajukan → status menjadi Menunggu Persetujuan Direktur.',
                    '2. Direktur meninjau dan klik Setujui (atau Tolak / Kembalikan ke Draft untuk revisi).',
                    '3. Setelah Disetujui Direktur, Finance klik Bayar / Tandai Dibayar → status menjadi Dibayar.',
                    '4. Karyawan (staff) hanya bisa melihat & mencetak Slip Gaji miliknya setelah berstatus Disetujui Direktur atau Dibayar.',
                ],
                'links' => MenuAccess::allowsMenu($user, 'tim1_payroll')
                    ? [['label' => 'Buka Penggajian', 'url' => route('tim1.payroll.index')]]
                    : [],
            ];
        }

        if (str_contains($lower, 'pesan') || str_contains($lower, 'order') || str_contains($lower, 'invoice') || str_contains($lower, 'lunas') || str_contains($lower, 'dp')) {
            return [
                'answer' => 'Alur Pemesanan hingga Invoice Lunas dan Kwitansi:',
                'items' => [
                    '1. Buat Pesanan baru (atau ubah status dari Penawaran ke Disetujui / Menunggu / Diproses / Selesai) → sistem otomatis membuat Invoice (dan pembayaran DP jika skema DP/Kredit diisi).',
                    '2. Untuk mencatat pembayaran/pelunasan, buka Tagihan & Piutang → klik + Bayar pada Invoice (atau ubah entri di tab Pembayaran Masuk jika salah input).',
                    '3. Jika total Pembayaran Masuk sudah mencapai total tagihan, status Invoice otomatis berubah menjadi Lunas dan Kwitansi Pembayaran siap dicetak.',
                ],
                'links' => array_values(array_filter([
                    MenuAccess::allowsMenu($user, 'orders') ? ['label' => 'Pemesanan / Penjualan', 'url' => route('modules.index', 'orders')] : null,
                    MenuAccess::allowsMenu($user, 'invoices') ? ['label' => 'Tagihan & Piutang', 'url' => route('modules.index', 'invoices')] : null,
                    MenuAccess::allowsMenu($user, 'payments') ? ['label' => 'Pembayaran Masuk', 'url' => route('modules.index', 'payments')] : null,
                ])),
            ];
        }

        if (str_contains($lower, 'pengeluaran') || str_contains($lower, 'utang')) {
            return [
                'answer' => 'Alur Pengeluaran Perusahaan & Utang:',
                'items' => [
                    '1. Operations / Super Admin membuat Pengeluaran (status awal Draft) lalu klik Ajukan → Menunggu Persetujuan.',
                    '2. Finance / Super Admin menyetujui (Disetujui) lalu menandai Dibayar atau Diutang.',
                    '3. Jika Status Bayar = Diutang, sistem otomatis mencatat kewajiban di Pusat Utang (Utang Uang atau Utang Barang bila Nama Barang diisi). Saat utang dilunasi di Pusat Utang, pengeluaran sumber ikut lunas.',
                ],
                'links' => array_values(array_filter([
                    MenuAccess::allowsMenu($user, 'expenses') ? ['label' => 'Pengeluaran Perusahaan', 'url' => route('modules.index', 'expenses')] : null,
                    MenuAccess::allowsMenu($user, 'utang') ? ['label' => 'Pusat Utang', 'url' => route('debts.index')] : null,
                ])),
            ];
        }

        if (str_contains($lower, 'hapus') && (str_contains($lower, 'karyawan') || str_contains($lower, 'akun') || str_contains($lower, 'pengguna'))) {
            return [
                'answer' => 'Aturan hapus Akun Pengguna & Data Karyawan:',
                'items' => [
                    '1. Akun yang masih Aktif tidak dapat dihapus. Nonaktifkan dulu lewat Pengguna & Otorisasi → Ubah akun (hilangkan centang Akun aktif).',
                    '2. Setelah akun Nonaktif, tombol Hapus muncul di Pengguna & Otorisasi, dan data karyawan yang akunnya sudah Nonaktif (serta belum punya absensi/gaji/aktivitas) juga dapat dihapus.',
                    '3. Jika karyawan sudah punya riwayat absensi, gaji, atau aktivitas, ubah Status Kepegawaian menjadi Nonaktif agar riwayat tetap utuh.',
                ],
                'links' => array_values(array_filter([
                    MenuAccess::allowsMenu($user, 'users') ? ['label' => 'Pengguna & Otorisasi', 'url' => route('users.index')] : null,
                    MenuAccess::allowsMenu($user, 'employees') && $user->role !== 'staff' ? ['label' => 'Data Karyawan', 'url' => route('modules.index', 'employees')] : null,
                ])),
            ];
        }

        if (str_contains($lower, 'absen')) {
            return [
                'answer' => 'Alur Absensi & Cetak Rekap:',
                'items' => [
                    '1. Data absensi masuk otomatis dari sinkronisasi aplikasi presensi perusahaan (atau pengajuan izin/sakit yang disetujui HR/Super Admin).',
                    '2. HR / Super Admin dapat melakukan Koreksi Absensi (wajib disertai alasan yang tercatat di riwayat audit).',
                    '3. Untuk mencetak rekap, gunakan tombol Cetak / PDF atau Unduh CSV / Excel langsung di halaman Absensi.',
                ],
                'links' => MenuAccess::allowsMenu($user, 'attendances')
                    ? [['label' => $user->role === 'staff' ? 'Absensi Saya' : 'Data Absensi', 'url' => route('modules.index', 'attendances')]]
                    : [],
            ];
        }

        if (str_contains($lower, 'pengeluaran') || str_contains($lower, 'biaya')) {
            return [
                'answer' => 'Alur Pengeluaran Perusahaan:',
                'items' => [
                    '1. Staff Finance / Admin membuat pengeluaran (status Draft) beserta kategori dan lampiran bukti.',
                    '2. Ajukan ke Direktur → jika disetujui, status menjadi Disetujui (atau jika kewajiban Diutang, otomatis terhubung ke Pusat Utang).',
                    '3. Setelah dibayar, tandai Dibayar agar masuk ke arus kas keluar dan Laporan Pengeluaran.',
                ],
                'links' => MenuAccess::allowsMenu($user, 'expenses') && $user->role !== 'staff'
                    ? [['label' => 'Buka Pengeluaran', 'url' => route('modules.index', 'expenses')]]
                    : [],
            ];
        }

        if (str_contains($lower, 'utang') || str_contains($lower, 'cicilan')) {
            return [
                'answer' => 'Alur Pencatatan & Pembayaran Utang:',
                'items' => [
                    '1. Catat Utang Uang atau Utang Barang di Pusat Utang (pilih kreditur/pemasok, nominal, dan tanggal jatuh tempo).',
                    '2. Setiap pembayaran/cicilan dicatat lewat tombol Bayar Cicilan dengan bukti bayar; sisa utang berkurang otomatis.',
                    '3. Utang otomatis berstatus Lunas ketika sisa tagihan mencapai Rp 0.',
                ],
                'links' => MenuAccess::allowsMenu($user, 'utang') && $user->role !== 'staff'
                    ? [['label' => 'Buka Pusat Utang', 'url' => route('debts.index')]]
                    : [],
            ];
        }

        if (str_contains($lower, 'jadwal') || str_contains($lower, 'shift') || str_contains($lower, 'lembur')) {
            return [
                'answer' => 'Alur Pengajuan & Persetujuan Jadwal Kerja:',
                'items' => [
                    '1. Karyawan atau HR mengajukan jadwal kerja / perubahan shift / lembur di menu Jadwal Kerja.',
                    '2. Pengajuan berstatus Menunggu Persetujuan dan ditinjau oleh Direktur / HR di menu Persetujuan Jadwal.',
                    '3. Setelah Disetujui, jadwal aktif menjadi acuan jam kerja harian.',
                ],
                'links' => MenuAccess::allowsMenu($user, 'tim1_schedules')
                    ? [['label' => 'Buka Jadwal Kerja', 'url' => route('tim1.schedules.index')]]
                    : [],
            ];
        }

        if (str_contains($lower, 'proposal')) {
            return [
                'answer' => 'Alur Pengelolaan Proposal:',
                'items' => [
                    '1. Draft Proposal dipakai saat dokumen masih bisa diedit (disarankan format Word .doc/.docx, format lain tetap diterima).',
                    '2. Proposal Fix dipakai untuk dokumen final yang dikirim ke klien (disarankan PDF).',
                    '3. Proposal lama dapat diarsipkan lewat tombol Arsipkan agar daftar aktif tetap rapi.',
                ],
                'links' => MenuAccess::allowsMenu($user, 'proposals')
                    ? [['label' => 'Buka Proposal', 'url' => route('proposals.index')]]
                    : [],
            ];
        }

        if (str_contains($lower, 'kunjungan') || str_contains($lower, 'rancangan') || str_contains($lower, 'desain')) {
            return [
                'answer' => 'Alur Laporan Kunjungan & Rancangan Sistem:',
                'items' => [
                    '1. Kunjungan Lapangan: isi tanggal, tujuan/perusahaan, catatan hasil, dan unggah foto kunjungan.',
                    '2. Rancangan Sistem: buat proyek desain lalu unggah file rancangan (.fig/.pdf/.zip/gambar) atau arsip.',
                ],
                'links' => array_values(array_filter([
                    MenuAccess::allowsMenu($user, 'tim1_visits') ? ['label' => 'Buka Laporan Kunjungan', 'url' => route('tim1.visits.index')] : null,
                    MenuAccess::allowsMenu($user, 'system_design') ? ['label' => 'Buka Rancangan Sistem', 'url' => route('system-design.index')] : null,
                ])),
            ];
        }

        if (str_contains($lower, 'password') || str_contains($lower, 'kata sandi') || str_contains($lower, 'profil') || str_contains($lower, 'otorisasi')) {
            return [
                'answer' => 'Panduan Profil, Kata Sandi & Otorisasi:',
                'items' => [
                    '1. Ubah Kata Sandi & lihat Profil Saya tersedia di dropdown nama akun di pojok kanan atas header.',
                    '2. Pengaturan hak akses menu dan tombol aksi tiap akun diatur oleh Super Admin di Pengguna & Otorisasi → Manajemen Otorisasi.',
                ],
                'links' => array_values(array_filter([
                    ['label' => 'Buka Profil Saya', 'url' => route('profile.show')],
                    MenuAccess::allowsMenu($user, 'authorization') ? ['label' => 'Manajemen Otorisasi', 'url' => route('authorization.index')] : null,
                ])),
            ];
        }

        if (str_contains($lower, 'cetak') || str_contains($lower, 'ekspor') || str_contains($lower, 'pdf') || str_contains($lower, 'excel')) {
            return [
                'answer' => 'Panduan Cetak & Ekspor Dokumen:',
                'items' => [
                    '1. Invoice, Kwitansi, dan Slip Gaji memiliki tombol Cetak langsung (otomatis memakai Kop, Logo, QRIS, serta 1 gambar TTD & Stempel terpusat).',
                    '2. Pusat Laporan Terpadu mendukung Ekspor Excel (.xlsx) dan Ekspor PDF untuk semua tab laporan.',
                    '3. Absensi juga menyediakan tombol Cetak PDF dan Unduh CSV/Excel.',
                ],
                'links' => MenuAccess::allowsMenu($user, 'reports') ? [['label' => 'Buka Laporan Terpadu', 'url' => route('reports.index')]] : [],
            ];
        }

        return null;
    }

    /** @return array<int, array{label: string, start: string, end: string}> */
    private static function parseMultipleMonthRanges(string $lower): array
    {
        $months = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
            'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        ];
        $found = [];
        if (preg_match_all('/\b(januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember)(?:\s+(\d{4}))?\b/u', $lower, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $num = $months[$m[1]];
                $year = ! empty($m[2]) ? (int) $m[2] : (int) now()->format('Y');
                $start = \Illuminate\Support\Carbon::create($year, $num, 1)->startOfMonth()->toDateString();
                $end = \Illuminate\Support\Carbon::create($year, $num, 1)->endOfMonth()->toDateString();
                $found[] = ['label' => ucfirst($m[1]) . ' ' . $year, 'start' => $start, 'end' => $end];
            }
        }

        return $found;
    }

    private static function parseMonthRange(string $lower): ?array
    {
        $multi = self::parseMultipleMonthRanges($lower);
        if ($multi !== []) {
            return $multi[0];
        }
        if (str_contains($lower, 'bulan lalu') || str_contains($lower, 'bulan kemarin')) {
            $d = now()->subMonthNoOverflow();

            return ['label' => $d->translatedFormat('F Y'), 'start' => $d->copy()->startOfMonth()->toDateString(), 'end' => $d->copy()->endOfMonth()->toDateString()];
        }
        if (str_contains($lower, 'tahun ini')) {
            return ['label' => 'Tahun ' . now()->year, 'start' => now()->startOfYear()->toDateString(), 'end' => now()->endOfYear()->toDateString()];
        }
        if (str_contains($lower, 'minggu ini')) {
            return ['label' => 'Minggu Ini', 'start' => now()->startOfWeek()->toDateString(), 'end' => now()->endOfWeek()->toDateString()];
        }

        return null;
    }

    private static function queryLiveData(User $user, string $lower): ?array
    {
        $monthRanges = self::parseMultipleMonthRanges($lower);
        $monthRange = self::parseMonthRange($lower);

        // Perbandingan 2 bulan (pengeluaran atau pemasukan)
        if (count($monthRanges) >= 2 && (str_contains($lower, 'banding') || str_contains($lower, 'vs') || str_contains($lower, 'selisih'))) {
            $m1 = $monthRanges[0];
            $m2 = $monthRanges[1];
            if (str_contains($lower, 'pemasukan') || str_contains($lower, 'penerimaan') || str_contains($lower, 'pendapatan')) {
                if ($user->role === 'staff' || (! MenuAccess::allowsMenu($user, 'payments') && ! MenuAccess::allowsMenu($user, 'reports'))) {
                    return self::denied('Perbandingan Pemasukan');
                }
                $v1 = (float) DB::table('payments')->whereBetween('payment_date', [$m1['start'], $m1['end']])->sum('amount');
                $v2 = (float) DB::table('payments')->whereBetween('payment_date', [$m2['start'], $m2['end']])->sum('amount');
                $diff = $v2 - $v1;

                return [
                    'answer' => "Perbandingan pemasukan {$m1['label']} vs {$m2['label']}: selisih " . ($diff >= 0 ? '+Rp ' : '-Rp ') . number_format(abs($diff), 0, ',', '.') . '.',
                    'items' => [
                        "{$m1['label']}: Rp " . number_format($v1, 0, ',', '.'),
                        "{$m2['label']}: Rp " . number_format($v2, 0, ',', '.'),
                    ],
                    'links' => MenuAccess::allowsMenu($user, 'reports') ? [['label' => 'Buka Laporan Penerimaan', 'url' => route('reports.index', ['type' => 'penerimaan-kas'])]] : [],
                ];
            }
            if (str_contains($lower, 'pengeluaran') || str_contains($lower, 'biaya')) {
                if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'expenses')) {
                    return self::denied('Perbandingan Pengeluaran');
                }
                $calcExp = function (array $r) use ($user): float {
                    $ops = (float) DB::table('expenses')->whereBetween('expense_date', [$r['start'], $r['end']])->whereIn('status', ['Disetujui', 'Dibayar'])->sum('amount');
                    $canPay = MenuAccess::allowsMenu($user, 'tim1_payroll') || MenuAccess::allowsMenu($user, 'payrolls') || MenuAccess::allowsMenu($user, 'reports');
                    $pay = $canPay ? (float) DB::table('payrolls')->whereIn('status', ['Disetujui', 'Disetujui Direktur', 'Dibayar'])
                        ->where(fn ($q) => $q->whereBetween('paid_at', [$r['start'], $r['end']])->orWhere(fn ($q2) => $q2->whereNull('paid_at')->whereBetween('payroll_period', [substr($r['start'], 0, 7), substr($r['end'], 0, 7)])))
                        ->sum('net_salary') : 0.0;

                    return $ops + $pay;
                };
                $v1 = $calcExp($m1);
                $v2 = $calcExp($m2);
                $diff = $v2 - $v1;

                return [
                    'answer' => "Perbandingan pengeluaran {$m1['label']} vs {$m2['label']}: selisih " . ($diff >= 0 ? '+Rp ' : '-Rp ') . number_format(abs($diff), 0, ',', '.') . '.',
                    'items' => [
                        "{$m1['label']}: Rp " . number_format($v1, 0, ',', '.'),
                        "{$m2['label']}: Rp " . number_format($v2, 0, ',', '.'),
                    ],
                    'links' => MenuAccess::allowsMenu($user, 'reports') ? [['label' => 'Buka Laporan Pengeluaran', 'url' => route('reports.index', ['type' => 'pengeluaran'])]] : [],
                ];
            }
        }

        // Pengajuan menunggu persetujuan
        if (str_contains($lower, 'menunggu persetujuan') || str_contains($lower, 'perlu disetujui') || str_contains($lower, 'butuh persetujuan') || str_contains($lower, 'pending approval')) {
            if ($user->role === 'staff') {
                return self::denied('Daftar Persetujuan Perusahaan');
            }
            $items = [];
            $links = [];
            $totalPending = 0;
            if (MenuAccess::allowsMenu($user, 'expenses')) {
                $c = DB::table('expenses')->where('status', 'Menunggu Persetujuan')->count();
                $totalPending += $c;
                $items[] = "Pengeluaran menunggu persetujuan: {$c} transaksi";
                $links[] = ['label' => 'Buka Pengeluaran', 'url' => route('modules.index', 'expenses')];
            }
            if (MenuAccess::allowsMenu($user, 'tim1_payroll') || MenuAccess::allowsMenu($user, 'payrolls')) {
                $c = DB::table('payrolls')->where('status', 'Menunggu Persetujuan Direktur')->count();
                $totalPending += $c;
                $items[] = "Penggajian menunggu persetujuan Direktur: {$c} slip";
                $links[] = ['label' => 'Buka Penggajian', 'url' => route('tim1.payroll.index')];
            }
            if (MenuAccess::allowsMenu($user, 'tim1_schedule_approvals')) {
                $c = DB::table('employee_work_schedules')->where('status', 'Menunggu Persetujuan')->count();
                $totalPending += $c;
                $items[] = "Jadwal kerja menunggu persetujuan: {$c} pengajuan";
                $links[] = ['label' => 'Persetujuan Jadwal', 'url' => route('tim1.schedules.approvals')];
            }
            if ($items === []) {
                return self::denied('Daftar Persetujuan');
            }

            return [
                'answer' => "Total pengajuan yang menunggu persetujuan saat ini: {$totalPending} item.",
                'items' => $items,
                'links' => $links,
            ];
        }

        // Top Klien / Klien Terbesar / Penunggak Piutang Terbesar
        if (str_contains($lower, 'piutang terbanyak') || str_contains($lower, 'penunggak') || str_contains($lower, 'paling banyak utang ke kita')) {
            if ($user->role === 'staff' || (! MenuAccess::allowsMenu($user, 'invoices') && ! MenuAccess::allowsMenu($user, 'piutang'))) {
                return self::denied('Piutang & Aging');
            }
            $topAr = DB::table('invoices')
                ->join('clients', 'clients.id', '=', 'invoices.client_id')
                ->whereNotIn('invoices.status', ['Lunas', 'Terbayar', 'Dibatalkan', 'Draft'])
                ->groupBy('clients.id', 'clients.company_name')
                ->selectRaw('clients.company_name, COUNT(*) as inv_count, COALESCE(SUM(invoices.total_amount - invoices.amount_paid), 0) as sisa')
                ->orderByDesc('sisa')
                ->limit(5)
                ->get();

            return [
                'answer' => $topAr->isEmpty() ? 'Tidak ada piutang berjalan saat ini.' : 'Klien dengan sisa piutang terbesar:',
                'items' => $topAr->map(fn ($c) => "{$c->company_name} · {$c->inv_count} invoice · Sisa Rp " . number_format((float) $c->sisa, 0, ',', '.'))->all(),
                'links' => [['label' => 'Buka Piutang & Aging', 'url' => route('piutang')]],
            ];
        }

        // Top Klien / Klien Terbesar
        if (str_contains($lower, 'klien terbesar') || str_contains($lower, 'top klien') || str_contains($lower, 'pelanggan terbesar')) {
            if ($user->role === 'staff' || (! MenuAccess::allowsMenu($user, 'invoices') && ! MenuAccess::allowsMenu($user, 'reports'))) {
                return self::denied('Analisis Klien Terbesar');
            }
            $topClients = DB::table('invoices')
                ->join('clients', 'clients.id', '=', 'invoices.client_id')
                ->where('invoices.status', '!=', 'Dibatalkan')
                ->groupBy('clients.id', 'clients.company_name')
                ->selectRaw('clients.company_name, COUNT(*) as inv_count, COALESCE(SUM(invoices.total_amount), 0) as total_val')
                ->orderByDesc('total_val')
                ->limit(5)
                ->get();

            return [
                'answer' => $topClients->isEmpty() ? 'Belum ada data transaksi klien.' : 'Daftar klien dengan nilai tagihan terbesar:',
                'items' => $topClients->map(fn ($c) => "{$c->company_name} · {$c->inv_count} invoice · Rp " . number_format((float) $c->total_val, 0, ',', '.'))->all(),
                'links' => MenuAccess::allowsMenu($user, 'clients') ? [['label' => 'Buka Data Klien', 'url' => route('modules.index', 'clients')]] : [],
            ];
        }

        // Audit Log / Riwayat Sistem (hanya Super Admin / Direktur / pemilik izin Otorisasi)
        if (str_contains($lower, 'audit log') || str_contains($lower, 'riwayat sistem') || str_contains($lower, 'siapa yang ubah') || str_contains($lower, 'siapa yang hapus') || str_contains($lower, 'perubahan terbaru')) {
            if (! in_array($user->role, ['super_admin', 'director'], true) && ! MenuAccess::allowsMenu($user, 'authorization')) {
                return self::denied('Riwayat Audit Sistem');
            }
            $logs = DB::table('audit_logs')
                ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
                ->orderByDesc('audit_logs.id')
                ->limit(5)
                ->get(['audit_logs.module', 'audit_logs.action', 'audit_logs.record_id', 'audit_logs.created_at', 'users.name as user_name']);

            return [
                'answer' => "Menampilkan {$logs->count()} catatan audit terbaru di sistem:",
                'items' => $logs->map(fn ($l) => ($l->user_name ?: 'Sistem') . " · {$l->action} {$l->module} #{$l->record_id} ({$l->created_at})")->all(),
                'links' => MenuAccess::allowsMenu($user, 'authorization') ? [['label' => 'Pengguna & Otorisasi', 'url' => route('users.index')]] : [],
            ];
        }

        // Profil / Biodata Saya
        if (str_contains($lower, 'profil saya') || str_contains($lower, 'biodata saya') || str_contains($lower, 'jabatan saya') || str_contains($lower, 'golongan darah saya') || str_contains($lower, 'data diri saya')) {
            $emp = $user->employee_id ? DB::table('employees')->where('id', $user->employee_id)->first() : null;
            if (! $emp) {
                return [
                    'answer' => "Akun Anda ({$user->name}) belum tertaut ke data karyawan.",
                    'items' => [],
                    'links' => [['label' => 'Buka Profil Saya', 'url' => route('profile.show')]],
                ];
            }

            return [
                'answer' => "Biodata Anda: {$emp->name} ({$emp->employee_code} · {$emp->employment_status}).",
                'items' => array_values(array_filter([
                    'Jabatan / Dept: ' . ($emp->position ?: '—') . ' · ' . ($emp->department ?: '—'),
                    ! empty($emp->blood_type) ? "Golongan Darah: {$emp->blood_type}" : null,
                    ! empty($emp->join_date) ? "Tanggal Bergabung: {$emp->join_date}" : null,
                ])),
                'links' => [['label' => 'Buka Profil Saya', 'url' => route('profile.show')]],
            ];
        }

        // Contoh pertanyaan / Bantuan sesuai role
        if (str_contains($lower, 'contoh pertanyaan') || str_contains($lower, 'bisa tanya apa') || str_contains($lower, 'bantuan') || $lower === 'help') {
            $examples = $user->role === 'staff'
                ? [
                    'Slip gaji terakhir saya?',
                    'Rekap absensi saya bulan ini?',
                    'Jadwal hari ini?',
                    'Biodata saya / Hak akses saya apa saja?',
                ]
                : [
                    'Apakah ada karyawan bernama [Nama]? / Siapa saja karyawan tetap?',
                    'Berapa pengeluaran / pemasukan bulan Oktober? / Bandingkan Oktober dan November',
                    'Bagaimana kondisi keuangan bulan ini? / Berapa laba rugi bulan ini?',
                    'Pengajuan apa saja yang menunggu persetujuan? / Utang jatuh tempo?',
                ];

            return [
                'answer' => 'Contoh pertanyaan yang bisa Anda tanyakan sesuai peran (' . str_replace('_', ' ', $user->role) . '):',
                'items' => $examples,
                'links' => [['label' => 'Dashboard', 'url' => route('dashboard')]],
            ];
        }

        // Akun Nonaktif
        if (str_contains($lower, 'akun nonaktif') || str_contains($lower, 'user nonaktif') || str_contains($lower, 'pengguna nonaktif')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'users')) {
                return self::denied('Pengguna & Otorisasi');
            }
            $inactive = DB::table('users')->where('is_active', false)->orderBy('name')->get(['name', 'email', 'role']);

            return [
                'answer' => "Ada {$inactive->count()} akun pengguna berstatus Nonaktif.",
                'items' => $inactive->take(8)->map(fn ($u) => "{$u->name} ({$u->email} · {$u->role})")->all(),
                'links' => [['label' => 'Buka Pengguna & Otorisasi', 'url' => route('users.index')]],
            ];
        }

        // Karyawan paling aktif / aktivitas terbanyak
        if (str_contains($lower, 'paling aktif') || str_contains($lower, 'aktivitas terbanyak')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'activities')) {
                return self::denied('Aktivitas Karyawan');
            }
            $topAct = DB::table('activities')
                ->join('employees', 'employees.id', '=', 'activities.employee_id')
                ->groupBy('employees.id', 'employees.name')
                ->selectRaw('employees.name, COUNT(*) as act_count')
                ->orderByDesc('act_count')
                ->limit(5)
                ->get();

            return [
                'answer' => $topAct->isEmpty() ? 'Belum ada catatan aktivitas karyawan.' : 'Karyawan dengan jumlah aktivitas terbanyak:',
                'items' => $topAct->map(fn ($r) => "{$r->name} · {$r->act_count} aktivitas")->all(),
                'links' => [['label' => 'Buka Aktivitas Karyawan', 'url' => route('modules.index', 'activities')]],
            ];
        }

        // Siapa yang izin / sakit / tidak hadir
        if (str_contains($lower, 'siapa yang izin') || str_contains($lower, 'siapa yang sakit') || str_contains($lower, 'tidak hadir')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'attendances')) {
                return self::denied('Data Absensi');
            }
            $range = str_contains($lower, 'hari ini')
                ? ['label' => 'Hari Ini', 'start' => now()->toDateString(), 'end' => now()->toDateString()]
                : ($monthRange ?? ['label' => now()->translatedFormat('F Y'), 'start' => now()->startOfMonth()->toDateString(), 'end' => now()->endOfMonth()->toDateString()]);
            $absent = DB::table('attendances')
                ->join('employees', 'employees.id', '=', 'attendances.employee_id')
                ->whereIn('attendances.status', ['Izin', 'Sakit', 'Alpha'])
                ->whereBetween('attendances.attendance_date', [$range['start'], $range['end']])
                ->orderByDesc('attendances.attendance_date')
                ->get(['employees.name', 'attendances.status', 'attendances.attendance_date']);

            return [
                'answer' => "Catatan Izin/Sakit/Alpha pada {$range['label']}: {$absent->count()} catatan.",
                'items' => $absent->take(8)->map(fn ($r) => "{$r->attendance_date} · {$r->name} ({$r->status})")->all(),
                'links' => [['label' => 'Data Absensi', 'url' => route('modules.index', 'attendances')]],
            ];
        }

        // Rata-rata / Komponen Gaji (Tunjangan, Insentif, Potongan)
        if (str_contains($lower, 'rata-rata gaji') || str_contains($lower, 'gaji tertinggi') || str_contains($lower, 'total tunjangan') || str_contains($lower, 'total insentif') || str_contains($lower, 'total potongan')) {
            if ($user->role === 'staff' || (! MenuAccess::allowsMenu($user, 'tim1_payroll') && ! MenuAccess::allowsMenu($user, 'payrolls') && ! MenuAccess::allowsMenu($user, 'reports'))) {
                return self::denied('Statistik Penggajian');
            }
            $range = $monthRange ?? ['label' => now()->translatedFormat('F Y'), 'start' => now()->startOfMonth()->toDateString(), 'end' => now()->endOfMonth()->toDateString()];
            $stats = DB::table('payrolls')
                ->whereIn('status', ['Disetujui', 'Disetujui Direktur', 'Dibayar'])
                ->whereBetween('payroll_period', [substr($range['start'], 0, 7), substr($range['end'], 0, 7)])
                ->selectRaw('COALESCE(AVG(net_salary), 0) as avg_net, COALESCE(MAX(net_salary), 0) as max_net, COALESCE(SUM(allowance), 0) as sum_allow, COALESCE(SUM(total_incentive), 0) as sum_inc, COALESCE(SUM(deduction), 0) as sum_ded')
                ->first();

            return [
                'answer' => "Statistik Penggajian {$range['label']}: rata-rata Rp " . number_format((float) $stats->avg_net, 0, ',', '.') . ', tertinggi Rp ' . number_format((float) $stats->max_net, 0, ',', '.') . '.',
                'items' => [
                    'Total Tunjangan: Rp ' . number_format((float) $stats->sum_allow, 0, ',', '.'),
                    'Total Insentif: Rp ' . number_format((float) $stats->sum_inc, 0, ',', '.'),
                    'Total Potongan: Rp ' . number_format((float) $stats->sum_ded, 0, ',', '.'),
                ],
                'links' => MenuAccess::allowsMenu($user, 'tim1_payroll') ? [['label' => 'Buka Penggajian', 'url' => route('tim1.payroll.index')]] : [],
            ];
        }

        // Invoice Terbesar / Draft / Lunas
        if (str_contains($lower, 'invoice terbesar') || str_contains($lower, 'tagihan terbesar') || str_contains($lower, 'invoice draft') || str_contains($lower, 'invoice lunas')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'invoices')) {
                return self::denied('Data Invoice');
            }
            if (str_contains($lower, 'invoice terbesar') || str_contains($lower, 'tagihan terbesar')) {
                $topInv = DB::table('invoices')->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
                    ->where('invoices.status', '!=', 'Dibatalkan')->orderByDesc('invoices.total_amount')->limit(5)
                    ->get(['invoices.invoice_number', 'invoices.total_amount', 'invoices.status', 'clients.company_name']);

                return [
                    'answer' => 'Daftar invoice dengan nilai tagihan terbesar:',
                    'items' => $topInv->map(fn ($i) => "{$i->invoice_number} ({$i->company_name}) · Rp " . number_format((float) $i->total_amount, 0, ',', '.') . " · {$i->status}")->all(),
                    'links' => [['label' => 'Buka Data Invoice', 'url' => route('modules.index', 'invoices')]],
                ];
            }
            $targetStatus = str_contains($lower, 'draft') ? 'Draft' : 'Lunas';
            $qInvS = DB::table('invoices')->where('status', $targetStatus);

            return [
                'answer' => "Jumlah invoice berstatus {$targetStatus}: " . (clone $qInvS)->count() . ' dokumen (total Rp ' . number_format((float) (clone $qInvS)->sum('total_amount'), 0, ',', '.') . ').',
                'items' => [],
                'links' => [['label' => 'Buka Data Invoice', 'url' => route('modules.index', 'invoices')]],
            ];
        }

        // Pengeluaran Diutang / Draft
        if (str_contains($lower, 'pengeluaran diutang') || str_contains($lower, 'pengeluaran draft')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'expenses')) {
                return self::denied('Pengeluaran Perusahaan');
            }
            if (str_contains($lower, 'diutang')) {
                $qOwed = DB::table('expenses')->where('obligation_status', 'Diutang')->whereNotIn('status', ['Dibatalkan', 'Dibayar']);

                return [
                    'answer' => 'Pengeluaran Diutang yang belum dibayar: ' . (clone $qOwed)->count() . ' transaksi (total Rp ' . number_format((float) (clone $qOwed)->sum('amount'), 0, ',', '.') . ').',
                    'items' => [],
                    'links' => [['label' => 'Daftar Pengeluaran', 'url' => route('modules.index', 'expenses')]],
                ];
            }
            $qDraft = DB::table('expenses')->where('status', 'Draft');

            return [
                'answer' => 'Pengeluaran masih Draft: ' . (clone $qDraft)->count() . ' transaksi (total Rp ' . number_format((float) (clone $qDraft)->sum('amount'), 0, ',', '.') . ').',
                'items' => [],
                'links' => [['label' => 'Daftar Pengeluaran', 'url' => route('modules.index', 'expenses')]],
            ];
        }

        // Aset yang dipakai siapa saja
        if (str_contains($lower, 'aset dipakai') || str_contains($lower, 'pemegang aset') || str_contains($lower, 'inventaris dipakai')) {
            if (! MenuAccess::allowsMenu($user, 'assets')) {
                return self::denied('Inventaris Perusahaan');
            }
            $used = DB::table('assets')->where('status', 'Dipakai')->limit(8)->get(['asset_code', 'name', 'assigned_to']);

            return [
                'answer' => "Aset perusahaan yang sedang dipakai: {$used->count()} barang.",
                'items' => $used->map(fn ($a) => "{$a->asset_code} · {$a->name} (Pemegang: " . ($a->assigned_to ?: '—') . ')')->all(),
                'links' => [['label' => 'Buka Inventaris Perusahaan', 'url' => route('modules.index', 'assets')]],
            ];
        }

        // Info Perusahaan: Rekening Bank, Alamat, Kontak, Penanda Tangan
        if (str_contains($lower, 'nomor rekening') || str_contains($lower, 'rekening perusahaan') || str_contains($lower, 'rekening bank') || str_contains($lower, 'alamat perusahaan') || str_contains($lower, 'telepon perusahaan') || str_contains($lower, 'email perusahaan') || str_contains($lower, 'penanda tangan')) {
            $doc = \App\Support\DocumentSettings::all();

            return [
                'answer' => "Informasi Resmi {$doc['doc_company_name']}:",
                'items' => [
                    "Bank / Rekening: {$doc['doc_bank_name']} · {$doc['doc_bank_account_number']} (a.n. {$doc['doc_bank_account_holder']})",
                    "Kontak: {$doc['doc_company_phone']} · {$doc['doc_company_email']} · {$doc['doc_company_website']}",
                    "Alamat: {$doc['doc_company_address']}",
                    'Penanda Tangan: ' . ($doc['doc_sign_name'] ?: '—') . " ({$doc['doc_sign_title']}, {$doc['doc_sign_city']})",
                ],
                'links' => MenuAccess::allowsMenu($user, 'settings') ? [['label' => 'Pengaturan Dokumen', 'url' => route('settings.documents')]] : [],
            ];
        }

        // Metode Pembayaran / Kategori Pengeluaran Terbesar
        if (str_contains($lower, 'metode pembayaran') || str_contains($lower, 'tunai vs transfer') || str_contains($lower, 'kategori pengeluaran terbesar') || str_contains($lower, 'pengeluaran terbanyak')) {
            if (str_contains($lower, 'kategori pengeluaran') || str_contains($lower, 'pengeluaran terbanyak')) {
                if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'expenses')) {
                    return self::denied('Pengeluaran Perusahaan');
                }
                $cats = DB::table('expenses')->whereIn('status', ['Disetujui', 'Dibayar'])->groupBy('category')
                    ->selectRaw("COALESCE(category, 'Lainnya') as cat, COUNT(*) as c, COALESCE(SUM(amount), 0) as total")
                    ->orderByDesc('total')->limit(5)->get();

                return [
                    'answer' => 'Kategori pengeluaran terbesar (Disetujui/Dibayar):',
                    'items' => $cats->map(fn ($r) => "{$r->cat} · {$r->c}x · Rp " . number_format((float) $r->total, 0, ',', '.'))->all(),
                    'links' => [['label' => 'Daftar Pengeluaran', 'url' => route('modules.index', 'expenses')]],
                ];
            }
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'payments')) {
                return self::denied('Pembayaran Masuk');
            }
            $methods = DB::table('payments')->groupBy('payment_method')
                ->selectRaw("COALESCE(payment_method, 'Lainnya') as m, COUNT(*) as c, COALESCE(SUM(amount), 0) as total")
                ->orderByDesc('total')->get();

            return [
                'answer' => 'Rekap pembayaran masuk berdasarkan metode:',
                'items' => $methods->map(fn ($r) => "{$r->m} · {$r->c} transaksi · Rp " . number_format((float) $r->total, 0, ',', '.'))->all(),
                'links' => [['label' => 'Buka Pembayaran Masuk', 'url' => route('modules.index', 'payments')]],
            ];
        }

        // Karyawan tanpa foto / Anak magang / Siapa direktur-hr-finance
        if (str_contains($lower, 'belum ada foto') || str_contains($lower, 'tanpa foto') || str_contains($lower, 'belum upload foto') || str_contains($lower, 'anak magang') || str_contains($lower, 'siapa direktur') || str_contains($lower, 'siapa hr') || str_contains($lower, 'siapa finance')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'employees')) {
                return self::denied('Data Karyawan');
            }
            if (str_contains($lower, 'foto')) {
                $noPhoto = DB::table('employees')->where('employment_status', '!=', 'Nonaktif')->whereNull('file_path')->orderBy('name')->get(['employee_code', 'name']);

                return [
                    'answer' => "Karyawan aktif yang belum memiliki foto: {$noPhoto->count()} orang.",
                    'items' => $noPhoto->take(8)->map(fn ($e) => "{$e->employee_code} · {$e->name}")->all(),
                    'links' => [['label' => 'Data Karyawan', 'url' => route('modules.index', 'employees')]],
                ];
            }
            if (str_contains($lower, 'magang')) {
                $interns = DB::table('employees')->where('employment_status', 'Magang')->orderBy('name')->get(['employee_code', 'name', 'department']);

                return [
                    'answer' => "Ada {$interns->count()} karyawan berstatus Magang.",
                    'items' => $interns->take(8)->map(fn ($e) => "{$e->employee_code} · {$e->name}" . ($e->department ? " ({$e->department})" : ''))->all(),
                    'links' => [['label' => 'Data Karyawan', 'url' => route('modules.index', 'employees')]],
                ];
            }
            $roleKey = str_contains($lower, 'direktur') ? 'director' : (str_contains($lower, 'hr') ? 'hr' : 'finance');
            $roleUsers = DB::table('users')->where('role', $roleKey)->where('is_active', true)->get(['name', 'email']);

            return [
                'answer' => "Pengguna aktif dengan peran {$roleKey}: {$roleUsers->count()} orang.",
                'items' => $roleUsers->map(fn ($u) => "{$u->name} ({$u->email})")->all(),
                'links' => MenuAccess::allowsMenu($user, 'users') ? [['label' => 'Pengguna & Otorisasi', 'url' => route('users.index')]] : [],
            ];
        }

        // Batas Ukuran Upload File
        if (str_contains($lower, 'batas upload') || str_contains($lower, 'maksimal upload') || str_contains($lower, 'ukuran upload') || str_contains($lower, 'maksimal file')) {
            return [
                'answer' => 'Batas maksimal ukuran file yang diatur di sistem saat ini:',
                'items' => [
                    'Dokumen, Proposal & Lampiran Umum: ' . \App\Support\UploadLimits::maxMb('documents') . ' MB',
                    'Foto Karyawan & Inventaris: ' . \App\Support\UploadLimits::maxMb('employees') . ' MB',
                    'Foto Kunjungan Lapangan: ' . \App\Support\UploadLimits::maxMb('visit_photo') . ' MB',
                    'Rancangan Sistem (Desain/Arsip): ' . \App\Support\UploadLimits::maxMb('system_design') . ' MB',
                ],
                'links' => MenuAccess::allowsMenu($user, 'settings') ? [['label' => 'Pengaturan Upload', 'url' => route('settings.upload')]] : [],
            ];
        }

        // Pembayaran Invoice Terbaru / Hari Ini
        if (str_contains($lower, 'pembayaran terbaru') || str_contains($lower, 'pembayaran terakhir') || str_contains($lower, 'transaksi masuk') || str_contains($lower, 'pemasukan hari ini') || str_contains($lower, 'kas masuk hari ini')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'payments')) {
                return self::denied('Pembayaran Masuk');
            }
            $today = now()->toDateString();
            $isToday = str_contains($lower, 'hari ini');
            $qPay = DB::table('payments')->leftJoin('invoices', 'invoices.id', '=', 'payments.invoice_id');
            if ($isToday) {
                $qPay->where('payments.payment_date', $today);
            }
            $rows = $qPay->orderByDesc('payments.payment_date')->orderByDesc('payments.id')->limit(5)
                ->get(['payments.payment_number', 'payments.payment_date', 'payments.amount', 'invoices.invoice_number']);
            $sum = $isToday ? (float) DB::table('payments')->where('payment_date', $today)->sum('amount') : (float) $rows->sum('amount');

            return [
                'answer' => $isToday
                    ? 'Kas masuk hari ini (' . $today . '): Rp ' . number_format($sum, 0, ',', '.') . " ({$rows->count()} transaksi)."
                    : "Menampilkan {$rows->count()} pembayaran invoice terbaru:",
                'items' => $rows->map(fn ($r) => "{$r->payment_number} · " . ($r->invoice_number ?: '—') . " · {$r->payment_date} · Rp " . number_format((float) $r->amount, 0, ',', '.'))->all(),
                'links' => [['label' => 'Buka Pembayaran Masuk', 'url' => route('modules.index', 'payments')]],
            ];
        }

        // Pengeluaran Terbesar / Pengeluaran Hari Ini
        if (str_contains($lower, 'pengeluaran terbesar') || str_contains($lower, 'biaya terbesar') || str_contains($lower, 'pengeluaran hari ini') || str_contains($lower, 'biaya hari ini')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'expenses')) {
                return self::denied('Pengeluaran Perusahaan');
            }
            if (str_contains($lower, 'hari ini')) {
                $today = now()->toDateString();
                $rows = DB::table('expenses')->where('expense_date', $today)->whereIn('status', ['Disetujui', 'Dibayar'])->get(['expense_number', 'category', 'amount']);

                return [
                    'answer' => "Pengeluaran diakui hari ini ({$today}): Rp " . number_format((float) $rows->sum('amount'), 0, ',', '.') . " ({$rows->count()} transaksi).",
                    'items' => $rows->take(5)->map(fn ($r) => "{$r->expense_number} · {$r->category} · Rp " . number_format((float) $r->amount, 0, ',', '.'))->all(),
                    'links' => [['label' => 'Daftar Pengeluaran', 'url' => route('modules.index', 'expenses')]],
                ];
            }
            $range = $monthRange ?? ['label' => now()->translatedFormat('F Y'), 'start' => now()->startOfMonth()->toDateString(), 'end' => now()->endOfMonth()->toDateString()];
            $top = DB::table('expenses')->whereBetween('expense_date', [$range['start'], $range['end']])->whereIn('status', ['Disetujui', 'Dibayar'])->orderByDesc('amount')->limit(5)->get(['expense_number', 'category', 'description', 'amount']);

            return [
                'answer' => "Pengeluaran operasional terbesar {$range['label']}:",
                'items' => $top->map(fn ($r) => "{$r->expense_number} ({$r->category}) · Rp " . number_format((float) $r->amount, 0, ',', '.') . ' — ' . \Illuminate\Support\Str::limit((string) $r->description, 40))->all(),
                'links' => [['label' => 'Daftar Pengeluaran', 'url' => route('modules.index', 'expenses')]],
            ];
        }

        // Gaji belum dibayar / belum cair
        if (str_contains($lower, 'gaji belum dibayar') || str_contains($lower, 'gaji belum cair') || str_contains($lower, 'belum digaji')) {
            if ($user->role === 'staff' || (! MenuAccess::allowsMenu($user, 'tim1_payroll') && ! MenuAccess::allowsMenu($user, 'payrolls'))) {
                return self::denied('Data Penggajian');
            }
            $unpaid = DB::table('payrolls')
                ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
                ->whereIn('payrolls.status', ['Disetujui', 'Disetujui Direktur'])
                ->orderByDesc('payrolls.payroll_period')
                ->get(['payrolls.payroll_period', 'payrolls.net_salary', 'employees.name']);

            return [
                'answer' => "Ada {$unpaid->count()} slip gaji yang sudah disetujui tetapi belum dibayar (total Rp " . number_format((float) $unpaid->sum('net_salary'), 0, ',', '.') . ').',
                'items' => $unpaid->take(6)->map(fn ($p) => "{$p->payroll_period} · {$p->name} · Rp " . number_format((float) $p->net_salary, 0, ',', '.'))->all(),
                'links' => [['label' => 'Buka Penggajian', 'url' => route('tim1.payroll.index')]],
            ];
        }

        // Karyawan Ulang Tahun / Baru Bergabung
        if (str_contains($lower, 'ulang tahun') || str_contains($lower, 'ultah') || str_contains($lower, 'karyawan baru') || str_contains($lower, 'baru bergabung')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'employees')) {
                return self::denied('Data Karyawan');
            }
            $range = $monthRange ?? ['label' => now()->translatedFormat('F Y'), 'start' => now()->startOfMonth()->toDateString(), 'end' => now()->endOfMonth()->toDateString()];
            if (str_contains($lower, 'ulang tahun') || str_contains($lower, 'ultah')) {
                $monthNum = (int) substr($range['start'], 5, 2);
                $emps = DB::table('employees')->whereNotNull('birth_date')->where('employment_status', '!=', 'Nonaktif')->get(['employee_code', 'name', 'birth_date'])
                    ->filter(fn ($e) => (int) date('n', strtotime((string) $e->birth_date)) === $monthNum)->values();

                return [
                    'answer' => "Karyawan yang berulang tahun di bulan " . substr($range['label'], 0, -5) . ": {$emps->count()} orang.",
                    'items' => $emps->take(8)->map(fn ($e) => "{$e->name} ({$e->birth_date})")->all(),
                    'links' => [['label' => 'Data Karyawan', 'url' => route('modules.index', 'employees')]],
                ];
            }
            $joined = DB::table('employees')->whereBetween('join_date', [$range['start'], $range['end']])->get(['employee_code', 'name', 'join_date', 'position']);

            return [
                'answer' => "Karyawan baru bergabung pada {$range['label']}: {$joined->count()} orang.",
                'items' => $joined->take(8)->map(fn ($e) => "{$e->employee_code} · {$e->name} ({$e->join_date})")->all(),
                'links' => [['label' => 'Data Karyawan', 'url' => route('modules.index', 'employees')]],
            ];
        }

        // Ranking / Karyawan paling sering terlambat
        if (str_contains($lower, 'sering terlambat') || str_contains($lower, 'sering telat') || str_contains($lower, 'ranking telat')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'attendances')) {
                return self::denied('Rekap Keterlambatan Karyawan');
            }
            $range = $monthRange ?? ['label' => now()->translatedFormat('F Y'), 'start' => now()->startOfMonth()->toDateString(), 'end' => now()->endOfMonth()->toDateString()];
            $topLate = DB::table('attendances')
                ->join('employees', 'employees.id', '=', 'attendances.employee_id')
                ->where('attendances.status', 'Terlambat')
                ->whereBetween('attendances.attendance_date', [$range['start'], $range['end']])
                ->groupBy('employees.id', 'employees.name')
                ->selectRaw('employees.name, COUNT(*) as late_count')
                ->orderByDesc('late_count')
                ->limit(5)
                ->get();

            return [
                'answer' => $topLate->isEmpty() ? "Tidak ada catatan keterlambatan pada {$range['label']}." : "Karyawan dengan keterlambatan terbanyak pada {$range['label']}:",
                'items' => $topLate->map(fn ($r) => "{$r->name} · {$r->late_count}x terlambat")->all(),
                'links' => [['label' => 'Data Absensi', 'url' => route('modules.index', 'attendances')]],
            ];
        }

        // Arus Kas / Cashflow
        if (str_contains($lower, 'arus kas') || str_contains($lower, 'cashflow') || str_contains($lower, 'kas bersih')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'reports')) {
                return self::denied('Laporan Arus Kas');
            }
            $range = $monthRange ?? [
                'label' => now()->translatedFormat('F Y'),
                'start' => now()->startOfMonth()->toDateString(),
                'end' => now()->endOfMonth()->toDateString(),
            ];
            $kasMasuk = (float) DB::table('payments')->whereBetween('payment_date', [$range['start'], $range['end']])->sum('amount');
            $keluarOps = (float) DB::table('expenses')->where('status', 'Dibayar')->whereBetween('expense_date', [$range['start'], $range['end']])->sum('amount');
            $keluarGaji = (float) DB::table('payrolls')->where('status', 'Dibayar')->whereBetween('paid_at', [$range['start'], $range['end']])->sum('net_salary');
            $bersih = $kasMasuk - ($keluarOps + $keluarGaji);

            return [
                'answer' => "Arus Kas Bersih {$range['label']}: Rp " . number_format($bersih, 0, ',', '.') . '.',
                'items' => [
                    'Kas Masuk (Pembayaran Invoice): Rp ' . number_format($kasMasuk, 0, ',', '.'),
                    'Kas Keluar Operasional (Dibayar): Rp ' . number_format($keluarOps, 0, ',', '.'),
                    'Kas Keluar Gaji (Dibayar): Rp ' . number_format($keluarGaji, 0, ',', '.'),
                ],
                'links' => [['label' => 'Buka Laporan Penerimaan', 'url' => route('reports.index', ['type' => 'penerimaan-kas', 'start' => $range['start'], 'end' => $range['end']])]],
            ];
        }

        // Jumlah Akun / Pengguna Aktif
        if (str_contains($lower, 'jumlah akun') || str_contains($lower, 'berapa akun') || str_contains($lower, 'pengguna aktif') || str_contains($lower, 'user aktif')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'users')) {
                return self::denied('Pengguna & Otorisasi');
            }
            $totalUsers = DB::table('users')->count();
            $activeUsers = DB::table('users')->where('is_active', true)->count();

            return [
                'answer' => "Total akun pengguna di sistem: {$totalUsers} akun ({$activeUsers} aktif, " . ($totalUsers - $activeUsers) . ' nonaktif).',
                'items' => [],
                'links' => [['label' => 'Buka Pengguna & Otorisasi', 'url' => route('users.index')]],
            ];
        }

        // Ringkasan Eksekutif / Kondisi Keuangan Perusahaan
        if (str_contains($lower, 'kondisi keuangan') || str_contains($lower, 'ringkasan keuangan') || str_contains($lower, 'performa perusahaan') || str_contains($lower, 'ringkasan bulan')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'reports')) {
                return self::denied('Ringkasan Keuangan Perusahaan');
            }
            $range = $monthRange ?? [
                'label' => now()->translatedFormat('F Y'),
                'start' => now()->startOfMonth()->toDateString(),
                'end' => now()->endOfMonth()->toDateString(),
            ];
            $pStart = substr($range['start'], 0, 7);
            $pEnd = substr($range['end'], 0, 7);
            $kasMasuk = (float) DB::table('payments')->whereBetween('payment_date', [$range['start'], $range['end']])->sum('amount');
            $ops = (float) DB::table('expenses')->whereIn('status', ['Disetujui', 'Dibayar'])->whereBetween('expense_date', [$range['start'], $range['end']])->sum('amount');
            $gaji = (float) DB::table('payrolls')->whereIn('status', ['Disetujui', 'Disetujui Direktur', 'Dibayar'])->whereBetween('payroll_period', [$pStart, $pEnd])->sum('net_salary');
            $piutang = (float) DB::table('invoices')->whereNotIn('status', ['Lunas', 'Terbayar', 'Dibatalkan', 'Draft'])->selectRaw('COALESCE(SUM(total_amount - amount_paid), 0) as s')->value('s');
            $utangUang = (float) DB::table('money_debts')->whereNotIn('status', ['Lunas', 'Dibatalkan'])->sum('remaining_amount');
            $utangBrg = (float) DB::table('goods_debts')->whereNotIn('payment_status', ['Lunas', 'Dibatalkan'])->sum('remaining_amount');

            return [
                'answer' => "Ringkasan Keuangan {$range['label']}: Kas Masuk Rp " . number_format($kasMasuk, 0, ',', '.') . ', Pengeluaran + Gaji Rp ' . number_format($ops + $gaji, 0, ',', '.') . '.',
                'items' => [
                    'Kas Diterima: Rp ' . number_format($kasMasuk, 0, ',', '.'),
                    'Pengeluaran + Gaji (Disetujui/Dibayar): Rp ' . number_format($ops + $gaji, 0, ',', '.'),
                    'Piutang Berjalan: Rp ' . number_format($piutang, 0, ',', '.'),
                    'Total Sisa Utang: Rp ' . number_format($utangUang + $utangBrg, 0, ',', '.'),
                ],
                'links' => [['label' => 'Buka Laporan Terpadu', 'url' => route('reports.index', ['type' => 'ringkasan', 'start' => $range['start'], 'end' => $range['end']])]],
            ];
        }

        // Total Pajak & Total DP Diterima
        if (str_contains($lower, 'total pajak') || str_contains($lower, 'pajak invoice') || str_contains($lower, 'total dp') || str_contains($lower, 'uang muka')) {
            if ($user->role === 'staff' || (! MenuAccess::allowsMenu($user, 'invoices') && ! MenuAccess::allowsMenu($user, 'payments') && ! MenuAccess::allowsMenu($user, 'reports'))) {
                return self::denied('Data Pajak & Pembayaran');
            }
            $range = $monthRange ?? ['label' => 'Keseluruhan', 'start' => null, 'end' => null];
            if (str_contains($lower, 'pajak')) {
                $qTax = DB::table('invoices')->where('status', '!=', 'Dibatalkan');
                if ($range['start']) {
                    $qTax->whereBetween('issue_date', [$range['start'], $range['end']]);
                }

                return [
                    'answer' => "Total Pajak Invoice ({$range['label']}): Rp " . number_format((float) $qTax->sum('tax_amount'), 0, ',', '.') . '.',
                    'items' => [],
                    'links' => MenuAccess::allowsMenu($user, 'invoices') ? [['label' => 'Buka Data Invoice', 'url' => route('modules.index', 'invoices')]] : [],
                ];
            }
            $qDp = DB::table('payments')->where('payment_type', 'DP');
            if ($range['start']) {
                $qDp->whereBetween('payment_date', [$range['start'], $range['end']]);
            }

            return [
                'answer' => "Total DP (Uang Muka) diterima ({$range['label']}): Rp " . number_format((float) (clone $qDp)->sum('amount'), 0, ',', '.') . ' (' . (clone $qDp)->count() . ' transaksi).',
                'items' => [],
                'links' => MenuAccess::allowsMenu($user, 'payments') ? [['label' => 'Buka Pembayaran Masuk', 'url' => route('modules.index', 'payments')]] : [],
            ];
        }

        // Data Ditolak (Pengeluaran / Gaji / Jadwal)
        if (str_contains($lower, 'ditolak')) {
            if ($user->role === 'staff') {
                return self::denied('Daftar Pengajuan Ditolak');
            }
            $items = [];
            if (MenuAccess::allowsMenu($user, 'expenses')) {
                $items[] = 'Pengeluaran Ditolak/Batal: ' . DB::table('expenses')->where('status', 'Dibatalkan')->count();
            }
            if (MenuAccess::allowsMenu($user, 'tim1_payroll') || MenuAccess::allowsMenu($user, 'payrolls')) {
                $items[] = 'Penggajian Ditolak Direktur: ' . DB::table('payrolls')->where('status', 'Ditolak Direktur')->count();
            }
            if (MenuAccess::allowsMenu($user, 'tim1_schedules') || MenuAccess::allowsMenu($user, 'tim1_schedule_approvals')) {
                $items[] = 'Jadwal Kerja Ditolak: ' . DB::table('employee_work_schedules')->where('status', 'Ditolak')->count();
            }

            return [
                'answer' => 'Ringkasan pengajuan berstatus Ditolak / Dibatalkan:',
                'items' => $items,
                'links' => [],
            ];
        }

        // Pemasukan / Penerimaan Kas / Pendapatan / Omzet / Duit Masuk (dengan atau tanpa bulan spesifik)
        if (str_contains($lower, 'pemasukan') || str_contains($lower, 'penerimaan') || str_contains($lower, 'pendapatan') || str_contains($lower, 'omzet') || str_contains($lower, 'duit masuk') || str_contains($lower, 'uang masuk')) {
            if ($user->role === 'staff' || (! MenuAccess::allowsMenu($user, 'payments') && ! MenuAccess::allowsMenu($user, 'reports'))) {
                return self::denied('Pemasukan / Penerimaan Kas');
            }
            $payQ = DB::table('payments');
            if ($monthRange) {
                $payQ->whereBetween('payment_date', [$monthRange['start'], $monthRange['end']]);
            }
            $kasMasuk = (float) $payQ->sum('amount');
            $items = ['Total Kas Masuk (Pembayaran Masuk): Rp ' . number_format($kasMasuk, 0, ',', '.')];
            if (MenuAccess::allowsMenu($user, 'invoices') || MenuAccess::allowsMenu($user, 'reports')) {
                $invQ = DB::table('invoices')->where('status', '!=', 'Dibatalkan');
                if ($monthRange) {
                    $invQ->whereBetween('issue_date', [$monthRange['start'], $monthRange['end']]);
                }
                $items[] = 'Total Nilai Invoice (Penjualan): Rp ' . number_format((float) $invQ->sum('total_amount'), 0, ',', '.');
            }
            $periode = $monthRange ? 'bulan ' . $monthRange['label'] : 'keseluruhan';
            $reportUrl = $monthRange
                ? route('reports.index', ['type' => 'penerimaan-kas', 'start' => $monthRange['start'], 'end' => $monthRange['end']])
                : route('reports.index', ['type' => 'penerimaan-kas']);

            return [
                'answer' => "Pemasukan (penerimaan kas) {$periode}: Rp " . number_format($kasMasuk, 0, ',', '.') . '.',
                'items' => $items,
                'links' => array_values(array_filter([
                    MenuAccess::allowsMenu($user, 'reports') ? ['label' => 'Laporan Penerimaan Kas', 'url' => $reportUrl] : null,
                    MenuAccess::allowsMenu($user, 'payments') ? ['label' => 'Pembayaran Masuk', 'url' => route('modules.index', 'payments')] : null,
                ])),
            ];
        }

        // Laba / Rugi (per bulan atau bulan berjalan)
        if (str_contains($lower, 'laba') || str_contains($lower, 'rugi') || str_contains($lower, 'profit') || str_contains($lower, 'untung')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'reports')) {
                return self::denied('Laporan Laba/Rugi');
            }
            $range = $monthRange ?? [
                'label' => now()->translatedFormat('F Y'),
                'start' => now()->startOfMonth()->toDateString(),
                'end' => now()->endOfMonth()->toDateString(),
            ];
            $pStart = substr($range['start'], 0, 7);
            $pEnd = substr($range['end'], 0, 7);
            $rev = (float) DB::table('orders')->where('status', 'Selesai')->whereBetween('order_date', [$range['start'], $range['end']])->sum('total_amount');
            $ops = (float) DB::table('expenses')->whereIn('status', ['Disetujui', 'Dibayar'])->whereBetween('expense_date', [$range['start'], $range['end']])->sum('amount');
            $pay = (float) DB::table('payrolls')->whereIn('status', ['Disetujui', 'Disetujui Direktur', 'Dibayar'])->whereBetween('payroll_period', [$pStart, $pEnd])->sum('net_salary');
            $net = $rev - $ops - $pay;

            return [
                'answer' => "Ringkasan Laba/Rugi {$range['label']}: Rp " . number_format($net, 0, ',', '.') . ($net >= 0 ? ' (Surplus/Untung).' : ' (Defisit/Rugi).'),
                'items' => [
                    'Pendapatan Pesanan Selesai: Rp ' . number_format($rev, 0, ',', '.'),
                    'Pengeluaran Operasional (Disetujui/Dibayar): Rp ' . number_format($ops, 0, ',', '.'),
                    'Penggajian (Disetujui/Dibayar): Rp ' . number_format($pay, 0, ',', '.'),
                ],
                'links' => [
                    ['label' => 'Buka Laporan Laba/Rugi', 'url' => route('reports.index', ['type' => 'laba-rugi', 'start' => $range['start'], 'end' => $range['end']])],
                ],
            ];
        }

        // Invoice jatuh tempo / belum lunas / piutang
        if ((str_contains($lower, 'invoice') || str_contains($lower, 'tagihan') || str_contains($lower, 'piutang') || str_contains($lower, 'lunas') || str_contains($lower, 'jatuh tempo')) && ! str_contains($lower, 'utang')) {
            if (! MenuAccess::allowsMenu($user, 'invoices')) {
                return self::denied('Data Invoice');
            }
            $onlyOverdue = str_contains($lower, 'jatuh tempo') || str_contains($lower, 'menunggak');
            $qInv = DB::table('invoices')
                ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
                ->whereNotIn('invoices.status', ['Lunas', 'Terbayar', 'Dibatalkan', 'Draft']);
            if ($onlyOverdue) {
                $qInv->whereNotNull('invoices.due_date')->where('invoices.due_date', '<', now()->toDateString());
            }
            $rows = $qInv->orderBy('invoices.due_date')
                ->get(['invoices.id', 'invoices.invoice_number', 'invoices.total_amount', 'invoices.amount_paid', 'invoices.status', 'invoices.due_date', 'clients.company_name']);

            $totalRemaining = $rows->sum(fn ($r) => max((float) $r->total_amount - (float) $r->amount_paid, 0));
            $items = $rows->take(5)->map(function ($r): string {
                $sisa = max((float) $r->total_amount - (float) $r->amount_paid, 0);

                return "{$r->invoice_number} ({$r->company_name}) · {$r->status} · Sisa Rp " . number_format($sisa, 0, ',', '.');
            })->all();

            $prefixAns = $onlyOverdue ? 'Saat ini ada ' . $rows->count() . ' invoice jatuh tempo' : 'Saat ini ada ' . $rows->count() . ' invoice yang belum lunas';

            return [
                'answer' => $prefixAns . ' (total sisa tagihan Rp ' . number_format($totalRemaining, 0, ',', '.') . ').',
                'items' => $items,
                'links' => [
                    ['label' => 'Buka Data Invoice', 'url' => route('modules.index', 'invoices')],
                    ['label' => 'Buka Piutang & Aging', 'url' => route('piutang')],
                ],
            ];
        }

        // Pengeluaran (mendukung filter kategori spesifik & bulan + menyertakan Penggajian Disetujui/Dibayar jika berizin)
        if (str_contains($lower, 'pengeluaran') || str_contains($lower, 'biaya')) {
            if ($user->role === 'staff' || ! MenuAccess::allowsMenu($user, 'expenses')) {
                return self::denied('Pengeluaran Perusahaan');
            }
            $matchedCategory = DB::table('expenses')
                ->whereNotNull('category')
                ->distinct()
                ->pluck('category')
                ->first(fn ($cat) => trim((string) $cat) !== '' && str_contains($lower, mb_strtolower(trim((string) $cat))));
            if ($matchedCategory !== null) {
                $catQ = DB::table('expenses')->where('category', $matchedCategory)->whereIn('status', ['Disetujui', 'Dibayar']);
                if ($monthRange) {
                    $catQ->whereBetween('expense_date', [$monthRange['start'], $monthRange['end']]);
                }
                $catSum = (float) (clone $catQ)->sum('amount');
                $catCount = (clone $catQ)->count();
                $periodeLabel = $monthRange ? "bulan {$monthRange['label']}" : 'keseluruhan';

                return [
                    'answer' => "Pengeluaran kategori {$matchedCategory} ({$periodeLabel}): Rp " . number_format($catSum, 0, ',', '.') . " ({$catCount} transaksi Disetujui/Dibayar).",
                    'items' => [],
                    'links' => [['label' => 'Buka Pengeluaran', 'url' => route('modules.index', 'expenses')]],
                ];
            }
            if ($monthRange) {
                $ops = (float) DB::table('expenses')
                    ->whereBetween('expense_date', [$monthRange['start'], $monthRange['end']])
                    ->whereIn('status', ['Disetujui', 'Dibayar'])
                    ->sum('amount');
                $canPayroll = MenuAccess::allowsMenu($user, 'tim1_payroll') || MenuAccess::allowsMenu($user, 'payrolls') || MenuAccess::allowsMenu($user, 'reports');
                $gaji = $canPayroll ? (float) DB::table('payrolls')
                    ->whereIn('status', ['Disetujui', 'Disetujui Direktur', 'Dibayar'])
                    ->where(function ($q) use ($monthRange) {
                        $q->whereBetween('paid_at', [$monthRange['start'], $monthRange['end']])
                            ->orWhere(function ($q2) use ($monthRange) {
                                $q2->whereNull('paid_at')
                                    ->whereBetween('payroll_period', [substr($monthRange['start'], 0, 7), substr($monthRange['end'], 0, 7)]);
                            });
                    })
                    ->sum('net_salary') : 0.0;
                $reportUrl = route('reports.index', ['type' => 'pengeluaran', 'start' => $monthRange['start'], 'end' => $monthRange['end']]);
                $items = ['Pengeluaran Operasional (Disetujui/Dibayar): Rp ' . number_format($ops, 0, ',', '.')];
                if ($canPayroll) {
                    $items[] = 'Penggajian (Disetujui/Dibayar): Rp ' . number_format($gaji, 0, ',', '.');
                }

                return [
                    'answer' => ($canPayroll ? "Total pengeluaran diakui + gaji bulan {$monthRange['label']}: Rp " : "Total pengeluaran diakui bulan {$monthRange['label']}: Rp ") . number_format($ops + $gaji, 0, ',', '.') . '.',
                    'items' => $items,
                    'links' => array_values(array_filter([
                        MenuAccess::allowsMenu($user, 'reports') ? ['label' => 'Laporan Pengeluaran ' . $monthRange['label'], 'url' => $reportUrl] : null,
                        ['label' => 'Daftar Pengeluaran', 'url' => route('modules.index', 'expenses')],
                    ])),
                ];
            }

            $pending = DB::table('expenses')->where('status', 'Menunggu Persetujuan')->count();
            $draft = DB::table('expenses')->where('status', 'Draft')->count();
            $total = DB::table('expenses')->where('status', '!=', 'Dibatalkan')->count();

            return [
                'answer' => "Ringkasan Pengeluaran Perusahaan saat ini: {$total} transaksi aktif ({$pending} menunggu persetujuan, {$draft} masih draft).",
                'items' => [],
                'links' => [['label' => 'Buka Pengeluaran Perusahaan', 'url' => route('modules.index', 'expenses')]],
            ];
        }

        // Penggajian / Gaji (staff hanya milik sendiri; non-staff wajib punya izin payroll/laporan)
        if (str_contains($lower, 'gaji') || str_contains($lower, 'payroll')) {
            if ($user->role === 'staff') {
                if (! $user->employee_id) {
                    return self::denied('Slip Gaji');
                }
                $own = DB::table('payrolls')
                    ->where('employee_id', $user->employee_id)
                    ->whereIn('status', ['Disetujui', 'Disetujui Direktur', 'Dibayar'])
                    ->orderByDesc('payroll_period')
                    ->first();
                if (! $own) {
                    return ['answer' => 'Belum ada slip gaji Anda yang disetujui/dibayar.', 'items' => [], 'links' => MenuAccess::allowsMenu($user, 'tim1_payroll') ? [['label' => 'Buka Penggajian', 'url' => route('tim1.payroll.index')]] : []];
                }

                return [
                    'answer' => "Slip gaji terakhir Anda ({$own->payroll_period}): Rp " . number_format((float) $own->net_salary, 0, ',', '.') . " ({$own->status}).",
                    'items' => [],
                    'links' => MenuAccess::allowsMenu($user, 'tim1_payroll') ? [['label' => 'Buka Penggajian', 'url' => route('tim1.payroll.index')]] : [],
                ];
            }

            if (! MenuAccess::allowsMenu($user, 'tim1_payroll') && ! MenuAccess::allowsMenu($user, 'payrolls') && ! MenuAccess::allowsMenu($user, 'reports')) {
                return self::denied('Data Penggajian');
            }

            $range = $monthRange ?? ['label' => now()->translatedFormat('F Y'), 'start' => now()->startOfMonth()->toDateString(), 'end' => now()->endOfMonth()->toDateString()];
            $totalPay = (float) DB::table('payrolls')
                ->whereIn('status', ['Disetujui', 'Disetujui Direktur', 'Dibayar'])
                ->whereBetween('payroll_period', [substr($range['start'], 0, 7), substr($range['end'], 0, 7)])
                ->sum('net_salary');

            return [
                'answer' => "Total penggajian (Disetujui/Dibayar) {$range['label']}: Rp " . number_format($totalPay, 0, ',', '.') . '.',
                'items' => [],
                'links' => array_values(array_filter([
                    MenuAccess::allowsMenu($user, 'tim1_payroll') ? ['label' => 'Buka Penggajian', 'url' => route('tim1.payroll.index')] : null,
                    MenuAccess::allowsMenu($user, 'reports') ? ['label' => 'Laporan Pengeluaran', 'url' => route('reports.index', ['type' => 'pengeluaran', 'start' => $range['start'], 'end' => $range['end']])] : null,
                ])),
            ];
        }

        // Utang belum lunas (termasuk daftar rincian & jatuh tempo)
        if (str_contains($lower, 'utang')) {
            if (! MenuAccess::allowsMenu($user, 'utang')) {
                return self::denied('Pusat Utang');
            }
            $today = now()->toDateString();
            $onlyOverdue = str_contains($lower, 'jatuh tempo') || str_contains($lower, 'terlambat');
            $moneyQ = DB::table('money_debts')->whereNotIn('status', ['Lunas', 'Dibatalkan']);
            $goodsQ = DB::table('goods_debts')->whereNotIn('payment_status', ['Lunas', 'Dibatalkan']);
            if ($onlyOverdue) {
                $moneyQ->whereNotNull('due_date')->where('due_date', '<=', $today);
                $goodsQ->whereNotNull('due_date')->where('due_date', '<=', $today);
            }
            $money = $moneyQ->orderBy('due_date')->get(['debt_number', 'creditor', 'due_date', 'remaining_amount']);
            $goods = $goodsQ->orderBy('due_date')->get(['debt_number', 'supplier', 'item_name', 'due_date', 'remaining_amount']);
            $totalRem = $money->sum('remaining_amount') + $goods->sum('remaining_amount');
            $items = $money->take(3)->map(fn ($m) => "{$m->debt_number} ({$m->creditor}) · Jatuh tempo " . ($m->due_date ?: '—') . ' · Sisa Rp ' . number_format((float) $m->remaining_amount, 0, ',', '.'))
                ->merge($goods->take(3)->map(fn ($g) => "{$g->debt_number} ({$g->supplier} · {$g->item_name}) · Jatuh tempo " . ($g->due_date ?: '—') . ' · Sisa Rp ' . number_format((float) $g->remaining_amount, 0, ',', '.')))
                ->values()->all();

            return [
                'answer' => ($onlyOverdue ? 'Utang jatuh tempo saat ini: ' : 'Utang aktif yang belum lunas: ') . $money->count() . ' Utang Uang dan ' . $goods->count() . ' Utang Barang (total sisa Rp ' . number_format((float) $totalRem, 0, ',', '.') . ').',
                'items' => $items,
                'links' => [['label' => 'Buka Pusat Utang', 'url' => route('debts.index')]],
            ];
        }

        // Karyawan (termasuk filter status: Tetap, Tidak Tetap, Kontrak, Magang, Nonaktif)
        if (str_contains($lower, 'karyawan') || str_contains($lower, 'pegawai')) {
            if (! MenuAccess::allowsMenu($user, 'employees')) {
                return self::denied('Data Karyawan');
            }
            if ($user->role === 'staff') {
                return [
                    'answer' => 'Sebagai akun staff, Anda hanya dapat melihat data profil dan absensi pribadi Anda sendiri.',
                    'items' => [],
                    'links' => [['label' => 'Buka Profil Saya', 'url' => route('profile.show')]],
                ];
            }
            if (str_contains($lower, 'belum punya akun') || str_contains($lower, 'tanpa akun') || str_contains($lower, 'akun belum')) {
                $linkedIds = DB::table('users')->whereNotNull('employee_id')->pluck('employee_id')->all();
                $noAcc = DB::table('employees')->where('employment_status', '!=', 'Nonaktif')->whereNotIn('id', $linkedIds)->orderBy('name')->get(['employee_code', 'name', 'position']);

                return [
                    'answer' => "Ada {$noAcc->count()} karyawan aktif yang belum memiliki akun login.",
                    'items' => $noAcc->take(8)->map(fn ($e) => "{$e->employee_code} · {$e->name}" . ($e->position ? " ({$e->position})" : ''))->all(),
                    'links' => array_values(array_filter([
                        MenuAccess::allowsMenu($user, 'users') ? ['label' => 'Pengguna & Otorisasi', 'url' => route('users.index')] : null,
                        ['label' => 'Data Karyawan', 'url' => route('modules.index', 'employees')],
                    ])),
                ];
            }
            $matchedDept = DB::table('employees')
                ->whereNotNull('department')
                ->distinct()
                ->pluck('department')
                ->first(fn ($dept) => mb_strlen(trim((string) $dept)) >= 2 && preg_match('/\b' . preg_quote(mb_strtolower(trim((string) $dept)), '/') . '\b/u', $lower));
            if ($matchedDept !== null) {
                $deptEmps = DB::table('employees')->where('department', $matchedDept)->orderBy('name')->get(['employee_code', 'name', 'position', 'employment_status']);

                return [
                    'answer' => "Ada {$deptEmps->count()} karyawan di departemen {$matchedDept}.",
                    'items' => $deptEmps->take(8)->map(fn ($e) => "{$e->employee_code} · {$e->name} ({$e->employment_status})")->all(),
                    'links' => [['label' => 'Data Karyawan', 'url' => route('modules.index', 'employees')]],
                ];
            }
            foreach (['tidak tetap' => 'Tidak Tetap', 'tetap' => 'Tetap', 'kontrak' => 'Kontrak', 'magang' => 'Magang', 'nonaktif' => 'Nonaktif'] as $kw => $statusLabel) {
                if (str_contains($lower, $kw)) {
                    $matched = DB::table('employees')->where('employment_status', $statusLabel)->orderBy('name')->get(['employee_code', 'name', 'position']);

                    return [
                        'answer' => "Ada {$matched->count()} karyawan berstatus {$statusLabel}.",
                        'items' => $matched->take(8)->map(fn ($e) => "{$e->employee_code} · {$e->name}" . ($e->position ? " ({$e->position})" : ''))->all(),
                        'links' => [['label' => "Lihat Karyawan {$statusLabel}", 'url' => route('modules.index', 'employees')]],
                    ];
                }
            }
            $total = DB::table('employees')->count();
            $aktif = DB::table('employees')->where('employment_status', '!=', 'Nonaktif')->count();
            $statusBreakdown = [
                'Tetap: ' . DB::table('employees')->where('employment_status', 'Tetap')->count(),
                'Tidak Tetap: ' . DB::table('employees')->where('employment_status', 'Tidak Tetap')->count(),
                'Kontrak: ' . DB::table('employees')->where('employment_status', 'Kontrak')->count(),
                'Magang: ' . DB::table('employees')->where('employment_status', 'Magang')->count(),
                'Nonaktif: ' . DB::table('employees')->where('employment_status', 'Nonaktif')->count(),
            ];

            return [
                'answer' => "Total data karyawan di sistem: {$total} orang ({$aktif} aktif, " . ($total - $aktif) . ' nonaktif).',
                'items' => $statusBreakdown,
                'links' => [['label' => 'Buka Data Karyawan', 'url' => route('modules.index', 'employees')]],
            ];
        }

        // Absensi / Terlambat / Telat / Alpha / Hadir Hari Ini
        if (str_contains($lower, 'absen') || str_contains($lower, 'terlambat') || str_contains($lower, 'telat') || str_contains($lower, 'alpha') || str_contains($lower, 'kehadiran') || str_contains($lower, 'hadir')) {
            if (! MenuAccess::allowsMenu($user, 'attendances')) {
                return self::denied('Data Absensi');
            }
            $qAtt = DB::table('attendances')->join('employees', 'employees.id', '=', 'attendances.employee_id');
            if ($user->role === 'staff') {
                $qAtt->where('attendances.employee_id', $user->employee_id);
            }
            $isToday = str_contains($lower, 'hari ini');
            $range = $isToday
                ? ['label' => 'Hari Ini (' . now()->toDateString() . ')', 'start' => now()->toDateString(), 'end' => now()->toDateString()]
                : ($monthRange ?? [
                    'label' => now()->translatedFormat('F Y'),
                    'start' => now()->startOfMonth()->toDateString(),
                    'end' => now()->endOfMonth()->toDateString(),
                ]);
            $rows = (clone $qAtt)->whereBetween('attendances.attendance_date', [$range['start'], $range['end']])
                ->get(['attendances.status', 'attendances.attendance_date', 'employees.name']);
            $late = $rows->where('status', 'Terlambat');
            $alpha = $rows->where('status', 'Alpha');

            return [
                'answer' => "Rekap Absensi {$range['label']}: {$rows->count()} catatan ({$late->count()} terlambat, {$alpha->count()} alpha).",
                'items' => $late->merge($alpha)->take(6)->map(fn ($r) => "{$r->attendance_date} · {$r->name} ({$r->status})")->values()->all(),
                'links' => [['label' => $user->role === 'staff' ? 'Absensi Saya' : 'Data Absensi', 'url' => route('modules.index', 'attendances')]],
            ];
        }

        // Pesanan / Penjualan / Order
        if (str_contains($lower, 'pesanan') || str_contains($lower, 'order') || str_contains($lower, 'penjualan')) {
            if (! MenuAccess::allowsMenu($user, 'orders')) {
                return self::denied('Pemesanan / Penjualan');
            }
            if (str_contains($lower, 'terbesar')) {
                $topOrd = DB::table('orders')->join('clients', 'clients.id', '=', 'orders.client_id')
                    ->where('orders.status', '!=', 'Dibatalkan')->orderByDesc('orders.total_amount')->limit(5)
                    ->get(['orders.order_number', 'orders.total_amount', 'orders.status', 'clients.company_name']);

                return [
                    'answer' => 'Daftar pesanan dengan nilai terbesar:',
                    'items' => $topOrd->map(fn ($o) => "{$o->order_number} ({$o->company_name}) · Rp " . number_format((float) $o->total_amount, 0, ',', '.') . " · {$o->status}")->all(),
                    'links' => [['label' => 'Buka Pemesanan', 'url' => route('modules.index', 'orders')]],
                ];
            }
            $qOrd = DB::table('orders')->where('status', '!=', 'Dibatalkan');
            if ($monthRange) {
                $qOrd->whereBetween('order_date', [$monthRange['start'], $monthRange['end']]);
            }
            $orders = $qOrd->get(['order_number', 'status', 'progress', 'total_amount']);
            $proses = $orders->where('status', 'Proses');
            $selesai = $orders->where('status', 'Selesai');

            return [
                'answer' => 'Total Pesanan aktif' . ($monthRange ? " {$monthRange['label']}" : '') . ": {$orders->count()} pesanan ({$proses->count()} proses, {$selesai->count()} selesai) senilai Rp " . number_format((float) $orders->sum('total_amount'), 0, ',', '.') . '.',
                'items' => $proses->take(5)->map(fn ($o) => "{$o->order_number} · Proses {$o->progress}% · Rp " . number_format((float) $o->total_amount, 0, ',', '.'))->values()->all(),
                'links' => [['label' => 'Buka Pemesanan', 'url' => route('modules.index', 'orders')]],
            ];
        }

        // Produk
        if (str_contains($lower, 'produk')) {
            if (! MenuAccess::allowsMenu($user, 'products')) {
                return self::denied('Data Produk');
            }
            $total = DB::table('products')->count();
            $aktif = DB::table('products')->where('status', 'Aktif')->count();
            $qProd = DB::table('products');
            if (str_contains($lower, 'termahal')) {
                $qProd->orderByDesc('price');
            } elseif (str_contains($lower, 'termurah')) {
                $qProd->orderBy('price');
            } else {
                $qProd->orderByDesc('id');
            }
            $sample = $qProd->limit(5)->get(['product_code', 'name', 'price', 'status'])
                ->map(fn ($p) => "{$p->product_code} · {$p->name} (Rp " . number_format((float) $p->price, 0, ',', '.') . " · {$p->status})")->all();

            return [
                'answer' => "Total Data Produk: {$total} item ({$aktif} aktif). Untuk menambah produk, wajib isi Nama Produk, Harga, dan Status.",
                'items' => $sample,
                'links' => [['label' => 'Buka Data Produk', 'url' => route('modules.index', 'products')]],
            ];
        }

        // Klien
        if (str_contains($lower, 'klien') || str_contains($lower, 'pelanggan')) {
            if (! MenuAccess::allowsMenu($user, 'clients')) {
                return self::denied('Data Klien');
            }
            $total = DB::table('clients')->count();
            $aktif = DB::table('clients')->where('status', 'Aktif')->count();
            $sample = DB::table('clients')->orderByDesc('id')->limit(5)->get(['client_code', 'company_name', 'status'])
                ->map(fn ($c) => "{$c->client_code} · {$c->company_name} ({$c->status})")->all();

            return [
                'answer' => "Total Data Klien: {$total} klien ({$aktif} aktif).",
                'items' => $sample,
                'links' => [['label' => 'Buka Data Klien', 'url' => route('modules.index', 'clients')]],
            ];
        }

        // Mitra
        if (str_contains($lower, 'mitra') || str_contains($lower, 'vendor')) {
            if (! MenuAccess::allowsMenu($user, 'partners')) {
                return self::denied('Mitra Kerja Sama');
            }
            $total = DB::table('partners')->count();
            $aktif = DB::table('partners')->where('status', 'Aktif')->count();
            $sample = DB::table('partners')->orderByDesc('id')->limit(5)->get(['partner_code', 'name', 'status'])
                ->map(fn ($p) => "{$p->partner_code} · {$p->name} ({$p->status})")->all();

            return [
                'answer' => "Total Mitra Kerja Sama: {$total} mitra ({$aktif} aktif).",
                'items' => $sample,
                'links' => [['label' => 'Buka Mitra Kerja Sama', 'url' => route('modules.index', 'partners')]],
            ];
        }

        // Inventaris / Aset
        if (str_contains($lower, 'inventaris') || str_contains($lower, 'aset') || str_contains($lower, 'nilai aset')) {
            if (! MenuAccess::allowsMenu($user, 'assets')) {
                return self::denied('Inventaris Perusahaan');
            }
            $total = DB::table('assets')->count();
            $tersedia = DB::table('assets')->where('status', 'Tersedia')->count();
            $dipakai = DB::table('assets')->where('status', 'Dipakai')->count();
            $perbaikan = DB::table('assets')->where('status', 'Perbaikan')->count();
            $rusak = DB::table('assets')->where('status', 'Rusak')->count();
            $totalValue = (float) DB::table('assets')->sum('acquisition_cost');

            return [
                'answer' => "Total Inventaris / Aset Perusahaan: {$total} barang (nilai perolehan Rp " . number_format($totalValue, 0, ',', '.') . ').',
                'items' => [
                    "Tersedia: {$tersedia} · Dipakai: {$dipakai} · Perbaikan: {$perbaikan} · Rusak: {$rusak}",
                ],
                'links' => [['label' => 'Buka Inventaris Perusahaan', 'url' => route('modules.index', 'assets')]],
            ];
        }

        // Role & Hak Akses Saya
        if (str_contains($lower, 'role saya') || str_contains($lower, 'hak akses saya') || str_contains($lower, 'izin saya') || str_contains($lower, 'menu apa saja')) {
            $allowedMenus = [];
            foreach (MenuAccess::catalog() as $group) {
                foreach ($group['items'] ?? [] as $item) {
                    if (MenuAccess::allowsMenu($user, $item['key'])) {
                        $allowedMenus[] = $item['label'];
                    }
                }
            }

            return [
                'answer' => 'Peran akun Anda saat ini adalah ' . str_replace('_', ' ', $user->role) . ' (' . count($allowedMenus) . ' menu aktif).',
                'items' => array_slice($allowedMenus, 0, 10),
                'links' => [['label' => 'Buka Profil Saya', 'url' => route('profile.show')]],
            ];
        }

        // Jadwal Kerja
        if (str_contains($lower, 'jadwal')) {
            if (! MenuAccess::allowsMenu($user, 'tim1_schedules') && ! MenuAccess::allowsMenu($user, 'tim1_schedule_approvals')) {
                return self::denied('Jadwal Kerja');
            }
            $today = now()->toDateString();
            $qSched = DB::table('employee_work_schedules');
            if ($user->role === 'staff') {
                $qSched->where('employee_id', $user->employee_id);
            }
            $total = (clone $qSched)->count();
            $pending = (clone $qSched)->where('status', 'Menunggu Persetujuan')->count();
            $todayList = (clone $qSched)
                ->join('employees', 'employees.id', '=', 'employee_work_schedules.employee_id')
                ->where('employee_work_schedules.schedule_date', $today)
                ->where('employee_work_schedules.status', 'Disetujui')
                ->get(['employees.name', 'employee_work_schedules.start_at', 'employee_work_schedules.end_at', 'employee_work_schedules.work_type']);
            $links = [];
            if (MenuAccess::allowsMenu($user, 'tim1_schedules')) {
                $links[] = ['label' => 'Buka Jadwal Kerja', 'url' => route('tim1.schedules.index')];
            }
            if (MenuAccess::allowsMenu($user, 'tim1_schedule_approvals')) {
                $links[] = ['label' => 'Persetujuan Jadwal', 'url' => route('tim1.schedules.approvals')];
            }

            return [
                'answer' => "Data Jadwal Kerja: {$total} jadwal ({$pending} menunggu persetujuan, {$todayList->count()} jadwal disetujui hari ini).",
                'items' => $todayList->take(6)->map(fn ($s) => "{$s->name} · {$s->start_at}-{$s->end_at} ({$s->work_type})")->all(),
                'links' => $links,
            ];
        }

        // Kunjungan Lapangan
        if (str_contains($lower, 'kunjungan')) {
            if (! MenuAccess::allowsMenu($user, 'tim1_visits')) {
                return self::denied('Laporan Kunjungan');
            }
            $qVisit = DB::table('activity_reports');
            if ($user->role === 'staff') {
                $qVisit->where('user_id', $user->id);
            }
            $total = (clone $qVisit)->count();
            $recent = (clone $qVisit)->orderByDesc('report_date')->orderByDesc('id')->limit(3)->get(['company_name', 'report_date', 'status'])
                ->map(fn ($v) => ($v->company_name ?: 'Kunjungan') . ' · ' . ($v->report_date ?: '—') . ' (' . $v->status . ')')->all();

            return [
                'answer' => "Total Laporan Kunjungan: {$total} laporan.",
                'items' => $recent,
                'links' => [['label' => 'Buka Laporan Kunjungan', 'url' => route('tim1.visits.index')]],
            ];
        }

        // Rancangan Sistem
        if (str_contains($lower, 'rancangan') || str_contains($lower, 'desain sistem')) {
            if (! MenuAccess::allowsMenu($user, 'system_design')) {
                return self::denied('Rancangan Sistem');
            }
            $total = DB::table('system_designs')->count();
            $recent = DB::table('system_designs')->orderByDesc('id')->limit(4)->get(['title', 'client_info'])
                ->map(fn ($d) => $d->title . ($d->client_info ? " ({$d->client_info})" : ''))->all();

            return [
                'answer' => "Total proyek di Rancangan Sistem: {$total} rancangan.",
                'items' => $recent,
                'links' => [['label' => 'Buka Rancangan Sistem', 'url' => route('system-design.index')]],
            ];
        }

        // Aktivitas Karyawan
        if (str_contains($lower, 'aktivitas') || str_contains($lower, 'progres kerja')) {
            if (! MenuAccess::allowsMenu($user, 'activities')) {
                return self::denied('Aktivitas Karyawan');
            }
            $qAct = DB::table('activities')->join('employees', 'employees.id', '=', 'activities.employee_id');
            if ($user->role === 'staff') {
                $qAct->where('activities.employee_id', $user->employee_id);
            }
            $total = (clone $qAct)->count();
            $proses = (clone $qAct)->where('activities.status', 'Proses')->count();
            $selesai = (clone $qAct)->where('activities.status', 'Selesai')->count();
            $activeItems = (clone $qAct)
                ->where('activities.status', 'Proses')
                ->orderByDesc('activities.activity_date')
                ->limit(5)
                ->get(['activities.title', 'activities.progress', 'employees.name'])
                ->map(fn ($a) => "{$a->title} ({$a->name} · {$a->progress}%)")
                ->all();

            return [
                'answer' => "Data Aktivitas Karyawan: {$total} aktivitas ({$proses} proses, {$selesai} selesai).",
                'items' => $activeItems,
                'links' => [['label' => 'Buka Aktivitas Karyawan', 'url' => route('modules.index', 'activities')]],
            ];
        }

        // Surat Masuk & Keluar
        if (str_contains($lower, 'surat')) {
            if (! MenuAccess::allowsMenu($user, 'letters')) {
                return self::denied('Surat Masuk & Keluar');
            }
            $masuk = DB::table('letters')->where('letter_type', 'Surat Masuk')->count();
            $keluar = DB::table('letters')->where('letter_type', 'Surat Keluar')->count();
            $recentLetters = DB::table('letters')->orderByDesc('letter_date')->orderByDesc('id')->limit(4)->get(['letter_number', 'letter_type', 'subject', 'letter_date']);

            return [
                'answer' => "Arsip Surat: {$masuk} Surat Masuk dan {$keluar} Surat Keluar.",
                'items' => $recentLetters->map(fn ($l) => "{$l->letter_number} ({$l->letter_type}) · " . ($l->subject ?: '—') . " · {$l->letter_date}")->all(),
                'links' => [['label' => 'Buka Surat Masuk & Keluar', 'url' => route('modules.index', 'letters')]],
            ];
        }

        // Dokumen Administrasi & Legalitas & Kontrak
        if (str_contains($lower, 'dokumen administrasi') || str_contains($lower, 'kategori dokumen')) {
            if (! MenuAccess::allowsMenu($user, 'administrative_documents')) {
                return self::denied('Dokumen Administrasi');
            }
            $total = DB::table('administrative_documents')->count();
            $byCat = DB::table('administrative_documents')->groupBy('category')->selectRaw("COALESCE(category, 'Lainnya') as cat, COUNT(*) as c")->orderByDesc('c')->limit(5)->get();

            return [
                'answer' => "Total Dokumen Administrasi tersimpan: {$total} dokumen.",
                'items' => $byCat->map(fn ($b) => "{$b->cat}: {$b->c} dokumen")->all(),
                'links' => [['label' => 'Buka Dokumen Administrasi', 'url' => route('modules.index', 'administrative_documents')]],
            ];
        }

        if (str_contains($lower, 'legalitas') || str_contains($lower, 'kontrak')) {
            if (! MenuAccess::allowsMenu($user, 'legal_documents') && ! MenuAccess::allowsMenu($user, 'contracts')) {
                return self::denied('Dokumen & Legal');
            }
            $soon = now()->addDays(30)->toDateString();
            $legal = DB::table('legal_documents')->where('status', 'Aktif')->count();
            $contracts = DB::table('contracts')->count();
            $expiringContracts = DB::table('contracts')->whereNotNull('end_date')->where('end_date', '<=', $soon)->orderBy('end_date')->limit(3)->get(['contract_number', 'title', 'end_date']);
            $expiringLegal = DB::table('legal_documents')->whereNotNull('expires_at')->where('expires_at', '<=', $soon)->orderBy('expires_at')->limit(3)->get(['document_number', 'document_name', 'expires_at']);
            $items = $expiringContracts->map(fn ($c) => "Kontrak {$c->contract_number} ({$c->title}) berakhir {$c->end_date}")
                ->merge($expiringLegal->map(fn ($l) => "Legal {$l->document_number} ({$l->document_name}) kedaluwarsa {$l->expires_at}"))
                ->values()->all();

            return [
                'answer' => "Arsip Dokumen & Legal: {$legal} dokumen legalitas aktif dan {$contracts} kontrak" . ($items !== [] ? ' (ada yang segera habis/kedaluwarsa dalam 30 hari).' : '.'),
                'items' => $items,
                'links' => [['label' => 'Buka Dokumen & Legal', 'url' => route('modules.index', MenuAccess::allowsMenu($user, 'contracts') ? 'contracts' : 'legal_documents')]],
            ];
        }

        // Proposal & Dokumen Administrasi
        if (str_contains($lower, 'proposal')) {
            if (! MenuAccess::allowsMenu($user, 'proposals')) {
                return self::denied('Proposal');
            }
            $draft = DB::table('proposals')->where('is_archived', false)->where('proposal_type', 'Draft Proposal')->count();
            $fix = DB::table('proposals')->where('is_archived', false)->where('proposal_type', 'Proposal Fix')->count();
            $archived = DB::table('proposals')->where('is_archived', true)->count();

            return [
                'answer' => "Data Proposal: {$draft} Draft Proposal, {$fix} Proposal Fix, dan {$archived} arsip.",
                'items' => [],
                'links' => [['label' => 'Buka Proposal', 'url' => route('proposals.index')]],
            ];
        }

        return null;
    }

    /** @return array{answer: string, items: array<int, string>, links: array<int, array{label: string, url: string}>} */
    private static function denied(string $label): array
    {
        return [
            'answer' => "Akun Anda tidak memiliki izin akses untuk melihat {$label}.",
            'items' => [],
            'links' => [],
        ];
    }
}
