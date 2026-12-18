@extends('layouts.app')
@section('title', 'Detail Proposal ' . $proposal->proposal_number)
@section('heading', 'Proposal')

@section('content')
    @php($u = auth()->user())
    @php($canCreate = $u->role !== 'staff' && \App\Support\MenuAccess::allowsAction($u, 'proposals', 'create'))
    @php($canUpdate = $u->role !== 'staff' && \App\Support\MenuAccess::allowsAction($u, 'proposals', 'update'))
    @php($canApprove = $u->hasRole(['super_admin', 'director', 'operations', 'finance']))
    @php($canOrder = $u->role !== 'staff' && \App\Support\MenuAccess::allowsAction($u, 'orders', 'create'))

    <div class="page-intro">
        <div>
            <h1>{{ $proposal->proposal_number }} · {{ $proposal->title }}</h1>
            <p>
                <span class="tag {{ $proposal->proposal_type === 'Proposal Fix' ? 'tag-ok' : 'tag-warn' }}">{{ $proposal->proposal_type }}</span>
                <span class="status {{ \Illuminate\Support\Str::slug($proposal->status) }}">{{ $proposal->status }}</span>
                · Versi <strong>v{{ $proposal->version ?? 1 }}</strong>
                · Penyusun: <strong>{{ $proposal->author_name ?: '—' }}</strong>
            </p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a class="btn secondary" href="{{ route('proposals.index', ['proposal_type' => $proposal->proposal_type]) }}">← Kembali</a>
            <a class="btn secondary" href="{{ route('proposals.print', $proposal->id) }}" target="_blank" rel="noopener">🖨 Cetak / PDF</a>
            @if($canUpdate)
                <a class="btn secondary" href="{{ route('proposals.edit', $proposal->id) }}">Ubah</a>
            @endif
            @if($canCreate)
                <form method="POST" action="{{ route('proposals.duplicate', $proposal->id) }}" style="display:inline">
                    @csrf
                    <button class="btn secondary" type="submit">Duplikat</button>
                </form>
            @endif
            @if($canUpdate && $proposal->proposal_type === 'Draft Proposal')
                <form method="POST" action="{{ route('proposals.promote', $proposal->id) }}" style="display:inline">
                    @csrf
                    <button class="btn primary" type="submit">Jadikan Proposal Fix</button>
                </form>
            @endif
            @if($convertedOrder)
                <a class="btn primary" href="{{ route('modules.edit', ['orders', $convertedOrder->id]) }}">Lihat Pesanan ({{ $convertedOrder->order_number }})</a>
            @elseif($canOrder && $items->count() > 0 && in_array($proposal->status, ['Disetujui', 'Terkirim', 'Negosiasi', 'Menang'], true))
                <form method="POST" action="{{ route('proposals.convert-order', $proposal->id) }}" style="display:inline" data-confirm="Jadikan proposal ini menjadi Pesanan baru?" data-confirm-kind="info">
                    @csrf
                    <button class="btn primary" type="submit">Jadikan Pesanan ↗</button>
                </form>
            @endif
        </div>
    </div>

    <div class="stat-grid" style="margin-bottom: 16px;">
        <div class="stat-card">
            <span class="stat-card-label">Klien / Instansi</span>
            <strong class="stat-card-value" style="font-size:16px">{{ $proposal->client_company ?: ($proposal->prospect_name ?: '—') }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Total Harga</span>
            <strong class="stat-card-value">Rp {{ number_format((float) $proposal->total_amount, 0, ',', '.') }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Berlaku Sampai</span>
            <strong class="stat-card-value" style="font-size:16px">{{ $proposal->valid_until ? \Carbon\Carbon::parse($proposal->valid_until)->format('d/m/Y') : '—' }}</strong>
        </div>
        <div class="stat-card">
            <span class="stat-card-label">Jadwal Tindak Lanjut</span>
            <strong class="stat-card-value" style="font-size:16px">{{ $proposal->follow_up_date ? \Carbon\Carbon::parse($proposal->follow_up_date)->format('d/m/Y') : '—' }}</strong>
        </div>
    </div>

    {{-- Alur Status, Persetujuan & Tindak Lanjut --}}
    @if($canUpdate)
        <div class="panel" style="margin-bottom: 16px; padding: 16px 20px;">
            <div class="panel-head" style="padding:0 0 12px 0;">
                <div><h2>Status &amp; Tindak Lanjut</h2></div>
            </div>
            <form method="POST" action="{{ route('proposals.transition', $proposal->id) }}" class="form-grid">
                @csrf
                <div class="field">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        @foreach($statuses as $st)
                            @continue($st === 'Disetujui' && ! $canApprove && $proposal->status !== 'Disetujui')
                            <option value="{{ $st }}" @selected($proposal->status === $st)>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="follow_up_date">Jadwal Tindak Lanjut</label>
                    <input id="follow_up_date" type="date" name="follow_up_date" value="{{ $proposal->follow_up_date }}">
                </div>
                <div class="field">
                    <label for="revision_note">Catatan Revisi</label>
                    <input id="revision_note" type="text" name="revision_note" value="{{ $proposal->revision_note }}" placeholder="Catatan atasan / revisi">
                </div>
                <div class="field wide">
                    <label for="follow_up_notes">Catatan Tindak Lanjut</label>
                    <textarea id="follow_up_notes" name="follow_up_notes" rows="2">{{ $proposal->follow_up_notes }}</textarea>
                </div>
                <div class="field wide">
                    <button class="btn primary" type="submit">Simpan Status & Tindak Lanjut</button>
                    @if($proposal->approver_name)
                        <small style="margin-left: 12px;">Disetujui oleh: <strong>{{ $proposal->approver_name }}</strong> ({{ \Carbon\Carbon::parse($proposal->approved_at)->format('d/m/Y H:i') }})</small>
                    @endif
                    @if($proposal->sent_at)
                        <small style="margin-left: 12px;">Terkirim: {{ \Carbon\Carbon::parse($proposal->sent_at)->format('d/m/Y H:i') }}</small>
                    @endif
                </div>
            </form>
        </div>
    @endif

    {{-- Pratinjau Isi Proposal --}}
    <div class="panel" style="margin-bottom: 16px; padding: 20px;">
        <div class="panel-head" style="padding:0 0 12px 0;">
            <div><h2>Pratinjau Isi Proposal</h2></div>
        </div>
        <div class="form-grid">
            <div class="field"><label>Jenis Layanan</label><div>{{ $proposal->service_type ?: '—' }}</div></div>
            <div class="field"><label>Kontak Klien</label><div>{{ $proposal->client_contact ?: '—' }}</div></div>
            <div class="field"><label>Tanggal Proposal</label><div>{{ \Carbon\Carbon::parse($proposal->proposal_date)->format('d/m/Y') }}</div></div>
            <div class="field"><label>Syarat & Termin Pembayaran</label><div>{{ $proposal->payment_terms ?: '—' }}</div></div>
            @if($proposal->background)<div class="field wide"><label>Latar Belakang</label><div style="white-space:pre-line">{{ $proposal->background }}</div></div>@endif
            @if($proposal->objective)<div class="field wide"><label>Tujuan</label><div style="white-space:pre-line">{{ $proposal->objective }}</div></div>@endif
            @if($proposal->scope)<div class="field wide"><label>Ruang Lingkup</label><div style="white-space:pre-line">{{ $proposal->scope }}</div></div>@endif
            @if($proposal->features)<div class="field wide"><label>Fitur / Modul</label><div style="white-space:pre-line">{{ $proposal->features }}</div></div>@endif
            @if($proposal->methodology)<div class="field"><label>Metodologi</label><div style="white-space:pre-line">{{ $proposal->methodology }}</div></div>@endif
            @if($proposal->timeline)<div class="field"><label>Jadwal Pengerjaan</label><div style="white-space:pre-line">{{ $proposal->timeline }}</div></div>@endif
            @if($proposal->team_info)<div class="field"><label>Tim Pelaksana</label><div style="white-space:pre-line">{{ $proposal->team_info }}</div></div>@endif
            @if($proposal->warranty)<div class="field"><label>Garansi & Dukungan</label><div style="white-space:pre-line">{{ $proposal->warranty }}</div></div>@endif
            @if($proposal->closing)<div class="field wide"><label>Penutup</label><div style="white-space:pre-line">{{ $proposal->closing }}</div></div>@endif
            @if($proposal->file_path)<div class="field wide"><label>File Dokumen Utama</label><div><a class="table-link" href="{{ route('modules.file', ['proposals', $proposal->id]) }}">{{ $proposal->file_name ?: 'Unduh File Proposal' }}</a></div></div>@endif
        </div>
    </div>

    {{-- Rincian Penawaran Harga --}}
    <div class="panel" style="margin-bottom: 16px;">
        <div class="panel-head"><div><h2>Rincian Penawaran Harga</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Item</th><th>Jenis</th><th>Deskripsi</th><th>Qty</th><th>Satuan</th><th>Harga</th><th>Diskon</th><th>Subtotal</th></tr></thead>
                <tbody>
                    @forelse($items as $it)
                        <tr>
                            <td class="strong">{{ $it->product_name }}</td>
                            <td>{{ $it->item_type }}</td>
                            <td>{{ $it->description ?: '—' }}</td>
                            <td>{{ rtrim(rtrim(number_format((float) $it->quantity, 3, ',', '.'), '0'), ',') }}</td>
                            <td>{{ $it->unit ?: '—' }}</td>
                            <td>Rp {{ number_format((float) $it->unit_price, 0, ',', '.') }}</td>
                            <td>Rp {{ number_format((float) $it->discount, 0, ',', '.') }}</td>
                            <td class="strong">Rp {{ number_format((float) $it->total, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty">Belum ada rincian item harga.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="padding: 12px 20px; display:flex; gap:24px; justify-content:flex-end; flex-wrap:wrap; border-top: 1px solid var(--border);">
            <div>Subtotal: <strong>Rp {{ number_format((float) $proposal->subtotal, 0, ',', '.') }}</strong></div>
            <div>Diskon: <strong>Rp {{ number_format((float) $proposal->discount_amount, 0, ',', '.') }}</strong></div>
            <div>PPN ({{ number_format((float) $proposal->tax_rate, 0) }}%): <strong>Rp {{ number_format((float) $proposal->tax_amount, 0, ',', '.') }}</strong></div>
            <div>Total: <strong style="font-size:16px">Rp {{ number_format((float) $proposal->total_amount, 0, ',', '.') }}</strong></div>
        </div>
    </div>

    {{-- Riwayat Versi --}}
    <div class="panel" style="margin-top: 16px;">
        <div class="panel-head"><div><h2>Riwayat Versi</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Versi</th><th>Catatan</th><th>Penyunting</th><th>Waktu</th></tr></thead>
                <tbody>
                    @forelse($versions as $v)
                        <tr>
                            <td class="strong">v{{ $v->version }}</td>
                            <td>{{ $v->note ?: '—' }}</td>
                            <td>{{ $v->editor_name ?: '—' }}</td>
                            <td>{{ $v->created_at ? \Carbon\Carbon::parse($v->created_at)->format('d/m/Y H:i') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty">Belum ada riwayat versi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
