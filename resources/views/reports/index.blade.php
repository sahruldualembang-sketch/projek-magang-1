@extends('layouts.app')
@section('title', 'Laporan Terpadu')
@section('heading', 'Laporan Terpadu')

@section('content')
    @php($canExport = \App\Support\MenuAccess::allowsAction(auth()->user(), 'reports', 'export'))
    <div class="page-intro">
        <div>
            <h1>Pusat Laporan Terpadu</h1>
            <p>Laporan operasional dan keuangan dengan sumber data yang dipisahkan agar tidak terjadi penghitungan ganda.</p>
        </div>
        <div class="page-actions">
            @if($canExport)
                <a class="btn secondary" href="{{ route('reports.export', ['type' => $type, 'start' => $start, 'end' => $end]) }}">⇩ Ekspor CSV</a>
                @if(\App\Services\ReportExportService::xlsxAvailable())
                    <a class="btn secondary" href="{{ route('reports.export', ['type' => $type, 'start' => $start, 'end' => $end, 'format' => 'xlsx']) }}">⇩ Ekspor Excel</a>
                @endif
                @if(\App\Services\ReportExportService::pdfAvailable())
                    <a class="btn secondary" href="{{ route('reports.export', ['type' => $type, 'start' => $start, 'end' => $end, 'format' => 'pdf']) }}">⇩ Ekspor PDF</a>
                @endif
            @endif
        </div>
    </div>

    <section class="panel">
        <form class="toolbar module-filter-form" method="GET" action="{{ route('reports.index') }}">
            <label class="search-field">
                <span>Jenis Laporan</span>
                <select name="type">
                    @foreach($types as $key => $label)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="search-field">
                <span>Tanggal Mulai</span>
                <input type="date" name="start" value="{{ $start }}">
            </label>
            <label class="search-field">
                <span>Tanggal Akhir</span>
                <input type="date" name="end" value="{{ $end }}">
            </label>
            <div class="filter-actions">
                <button class="btn secondary" type="submit">Tampilkan</button>
                <a class="btn ghost" href="{{ route('reports.index') }}">Bulan Ini</a>
            </div>
        </form>
    </section>

    <div class="stat-grid report-summary">
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Nilai Ditagihkan (Invoice)</span><span class="stat-icon blue">▧</span></div>
            <strong>Rp {{ number_format($summary['invoiced'], 0, ',', '.') }}</strong>
            <small>Invoice terbit pada periode, tanpa yang dibatalkan.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Kas Diterima</span><span class="stat-icon green">✓</span></div>
            <strong>Rp {{ number_format($summary['received'], 0, ',', '.') }}</strong>
            <small>Jumlah pembayaran tercatat pada periode.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Piutang Berjalan</span><span class="stat-icon amber">◷</span></div>
            <strong>Rp {{ number_format($summary['receivable'], 0, ',', '.') }}</strong>
            <small>Invoice belum lunas dan tidak dibatalkan.</small>
        </div>
        <div class="stat-card">
            <div class="stat-card-top"><span class="stat-card-label">Sisa Utang</span><span class="stat-icon red">⇤</span></div>
            <strong>Rp {{ number_format($summary['debts'], 0, ',', '.') }}</strong>
            <small>Utang uang + utang barang yang belum lunas.</small>
        </div>
    </div>

    <div class="report-meta">
        <div>
            <strong>{{ $report['title'] }}</strong>
            <span>Periode {{ $start }} s.d. {{ $end }} · {{ count($report['rows']) }} baris ditampilkan (maksimal 300 per laporan)</span>
        </div>
        <div class="report-meta-total">
            <span>Pengeluaran disetujui/dibayar</span>
            <strong>Rp {{ number_format($summary['expenses'], 0, ',', '.') }}</strong>
            <span>Gaji disetujui/dibayar</span>
            <strong>Rp {{ number_format($summary['payroll'], 0, ',', '.') }}</strong>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>{{ $report['title'] }}</h2>
                <p>{{ $report['note'] }}</p>
            </div>
        </div>

        <div class="report-tabs">
            @foreach($types as $key => $label)
                <a class="report-tab {{ $type === $key ? 'active' : '' }}"
                   href="{{ route('reports.index', ['type' => $key, 'start' => $start, 'end' => $end]) }}">{{ $label }}</a>
            @endforeach
        </div>

        @if(!empty($report['totals'] ?? []))
            <div class="stat-grid {{ count($report['totals']) === 3 ? 'three' : '' }}">
                @foreach($report['totals'] as $total)
                    <div class="stat-card">
                        <div class="stat-card-top"><span class="stat-card-label">{{ $total['label'] }}</span></div>
                        <strong>{{ $total['display'] }}</strong>
                        @if(!empty($total['note']))<small>{{ $total['note'] }}</small>@endif
                    </div>
                @endforeach
            </div>
            <p class="report-totals-note">Total dihitung dari seluruh data pada periode, bukan hanya {{ count($report['rows']) }} baris yang ditampilkan di bawah.</p>
        @endif

        @if($type === 'ringkasan')
            <div class="report-overview">
                <div class="report-overview-card">
                    <small>Pesanan pada periode</small>
                    <strong>{{ number_format($summary['orders'], 0, ',', '.') }}</strong>
                    <span>Jumlah dokumen pesanan, bukan nilai kas.</span>
                </div>
                <div class="report-overview-card">
                    <small>Total pengeluaran diakui</small>
                    <strong>Rp {{ number_format($summary['expenses'], 0, ',', '.') }}</strong>
                    <span>Status Disetujui/Dibayar; pengeluaran Diutang tidak dihitung kas keluar.</span>
                </div>
                <div class="report-overview-card">
                    <small>Total gaji disetujui/dibayar</small>
                    <strong>Rp {{ number_format($summary['payroll'], 0, ',', '.') }}</strong>
                    <span>Periode {{ $summary['period'] }}. Status Disetujui belum berarti dibayar.</span>
                </div>
                <div class="report-overview-card">
                    <small>Selisih kas sederhana</small>
                    <strong>Rp {{ number_format($summary['received'] - $summary['expenses'] - $summary['payroll'], 0, ',', '.') }}</strong>
                    <span>Kas diterima − pengeluaran diakui − gaji diakui. Bukan laporan laba/rugi final.</span>
                </div>
            </div>
            <div class="notice">
                <strong>Cara membaca angka</strong>
                <p>Nilai ditagihkan, kas diterima, piutang, biaya diakui, dan utang adalah lima hal berbeda. Jangan menjumlahkannya bersamaan. Untuk laba/rugi resmi, buka tab <a href="{{ route('reports.index', ['type' => 'laba-rugi', 'start' => $start, 'end' => $end]) }}">Laporan Laba/Rugi</a> yang sudah memiliki definisi biaya operasional dan payroll.</p>
            </div>
        @elseif($type === 'laba-rugi' && !empty($profitLoss))
            @include('reports.partials.profit-loss', $profitLoss)
        @else
            <div class="table-wrap report-table">
                <table>
                    <thead>
                        <tr>
                            @foreach($report['columns'] as $column)
                                <th class="{{ !empty($column['money']) ? 'text-right' : '' }}">{{ $column['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $row)
                            <tr>
                                @foreach($report['columns'] as $column)
                                    @php($value = $row[$column['key']] ?? '—')
                                    <td class="{{ !empty($column['money']) ? 'text-right strong' : '' }}">
                                        @if(!empty($column['money']))
                                            Rp {{ number_format((float) $value, 0, ',', '.') }}
                                        @else
                                            {{ $value === '' || $value === null ? '—' : $value }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($report['columns']) }}" class="empty">Belum ada data pada periode/filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="notice">
        <strong>Status ketersediaan data</strong>
        <p>Laporan ini hanya menampilkan data yang benar-benar tercatat pada periode yang dipilih; rincian yang belum ada tidak ditampilkan sebagai angka.</p>
    </div>
@endsection