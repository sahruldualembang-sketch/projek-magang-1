<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php $docSettings = \App\Support\DocumentSettings::all(); @endphp
    <title>@yield('title', $docSettings['doc_app_name']) · {{ $docSettings['doc_company_name'] }}</title>
    <link rel="icon" type="image/jpeg" href="{{ \App\Support\DocumentSettings::logoUrl() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@php
    $currentUser = auth()->user();
    $canMenu = fn (string $key): bool => \App\Support\MenuAccess::allowsMenu($currentUser, $key);
    $canPiutang = $canMenu('piutang') && $currentUser->hasRole(\App\Http\Controllers\ReceivableController::ROLES);
    $navigation = [
        ['label' => 'MENU UTAMA', 'items' => [
            ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'active' => request()->routeIs('dashboard'), 'url' => route('dashboard')],
        ]],
        ['label' => 'SUMBER DAYA MANUSIA', 'items' => [
            $currentUser->role !== 'staff'
                ? ['slug' => 'employees', 'label' => 'Data Karyawan', 'icon' => 'employees', 'group' => 'HR']
                : null,
            ['slug' => 'attendances', 'label' => $currentUser->role === 'staff' ? 'Absensi Saya' : 'Data Absensi', 'icon' => 'attendances', 'group' => 'HR'],
            ($canMenu('tim1_payroll') || $canMenu('payrolls'))
                ? ['label' => 'Penggajian', 'icon' => 'payroll', 'group' => 'HR', 'url' => route('tim1.payroll.index'), 'active' => request()->routeIs('tim1.payroll.*') || request()->is('modul/payrolls*')]
                : null,
            ($canMenu('tim1_schedules') || $canMenu('tim1_schedule_approvals'))
                ? ['label' => 'Jadwal Kerja', 'icon' => 'schedules', 'group' => 'HR', 'url' => $canMenu('tim1_schedules') ? route('tim1.schedules.index') : route('tim1.schedules.approvals'), 'active' => request()->routeIs('tim1.schedules.*')]
                : null,
        ]],
        ['label' => 'OPERASIONAL & BISNIS', 'items' => [
            ($canMenu('activities') || $canMenu('tim1_visits'))
                ? ['label' => 'Aktivitas & Kunjungan', 'icon' => 'activities', 'group' => 'OPERASIONAL', 'url' => $canMenu('activities') ? route('modules.index', 'activities') : route('tim1.visits.index'), 'active' => request()->is('modul/activities*') || request()->routeIs('tim1.visits.*')]
                : null,
            ($canMenu('clients') || $canMenu('partners'))
                ? ['label' => 'Relasi Bisnis', 'icon' => 'clients', 'group' => 'BISNIS', 'url' => $canMenu('clients') ? route('modules.index', 'clients') : route('modules.index', 'partners'), 'active' => request()->is('modul/clients*') || request()->is('modul/partners*')]
                : null,
            ['slug' => 'products', 'label' => 'Produk', 'icon' => 'products', 'group' => 'BISNIS'],
            ['slug' => 'orders', 'label' => 'Pemesanan / Penjualan', 'icon' => 'orders', 'group' => 'BISNIS'],
            $canMenu('system_design')
                ? ['label' => 'Rancangan Sistem', 'icon' => 'system_design', 'group' => 'BISNIS', 'active' => request()->routeIs('system-design.*'), 'url' => route('system-design.index')]
                : null,
            ($canMenu('assets') || $canMenu('asset_categories'))
                ? ['label' => 'Inventaris Perusahaan', 'icon' => 'assets', 'group' => 'OPERASIONAL', 'url' => $canMenu('assets') ? route('modules.index', 'assets') : route('modules.index', 'asset_categories'), 'active' => request()->is('modul/assets*') || request()->is('modul/asset_categories*')]
                : null,
        ]],
        ['label' => 'DOKUMEN & KEUANGAN', 'items' => [
            ($canMenu('contracts') || $canMenu('legal_documents'))
                ? ['label' => 'Dokumen & Legal', 'icon' => 'contracts', 'group' => 'DOKUMEN', 'url' => $canMenu('contracts') ? route('modules.index', 'contracts') : route('modules.index', 'legal_documents'), 'active' => request()->is('modul/contracts*') || request()->is('modul/legal_documents*')]
                : null,
            ($canMenu('administrative_documents') || $canMenu('administrative_document_categories'))
                ? ['label' => 'Dokumen Administrasi', 'icon' => 'contracts', 'group' => 'DOKUMEN', 'url' => $canMenu('administrative_documents') ? route('modules.index', 'administrative_documents') : route('modules.index', 'administrative_document_categories'), 'active' => request()->is('modul/administrative_documents*') || request()->is('modul/administrative_document_categories*')]
                : null,
            ['slug' => 'letters', 'label' => 'Surat Masuk & Keluar', 'icon' => 'letters', 'group' => 'DOKUMEN'],
            ['slug' => 'proposals', 'label' => 'Proposal', 'icon' => 'contracts', 'group' => 'DOKUMEN'],
            ($canMenu('invoices') || $canPiutang || $canMenu('payments'))
                ? ['label' => 'Tagihan & Piutang', 'icon' => 'invoices', 'group' => 'KEUANGAN', 'url' => $canMenu('invoices') ? route('modules.index', 'invoices') : ($canPiutang ? route('piutang') : route('modules.index', 'payments')), 'active' => request()->is('modul/invoices*') || request()->is('modul/payments*') || request()->routeIs('piutang')]
                : null,
            $canMenu('payments')
                ? ['label' => 'Kwitansi Pembayaran', 'icon' => 'receipts', 'group' => 'KEUANGAN', 'url' => route('receipts.index'), 'active' => request()->routeIs('receipts.*') || request()->routeIs('payments.receipt')]
                : null,
            ($canMenu('money_debts') || $canMenu('goods_debts') || $canMenu('utang'))
                ? ['label' => 'Utang', 'icon' => 'debts', 'group' => 'KEUANGAN', 'url' => route('debts.index'), 'active' => request()->routeIs('debts.*') || request()->is('modul/utang*') || request()->is('modul/money_debts*') || request()->is('modul/goods_debts*')]
                : null,
            ($canMenu('expenses') || $canMenu('expense_categories'))
                ? ['label' => 'Pengeluaran Perusahaan', 'icon' => 'expenses', 'group' => 'KEUANGAN', 'url' => $canMenu('expenses') ? route('modules.index', 'expenses') : route('modules.index', 'expense_categories'), 'active' => request()->is('modul/expenses*') || request()->is('modul/expense_categories*')]
                : null,
        ]],
        ['label' => 'ANALISIS & LAPORAN', 'items' => array_values(array_filter([
            ($canMenu('reports') || $canMenu('final_report'))
                ? ['label' => 'Laporan Terpadu', 'icon' => 'reports', 'active' => request()->routeIs('reports.*') || request()->routeIs('profit-loss'), 'url' => $canMenu('reports') ? route('reports.index') : route('reports.final')]
                : null,
        ]))],
        ['label' => 'PENGELOLAAN SISTEM', 'items' => array_values(array_filter([
            ($canMenu('users') || $canMenu('authorization'))
                ? ['label' => 'Pengguna & Otorisasi', 'icon' => 'users', 'active' => request()->routeIs('users.*') || request()->routeIs('authorization.*'), 'url' => $canMenu('users') ? route('users.index') : route('authorization.index')]
                : null,
            $canMenu('settings') ? ['label' => 'Pengaturan', 'icon' => 'settings', 'active' => request()->routeIs('settings.*'), 'url' => route('settings.attendance')] : null,
        ]))],
    ];
    $navigation = array_values(array_filter(array_map(function ($section) use ($canMenu, $currentUser) {
        $section['items'] = array_values(array_filter($section['items'], function ($item) use ($canMenu, $currentUser) {
            if (! is_array($item)) {
                return false;
            }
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

    $quickShortcuts = array_values(array_filter([
        ['label' => 'Dashboard Utama', 'desc' => 'Lihat ringkasan & aktivitas terkini', 'url' => route('dashboard'), 'icon' => 'dashboard'],
        $canMenu('expenses') ? ['label' => 'Pengeluaran Perusahaan', 'desc' => 'Periksa daftar pengajuan biaya', 'url' => route('modules.index', 'expenses'), 'icon' => 'expenses'] : null,
        $canMenu('invoices') ? ['label' => 'Tagihan & Piutang', 'desc' => 'Pantau invoice & pembayaran masuk', 'url' => route('modules.index', 'invoices'), 'icon' => 'invoices'] : null,
        $canMenu('tim1_schedule_approvals') ? ['label' => 'Persetujuan Jadwal', 'desc' => 'Tinjau jadwal kerja karyawan', 'url' => route('tim1.schedules.approvals'), 'icon' => 'schedules'] : null,
        $canMenu('reports') ? ['label' => 'Laporan Terpadu', 'desc' => 'Ringkasan manajemen & laba/rugi', 'url' => route('reports.index'), 'icon' => 'reports'] : null,
    ]));
@endphp

<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a href="{{ route('dashboard') }}" class="brand">
            <span class="brand-mark"><img class="brand-mark-logo" src="{{ \App\Support\DocumentSettings::logoUrl() }}" alt="Logo {{ $docSettings['doc_company_name'] }}" width="32" height="32"></span>
            <span class="brand-info">
                <strong>{{ $docSettings['doc_app_name'] }}</strong>
                <small>{{ $docSettings['doc_company_name'] }}</small>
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
                                <span class="nav-icon"><x-icon :name="$item['icon']" :size="18" /></span>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @else
                            <a class="nav-link {{ !empty($item['active']) ? 'active' : '' }}" href="{{ $item['url'] }}">
                                <span class="nav-icon"><x-icon :name="$item['icon']" :size="18" /></span>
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
                    <span class="nav-icon"><x-icon name="password" :size="18" /></span><span>Ubah Kata Sandi</span>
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
                    <button class="logout-button" type="submit" title="Keluar" aria-label="Keluar">
                        <x-icon name="logout" :size="17" />
                    </button>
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
                        onclick="document.getElementById('sidebar').classList.toggle('show')">
                    <x-icon name="menu" :size="18" />
                </button>
                <div class="topbar-heading">
                    <span class="eyebrow">SISTEM INFORMASI MANAJEMEN</span>
                    <h1>@yield('heading', 'Dashboard')</h1>
                </div>
            </div>
            <div class="topbar-end">
                <div class="topbar-date">
                    <span class="date-symbol"><x-icon name="calendar" :size="15" /></span>
                    <span>{{ now()->translatedFormat('l, d F Y') }}</span>
                </div>

                <div class="topbar-menu-wrap" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button" class="topbar-icon-btn" @click="open = !open"
                            aria-label="Pintasan & Notifikasi" :aria-expanded="open ? 'true' : 'false'">
                        <x-icon name="bell" :size="18" />
                        <span class="topbar-notif-dot" aria-hidden="true"></span>
                    </button>
                    <div class="topbar-dropdown topbar-dropdown--wide" x-show="open" x-cloak
                         x-transition.opacity.duration.150ms role="menu">
                        <div class="topbar-dropdown-head">
                            <strong>Akses Cepat Sistem</strong>
                            <small>Pintasan sesuai hak akses akun Anda</small>
                        </div>
                        @foreach($quickShortcuts as $shortcut)
                            <a href="{{ $shortcut['url'] }}" class="topbar-dropdown-item" @click="open = false" role="menuitem">
                                <x-icon :name="$shortcut['icon']" :size="16" />
                                <span style="display:flex;flex-direction:column;min-width:0;">
                                    <span style="font-weight:600;line-height:1.25;">{{ $shortcut['label'] }}</span>
                                    <small style="color:var(--text-secondary);font-size:11px;font-weight:400;">{{ $shortcut['desc'] }}</small>
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <span class="topbar-divider"></span>

                <div class="topbar-menu-wrap" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button" class="topbar-profile-btn" @click="open = !open"
                            aria-haspopup="menu" :aria-expanded="open ? 'true' : 'false'">
                        <span class="topbar-avatar">{{ strtoupper(substr($currentUser->name, 0, 1)) }}</span>
                        <span class="topbar-account-copy">
                            <strong>{{ $currentUser->name }}</strong>
                            <small>{{ str_replace('_', ' ', $currentUser->role) }}</small>
                        </span>
                        <x-icon name="chevron-down" :size="15" class="topbar-chevron" />
                    </button>

                    <div class="topbar-dropdown" x-show="open" x-cloak
                         x-transition.opacity.duration.150ms role="menu">
                        <div class="topbar-dropdown-head">
                            <strong>{{ $currentUser->name }}</strong>
                            <small>{{ str_replace('_', ' ', $currentUser->role) }}</small>
                        </div>
                        <a href="{{ route('dashboard') }}" class="topbar-dropdown-item" @click="open = false" role="menuitem">
                            <x-icon name="dashboard" :size="16" />
                            <span>Dashboard</span>
                        </a>
                        <a href="{{ route('profile.show') }}" class="topbar-dropdown-item" @click="open = false" role="menuitem">
                            <x-icon name="employees" :size="16" />
                            <span>Profil Saya</span>
                        </a>
                        <a href="{{ route('profile.password.edit') }}" class="topbar-dropdown-item" @click="open = false" role="menuitem">
                            <x-icon name="password" :size="16" />
                            <span>Ubah Kata Sandi</span>
                        </a>
                        <div class="topbar-dropdown-sep"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="topbar-dropdown-item danger" role="menuitem">
                                <x-icon name="logout" :size="16" />
                                <span>Keluar</span>
                            </button>
                        </form>
                    </div>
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
            <span>© {{ date('Y') }} {{ $docSettings['doc_company_name'] }}</span>
            <span>{{ $docSettings['doc_app_name'] }} <i></i> {{ $docSettings['doc_app_subtitle'] }}</span>
        </footer>
    </main>
</div>
</body>
</html>
