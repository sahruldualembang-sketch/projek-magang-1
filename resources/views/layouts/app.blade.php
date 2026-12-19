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
    $currentEmployee = $currentUser?->employee_id ? $currentUser->employee()->select('id', 'file_path')->first() : null;
    $currentAvatarUrl = ($currentEmployee && !empty($currentEmployee->file_path) && \Illuminate\Support\Facades\Storage::disk('local')->exists($currentEmployee->file_path))
        ? route('modules.file', ['employees', $currentEmployee->id, 'preview' => 1])
        : null;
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
                <button type="button" class="nav-link" id="erp-assistant-sidebar-btn"
                        style="width:100%;background:transparent;border:0;text-align:left;cursor:pointer;">
                    <span class="nav-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                        </svg>
                    </span>
                    <span>Asisten Sistem</span>
                </button>
            </div>
        </div>

        <div class="sidebar-footer">
            <div class="sidebar-user">
                <span class="avatar">
                    @if($currentAvatarUrl)
                        <img src="{{ $currentAvatarUrl }}" alt="{{ $currentUser->name }}">
                    @else
                        {{ strtoupper(substr($currentUser->name, 0, 1)) }}
                    @endif
                </span>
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
                        <span class="topbar-avatar">
                            @if($currentAvatarUrl)
                                <img src="{{ $currentAvatarUrl }}" alt="{{ $currentUser->name }}">
                            @else
                                {{ strtoupper(substr($currentUser->name, 0, 1)) }}
                            @endif
                        </span>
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

<div id="app-confirm-modal" hidden aria-modal="true" role="dialog" aria-labelledby="app-confirm-title"
     style="position:fixed;inset:0;z-index:9999;display:none;align-items:center;justify-content:center;padding:16px;background:rgba(15,23,42,0.48);backdrop-filter:blur(2px);">
    <div style="width:100%;max-width:420px;background:var(--surface,#fff);border:1px solid var(--border,#e2e8f0);border-radius:16px;box-shadow:0 24px 48px rgba(15,23,42,0.22);overflow:hidden;">
        <div style="padding:20px 22px 14px;display:flex;gap:14px;align-items:flex-start;">
            <div id="app-confirm-icon" style="width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:18px;font-weight:800;background:#FEE2E2;color:#DC2626;">!</div>
            <div style="min-width:0;">
                <h3 id="app-confirm-title" style="margin:0 0 6px;font-size:16px;font-weight:700;color:var(--ink,#0f172a);">Konfirmasi Hapus</h3>
                <p id="app-confirm-message" style="margin:0;font-size:13.5px;line-height:1.5;color:var(--text-secondary,#475569);"></p>
            </div>
        </div>
        <div style="padding:12px 22px 18px;display:flex;justify-content:flex-end;gap:10px;background:var(--surface-subtle,#f8fafc);border-top:1px solid var(--border,#e2e8f0);">
            <button type="button" id="app-confirm-cancel" class="btn secondary">Batal</button>
            <button type="button" id="app-confirm-ok" class="btn primary" style="background:#DC2626;border-color:#DC2626;color:#fff;">Ya, Hapus</button>
        </div>
    </div>
</div>

