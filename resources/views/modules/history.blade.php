@extends('layouts.app')
@section('title', 'Riwayat ' . $d['singular'])
@section('heading', 'Riwayat ' . $d['singular'])

@section('content')
    <div class="page-intro">
        <div><h1>Riwayat {{ $d['singular'] }}</h1><p>Perubahan status, tindak lanjut, dan audit.</p></div>
        <a class="btn secondary" href="{{ route('modules.index', $module) }}">Kembali ke daftar</a>
    </div>

    @php $name = fn ($uid) => $uid && isset($userNames[$uid]) ? $userNames[$uid] : '—'; @endphp

    <section class="panel" style="margin-bottom:16px">
        <div class="panel-head"><div><h2>Perubahan Status</h2></div></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Waktu</th><th>Dari</th><th>Ke</th><th>Progres</th><th>Catatan</th><th>Pengguna</th></tr></thead>
            <tbody>
                @forelse($statusHistory as $h)
                    <tr>
                        <td>{{ isset($h['changed_at']) ? \Carbon\Carbon::parse($h['changed_at'])->format('d/m/Y H:i') : '—' }}</td>
                        <td>{{ $h['from_status'] ?? '—' }}</td>
                        <td><span class="status {{ \Illuminate\Support\Str::slug((string)($h['to_status'] ?? '')) }}">{{ $h['to_status'] ?? '—' }}</span></td>
                        <td>{{ $h['progress'] ?? '—' }}{{ isset($h['progress']) ? '%' : '' }}</td>
                        <td>{{ $h['note'] ?? $h['reason'] ?? '—' }}</td>
                        <td>{{ $name($h['changed_by'] ?? null) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">Belum ada riwayat status.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>

    @if($module === 'partners' || $module === 'invoices')
    <section class="panel" style="margin-bottom:16px">
        <div class="panel-head"><div><h2>{{ $module==='partners' ? 'Tindak Lanjut' : 'Tindak Lanjut Penagihan' }}</h2></div></div>
        <div class="table-wrap"><table>
            <thead><tr><th>Tanggal</th><th>Metode</th><th>Petugas</th><th>Kontak</th><th>Hasil</th><th>Rencana</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($followups as $f)
                    <tr>
                        <td>{{ isset($f['contacted_at']) && $f['contacted_at'] ? \Carbon\Carbon::parse($f['contacted_at'])->format('d/m/Y H:i') : '—' }}</td>
                        <td>{{ $f['contact_method'] ?? '—' }}</td>
                        <td>{{ $f['officer_name'] ?? $name($f['officer_id'] ?? null) }}</td>
                        <td>{{ $f['contact_person'] ?? '—' }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($f['result'] ?? $f['note'] ?? '', 60) ?: '—' }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($f['next_action_note'] ?? '',60) ?: '—' }}{{ isset($f['next_action_at']) && $f['next_action_at'] ? ' (' . \Carbon\Carbon::parse($f['next_action_at'])->format('d/m/Y') . ')' : '' }}</td>
                        <td>{{ $f['status_penagihan'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">Belum ada tindak lanjut.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
    @endif

    <section class="panel">
        <div class="panel-head"><div><h2>Audit Log</h2></div></div>
        @php
            $fieldLabels = collect($d['fields'] ?? [])->pluck('label', 'name')->all();
            $formatVal = function ($val): string {
                if ($val === null || $val === '') {
                    return '—';
                }
                if (is_bool($val)) {
                    return $val ? 'Ya' : 'Tidak';
                }
                if (is_array($val)) {
                    return json_encode($val, JSON_UNESCAPED_UNICODE);
                }

                return (string) $val;
            };
        @endphp
        <div class="table-wrap"><table>
            <thead><tr><th>Waktu</th><th>Aksi</th><th>Detail Perubahan</th><th>Pengguna</th></tr></thead>
            <tbody>
                @forelse($audit as $a)
                    @php
                        $before = json_decode((string) ($a['before_data'] ?? ''), true);
                        $after = json_decode((string) ($a['after_data'] ?? ''), true);
                        $changes = [];
                        if (is_array($before) && is_array($after)) {
                            $ignored = ['id', 'created_at', 'updated_at', 'is_dp', 'recorded_by'];
                            foreach ($after as $k => $v) {
                                if (in_array($k, $ignored, true)) {
                                    continue;
                                }
                                $oldV = $before[$k] ?? null;
                                if ((string) $oldV !== (string) $v) {
                                    $label = $fieldLabels[$k] ?? $k;
                                    $changes[] = $label . ': ' . $formatVal($oldV) . ' → ' . $formatVal($v);
                                }
                            }
                        } elseif (is_array($after) && ($a['action'] ?? '') === 'created') {
                            foreach ($fieldLabels as $k => $label) {
                                if (isset($after[$k]) && $after[$k] !== '' && $after[$k] !== null) {
                                    $changes[] = $label . ': ' . $formatVal($after[$k]);
                                }
                            }
                        }
                    @endphp
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($a['created_at'])->format('d/m/Y H:i') }}</td>
                        <td>{{ $a['action'] }}</td>
                        <td>
                            @if($changes !== [])
                                {{ implode(' · ', array_slice($changes, 0, 6)) }}
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $name($a['user_id'] ?? null) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">Belum ada audit.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
@endsection
