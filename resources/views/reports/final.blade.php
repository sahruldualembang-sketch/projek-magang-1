@extends('layouts.app')
@section('title', 'Laporan Akhir')
@section('heading', 'Laporan Akhir SIM-LJI')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Laporan Akhir Pekerjaan</h1>
            <p>Status jujur berdasarkan implementasi dan pengujian yang benar-benar ada. Terakhir diperbarui {{ $updatedAt }}.</p>
        </div>
        <a class="btn secondary" href="{{ route('system-design.index') }}">Lihat Rancangan Sistem</a>
    </div>

    <div class="stat-grid">
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Modul terdaftar</span><span class="stat-icon blue">▦</span></div><strong>{{ $stats['modules'] }}</strong><small>Termasuk modul dasar dan Tim 3.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Izin pada katalog</span><span class="stat-icon green">⚿</span></div><strong>{{ $stats['permissions'] }}</strong><small>Menu dan tindakan yang dapat dicentang per akun.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Migration</span><span class="stat-icon amber">▣</span></div><strong>{{ $stats['migrations'] }}</strong><small>Termasuk migration baru Tim 3 dan Tim 4.</small></div>
        <div class="stat-card"><div class="stat-card-top"><span class="stat-card-label">Baris audit</span><span class="stat-icon red">◎</span></div><strong>{{ number_format($stats['audits'], 0, ',', '.') }}</strong><small>Jejak tindakan dan perubahan hak akses.</small></div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Status per Tim</h2><p>Ringkasan fitur selesai, yang belum, dan bukti pengujian.</p></div>
        </div>
        <div class="final-teams">
            @foreach($teams as $team)
                @php($done = $team['status'] === 'Selesai' || str_starts_with($team['status'], 'Selesai'))
                <div class="final-team {{ $done ? 'done' : 'pending' }}">
                    <div class="final-team-head">
                        <div>
                            <span class="final-team-owner">{{ $team['owner'] }}</span>
                            <h3>{{ $team['name'] }}</h3>
                        </div>
                        <span class="final-status {{ $done ? 'done' : 'pending' }}">{{ $team['status'] }}</span>
                    </div>
                    <div class="final-columns">
                        <div>
                            <strong class="final-label">Sudah ada</strong>
                            <ul>
                                @foreach($team['done'] as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        </div>
                        <div>
                            <strong class="final-label">Belum selesai / risiko</strong>
                            <ul>
                                @foreach($team['pending'] as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    <p class="final-tests"><strong>Pengujian:</strong> {{ $team['tests'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Hasil QA</h2><p>Hanya hasil yang benar-benar dijalankan yang boleh ditulis lulus.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Lingkup</th><th>Perintah</th><th>Hasil</th><th>Status</th><th>Tanggal</th></tr></thead>
                <tbody>
                    @foreach($qa as $row)
                        <tr>
                            <td class="strong">{{ $row['scope'] }}</td>
                            <td><code>{{ $row['command'] }}</code></td>
                            <td>{{ $row['result'] }}</td>
                            <td><span class="final-status {{ $row['status'] === 'Lulus' ? 'done' : 'pending' }}">{{ $row['status'] }}</span></td>
                            <td>{{ $row['date'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Migration Aktual</h2><p>Dibaca dari folder database/migrations saat halaman dibuka.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>File Migration</th><th>Asal</th></tr></thead>
                <tbody>
                    @foreach($migrations as $migration)
                        <tr><td><code>{{ $migration['file'] }}</code></td><td>{{ $migration['team'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Integrasi Lintas Tim</h2><p>Kontrak data dan aturan yang harus dipatuhi saat menambah modul.</p></div>
        </div>
        <ul class="final-list">
            @foreach($integration as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Risiko & Catatan Terbuka</h2><p>Wajib ditindaklanjuti sebelum rilis penuh.</p></div>
        </div>
        <ul class="final-list warning">
            @foreach($risks as $risk)
                <li>{{ $risk }}</li>
            @endforeach
        </ul>
    </section>

    <div class="notice">
        <strong>Pernyataan status</strong>
        <p>Modul Tim 4 (otorisasi, rancangan sistem, laporan terpadu, laporan akhir) selesai diimplementasikan dan diuji pada lingkup otomatis. Modul Tim 1 dan Tim 2 belum selesai, sehingga QA end-to-end penuh belum dapat dinyatakan lulus. Gunakan halaman ini sebagai dasar serah terima, bukan sebagai klaim bahwa seluruh SIM-LJI sudah siap produksi.</p>
    </div>
@endsection