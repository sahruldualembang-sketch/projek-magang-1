@extends('layouts.app')
@section('title', 'Laporan Akhir')
@section('heading', 'Laporan Akhir Aktivitas Karyawan')

@section('content')
    @php
        $canExport = \App\Support\MenuAccess::allowsAction(auth()->user(), 'reports', 'export');
    @endphp
    <div class="page-intro">
        <div>
            <h1>Laporan Akhir Aktivitas Karyawan</h1>
            <p>Rekap akhir aktivitas karyawan pada periode {{ $start }} s.d. {{ $end }}: kehadiran, aktivitas, dan kunjungan lapangan.</p>
        </div>
        <div class="page-actions">
            @if(\App\Support\MenuAccess::allowsMenu(auth()->user(), 'reports'))
                <a class="btn secondary" href="{{ route('reports.index', ['type' => 'karyawan', 'start' => $start, 'end' => $end]) }}">← Pusat Laporan Terpadu</a>
            @endif
            @if($canExport)
                @if(\App\Services\ReportExportService::xlsxAvailable())
                    <a class="btn secondary" href="{{ route('reports.export', ['type' => 'karyawan', 'start' => $start, 'end' => $end, 'format' => 'xlsx']) }}">⇩ Ekspor Excel</a>
                @endif
                @if(\App\Services\ReportExportService::pdfAvailable())
                    <a class="btn secondary" href="{{ route('reports.export', ['type' => 'karyawan', 'start' => $start, 'end' => $end, 'format' => 'pdf']) }}">⇩ Ekspor PDF</a>
                @endif
            @endif
        </div>
    </div>

    <section class="panel">
        <form class="toolbar module-filter-form" method="GET" action="{{ route('reports.final') }}">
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
                <a class="btn ghost" href="{{ route('reports.final') }}">Bulan Ini</a>
            </div>
        </form>
    </section>

    @include('reports.partials.final-activity', compact('start', 'end', 'summary', 'rows', 'detail'))
@endsection
