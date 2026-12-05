@extends('layouts.app')
@section('title', 'Riwayat Perubahan')
@section('heading', 'Riwayat Perubahan')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Riwayat Perubahan</h1>
            <p>Modul: <strong>{{ $module }}</strong> · Record #{{ $recordId }}. Semua perubahan yang tercatat di sistem ditampilkan di sini.</p>
        </div>
        <a class="btn secondary" href="{{ url()->previous() }}">← Kembali</a>
    </div>

    <section class="panel">
        <div class="panel-head">
            <div><h2>Log Aktivitas</h2><p>Perubahan terbaru ditampilkan paling atas.</p></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pelaku</th>
                        <th>Aksi</th>
                        <th>Sebelum</th>
                        <th>Sesudah</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>{{ $row->created_at ? \Illuminate\Support\Carbon::parse($row->created_at)->format('d/m/Y H:i:s') : '—' }}</td>
                            <td class="strong">{{ $row->actor_name ?? 'Sistem' }}</td>
                            <td>{{ str_replace('_', ' ', $row->action) }}</td>
                            <td>
                                @if($row->before_data)
                                    <pre class="audit-json">{{ json_encode(json_decode($row->before_data, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if($row->after_data)
                                    <pre class="audit-json">{{ json_encode(json_decode($row->after_data, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $row->ip_address ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty">Belum ada perubahan yang tercatat untuk record ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
