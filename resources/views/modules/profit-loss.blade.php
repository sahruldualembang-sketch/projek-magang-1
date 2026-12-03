@extends('layouts.app')
@section('title', 'Laporan Laba/Rugi')
@section('heading', 'Laporan Laba/Rugi')

@section('content')
    <div class="page-intro report-heading">
        <div>
            <h1>Laporan Laba/Rugi</h1>
            <p>Laporan manajerial transaksi pendapatan, pengeluaran, dan penggajian.</p>
        </div>
        @unless($isPrint)
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                @if(\App\Support\MenuAccess::allowsMenu(auth()->user(), 'reports'))
                    <a class="btn ghost" href="{{ route('reports.index', ['type' => 'laba-rugi', 'start' => $start, 'end' => $end]) }}">← Buka di Laporan Terpadu</a>
                @endif
                <a class="btn secondary print-button"
                   href="{{ route('profit-loss', ['start' => $start, 'end' => $end, 'print' => 1]) }}"
                   target="_blank" rel="noopener">Cetak / Simpan PDF</a>
            </div>
        @endunless
    </div>

    <form class="panel toolbar report-filter" method="GET" action="{{ route('profit-loss') }}">
        <label>
            <span>Tanggal mulai</span>
            <input type="date" name="start" value="{{ $start }}">
        </label>
        <label>
            <span>Tanggal akhir</span>
            <input type="date" name="end" value="{{ $end }}">
        </label>
        <button class="btn primary" type="submit">Tampilkan laporan</button>
    </form>

    @include('reports.partials.profit-loss')

    @if($isPrint)
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
@endsection
