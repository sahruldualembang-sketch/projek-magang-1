<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SIM-LJI') · PT Liny Jaya Informatika</title>
    <link rel="icon" type="image/jpeg" href="{{ asset('images/logo-pt-lji.jpeg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@php
    $currentUser = auth()->user();
    $canMenu = fn (string $key): bool => \App\Support\MenuAccess::allowsMenu($currentUser, $key);
    $canPiutang = $canMenu('piutang') && $currentUser->hasRole(\App\Http\Controllers\ReceivableController::ROLES);
    $navigation = [
        ['label' => 'MENU UTAMA', 'items' => [
            ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => '▦', 'active' => request()->routeIs('dashboard'), 'url' => route('dashboard')],
        ]],
        ['label' => 'SUMBER DAYA MANUSIA', 'items' => [
            ['slug' => 'employees', 'label' => 'Data Karyawan', 'icon' => '♙', 'group' => 'HR'],
            ['slug' => 'attendances', 'label' => $currentUser->role === 'staff' ? 'Absensi Saya' : 'Data Absensi', 'icon' => '◷', 'group' => 'HR'],
            ($canMenu('tim1_payroll') || $canMenu('payrolls'))
                ? ['label' => 'Penggajian', 'icon' => 'Rp', 'group' => 'HR', 'url' => route('tim1.payroll.index'), 'active' => request()->routeIs('tim1.payroll.*') || request()->is('modul/payrolls*')]
                : null,
            ($canMenu('tim1_schedules') || $canMenu('tim1_schedule_approvals'))
                ? ['label' => 'Jadwal Kerja', 'icon' => '◴', 'group' => 'HR', 'url' => $canMenu('tim1_schedules') ? route('tim1.schedules.index') : route('tim1.schedules.approvals'), 'active' => request()->routeIs('tim1.schedules.*')]
                : null,
        ]],
        ['label' => 'OPERASIONAL & BISNIS', 'items' => [
            ($canMenu('activities') || $canMenu('tim1_visits'))
                ? ['label' => 'Aktivitas & Kunjungan', 'icon' => '☷', 'group' => 'OPERASIONAL', 'url' => $canMenu('activities') ? route('modules.index', 'activities') : route('tim1.visits.index'), 'active' => request()->is('modul/activities*') || request()->routeIs('tim1.visits.*')]
                : null,
            ($canMenu('clients') || $canMenu('partners'))
                ? ['label' => 'Relasi Bisnis', 'icon' => '♧', 'group' => 'BISNIS', 'url' => $canMenu('clients') ? route('modules.index', 'clients') : route('modules.index', 'partners'), 'active' => request()->is('modul/clients*') || request()->is('modul/partners*')]
                : null,
            ['slug' => 'products', 'label' => 'Produk', 'icon' => 'P', 'group' => 'BISNIS'],
            ['slug' => 'orders', 'label' => 'Pemesanan / Penjualan', 'icon' => '▤', 'group' => 'BISNIS'],
            $canMenu('system_design')
                ? ['label' => 'Rancangan Sistem', 'icon' => '⌘', 'group' => 'BISNIS', 'active' => request()->routeIs('system-design.*'), 'url' => route('system-design.index')]
                : null,
            ($canMenu('assets') || $canMenu('asset_categories'))
                ? ['label' => 'Inventaris Perusahaan', 'icon' => '▦', 'group' => 'OPERASIONAL', 'url' => $canMenu('assets') ? route('modules.index', 'assets') : route('modules.index', 'asset_categories'), 'active' => request()->is('modul/assets*') || request()->is('modul/asset_categories*')]
                : null,
        ]],
        ['label' => 'DOKUMEN & KEUANGAN', 'items' => [
            ($canMenu('contracts') || $canMenu('legal_documents'))
                ? ['label' => 'Dokumen & Legal', 'icon' => '▣', 'group' => 'DOKUMEN', 'url' => $canMenu('contracts') ? route('modules.index', 'contracts') : route('modules.index', 'legal_documents'), 'active' => request()->is('modul/contracts*') || request()->is('modul/legal_documents*')]
                : null,
            ($canMenu('invoices') || $canPiutang || $canMenu('payments'))
                ? ['label' => 'Tagihan & Piutang', 'icon' => '▧', 'group' => 'KEUANGAN', 'url' => $canMenu('invoices') ? route('modules.index', 'invoices') : ($canPiutang ? route('piutang') : route('modules.index', 'payments')), 'active' => request()->is('modul/invoices*') || request()->is('modul/payments*') || request()->routeIs('piutang')]
                : null,
            ($canMenu('money_debts') || $canMenu('goods_debts') || $canMenu('utang'))
                ? ['label' => 'Utang', 'icon' => '⇤', 'group' => 'KEUANGAN', 'url' => route('debts.index'), 'active' => request()->routeIs('debts.*') || request()->is('modul/utang*') || request()->is('modul/money_debts*') || request()->is('modul/goods_debts*')]
                : null,
            ($canMenu('expenses') || $canMenu('expense_categories'))
                ? ['label' => 'Pengeluaran Perusahaan', 'icon' => '↗', 'group' => 'KEUANGAN', 'url' => $canMenu('expenses') ? route('modules.index', 'expenses') : route('modules.index', 'expense_categories'), 'active' => request()->is('modul/expenses*') || request()->is('modul/expense_categories*')]
                : null,
        ]],
        ['label' => 'ANALISIS & LAPORAN', 'items' => array_values(array_filter([
            ($canMenu('reports') || $canMenu('final_report'))
                ? ['label' => 'Laporan Terpadu', 'icon' => '◫', 'active' => request()->routeIs('reports.*') || request()->routeIs('profit-loss'), 'url' => $canMenu('reports') ? route('reports.index') : route('reports.final')]
                : null,
        ]))],
        ['label' => 'PENGELOLAAN SISTEM', 'items' => array_values(array_filter([
            ($canMenu('users') || $canMenu('authorization'))
                ? ['label' => 'Pengguna & Otorisasi', 'icon' => '♙', 'active' => request()->routeIs('users.*') || request()->routeIs('authorization.*'), 'url' => $canMenu('users') ? route('users.index') : route('authorization.index')]
                : null,
            $canMenu('settings') ? ['label' => 'Pengaturan', 'icon' => '⚙', 'active' => request()->routeIs('settings.attendance'), 'url' => route('settings.attendance')] : null,
        ]))],
    ];
    $navigation = array_values(array_filter(array_map(function ($section) use ($canMenu, $currentUser) {
        $section['items'] = array_values(array_filter($section['items'], function ($item) use ($canMenu, $currentUser) {
            if (! is_array($item)) {
                return false;
            }
            // Menu modul mengikuti hak menu per akun. Menu sistem yang
            // membawa daftar roles juga harus cocok dengan peran bisnis (mis. Piutang).
            if (isset($item['slug']) && ! $canMenu($item['slug'])) {
                return false;
            }

            if (isset($item['menu']) && ! $canMenu($item['menu'])) {
                return false;
            }

            if (isset($item['roles']) && ! $currentUser->hasRole($item['roles'])) {
                return false;
            }

            if (isset($item['route']) && isset($item['roles']) && ! $canMenu($item['route'])) {
                return false;
            }

            return true;
        }));

        return $section;
    }, $navigation), function ($section) {
        return $section['items'] !== [];
    }));
