@extends('layouts.app')
@section('title', 'Proposal')
@section('heading', 'Proposal')

@section('content')
    @php($u = auth()->user())
    @php($canCreate = $u->role !== 'staff' && \App\Support\MenuAccess::allowsAction($u, 'proposals', 'create'))
    @php($canUpdate = $u->role !== 'staff' && \App\Support\MenuAccess::allowsAction($u, 'proposals', 'update'))
    @php($canDelete = $u->role !== 'staff' && \App\Support\MenuAccess::allowsAction($u, 'proposals', 'delete'))

    <div class="page-intro">
        <div>
            <h1>{{ $type ?: ($showArchived ? 'Arsip Proposal' : 'Proposal') }}</h1>
            <p>Kelola penawaran mulai dari Draft Proposal hingga Proposal Fix, lengkap dengan rincian harga, persetujuan, dan tindak lanjut.</p>
        </div>
        <div class="toolbar">
            @if($canCreate)
                <a class="btn primary" href="{{ route('proposals.create', $type ? ['proposal_type' => $type] : []) }}">＋ Buat {{ $type ?: 'Proposal' }}</a>
            @endif
        </div>
    </div>

    <x-module-tabs :tabs="[
        ['label' => 'Semua Proposal', 'url' => route('proposals.index'), 'active' => $type === '' && ! $showArchived],
        ['label' => 'Draft Proposal', 'url' => route('proposals.index', ['proposal_type' => 'Draft Proposal']), 'active' => $type === 'Draft Proposal' && ! $showArchived],
        ['label' => 'Proposal Fix', 'url' => route('proposals.index', ['proposal_type' => 'Proposal Fix']), 'active' => $type === 'Proposal Fix' && ! $showArchived],
        ['label' => 'Arsip', 'url' => route('proposals.index', ['archived' => 1]), 'active' => $showArchived],
    ]" />

    {{-- Laporan Ringkas --}}
    <div class="stat-grid" style="margin-bottom: 16px;">
        <div class="stat-card">
            <span class="stat-card-label">Total Proposal</span>
            <strong class="stat-card-value">{{ $summary['total'] }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Total Nilai</span>
            <strong class="stat-card-value">Rp {{ number_format($summary['total_value'], 0, ',', '.') }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Proposal Deal</span>
            <strong class="stat-card-value">{{ $summary['won'] }} ({{ $summary['win_rate'] }}%)</strong>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Draft &amp; Review</span>
            <strong class="stat-card-value">{{ ($summary['by_status']['Draft'] ?? 0) + ($summary['by_status']['Review'] ?? 0) }}</strong>
        </div>
    </div>

    <div class="panel">
        <form class="toolbar module-filter-form" method="GET" action="{{ route('proposals.index') }}">
            @if($type !== '') <input type="hidden" name="proposal_type" value="{{ $type }}"> @endif
            @if($showArchived) <input type="hidden" name="archived" value="1"> @endif

            <label class="search-field">
                <span>Cari</span>
                <input type="search" name="q" value="{{ $q }}" placeholder="Nomor, judul, instansi...">
            </label>

            <label class="search-field">
                <span>Status</span>
                <select name="status">
                    <option value="">Semua Status</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                    @endforeach
                </select>
            </label>

            <label class="search-field">
                <span>Klien</span>
                <select name="client_id">
                    <option value="">Semua Klien</option>
                    @foreach($clients as $cid => $cname)
                        <option value="{{ $cid }}" @selected($clientId === (int) $cid)>{{ $cname }}</option>
                    @endforeach
                </select>
            </label>

            <label class="search-field">
                <span>Penyusun</span>
                <select name="author_id">
                    <option value="">Semua Penyusun</option>
                    @foreach($authors as $uid => $uname)
                        <option value="{{ $uid }}" @selected($authorId === (int) $uid)>{{ $uname }}</option>
                    @endforeach
                </select>
            </label>

            <label class="search-field">
                <span>Tahun</span>
                <input type="number" name="year" value="{{ $year }}" placeholder="2026" min="2020" max="2099">
            </label>

            <div class="filter-actions">
                <button class="btn secondary" type="submit">Terapkan</button>
                <a class="btn secondary" href="{{ route('proposals.index', $type ? ['proposal_type' => $type] : []) }}">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Jenis</th>
                        <th>Judul</th>
                        <th>Klien / Instansi</th>
                        <th>Layanan</th>
                        <th>Total Harga</th>
                        <th>Status</th>
                        <th>Penyusun</th>
                        <th>Tanggal</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>
                                <a class="table-link strong" href="{{ route('proposals.show', $row->id) }}">{{ $row->proposal_number }}</a>
                                <div class="muted" style="font-size:11px">v{{ $row->version ?? 1 }}</div>
                            </td>
                            <td>
                                <span class="tag {{ $row->proposal_type === 'Proposal Fix' ? 'tag-ok' : 'tag-warn' }}">{{ $row->proposal_type }}</span>
                            </td>
                            <td>
                                <a class="table-link" href="{{ route('proposals.show', $row->id) }}">{{ $row->title }}</a>
                            </td>
                            <td>{{ $row->client_company ?: ($row->prospect_name ?: '—') }}</td>
                            <td>{{ $row->service_type ?: '—' }}</td>
                            <td class="strong">Rp {{ number_format((float) $row->total_amount, 0, ',', '.') }}</td>
                            <td><span class="status {{ \Illuminate\Support\Str::slug($row->status) }}">{{ $row->status }}</span></td>
                            <td>{{ $row->author_name ?: '—' }}</td>
                            <td style="font-size:12px">
                                <div>{{ \Carbon\Carbon::parse($row->proposal_date)->format('d/m/Y') }}</div>
                                <div class="muted">{{ $row->updated_at ? \Carbon\Carbon::parse($row->updated_at)->format('d/m/Y H:i') : '—' }}</div>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('proposals.show', $row->id) }}">Lihat</a>
                                    @if($canUpdate)
                                        <a href="{{ route('proposals.edit', $row->id) }}">Ubah</a>
                                    @endif
                                    @if($canCreate)
                                        <form method="POST" action="{{ route('proposals.duplicate', $row->id) }}">
                                            @csrf
                                            <button class="link-primary" type="submit">Duplikat</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('proposals.print', $row->id) }}" target="_blank" rel="noopener">Cetak</a>
                                    @if($canUpdate)
                                        <form method="POST" action="{{ route('proposals.archive', $row->id) }}">
                                            @csrf
                                            <button class="link-primary" type="submit">{{ $row->is_archived ? 'Pulihkan' : 'Arsipkan' }}</button>
                                        </form>
                                    @endif
                                    @if($canDelete)
                                        <form method="POST" action="{{ route('proposals.destroy', $row->id) }}" onsubmit="return confirm('Yakin ingin menghapus proposal ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link-danger" type="submit">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="empty">Belum ada data proposal.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="padding: 12px 16px;">
            {{ $rows->links() }}
        </div>
    </div>
@endsection
