@extends('layouts.app')
@section('title', $d['title'])
@section('heading', $d['title'])

@section('content')
    @php $workflow = $d['workflow'] ?? null; @endphp
    <div class="page-intro">
        <div>
            <h1>{{ $d['title'] }}</h1>
            <p>
                @if($module === 'activities' && auth()->user()->role === 'staff')
                    Perbarui progres aktivitas yang tercatat atas nama Anda.
                @else
                    Kelola dan pantau {{ strtolower($d['singular']) }} perusahaan dalam satu halaman.
                @endif
            </p>
        </div>
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            @if(in_array($module, ['utang', 'money_debts', 'goods_debts'], true))
                <a class="btn secondary" href="{{ route('debts.index') }}">← Daftar Utang Terpadu</a>
            @endif
            @if(auth()->user()->role !== 'staff' && (! $workflow || auth()->user()->hasRole($workflow['maker_roles'])) && \App\Support\MenuAccess::allowsAction(auth()->user(), $module, 'create'))
                @php
                    $activeLetterType = ($module === 'letters' && in_array($filters['letter_type'] ?? '', ['Surat Masuk', 'Surat Keluar'], true))
                        ? $filters['letter_type']
                        : null;
                    $activeProposalType = ($module === 'proposals' && in_array($filters['proposal_type'] ?? '', ['Draft Proposal', 'Proposal Fix'], true))
                        ? $filters['proposal_type']
                        : null;
                    $createUrl = $activeLetterType
                        ? route('modules.create', ['module' => $module, 'letter_type' => $activeLetterType])
                        : ($activeProposalType
                            ? route('modules.create', ['module' => $module, 'proposal_type' => $activeProposalType])
                            : route('modules.create', $module));
                    $createLabel = $activeLetterType ? "Tambah {$activeLetterType}" : ($activeProposalType ? "Tambah {$activeProposalType}" : "Tambah {$d['singular']}");
                @endphp
                <a class="btn primary" href="{{ $createUrl }}">＋ {{ $createLabel }}</a>
            @endif
        </div>
    </div>

    @php
        $u = auth()->user();
        $canPiutang = \App\Support\MenuAccess::allowsMenu($u, 'piutang')
            && $u->hasRole(\App\Http\Controllers\ReceivableController::ROLES);
        $moduleTabs = match (true) {
            in_array($module, ['invoices', 'payments'], true) => array_filter([
                \App\Support\MenuAccess::allowsMenu($u, 'invoices')
                    ? ['label' => 'Invoice', 'url' => route('modules.index', 'invoices'), 'active' => $module === 'invoices']
                    : null,
                $canPiutang
                    ? ['label' => 'Piutang & Aging', 'url' => route('piutang'), 'active' => false]
                    : null,
                \App\Support\MenuAccess::allowsMenu($u, 'payments')
                    ? ['label' => 'Pembayaran Masuk', 'url' => route('modules.index', 'payments'), 'active' => $module === 'payments']
                    : null,
                \App\Support\MenuAccess::allowsMenu($u, 'payments')
                    ? ['label' => 'Kwitansi Pembayaran', 'url' => route('receipts.index'), 'active' => false]
                    : null,
            ]),
            in_array($module, ['assets', 'asset_categories'], true) => array_filter([
                \App\Support\MenuAccess::allowsMenu($u, 'assets')
                    ? ['label' => 'Inventaris Perusahaan', 'url' => route('modules.index', 'assets'), 'active' => $module === 'assets']
                    : null,
                \App\Support\MenuAccess::allowsMenu($u, 'asset_categories')
                    ? ['label' => 'Kategori Aset', 'url' => route('modules.index', 'asset_categories'), 'active' => $module === 'asset_categories']
                    : null,
            ]),
            in_array($module, ['administrative_documents', 'administrative_document_categories'], true) => array_filter([
                \App\Support\MenuAccess::allowsMenu($u, 'administrative_documents')
                    ? ['label' => 'Dokumen Administrasi', 'url' => route('modules.index', 'administrative_documents'), 'active' => $module === 'administrative_documents']
                    : null,
                \App\Support\MenuAccess::allowsMenu($u, 'administrative_document_categories')
                    ? ['label' => 'Kategori Dokumen', 'url' => route('modules.index', 'administrative_document_categories'), 'active' => $module === 'administrative_document_categories']
                    : null,
            ]),
            in_array($module, ['expenses', 'expense_categories'], true) => array_filter([
                \App\Support\MenuAccess::allowsMenu($u, 'expenses')
                    ? ['label' => 'Pengeluaran Perusahaan', 'url' => route('modules.index', 'expenses'), 'active' => $module === 'expenses']
                    : null,
                \App\Support\MenuAccess::allowsMenu($u, 'expense_categories')
                    ? ['label' => 'Kategori Pengeluaran', 'url' => route('modules.index', 'expense_categories'), 'active' => $module === 'expense_categories']
                    : null,
            ]),
            $module === 'activities' => array_filter([
                \App\Support\MenuAccess::allowsMenu($u, 'activities')
                    ? ['label' => 'Aktivitas Karyawan', 'url' => route('modules.index', 'activities'), 'active' => true]
                    : null,
                \App\Support\MenuAccess::allowsMenu($u, 'tim1_visits')
                    ? ['label' => 'Laporan Kunjungan', 'url' => route('tim1.visits.index'), 'active' => false]
                    : null,
            ]),
            in_array($module, ['clients', 'partners'], true) => array_filter([
                \App\Support\MenuAccess::allowsMenu($u, 'clients')
                    ? ['label' => 'Data Klien', 'url' => route('modules.index', 'clients'), 'active' => $module === 'clients']
                    : null,
                \App\Support\MenuAccess::allowsMenu($u, 'partners')
                    ? ['label' => 'Mitra Kerja Sama', 'url' => route('modules.index', 'partners'), 'active' => $module === 'partners']
                    : null,
            ]),
            in_array($module, ['contracts', 'legal_documents'], true) => array_filter([
                \App\Support\MenuAccess::allowsMenu($u, 'contracts')
                    ? ['label' => 'Arsip Kontrak', 'url' => route('modules.index', 'contracts'), 'active' => $module === 'contracts']
                    : null,
                \App\Support\MenuAccess::allowsMenu($u, 'legal_documents')
                    ? ['label' => 'Legalitas Perusahaan', 'url' => route('modules.index', 'legal_documents'), 'active' => $module === 'legal_documents']
                    : null,
            ]),
            $module === 'letters' => [
                ['label' => 'Semua Surat', 'url' => route('modules.index', 'letters'), 'active' => empty($filters['letter_type'])],
                ['label' => 'Surat Masuk', 'url' => route('modules.index', ['module' => 'letters', 'letter_type' => 'Surat Masuk']), 'active' => ($filters['letter_type'] ?? '') === 'Surat Masuk'],
                ['label' => 'Surat Keluar', 'url' => route('modules.index', ['module' => 'letters', 'letter_type' => 'Surat Keluar']), 'active' => ($filters['letter_type'] ?? '') === 'Surat Keluar'],
            ],
            $module === 'proposals' => [
                ['label' => 'Semua Proposal', 'url' => route('modules.index', 'proposals'), 'active' => empty($filters['proposal_type'])],
                ['label' => 'Draft Proposal', 'url' => route('modules.index', ['module' => 'proposals', 'proposal_type' => 'Draft Proposal']), 'active' => ($filters['proposal_type'] ?? '') === 'Draft Proposal'],
                ['label' => 'Proposal Fix', 'url' => route('modules.index', ['module' => 'proposals', 'proposal_type' => 'Proposal Fix']), 'active' => ($filters['proposal_type'] ?? '') === 'Proposal Fix'],
            ],
            default => [],
        };
    @endphp
    <x-module-tabs :tabs="$moduleTabs" />

    @if(session('generated_credentials'))
        <section class="panel credentials-panel">
            <div class="panel-head">
                <div>
                    <h2>Kredensial Akun Baru</h2>
                    <p>Catat dan serahkan kepada karyawan. Kata sandi hanya ditampilkan sekali di halaman ini.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Kode Karyawan</th><th>Nama</th><th>Email Login</th><th>Kata Sandi Sementara</th></tr>
                    </thead>
                    <tbody>
                        @foreach(session('generated_credentials') as $credential)
                            <tr>
                                <td class="strong">{{ $credential['employee_code'] }}</td>
                                <td>{{ $credential['name'] }}</td>
                                <td><code>{{ $credential['email'] }}</code></td>
                                <td><code>{{ $credential['password'] }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($workflow)
        <p class="form-hint workflow-hint">
            <strong>Alur persetujuan:</strong>
            Operations input Draft
            @if($workflow['pending_status'])
                → diajukan ({{ $workflow['pending_status'] }})
            @endif
            → Finance setujui ({{ $workflow['approved_status'] }})
            → Finance tandai {{ $workflow['paid_status'] }}.
            Data yang sudah diajukan/disetujui terkunci dari perubahan.
        </p>
    @endif

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Daftar {{ $d['title'] }}</h2>
                <p>{{ $rows->total() }} data ditemukan</p>
            </div>
        </div>

        <form class="toolbar module-filter-form"
              method="GET"
              action="{{ route('modules.index', $module) }}">
            @if($module === 'letters' && ! empty($filters['letter_type']))
                <input type="hidden" name="letter_type" value="{{ $filters['letter_type'] }}">
            @endif
            @if($module === 'proposals' && ! empty($filters['proposal_type']))
                <input type="hidden" name="proposal_type" value="{{ $filters['proposal_type'] }}">
            @endif
            <label class="search-field">
                <span>Cari data</span>
                <input type="search"
                       name="q"
                       value="{{ $search }}"
                       placeholder="Masukkan kata kunci...">
                @error('q')
                    <small class="field-error">{{ $message }}</small>
                @enderror
            </label>

            @foreach($filterFields as $key => $filter)
                @continue($module === 'letters' && $key === 'letter_type' && ! empty($filters['letter_type']))
                <label class="search-field">
                    <span>{{ $filter['label'] }}</span>
                    @if($filter['type'] === 'select')
                        <select name="{{ $key }}">
                            <option value="">{{ $filter['empty_label'] ?? 'Semua' }}</option>
                            @foreach($filter['options'] as $option)
                                <option value="{{ $option }}"
                                    @selected(($filters[$key] ?? '') === (string) $option)>
                                    {{ $option }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        <input type="{{ $filter['type'] === 'relation_text' ? 'search' : $filter['type'] }}"
                               name="{{ $key }}"
                               value="{{ $filters[$key] ?? '' }}"
                               placeholder="{{ $filter['type'] === 'relation_text' ? 'Cari nama...' : '' }}">
                    @endif
                    @error($key)
                        <small class="field-error">{{ $message }}</small>
                    @enderror
                </label>
            @endforeach

            <div class="filter-actions">
                <button class="btn secondary" type="submit">Terapkan Filter</button>
                @php
                    $resetUrl = ($module === 'letters' && ! empty($filters['letter_type']))
                        ? route('modules.index', ['module' => $module, 'letter_type' => $filters['letter_type']])
                        : route('modules.index', $module);
                @endphp
                <a class="btn ghost" href="{{ $resetUrl }}">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            @php
                $tableFields = array_values(array_filter($d['fields'], function ($f) use ($module, $filters) {
                    if (($f['table'] ?? true) === false) {
                        return false;
                    }
                    if ($module === 'letters' && ! empty($filters['letter_type']) && $f['name'] === 'letter_type') {
                        return false;
                    }
                    return true;
                }));
            @endphp
            <table>
                <thead>
                    <tr>
                        @foreach($tableFields as $field)
                            <th>{{ ($field['type'] ?? '') === 'file' ? \App\Support\UploadLimits::formatFieldLabel($field['label'], $module) : $field['label'] }}</th>
                        @endforeach
                        <th class="actions-col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            @foreach($tableFields as $field)
                                @php $value = $row->{$field['name']} ?? ''; @endphp
                                <td>
                                    @if(($field['type'] === 'number' && str_contains($field['name'], 'salary')) || in_array($field['name'], ['total_amount', 'unit_price', 'amount', 'contract_value', 'acquisition_cost', 'basic_salary', 'allowance', 'deduction', 'net_salary', 'subtotal', 'tax_amount', 'amount_paid', 'price', 'credit_limit', 'due_amount']))
                                        <span class="strong">Rp {{ number_format((float) $value, 0, ',', '.') }}</span>
                                    @elseif($field['type'] === 'date' && $value)
                                        {{ \Carbon\Carbon::parse($value)->format('d/m/Y') }}
                                    @elseif($field['type'] === 'file')
                                        @if($row->file_path)
                                            @if(\App\Support\MenuAccess::allowsAction($u, $module, 'download'))
                                                <a class="table-link" href="{{ route('modules.file', [$module, $row->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat</a>
                                                · <a class="table-link" href="{{ route('modules.file', [$module, $row->id]) }}">Unduh</a>
                                            @else
                                                <span class="muted">Terlampir</span>
                                            @endif
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    @elseif($field['type'] === 'relation')
                                        {{ $field['relation'] === 'employees'
                                            ? (\Illuminate\Support\Facades\DB::table('employees')->where('id', $value)->value('name') ?? '—')
                                            : ($field['relation'] === 'clients'
                                                ? (\Illuminate\Support\Facades\DB::table('clients')->where('id', $value)->value('company_name') ?? '—')
                                                : (\Illuminate\Support\Facades\DB::table($field['relation'])->where('id', $value)->value(match($field['relation']){'invoices'=>'invoice_number','products'=>'name','partners'=>'name','utang'=>'name','orders'=>'order_number','expense_categories'=>'name','asset_categories'=>'name','system_designs'=>'title',default=>'id'}) ?? '—')) }}
                                    @elseif($field['name'] === 'progress')
                                        <span class="progress-cell">
                                            <span class="progress-track">
                                                <span class="progress-fill" style="width: {{ max(0, min(100, (int) $value)) }}%"></span>
                                            </span>
                                            <span class="progress-label">{{ (int) $value }}%</span>
                                        </span>
                                    @elseif(in_array($field['name'], ['status', 'employment_status', 'asset_condition', 'letter_type'], true))
                                        <span class="status {{ \Illuminate\Support\Str::slug((string) $value) }}">{{ $value ?: '—' }}</span>
                                    @elseif($module === 'orders' && $field['name'] === 'order_number')
                                        <div>{{ $value ?: '—' }}</div>
                                        @if($invoicedOrderIds->has($row->id))
                                            <small class="tag tag-ok" title="Pesanan ini sudah memiliki invoice">✓ Ditagih</small>
                                        @elseif(($row->status ?? null) !== 'Dibatalkan')
                                            <a class="tag tag-warn" href="{{ route('modules.edit', [$module, $row->id]) }}" title="Belum ada invoice — buka pesanan untuk membuat invoice">⚠ Belum ditagih</a>
                                        @endif
                                    @else
                                        {{ \Illuminate\Support\Str::limit((string) $value, 65) ?: '—' }}
                                    @endif
                                </td>
                            @endforeach
                            <td>
                                @php
                                    $status = $row->status ?? null;
                                    $isMaker = $workflow && auth()->user()->hasRole($workflow['maker_roles']);
                                    $isChecker = $workflow && auth()->user()->hasRole($workflow['checker_roles']);
                                    $isApprover = $isChecker;
                                    $canEdit = auth()->user()->role !== 'staff'
                                        && \App\Support\MenuAccess::allowsAction($u, $module, 'update')
                                        && (! $workflow || ($isMaker && in_array($status, $workflow['editable_statuses'], true)));
                                    $approvalFrom = $workflow
                                        ? ($workflow['pending_status'] ? [$workflow['pending_status']] : [$workflow['draft_status']])
                                        : [];
                                    $approvedStatuses = $workflow ? [$workflow['approved_status']] : [];
                                    $returnable = $workflow
                                        ? array_values(array_unique(array_filter([$workflow['pending_status'], $workflow['approved_status']])))
                                        : [];
                                    $canSubmit = $workflow && $isMaker && $workflow['pending_status'] && in_array($status, $workflow['editable_statuses'], true);
                                    $canEditOwnActivity = auth()->user()->role === 'staff' && $module === 'activities';
                                @endphp
                                <div class="row-actions">
                                    @if($canEdit)
                                        <a href="{{ route('modules.edit', [$module, $row->id]) }}">Ubah</a>
                                    @endif

                                    @if($canEditOwnActivity)
                                        <a href="{{ route('activities.progress.edit', $row->id) }}">Ubah Progres</a>
                                    @endif

                                    <a href="{{ route('modules.history', [$module, $row->id]) }}">Riwayat</a>

                                    @if($module === 'orders')
                                        <a href="{{ route('system-design.create', ['order_id' => $row->id]) }}">Rancangan Sistem ↗</a>
                                    @endif

                                    @if($module === 'invoices')
                                        <a href="{{ route('invoices.detail', $row->id) }}">Detail</a>
                                        <a href="{{ route('invoices.print', $row->id) }}" target="_blank" rel="noopener">Cetak</a>
                                        @if(! in_array($row->status, ['Lunas', 'Terbayar', 'Dibatalkan'], true) && \App\Support\MenuAccess::allowsAction(auth()->user(), 'payments', 'create'))
                                            <a href="{{ route('modules.create', ['payments', 'invoice_id' => $row->id]) }}">+ Bayar</a>
                                        @endif
                                    @endif

                                    @if($module === 'payments')
                                        <a href="{{ route('payments.receipt', $row->id) }}" target="_blank" rel="noopener">Cetak Kwitansi</a>
                                        @if(! empty($row->invoice_id) && \App\Support\MenuAccess::allowsMenu($u, 'invoices'))
                                            <a href="{{ route('invoices.detail', $row->invoice_id) }}">Detail Invoice</a>
                                        @endif
                                    @endif

                                    @if($canSubmit)
                                        <form method="POST" action="{{ route('modules.submit', [$module, $row->id]) }}">
                                            @csrf
                                            <button class="link-primary" type="submit">Ajukan</button>
                                        </form>
                                    @endif

                                    @if($isApprover && in_array($status, $approvalFrom, true))
                                        <form method="POST" action="{{ route('modules.approve', [$module, $row->id]) }}">
                                            @csrf
                                            <button class="link-success" type="submit">Setujui</button>
                                        </form>
                                    @endif

                                    @if($isChecker && in_array($status, $approvedStatuses, true))
                                        @if($module === 'expenses')
                                            <button class="link-success" type="button" onclick="document.getElementById('pay-expense-dialog-{{ $row->id }}').showModal()">Tandai Dibayar</button>
                                            <dialog id="pay-expense-dialog-{{ $row->id }}" style="border:1px solid #d1d5db;border-radius:12px;padding:20px;max-width:460px;width:92%;text-align:left;box-shadow:0 20px 25px -5px rgba(0,0,0,.15);">
                                                <h3 style="margin:0 0 4px;font-size:16px;">Tandai Pengeluaran Dibayar</h3>
                                                <p style="margin:0 0 12px;font-size:13px;color:#475569;">{{ $row->expense_number ?? ('#'.$row->id) }} — {{ $row->item_name ?? '-' }}</p>
                                                <form method="POST" action="{{ route('modules.pay', [$module, $row->id]) }}" style="display:grid;gap:12px;">
                                                    @csrf
                                                    <div class="field">
                                                        <label for="pay_method_{{ $row->id }}">Metode Pembayaran</label>
                                                        <select id="pay_method_{{ $row->id }}" name="payment_method">
                                                            <option value="">Gunakan metode pengajuan ({{ $row->payment_method ?: '-' }})</option>
                                                            @foreach(['Transfer', 'Tunai', 'QRIS', 'Kartu', 'Lainnya'] as $pm)
                                                                <option value="{{ $pm }}">{{ $pm }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="field">
                                                        <label for="pay_account_{{ $row->id }}">Akun/Kas/Rekening</label>
                                                        <input id="pay_account_{{ $row->id }}" type="text" name="paid_account" value="{{ $row->paid_account ?? '' }}" maxlength="120" placeholder="Opsional, misal BCA / Kas Kecil">
                                                    </div>
                                                    <div class="field">
                                                        <label for="pay_ref_{{ $row->id }}">Nomor Referensi/Bukti</label>
                                                        <input id="pay_ref_{{ $row->id }}" type="text" name="payment_reference" value="{{ $row->payment_reference ?? '' }}" maxlength="120" placeholder="Opsional, misal TRF-2026-01">
                                                    </div>
                                                    <div class="field">
                                                        <label for="pay_note_{{ $row->id }}">Keterangan Pembayaran</label>
                                                        <textarea id="pay_note_{{ $row->id }}" name="payment_note" rows="2" maxlength="1500" placeholder="Opsional">{{ $row->payment_note ?? '' }}</textarea>
                                                    </div>
                                                    <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:4px;">
                                                        <button class="btn" type="button" onclick="this.closest('dialog').close()">Batal</button>
                                                        <button class="btn btn-primary" type="submit">Simpan &amp; Tandai Dibayar</button>
                                                    </div>
                                                </form>
                                            </dialog>
                                        @else
                                            <form method="POST" action="{{ route('modules.pay', [$module, $row->id]) }}">
                                                @csrf
                                                <button class="link-success" type="submit">Tandai Dibayar</button>
                                            </form>
                                        @endif
                                    @endif

                                    @if(($isChecker || $isApprover) && in_array($status, $returnable, true))
                                        <div x-data="{ openReturn: false, returnReason: '' }">
                                            <button class="link-danger" type="button" @click="openReturn = true">Kembalikan</button>
                                            <div class="modal-backdrop" x-show="openReturn" x-cloak
                                                 @click.self="openReturn = false" style="display: none">
                                                <div class="modal-panel" role="dialog" aria-modal="true"
                                                     aria-labelledby="return-title-{{ $row->id }}">
                                                    <div class="modal-header">
                                                        <h3 id="return-title-{{ $row->id }}">Kembalikan ke Draft</h3>
                                                        <button type="button" class="btn secondary btn-sm" @click="openReturn = false" aria-label="Tutup">×</button>
                                                    </div>
                                                    <p>Data akan dikembalikan ke Draft agar dapat diperbaiki oleh maker. Alasan wajib diisi dan akan tercatat di riwayat audit.</p>
                                                    <form method="POST" action="{{ route('modules.return', [$module, $row->id]) }}">
                                                        @csrf
                                                        <label for="return-reason-{{ $row->id }}">Alasan pengembalian</label>
                                                        <textarea id="return-reason-{{ $row->id }}" name="reason"
                                                                  x-model="returnReason" rows="4" maxlength="1000"
                                                                  placeholder="Contoh: nominal gaji tidak sesuai kontrak" required></textarea>
                                                        <small class="modal-count"><span x-text="returnReason.length"></span>/1000 karakter</small>
                                                        <div class="modal-actions">
                                                            <button class="btn secondary" type="button" @click="openReturn = false">Batal</button>
                                                            <button class="btn danger" type="submit" :disabled="!returnReason.trim()">Kembalikan</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    @if($module === 'expenses' && $row->status === 'Dibayar' && $isChecker)
                                        <div x-data="{ openCancel: false, cancelReason: '' }">
                                            <button class="link-danger" type="button" @click="openCancel = true">Batalkan</button>
                                            <div class="modal-backdrop" x-show="openCancel" x-cloak
                                                 @click.self="openCancel = false" style="display: none">
                                                <div class="modal-panel" role="dialog" aria-modal="true"
                                                     aria-labelledby="cancel-title-{{ $row->id }}">
                                                    <div class="modal-header">
                                                        <h3 id="cancel-title-{{ $row->id }}">Batalkan Pengeluaran</h3>
                                                        <button type="button" class="btn secondary btn-sm" @click="openCancel = false" aria-label="Tutup">×</button>
                                                    </div>
                                                    <p>Transaksi yang sudah dibayar dibatalkan, bukan dihapus. Riwayat pembayaran dan audit trail tetap tersimpan. Alasan wajib diisi.</p>
                                                    <form method="POST" action="{{ route('modules.cancel', [$module, $row->id]) }}">
                                                        @csrf
                                                        <label for="cancel-reason-{{ $row->id }}">Alasan pembatalan</label>
                                                        <textarea id="cancel-reason-{{ $row->id }}" name="reason"
                                                                  x-model="cancelReason" rows="4" maxlength="1000" required
                                                                  placeholder="Contoh: pembayaran duplikat"></textarea>
                                                        <small class="modal-count"><span x-text="cancelReason.length"></span>/1000 karakter</small>
                                                        <div class="modal-actions">
                                                            <button class="btn secondary" type="button" @click="openCancel = false">Batal</button>
                                                            <button class="btn danger" type="submit" :disabled="!cancelReason.trim()">Batalkan Transaksi</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    @if(in_array($module, ['money_debts', 'goods_debts']) && auth()->user()->hasRole(['finance', 'super_admin']) && ! in_array($row->payment_status ?? $row->status, ['Lunas', 'Dibatalkan']))
                                        <a href="{{ route('debts.payment.create', [$module, $row->id]) }}">Bayar/Cicil</a>
                                    @endif

                                    @if(! $workflow && auth()->user()->role !== 'staff' && ! in_array($module, ['payrolls', 'invoices', 'expenses', 'money_debts', 'goods_debts']) && \App\Support\MenuAccess::allowsAction($u, $module, 'delete'))
                                        <form method="POST" action="{{ route('modules.destroy', [$module, $row->id]) }}"
                                              data-confirm="Yakin ingin menghapus data ini? Tindakan ini tidak dapat dibatalkan.">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link-danger" type="submit">Hapus</button>
                                        </form>
                                    @endif

                                    @if(auth()->user()->role === 'staff' && ! $canEditOwnActivity)
                                        <span class="muted">Hanya lihat</span>
                                    @elseif($workflow && ! $canEdit && ! $isMaker && ! $isChecker)
                                        <span class="muted">Hanya lihat</span>
                                    @elseif($workflow && $isMaker && ! $isChecker && ! $canEdit && ! $canSubmit)
                                        @if($status === $workflow['paid_status'])
                                            <span class="muted">Sudah Dibayar</span>
                                        @elseif(in_array($status, $approvedStatuses, true))
                                            <span class="muted">Menunggu Pembayaran</span>
                                        @else
                                            <span class="muted">Menunggu Finance</span>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($tableFields) + 1 }}" class="empty">
                                Belum ada data {{ strtolower($d['singular']) }}.
                                @if(auth()->user()->role !== 'staff')
                                    Silakan tambahkan data pertama menggunakan tombol di atas.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="pagination">
            @include('components.pagination', [
                'paginator' => $rows
            ])
        </div>
    </section>
@endsection