<script>
    (function () {
        const modal = document.getElementById('app-confirm-modal');
        const titleEl = document.getElementById('app-confirm-title');
        const msgEl = document.getElementById('app-confirm-message');
        const iconEl = document.getElementById('app-confirm-icon');
        const cancelBtn = document.getElementById('app-confirm-cancel');
        const okBtn = document.getElementById('app-confirm-ok');
        if (!modal || !titleEl || !msgEl || !cancelBtn || !okBtn) return;

        let pendingForm = null;
        let pendingSubmitter = null;

        function closeModal() {
            modal.hidden = true;
            modal.style.display = 'none';
            pendingForm = null;
            pendingSubmitter = null;
        }

        function openModal(message, isDanger, form, submitter) {
            pendingForm = form;
            pendingSubmitter = submitter || null;
            msgEl.textContent = message || 'Yakin ingin melanjutkan tindakan ini?';
            if (isDanger) {
                titleEl.textContent = 'Konfirmasi Hapus';
                iconEl.style.background = '#FEE2E2';
                iconEl.style.color = '#DC2626';
                okBtn.textContent = 'Ya, Hapus';
                okBtn.style.background = '#DC2626';
                okBtn.style.borderColor = '#DC2626';
            } else {
                titleEl.textContent = 'Konfirmasi Tindakan';
                iconEl.style.background = '#EFF6FF';
                iconEl.style.color = '#084794';
                okBtn.textContent = 'Ya, Lanjutkan';
                okBtn.style.background = '#084794';
                okBtn.style.borderColor = '#084794';
            }
            modal.hidden = false;
            modal.style.display = 'flex';
            okBtn.focus();
        }

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            const submitter = e.submitter || null;
            const message = (submitter && submitter.dataset.confirm) || form.dataset.confirm;
            if (!message) return;
            if (form.dataset.confirmed === '1') {
                delete form.dataset.confirmed;
                return;
            }
            e.preventDefault();
            const kind = (submitter && submitter.dataset.confirmKind) || form.dataset.confirmKind || (/\bhapus\b|\bbatalkan\b/i.test(message) ? 'danger' : 'info');
            openModal(message, kind === 'danger', form, submitter);
        });

        cancelBtn.addEventListener('click', closeModal);
        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.hidden) closeModal();
        });
        okBtn.addEventListener('click', function () {
            const form = pendingForm;
            const submitter = pendingSubmitter;
            closeModal();
            if (!form) return;
            form.dataset.confirmed = '1';
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitter || undefined);
            } else {
                form.submit();
            }
        });
    })();
</script>

<div id="erp-assistant-wrap" style="position:fixed;right:20px;bottom:20px;z-index:950;font-family:inherit;">
    <div id="erp-assistant-panel" hidden
         style="width:360px;max-width:calc(100vw - 32px);max-height:72vh;background:var(--surface,#fff);border:1px solid var(--border,#e2e8f0);border-radius:16px;box-shadow:0 20px 44px rgba(15,23,42,0.2);display:none;flex-direction:column;overflow:hidden;margin-bottom:10px;">
        <div style="padding:12px 16px;background:linear-gradient(125deg,#084794 0%,#063570 100%);color:#fff;display:flex;align-items:center;justify-content:space-between;gap:10px;">
            <div>
                <div style="font-size:14px;font-weight:700;">Asisten Sistem ERP</div>
                <div style="font-size:11.5px;opacity:0.85;">Tanya alur kerja, lokasi menu, atau cek data langsung</div>
            </div>
            <button type="button" id="erp-assistant-close" aria-label="Tutup asisten"
                    style="background:rgba(255,255,255,0.16);border:0;color:#fff;width:28px;height:28px;border-radius:8px;cursor:pointer;font-size:16px;line-height:1;">×</button>
        </div>
        <div id="erp-assistant-messages" style="padding:12px 14px;overflow-y:auto;display:flex;flex-direction:column;gap:10px;min-height:180px;max-height:46vh;background:var(--surface-subtle,#f8fafc);font-size:13px;">
            <div style="background:#fff;border:1px solid var(--border,#e2e8f0);border-radius:12px;padding:10px 12px;color:var(--ink,#0f172a);">
                <strong>Halo!</strong> Silakan tanya alur sistem, cari lokasi menu, atau cek data langsung (misal: nomor <code>INV-...</code> atau <code>Invoice belum lunas</code>).
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:6px;">
                <button type="button" class="erp-asst-chip" data-q="Alur penggajian bagaimana?" style="font-size:11.5px;padding:5px 10px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#084794;cursor:pointer;font-weight:600;">Alur penggajian?</button>
                <button type="button" class="erp-asst-chip" data-q="Berapa invoice belum lunas?" style="font-size:11.5px;padding:5px 10px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#084794;cursor:pointer;font-weight:600;">Invoice belum lunas?</button>
                <button type="button" class="erp-asst-chip" data-q="Di mana pembayaran masuk?" style="font-size:11.5px;padding:5px 10px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#084794;cursor:pointer;font-weight:600;">Lokasi pembayaran masuk?</button>
                <button type="button" class="erp-asst-chip" data-q="Kenapa karyawan tidak bisa dihapus?" style="font-size:11.5px;padding:5px 10px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#084794;cursor:pointer;font-weight:600;">Hapus karyawan?</button>
            </div>
        </div>
        <form id="erp-assistant-form" style="padding:10px 12px;border-top:1px solid var(--border,#e2e8f0);background:#fff;display:flex;gap:8px;">
            <input id="erp-assistant-input" type="text" maxlength="500" placeholder="Tulis pertanyaan atau nomor dokumen..." required
                   style="flex:1;min-width:0;padding:8px 11px;border:1px solid var(--border,#e2e8f0);border-radius:10px;font-size:13px;outline:none;">
            <button type="submit" class="btn primary" style="padding:8px 14px;min-height:36px;">Kirim</button>
        </form>
    </div>
    <button type="button" id="erp-assistant-toggle" title="Asisten Sistem ERP" aria-label="Buka Asisten Sistem ERP"
            style="margin-left:auto;width:54px;height:54px;display:inline-flex;align-items:center;justify-content:center;border-radius:50%;border:0;background:linear-gradient(125deg,#084794 0%,#0284C7 100%);color:#fff;cursor:pointer;box-shadow:0 12px 28px rgba(8,71,148,0.34);">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
        </svg>
    </button>
