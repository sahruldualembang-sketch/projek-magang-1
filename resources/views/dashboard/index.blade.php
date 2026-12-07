@extends('layouts.app')
@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')
    @php
        $user = auth()->user();
        $cardVisuals = [
            'Total Karyawan' => ['icon' => 'employees', 'badge' => 'blue', 'url' => \App\Support\MenuAccess::allowsMenu($user, 'employees') ? route('modules.index', 'employees') : null],
            'Kehadiran Hari Ini' => ['icon' => 'attendances', 'badge' => 'green', 'url' => \App\Support\MenuAccess::allowsMenu($user, 'attendances') ? route('modules.index', 'attendances') : null],
            'Aktivitas Berjalan' => ['icon' => 'activities', 'badge' => 'teal', 'url' => \App\Support\MenuAccess::allowsMenu($user, 'activities') ? route('modules.index', 'activities') : null],
            'Total Klien' => ['icon' => 'clients', 'badge' => 'amber', 'url' => \App\Support\MenuAccess::allowsMenu($user, 'clients') ? route('modules.index', 'clients') : null],
            'Total Pesanan' => ['icon' => 'orders', 'badge' => 'purple', 'url' => \App\Support\MenuAccess::allowsMenu($user, 'orders') ? route('modules.index', 'orders') : null],
            'Pengeluaran Perlu Ditinjau' => ['icon' => 'expenses', 'badge' => 'emerald', 'url' => \App\Support\MenuAccess::allowsMenu($user, 'expenses') ? route('modules.index', 'expenses') : null],
        ];
    @endphp

    @if(!$isStaff)
        <div class="dashboard-hero">
            <div class="hero-copy">
                <div class="hero-kicker">Ringkasan perusahaan</div>
                <h2>Selamat datang, {{ $user->name }}</h2>
                <p>Pantau aktivitas dan informasi penting perusahaan dari satu tempat.</p>
            </div>

            <svg class="hero-art" viewBox="0 0 240 150" fill="none" aria-hidden="true">
                <rect x="24" y="54" width="38" height="96" rx="4" fill="white" fill-opacity="0.22"/>
                <rect x="68" y="28" width="46" height="122" rx="4" fill="white" fill-opacity="0.32"/>
                <rect x="120" y="42" width="42" height="108" rx="4" fill="white" fill-opacity="0.24"/>
                <rect x="168" y="66" width="34" height="84" rx="4" fill="white" fill-opacity="0.18"/>
                <path d="M78 44h10M94 44h10M78 58h10M94 58h10M78 72h10M94 72h10M78 86h10M94 86h10" stroke="white" stroke-opacity="0.4" stroke-width="3" stroke-linecap="round"/>
                <path d="M130 56h9M145 56h9M130 70h9M145 70h9M130 84h9M145 84h9" stroke="white" stroke-opacity="0.35" stroke-width="3" stroke-linecap="round"/>
            </svg>

            <div class="hero-date">
                <span class="hero-date-icon"><x-icon name="calendar" :size="18" /></span>
                <div>
                    <small>Hari ini</small>
                    <strong>{{ now()->translatedFormat('d F Y') }}</strong>
                </div>
            </div>
        </div>

        @if(count($summaryCards))
            <div class="stat-grid {{ count($summaryCards) === 1 ? 'one' : (count($summaryCards) === 2 ? 'two' : (count($summaryCards) === 3 ? 'three' : '')) }}">
                @foreach($summaryCards as $card)
                    @php
                        $meta = $cardVisuals[$card['label']] ?? ['icon' => 'dashboard', 'badge' => $card['variant'] ?: 'blue', 'url' => null];
                    @endphp
                    @if($meta['url'])
                        <a class="stat-card stat-card--dashboard" href="{{ $meta['url'] }}">
                            <div class="stat-card-top">
                                <span class="stat-card-head">
                                    <span class="stat-icon {{ $meta['badge'] }}"><x-icon :name="$meta['icon']" :size="18" /></span>
                                    <span class="stat-card-label">{{ $card['label'] }}</span>
                                </span>
                                <span class="stat-card-chevron"><x-icon name="chevron-right" :size="16" /></span>
                            </div>
                            <strong>{{ number_format($card['value']) }}</strong>
                            <small>{{ $card['caption'] }}</small>
                        </a>
                    @else
                        <article class="stat-card stat-card--dashboard">
                            <div class="stat-card-top">
                                <span class="stat-card-head">
                                    <span class="stat-icon {{ $meta['badge'] }}"><x-icon :name="$meta['icon']" :size="18" /></span>
                                    <span class="stat-card-label">{{ $card['label'] }}</span>
                                </span>
                            </div>
                            <strong>{{ number_format($card['value']) }}</strong>
                            <small>{{ $card['caption'] }}</small>
                        </article>
                    @endif
                @endforeach
            </div>
        @endif

        @if($hasOrders)
            @php
                $rawMax = max(1, (float) ($maxMonthlyValue ?? 0));
                $magnitude = pow(10, floor(log10($rawMax)));
                $scaleMax = (int) (ceil($rawMax / $magnitude) * $magnitude);
                if ($scaleMax < $rawMax) {
                    $scaleMax = (int) ceil($rawMax);
                }
                $formatCompact = function (float $v): string {
                    if ($v <= 0) {
                        return '0';
                    }
                    if ($v >= 1_000_000_000) {
                        return rtrim(rtrim(number_format($v / 1_000_000_000, 1, ',', ''), '0'), ',') . 'M';
                    }
                    if ($v >= 1_000_000) {
                        return rtrim(rtrim(number_format($v / 1_000_000, 1, ',', ''), '0'), ',') . 'jt';
                    }
                    if ($v >= 1_000) {
                        return rtrim(rtrim(number_format($v / 1_000, 0, ',', ''), '0'), ',') . 'rb';
                    }
                    return (string) round($v);
                };
                $yTicks = [
                    $formatCompact($scaleMax),
                    $formatCompact($scaleMax * 0.75),
                    $formatCompact($scaleMax * 0.5),
                    $formatCompact($scaleMax * 0.25),
                    '0',
                ];
                $attentionFallbackUrl = \App\Support\MenuAccess::allowsMenu($user, 'invoices')
                    ? route('modules.index', 'invoices')
                    : (\App\Support\MenuAccess::allowsMenu($user, 'expenses')
                        ? route('modules.index', 'expenses')
                        : route('modules.index', 'orders'));
            @endphp

            <div class="dashboard-grid">
                <section class="panel">
                    <div class="panel-head">
                        <div class="panel-head-title">
                            <span class="panel-head-icon"><x-icon name="trending-up" :size="17" /></span>
                            <div>
                                <h2>Tren Pesanan</h2>
                                <p>Nilai pesanan enam bulan terakhir</p>
                            </div>
                        </div>
                        <span class="panel-pill">6 Bulan Terakhir</span>
                    </div>
                    <div class="panel-body">
                        <div class="chart-header-row">
                            <div class="chart-total">
                                <small>Nilai Pesanan Bulanan</small>
                                <strong>Rp {{ number_format($stats['monthly_order_value'] ?? 0, 0, ',', '.') }}</strong>
                            </div>
                            <div class="chart-legend">
                                <span><i class="legend-dot"></i>Bulan berjalan</span>
                                <span><i class="legend-dot blue"></i>Periode sebelumnya</span>
                            </div>
                        </div>

                        @if(collect($monthlyTrend ?? [])->sum('value') > 0)
                            <div class="chart-canvas" role="img" aria-label="Grafik nilai pesanan enam bulan terakhir">
                                <div class="chart-yaxis" aria-hidden="true">
                                    @foreach($yTicks as $tick)
                                        <span>{{ $tick }}</span>
                                    @endforeach
                                </div>
                                <div class="bar-chart-wrap">
                                    <div class="chart-gridlines" aria-hidden="true">
                                        <span></span><span></span><span></span><span></span><span></span>
                                    </div>
                                    <div class="bar-chart">
                                        @foreach($monthlyTrend as $idx => $month)
                                            @php
                                                $pct = $month['value'] > 0 ? max(6, (int) round(($month['value'] / max(1, $scaleMax)) * 100)) : 3;
                                                $isLast = $idx === count($monthlyTrend) - 1;
                                            @endphp
                                            <div class="bar-column {{ $isLast ? '' : 'bar-column--alt' }}" tabindex="0">
                                                <div class="bar-track">
                                                    <div class="bar-fill" style="height: {{ $pct }}%">
                                                        <span class="bar-tooltip">{{ $month['label'] }}: Rp {{ number_format($month['value'], 0, ',', '.') }}</span>
                                                    </div>
                                                </div>
                                                <span class="bar-label">{{ $month['label'] }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="chart-empty">Belum ada nilai pesanan pada periode ini.</div>
                        @endif
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <div class="panel-head-title">
                            <span class="panel-head-icon"><x-icon name="bell" :size="17" /></span>
                            <div>
                                <h2>Perlu Perhatian</h2>
                                <p>Ringkasan item yang perlu ditindaklanjuti</p>
                            </div>
                        </div>
                        <a class="panel-more-link" href="{{ $attentionFallbackUrl }}">Lihat Semua <span>→</span></a>
                    </div>
                    <div class="panel-body quick-list">
                        @if(isset($stats['pending_expenses']))
                            <a class="quick-item" href="{{ route('modules.index', 'expenses') }}">
                                <span class="quick-icon danger"><x-icon name="alert" :size="16" /></span>
                                <span class="quick-copy"><strong>Pengeluaran menunggu</strong><small>Menunggu pemeriksaan atau persetujuan</small></span>
                                <span class="quick-value danger">{{ number_format($stats['pending_expenses']) }}</span>
                            </a>
                        @endif
                        @if(isset($stats['pending_invoices']))
                            <a class="quick-item" href="{{ route('modules.index', 'invoices') }}">
                                <span class="quick-icon info"><x-icon name="info" :size="16" /></span>
                                <span class="quick-copy"><strong>Invoice belum lunas</strong><small>Invoice terkirim, sebagian dibayar, atau jatuh tempo</small></span>
                                <span class="quick-value info">{{ number_format($stats['pending_invoices']) }}</span>
                            </a>
                        @endif
                        @if(isset($stats['expiring_contracts']))
                            <a class="quick-item" href="{{ route('modules.index', 'contracts') }}">
                                <span class="quick-icon warning"><x-icon name="alert" :size="16" /></span>
                                <span class="quick-copy"><strong>Kontrak segera berakhir</strong><small>Dalam 30 hari ke depan</small></span>
                                <span class="quick-value warning">{{ number_format($stats['expiring_contracts']) }}</span>
                            </a>
                        @endif
                        <a class="quick-item" href="{{ route('modules.index', 'orders') }}">
                            <span class="quick-icon success"><x-icon name="check-circle" :size="16" /></span>
                            <span class="quick-copy"><strong>Pesanan bulan ini</strong><small>Pesanan yang dicatat bulan berjalan</small></span>
                            <span class="quick-value success">{{ number_format($stats['monthly_orders'] ?? 0) }}</span>
                        </a>
                    </div>
                </section>
            </div>

            <section class="panel">
                <div class="panel-head">
                    <div class="panel-head-title">
                        <span class="panel-head-icon"><x-icon name="orders" :size="17" /></span>
                        <div>
                            <h2>Pesanan Terbaru</h2>
                            <p>Enam pesanan terakhir yang dicatat dalam sistem</p>
                        </div>
                    </div>
                    <a class="btn secondary" href="{{ route('modules.index', 'orders') }}">Lihat semua <span>→</span></a>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>No. Pesanan</th><th>Klien</th><th>Tanggal</th><th>Nilai Pesanan</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($recentOrders as $order)
                            <tr>
                                <td class="strong">{{ $order->order_number }}</td>
                                <td>{{ $order->company_name }}</td>
                                <td>{{ \Carbon\Carbon::parse($order->order_date)->format('d/m/Y') }}</td>
                                <td>Rp {{ number_format($order->total_amount, 0, ',', '.') }}</td>
                                <td><span class="status {{ strtolower(str_replace(' ', '-', $order->status)) }}">{{ $order->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="empty">Belum ada data pesanan. Data pesanan akan muncul di sini setelah dicatat.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @else
            <div class="notice">
                <strong>Ringkasan sesuai hak akses</strong>
                <p>Dashboard menampilkan informasi dari modul yang tersedia untuk akun Anda. Gunakan menu di samping untuk membuka data yang menjadi kewenangan Anda.</p>
            </div>
        @endif

        @if(\App\Support\MenuAccess::allowsMenu($user, 'reports'))
            {{-- Laba/Rugi hanya punya satu tempat: tab di Pusat Laporan Terpadu. --}}
            <a class="notice notice-link" href="{{ route('reports.index', ['type' => 'laba-rugi']) }}">
                <strong>Catatan laporan keuangan <span class="notice-link-arrow">→</span></strong>
                <p>Laporan laba/rugi saat ini merupakan ringkasan manajerial berdasarkan pesanan berstatus Selesai serta pengeluaran dan penggajian yang disetujui atau dibayar. Angka ini belum menggantikan laporan akuntansi formal berbasis jurnal berpasangan.</p>
                <small class="notice-link-hint">Klik untuk membuka Laporan Laba/Rugi</small>
            </a>
        @endif
    @else
        <div class="dashboard-hero">
            <div class="hero-copy">
                <div class="hero-kicker">Ruang kerja karyawan</div>
                <h2>Halo, {{ $user->name }}</h2>
                <p>Berikut ringkasan kehadiran dan aktivitas pekerjaanmu.</p>
            </div>
            <div class="hero-date">
                <span class="hero-date-icon"><x-icon name="calendar" :size="18" /></span>
                <div>
                    <small>Hari ini</small>
                    <strong>{{ now()->translatedFormat('d F Y') }}</strong>
                </div>
            </div>
        </div>
        <div class="stat-grid two">
            <a class="stat-card stat-card--dashboard" href="{{ route('modules.index', 'attendances') }}">
                <div class="stat-card-top">
                    <span class="stat-card-head">
                        <span class="stat-icon green"><x-icon name="attendances" :size="18" /></span>
                        <span class="stat-card-label">Absensi Bulan Ini</span>
                    </span>
                    <span class="stat-card-chevron"><x-icon name="chevron-right" :size="16" /></span>
                </div>
                <strong>{{ number_format($stats['my_attendance'] ?? 0) }}</strong>
                <small>Catatan kehadiran bulan berjalan</small>
            </a>
            <a class="stat-card stat-card--dashboard" href="{{ route('modules.index', 'activities') }}">
                <div class="stat-card-top">
                    <span class="stat-card-head">
                        <span class="stat-icon amber"><x-icon name="activities" :size="18" /></span>
                        <span class="stat-card-label">Aktivitas Belum Selesai</span>
                    </span>
                    <span class="stat-card-chevron"><x-icon name="chevron-right" :size="16" /></span>
                </div>
                <strong>{{ number_format($stats['my_activities'] ?? 0) }}</strong>
                <small>Aktivitas yang masih perlu diselesaikan</small>
            </a>
        </div>
        <div class="notice"><strong>Informasi</strong><p>Jika data kehadiran atau aktivitas belum sesuai, hubungi HRD atau atasan yang bertanggung jawab.</p></div>
    @endif
@endsection
