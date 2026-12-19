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

        // 1. Cari nomor kode/dokumen spesifik (mis. INV-2026-005, ORD-2026-002, PAY-2026-004, KRY-..., PRP-..., ADM-...)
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
        $prefix = strtoupper(explode('-', str_replace('DEMO-', '', $code))[0] ?? '');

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
        }

        // Cocokkan nama karyawan (non-staff)
        if ($user->role !== 'staff' && MenuAccess::allowsMenu($user, 'employees')) {
            $employees = DB::table('employees')->get(['id', 'employee_code', 'name', 'department', 'position', 'employment_status']);
            $matchedEmp = $employees->first(function (object $e) use ($lower): bool {
                $name = mb_strtolower(trim((string) ($e->name ?? '')));

                return $name !== '' && mb_strlen($name) >= 3 && str_contains($lower, $name);
            });

            if ($matchedEmp) {
                $latestAtt = DB::table('attendances')->where('employee_id', $matchedEmp->id)->orderByDesc('attendance_date')->first();
                $items = [
                    'Kode / Status: ' . $matchedEmp->employee_code . ' · ' . $matchedEmp->employment_status,
                    'Jabatan / Dept: ' . ($matchedEmp->position ?: '—') . ' · ' . ($matchedEmp->department ?: '—'),
                ];
                if ($latestAtt) {
                    $items[] = 'Absensi Terakhir: ' . $latestAtt->attendance_date . ' (' . $latestAtt->status . ')';
                }

                return [
                    'answer' => "Data Karyawan {$matchedEmp->name} ({$matchedEmp->employment_status}).",
                    'items' => $items,
                    'links' => [
                        ['label' => 'Riwayat Karyawan', 'url' => route('modules.history', ['employees', $matchedEmp->id])],
                        ['label' => 'Daftar Karyawan', 'url' => route('modules.index', 'employees')],
                    ],
                ];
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

        return null;
    }

    private static function parseMonthRange(string $lower): ?array
    {
        $months = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
            'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        ];
        foreach ($months as $name => $num) {
            if (preg_match('/\b' . $name . '(?:\s+(\d{4}))?\b/u', $lower, $m)) {
                $year = ! empty($m[1]) ? (int) $m[1] : (int) now()->format('Y');
                $start = \Illuminate\Support\Carbon::create($year, $num, 1)->startOfMonth()->toDateString();
                $end = \Illuminate\Support\Carbon::create($year, $num, 1)->endOfMonth()->toDateString();

                return ['label' => ucfirst($name) . ' ' . $year, 'start' => $start, 'end' => $end];
            }
        }

        return null;
    }

    private static function queryLiveData(User $user, string $lower): ?array
    {
        $monthRange = self::parseMonthRange($lower);

        // Pemasukan / Penerimaan Kas / Pendapatan (dengan atau tanpa bulan spesifik)
        if (str_contains($lower, 'pemasukan') || str_contains($lower, 'penerimaan') || str_contains($lower, 'pendapatan')) {
            if (! MenuAccess::allowsMenu($user, 'payments') && ! MenuAccess::allowsMenu($user, 'reports')) {
                return self::denied('Pemasukan / Penerimaan Kas');
            }
            $payQ = DB::table('payments');
            $invQ = DB::table('invoices')->where('status', '!=', 'Dibatalkan');
            if ($monthRange) {
                $payQ->whereBetween('payment_date', [$monthRange['start'], $monthRange['end']]);
                $invQ->whereBetween('issue_date', [$monthRange['start'], $monthRange['end']]);
            }
            $kasMasuk = (float) $payQ->sum('amount');
            $penjualan = (float) $invQ->sum('total_amount');
            $periode = $monthRange ? 'bulan ' . $monthRange['label'] : 'keseluruhan';
            $reportUrl = $monthRange
                ? route('reports.index', ['type' => 'penerimaan-kas', 'start' => $monthRange['start'], 'end' => $monthRange['end']])
                : route('reports.index', ['type' => 'penerimaan-kas']);

            return [
                'answer' => "Pemasukan (penerimaan kas) {$periode}: Rp " . number_format($kasMasuk, 0, ',', '.') . '.',
                'items' => [
                    'Total Kas Masuk (Pembayaran Masuk): Rp ' . number_format($kasMasuk, 0, ',', '.'),
                    'Total Nilai Invoice (Penjualan): Rp ' . number_format($penjualan, 0, ',', '.'),
                ],
                'links' => array_values(array_filter([
                    MenuAccess::allowsMenu($user, 'reports') ? ['label' => 'Laporan Penerimaan Kas', 'url' => $reportUrl] : null,
                    MenuAccess::allowsMenu($user, 'payments') ? ['label' => 'Pembayaran Masuk', 'url' => route('modules.index', 'payments')] : null,
                ])),
            ];
        }

        // Invoice belum lunas / jatuh tempo / piutang
        if (str_contains($lower, 'invoice') || str_contains($lower, 'tagihan') || str_contains($lower, 'piutang') || str_contains($lower, 'lunas')) {
            if (! MenuAccess::allowsMenu($user, 'invoices')) {
                return self::denied('Data Invoice');
            }
            $rows = DB::table('invoices')
                ->leftJoin('clients', 'clients.id', '=', 'invoices.client_id')
                ->whereNotIn('invoices.status', ['Lunas', 'Terbayar', 'Dibatalkan'])
                ->orderBy('invoices.due_date')
                ->get(['invoices.id', 'invoices.invoice_number', 'invoices.total_amount', 'invoices.amount_paid', 'invoices.status', 'clients.company_name']);

            $totalRemaining = $rows->sum(fn ($r) => max((float) $r->total_amount - (float) $r->amount_paid, 0));
            $items = $rows->take(5)->map(function ($r): string {
                $sisa = max((float) $r->total_amount - (float) $r->amount_paid, 0);

                return "{$r->invoice_number} ({$r->company_name}) · {$r->status} · Sisa Rp " . number_format($sisa, 0, ',', '.');
            })->all();

            return [
                'answer' => 'Saat ini ada ' . $rows->count() . ' invoice yang belum lunas (total sisa tagihan Rp ' . number_format($totalRemaining, 0, ',', '.') . ').',
                'items' => $items,
                'links' => [
                    ['label' => 'Buka Data Invoice', 'url' => route('modules.index', 'invoices')],
                    ['label' => 'Buka Piutang & Aging', 'url' => route('piutang')],
                ],
            ];
        }

        // Pengeluaran (mendukung filter bulan spesifik + menyertakan Penggajian Dibayar)
        if (str_contains($lower, 'pengeluaran') || str_contains($lower, 'biaya')) {
            if (! MenuAccess::allowsMenu($user, 'expenses')) {
                return self::denied('Pengeluaran Perusahaan');
            }
            if ($monthRange) {
                $ops = (float) DB::table('expenses')
                    ->whereBetween('expense_date', [$monthRange['start'], $monthRange['end']])
                    ->whereIn('status', ['Disetujui', 'Dibayar'])
                    ->sum('amount');
                $gaji = (float) DB::table('payrolls')
                    ->where('status', 'Dibayar')
                    ->whereBetween('paid_at', [$monthRange['start'], $monthRange['end']])
                    ->sum('net_salary');
                $reportUrl = route('reports.index', ['type' => 'pengeluaran', 'start' => $monthRange['start'], 'end' => $monthRange['end']]);

                return [
                    'answer' => "Total pengeluaran diakui + gaji dibayar bulan {$monthRange['label']}: Rp " . number_format($ops + $gaji, 0, ',', '.') . '.',
                    'items' => [
                        'Pengeluaran Operasional (Disetujui/Dibayar): Rp ' . number_format($ops, 0, ',', '.'),
                        'Penggajian Dibayar: Rp ' . number_format($gaji, 0, ',', '.'),
                    ],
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

        // Utang belum lunas
        if (str_contains($lower, 'utang')) {
            if (! MenuAccess::allowsMenu($user, 'utang')) {
                return self::denied('Pusat Utang');
            }
            $money = DB::table('money_debts')->whereNotIn('status', ['Lunas', 'Dibatalkan'])->get(['remaining_amount']);
            $goods = DB::table('goods_debts')->whereNotIn('payment_status', ['Lunas', 'Dibatalkan'])->get(['remaining_amount']);
            $totalRem = $money->sum('remaining_amount') + $goods->sum('remaining_amount');

            return [
                'answer' => 'Utang aktif yang belum lunas: ' . $money->count() . ' Utang Uang dan ' . $goods->count() . ' Utang Barang (total sisa Rp ' . number_format((float) $totalRem, 0, ',', '.') . ').',
                'items' => [],
                'links' => [['label' => 'Buka Pusat Utang', 'url' => route('debts.index')]],
            ];
        }

        // Karyawan (termasuk filter status: Tetap, Tidak Tetap, Kontrak, Magang, Nonaktif)
        if (str_contains($lower, 'karyawan')) {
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

        // Produk
        if (str_contains($lower, 'produk')) {
            if (! MenuAccess::allowsMenu($user, 'products')) {
                return self::denied('Data Produk');
            }
            $total = DB::table('products')->count();
            $aktif = DB::table('products')->where('status', 'Aktif')->count();
            $sample = DB::table('products')->orderByDesc('id')->limit(5)->get(['product_code', 'name', 'price', 'status'])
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
        if (str_contains($lower, 'inventaris') || str_contains($lower, 'aset')) {
            if (! MenuAccess::allowsMenu($user, 'assets')) {
                return self::denied('Inventaris Perusahaan');
            }
            $total = DB::table('assets')->count();
            $tersedia = DB::table('assets')->where('status', 'Tersedia')->count();
            $dipakai = DB::table('assets')->where('status', 'Dipakai')->count();

            return [
                'answer' => "Total Inventaris / Aset Perusahaan: {$total} barang ({$tersedia} tersedia, {$dipakai} dipakai).",
                'items' => [],
                'links' => [['label' => 'Buka Inventaris Perusahaan', 'url' => route('modules.index', 'assets')]],
            ];
        }

        // Jadwal Kerja
        if (str_contains($lower, 'jadwal')) {
            if (! MenuAccess::allowsMenu($user, 'tim1_schedules') && ! MenuAccess::allowsMenu($user, 'tim1_schedule_approvals')) {
                return self::denied('Jadwal Kerja');
            }
            $qSched = DB::table('employee_work_schedules');
            if ($user->role === 'staff') {
                $qSched->where('employee_id', $user->employee_id);
            }
            $total = (clone $qSched)->count();
            $pending = (clone $qSched)->where('status', 'Menunggu Persetujuan')->count();
            $links = [];
            if (MenuAccess::allowsMenu($user, 'tim1_schedules')) {
                $links[] = ['label' => 'Buka Jadwal Kerja', 'url' => route('tim1.schedules.index')];
            }
            if (MenuAccess::allowsMenu($user, 'tim1_schedule_approvals')) {
                $links[] = ['label' => 'Persetujuan Jadwal', 'url' => route('tim1.schedules.approvals')];
            }

            return [
                'answer' => "Data Jadwal Kerja: {$total} jadwal ({$pending} menunggu persetujuan).",
                'items' => [],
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
        if (str_contains($lower, 'rancangan')) {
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
        if (str_contains($lower, 'aktivitas')) {
            if (! MenuAccess::allowsMenu($user, 'activities')) {
                return self::denied('Aktivitas Karyawan');
            }
            $qAct = DB::table('activities');
            if ($user->role === 'staff') {
                $qAct->where('employee_id', $user->employee_id);
            }
            $total = (clone $qAct)->count();
            $proses = (clone $qAct)->where('status', 'Proses')->count();
            $selesai = (clone $qAct)->where('status', 'Selesai')->count();

            return [
                'answer' => "Data Aktivitas Karyawan: {$total} aktivitas ({$proses} proses, {$selesai} selesai).",
                'items' => [],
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

            return [
                'answer' => "Arsip Surat: {$masuk} Surat Masuk dan {$keluar} Surat Keluar.",
                'items' => [],
                'links' => [['label' => 'Buka Surat Masuk & Keluar', 'url' => route('modules.index', 'letters')]],
            ];
        }

        // Dokumen Administrasi & Legalitas & Kontrak
        if (str_contains($lower, 'dokumen administrasi')) {
            if (! MenuAccess::allowsMenu($user, 'administrative_documents')) {
                return self::denied('Dokumen Administrasi');
            }
            $total = DB::table('administrative_documents')->count();

            return [
                'answer' => "Total Dokumen Administrasi tersimpan: {$total} dokumen.",
                'items' => [],
                'links' => [['label' => 'Buka Dokumen Administrasi', 'url' => route('modules.index', 'administrative_documents')]],
            ];
        }

        if (str_contains($lower, 'legalitas') || str_contains($lower, 'kontrak')) {
            if (! MenuAccess::allowsMenu($user, 'legal_documents') && ! MenuAccess::allowsMenu($user, 'contracts')) {
                return self::denied('Dokumen & Legal');
            }
            $legal = DB::table('legal_documents')->where('status', 'Aktif')->count();
            $contracts = DB::table('contracts')->count();

            return [
                'answer' => "Arsip Dokumen & Legal: {$legal} dokumen legalitas aktif dan {$contracts} kontrak.",
                'items' => [],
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

            return [
                'answer' => "Data Proposal aktif saat ini: {$draft} Draft Proposal dan {$fix} Proposal Fix.",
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