</div>

<script>
    (function () {
        const panel = document.getElementById('erp-assistant-panel');
        const toggle = document.getElementById('erp-assistant-toggle');
        const sidebarBtn = document.getElementById('erp-assistant-sidebar-btn');
        const closeBtn = document.getElementById('erp-assistant-close');
        const form = document.getElementById('erp-assistant-form');
        const input = document.getElementById('erp-assistant-input');
        const list = document.getElementById('erp-assistant-messages');
        if (!panel || !toggle || !closeBtn || !form || !input || !list) return;

        function setOpen(open) {
            panel.hidden = !open;
            panel.style.display = open ? 'flex' : 'none';
            if (open) input.focus();
        }

        toggle.addEventListener('click', () => setOpen(panel.hidden));
        if (sidebarBtn) {
            sidebarBtn.addEventListener('click', () => {
                document.getElementById('sidebar')?.classList.remove('show');
                setOpen(true);
            });
        }
        closeBtn.addEventListener('click', () => setOpen(false));

        function appendBubble(isUser, payload) {
            const box = document.createElement('div');
            box.style.cssText = isUser
                ? 'align-self:flex-end;max-width:85%;background:#084794;color:#fff;padding:8px 12px;border-radius:12px 12px 2px 12px;'
                : 'align-self:flex-start;max-width:95%;background:#fff;border:1px solid var(--border,#e2e8f0);color:var(--ink,#0f172a);padding:10px 12px;border-radius:12px 12px 12px 2px;';

            const p = document.createElement('div');
            p.style.fontWeight = isUser ? '500' : '600';
            p.textContent = isUser ? payload : (payload.answer || '');
            box.appendChild(p);

            if (!isUser && Array.isArray(payload.items) && payload.items.length) {
                const ul = document.createElement('ul');
                ul.style.cssText = 'margin:6px 0 0;padding-left:16px;color:var(--text-secondary,#475569);display:flex;flex-direction:column;gap:4px;';
                payload.items.forEach((txt) => {
                    const li = document.createElement('li');
                    li.textContent = txt;
                    ul.appendChild(li);
                });
                box.appendChild(ul);
            }

            if (!isUser && Array.isArray(payload.links) && payload.links.length) {
                const linksWrap = document.createElement('div');
                linksWrap.style.cssText = 'margin-top:8px;display:flex;flex-wrap:wrap;gap:6px;';
                payload.links.forEach((lnk) => {
                    const a = document.createElement('a');
                    a.href = lnk.url;
                    a.textContent = lnk.label + ' →';
                    a.style.cssText = 'font-size:12px;font-weight:600;color:#084794;background:#EFF6FF;border:1px solid #BFDBFE;padding:4px 9px;border-radius:8px;text-decoration:none;';
                    linksWrap.appendChild(a);
                });
                box.appendChild(linksWrap);
            }

            list.appendChild(box);
            list.scrollTop = list.scrollHeight;
        }

        async function ask(q) {
            const question = (q || '').trim();
            if (!question) return;
            appendBubble(true, question);
            input.value = '';
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(@json(route('assistant.ask')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ question }),
                });
                const data = await res.json();
                appendBubble(false, res.ok ? data : { answer: data.message || 'Gagal memproses pertanyaan.' });
            } catch (e) {
                appendBubble(false, { answer: 'Terjadi gangguan koneksi saat menghubungi asisten.' });
            }
        }

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            ask(input.value);
        });
        document.querySelectorAll('.erp-asst-chip').forEach((btn) => {
            btn.addEventListener('click', () => ask(btn.dataset.q || ''));
        });
    })();
</script>
</body>
</html>
