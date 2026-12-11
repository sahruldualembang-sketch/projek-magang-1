@extends('layouts.app')
@section('title', 'Kwitansi Pembayaran')
@section('heading', 'Kwitansi Pembayaran')

@section('content')
    @php
        $rupiah = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $u = auth()->user();
        $canPiutang = \App\Support\MenuAccess::allowsMenu($u, 'piutang')
            && $u->hasRole(\App\Http\Controllers\ReceivableController::ROLES);
    @endphp

    <div class="page-intro">
        <div>
            <h1>Kwitansi Pembayaran</h1>
            <p>Daftar seluruh kwitansi pembayaran masuk beserta cetak nota/kwitansi resmi dan invoice terkait.</p>
        </div>
        @if(\App\Support\MenuAccess::allowsAction($u, 'payments', 'create'))
            <a class="btn primary" href="{{ route('modules.create', 'payments') }}">＋ Catat Pembayaran</a>
        @endif
    </div>

    <x-module-tabs :tabs="array_filter([
        \App\Support\MenuAccess::allowsMenu($u, 'invoices')
            ? ['label' => 'Invoice', 'url' => route('modules.index', 'invoices'), 'active' => false]
            : null,
        $canPiutang
            ? ['label' => 'Piutang & Aging', 'url' => route('piutang'), 'active' => false]
            : null,
        \App\Support\MenuAccess::allowsMenu($u, 'payments')
            ? ['label' => 'Pembayaran Masuk', 'url' => route('modules.index', 'payments'), 'active' => false]
            : null,
        ['label' => 'Kwitansi Pembayaran', 'url' => route('receipts.index'), 'active' => true],
    ])" />

    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Total Kwitansi</span><span class="stat-icon">#</span></div>
            <strong>{{ number_format($summary['count']) }}</strong>
            <small>Transaksi pembayaran tercatat</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Total Diterima</span><span class="stat-icon">Rp</span></div>
            <strong>{{ $rupiah($summary['total_amount']) }}</strong>
            <small>Akumulasi seluruh kwitansi</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Invoice Lunas</span><span class="stat-icon">✓</span></div>
            <strong>{{ number_format($summary['paid_invoices']) }}</strong>
            <small>Kwitansi dari invoice lunas</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Pembayaran Sebagian</span><span class="stat-icon">◷</span></div>
            <strong>{{ number_format($summary['partial_invoices']) }}</strong>
            <small>Masih memiliki sisa tagihan</small>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Daftar Kwitansi Pembayaran</h2>
                <p>{{ $rows->total() }} kwitansi ditemukan</p>
            </div>
        </div>

        <form class="toolbar module-filter-form" method="GET" action="{{ route('receipts.index') }}">
            <label class="search-field">
                <span>Cari data</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="No. kwitansi, pembayaran, invoice, klien...">
            </label>
            <label class="search-field">
                <span>Status Invoice</span>
                <select name="status_invoice">
                    <option value="">Semua Status</option>
                    <option value="Lunas" @selected($filters['status_invoice'] === 'Lunas')>Lunas</option>
                    <option value="Sebagian Dibayar" @selected($filters['status_invoice'] === 'Sebagian Dibayar')>Sebagian Dibayar</option>
                </select>
            </label>
            <label class="search-field">
                <span>Metode Pembayaran</span>
                <select name="payment_method">
                    <option value="">Semua Metode</option>
                    @foreach(['Transfer', 'Tunai', 'QRIS', 'Kartu', 'Lainnya'] as $pm)
                        <option value="{{ $pm }}" @selected($filters['payment_method'] === $pm)>{{ $pm }}</option>
                    @endforeach
                </select>
            </label>
            <div class="filter-actions">
                <button class="btn secondary" type="submit">Terapkan Filter</button>
                <a class="btn ghost" href="{{ route('receipts.index') }}">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No. Kwitansi</th>
                        <th>Tanggal Bayar</th>
                        <th>Klien</th>
                        <th>Invoice &amp; Uraian</th>
                        <th>Jenis / Metode</th>
                        <th>Nominal Bayar</th>
                        <th>Status Invoice</th>
                        <th class="actions-col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $receiptNo = \App\Support\IndonesianFormat::receiptNumber($row);
                            $remaining = max(round((float) $row->invoice_total - (float) $row->invoice_paid, 2), 0);
                        @endphp
                        <tr>
                            <td>
                                <div class="strong">{{ $receiptNo }}</div>
                                <small class="muted">{{ $row->payment_number ?: ('PAY-'.$row->id) }}</small>
                            </td>
                            <td>{{ $row->payment_date ? \Carbon\Carbon::parse($row->payment_date)->format('d/m/Y') : '—' }}</td>
                            <td class="strong">{{ $row->client_name ?: '—' }}</td>
                            <td>
                                <div>
                                    @if(\App\Support\MenuAccess::allowsMenu($u, 'invoices'))
                                        <a class="table-link" href="{{ route('invoices.detail', $row->invoice_id) }}">{{ $row->invoice_number }}</a>
                                    @else
                                        <strong>{{ $row->invoice_number }}</strong>
                                    @endif
                                </div>
                                <small class="muted">{{ \Illuminate\Support\Str::limit($row->item_summary ?: '—', 60) }}</small>
                            </td>
                            <td>
                                <div>{{ $row->payment_type ?: 'Pembayaran' }}</div>
                                <small class="muted">{{ $row->payment_method ?: '—' }}</small>
                            </td>
                            <td class="strong">{{ $rupiah($row->amount) }}</td>
                            <td>
                                <span class="status {{ \Illuminate\Support\Str::slug((string) $row->invoice_status) }}">{{ $row->invoice_status }}</span>
                                @if($remaining > 0.005)
                                    <div><small class="muted">Sisa: {{ $rupiah($remaining) }}</small></div>
                                @endif
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('payments.receipt', $row->id) }}" target="_blank" rel="noopener">Cetak Kwitansi</a>
                                    @if(\App\Support\MenuAccess::allowsMenu($u, 'invoices'))
                                        <a href="{{ route('invoices.print', $row->invoice_id) }}" target="_blank" rel="noopener">Cetak Invoice</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="empty">Belum ada kwitansi pembayaran pada filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $rows->links('components.pagination') }}
    </section>
@endsection