@endphp

<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a href="{{ route('dashboard') }}" class="brand">
            <span class="brand-mark"><img class="brand-mark-logo" src="{{ asset('assets/logo.webp') }}" alt="Logo PT Liny Jaya Informatika" width="30" height="30"></span>
            <span class="brand-info">
                <strong>SIM-LJI</strong>
                <small>PT Liny Jaya Informatika</small>
            </span>
            <button class="sidebar-close" type="button" aria-label="Tutup navigasi"
                    onclick="document.getElementById('sidebar').classList.remove('show')">×</button>
        </a>

        <div class="sidebar-scroll">
            @foreach($navigation as $section)
                <div class="nav-section">
                    <div class="nav-caption">{!! $section['label'] !!}</div>
                    @foreach($section['items'] as $item)
                        @if(isset($item['slug']))
                            <a class="nav-link {{ request()->is('modul/'.$item['slug'].'*') ? 'active' : '' }}"
                               href="{{ route('modules.index', $item['slug']) }}">
                                <span class="nav-icon">{{ $item['icon'] }}</span>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @else
                            <a class="nav-link {{ !empty($item['active']) ? 'active' : '' }}" href="{{ $item['url'] }}">
                                <span class="nav-icon">{{ $item['icon'] }}</span>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            @endforeach

            <div class="nav-section">
                <div class="nav-caption">AKUN</div>
                <a class="nav-link {{ request()->routeIs('profile.password.*') ? 'active' : '' }}"
                   href="{{ route('profile.password.edit') }}">
                    <span class="nav-icon">⚿</span><span>Ubah Kata Sandi</span>
                </a>
            </div>
        </div>

        <div class="sidebar-footer">
            <div class="sidebar-user">
                <span class="avatar">{{ strtoupper(substr($currentUser->name, 0, 1)) }}</span>
                <span class="user-meta">
                    <strong>{{ $currentUser->name }}</strong>
                    <small>{{ str_replace('_', ' ', $currentUser->role) }}</small>
                </span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="logout-button" type="submit" title="Keluar" aria-label="Keluar">⇥</button>
                </form>
            </div>
        </div>
    </aside>

    <button class="sidebar-backdrop" type="button" aria-label="Tutup navigasi"
            onclick="document.getElementById('sidebar').classList.remove('show')"></button>

    <main class="main">
        <header class="topbar">
            <div class="topbar-start">
                <button class="mobile-menu" type="button" aria-label="Buka navigasi"
                        onclick="document.getElementById('sidebar').classList.toggle('show')">☰</button>
                <div class="topbar-heading">
                    <span class="eyebrow">SISTEM INFORMASI MANAJEMEN</span>
                    <h1>@yield('heading', 'Dashboard')</h1>
                </div>
            </div>
            <div class="topbar-end">
                <div class="topbar-date">
                    <span class="date-symbol">◷</span>
                    <span>{{ now()->translatedFormat('l, d F Y') }}</span>
                </div>
                <span class="topbar-divider"></span>
                <div class="topbar-account">
                    <span class="topbar-avatar">{{ strtoupper(substr($currentUser->name, 0, 1)) }}</span>
                    <span class="topbar-account-copy">
                        <strong>{{ $currentUser->name }}</strong>
                        <small>{{ str_replace('_', ' ', $currentUser->role) }}</small>
                    </span>
                </div>
            </div>
        </header>

        <section class="content">
            @if(session('success'))
                <div class="alert success"><span class="alert-symbol">✓</span><span>{{ session('success') }}</span></div>
            @endif
            @if(session('error'))
                <div class="alert error"><span class="alert-symbol">!</span><span>{{ session('error') }}</span></div>
            @endif
            @if($errors->any())
                <div class="alert error"><span class="alert-symbol">!</span><span>Periksa kembali input. {{ $errors->first() }}</span></div>
            @endif
            @yield('content')
        </section>

        <footer class="footer">
            <span>© {{ date('Y') }} PT Liny Jaya Informatika</span>
            <span>SIM-LJI <i></i> Sistem Manajemen Perusahaan</span>
        </footer>
    </main>
</div>
</body>
</html>
