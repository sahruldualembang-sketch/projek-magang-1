@extends('layouts.app')
@section('title', 'Profil Saya')
@section('heading', 'Profil Saya')

@section('content')
    <style>
        .profile-shell {
            background: var(--surface, #fff);
            border: 1px solid var(--border, #e2e8f0);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: var(--shadow-card, 0 1px 3px rgba(15, 23, 42, 0.06));
        }
        .profile-banner {
            height: 128px;
            background: linear-gradient(125deg, #38BDF8 0%, #0284C7 35%, #084794 72%, #063570 100%);
            position: relative;
        }
        .profile-identity-bar {
            padding: 0 24px 20px;
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            border-bottom: 1px solid var(--border, #e2e8f0);
        }
        .profile-identity-left {
            display: flex;
            align-items: flex-end;
            gap: 18px;
            flex-wrap: wrap;
        }
        .profile-avatar-box {
            width: 96px;
            height: 96px;
            margin-top: -48px;
            border-radius: 16px;
            border: 4px solid #fff;
            background: #EFF6FF;
            color: #084794;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
            font-weight: 800;
            overflow: hidden;
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.12);
            position: relative;
            z-index: 2;
            flex-shrink: 0;
        }
        .profile-avatar-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .profile-identity-meta {
            padding-top: 12px;
        }
        .profile-identity-meta h1 {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            color: var(--ink, #0f172a);
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .profile-identity-meta p {
            margin: 4px 0 0;
            font-size: 13px;
            color: var(--text-secondary, #64748b);
        }
        .profile-identity-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            padding-top: 12px;
        }
        .profile-tabs-row {
            display: flex;
            gap: 6px;
            padding: 10px 24px;
            background: var(--surface-subtle, #f8fafc);
            border-bottom: 1px solid var(--border, #e2e8f0);
            flex-wrap: wrap;
        }
        .profile-tab-pill {
            display: inline-flex;
            align-items: center;
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            color: var(--text-secondary, #475569);
            border: 1px solid transparent;
        }
        .profile-tab-pill.is-active {
            background: var(--surface, #fff);
            color: #084794;
            border-color: var(--border, #e2e8f0);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
        }
        .profile-tab-pill:hover:not(.is-active) {
            background: rgba(15, 23, 42, 0.04);
        }
        .profile-sections {
            padding: 8px 24px 24px;
        }
        .profile-row {
            display: grid;
            grid-template-columns: minmax(210px, 280px) minmax(0, 1fr);
            gap: 24px;
            padding: 20px 0;
            border-bottom: 1px solid var(--border, #e2e8f0);
            align-items: start;
        }
        .profile-row:last-child {
            border-bottom: none;
            padding-bottom: 4px;
        }
        .profile-row-aside h2 {
            margin: 0 0 4px;
            font-size: 14px;
            font-weight: 700;
            color: var(--ink, #0f172a);
        }
        .profile-row-aside p {
            margin: 0;
            font-size: 12.5px;
            line-height: 1.5;
            color: var(--text-secondary, #64748b);
        }
        .profile-kv-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px 16px;
        }
        .profile-kv-card {
            background: var(--surface-subtle, #f8fafc);
            border: 1px solid var(--border, #e2e8f0);
            border-radius: 10px;
            padding: 10px 14px;
        }
        .profile-kv-card.is-wide {
            grid-column: 1 / -1;
        }
        .profile-kv-card span {
            display: block;
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-secondary, #64748b);
            margin-bottom: 3px;
        }
        .profile-kv-card strong {
            display: block;
            font-size: 13.5px;
            font-weight: 600;
            color: var(--ink, #0f172a);
            word-break: break-word;
        }
        @media (max-width: 820px) {
            .profile-row {
                grid-template-columns: 1fr;
                gap: 12px;
            }
            .profile-kv-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <div class="profile-shell">
        <div class="profile-banner" aria-hidden="true"></div>

        <div class="profile-identity-bar">
            <div class="profile-identity-left">
                <div class="profile-avatar-box">
                    @if($employee && !empty($employee->file_path))
                        <img src="{{ route('modules.file', ['employees', $employee->id, 'preview' => 1]) }}" alt="Foto {{ $employee->name }}">
                    @else
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    @endif
                </div>
                <div class="profile-identity-meta">
                    <h1>
                        <span>{{ $employee->name ?? $user->name }}</span>
                        <span class="status {{ $user->is_active ? 'aktif' : 'nonaktif' }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </h1>
                    <p>
                        {{ $user->email }}
                        · {{ strtoupper(str_replace('_', ' ', $user->role)) }}
                        @if($employee && !empty($employee->position))
                            · {{ $employee->position }}
                        @endif
                    </p>
                </div>
            </div>

            <div class="profile-identity-actions">
                <a class="btn secondary" href="{{ route('dashboard') }}">Kembali</a>
                <a class="btn primary" href="{{ route('profile.password.edit') }}">Ubah Kata Sandi</a>
            </div>
        </div>

        <div class="profile-tabs-row" role="navigation" aria-label="Navigasi Profil">
            <a href="{{ route('profile.show') }}" class="profile-tab-pill is-active">Profil Saya</a>
            <a href="{{ route('profile.password.edit') }}" class="profile-tab-pill">Keamanan &amp; Kata Sandi</a>
        </div>

        <div class="profile-sections">
            <section class="profile-row">
                <div class="profile-row-aside">
                    <h2>Informasi Akun</h2>
                    <p>Detail akun yang dipakai untuk masuk ke sistem dan hak peran Anda.</p>
                </div>
                <div class="profile-kv-grid">
                    <div class="profile-kv-card">
                        <span>Nama Akun</span>
                        <strong>{{ $user->name }}</strong>
                    </div>
                    <div class="profile-kv-card">
                        <span>Email Login</span>
                        <strong>{{ $user->email }}</strong>
                    </div>
                    <div class="profile-kv-card">
                        <span>Peran Sistem</span>
                        <strong>{{ strtoupper(str_replace('_', ' ', $user->role)) }}</strong>
                    </div>
                    <div class="profile-kv-card">
                        <span>Status Akun</span>
                        <strong>{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</strong>
                    </div>
                </div>
            </section>

            @if($employee)
                <section class="profile-row">
                    <div class="profile-row-aside">
                        <h2>Data Kepegawaian</h2>
                        <p>Posisi, departemen, dan status kerja Anda di perusahaan.</p>
                    </div>
                    <div class="profile-kv-grid">
                        <div class="profile-kv-card">
                            <span>Kode Karyawan</span>
                            <strong>{{ $employee->employee_code ?: '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Departemen</span>
                            <strong>{{ $employee->department ?: '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Jabatan</span>
                            <strong>{{ $employee->position ?: '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Status Kepegawaian</span>
                            <strong>{{ $employee->employment_status ?: '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Tanggal Bergabung</span>
                            <strong>{{ !empty($employee->join_date) ? \Carbon\Carbon::parse($employee->join_date)->format('d/m/Y') : '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Email Karyawan</span>
                            <strong>{{ $employee->email ?: '—' }}</strong>
                        </div>
                    </div>
                </section>

                <section class="profile-row">
                    <div class="profile-row-aside">
                        <h2>Biodata &amp; Kontak</h2>
                        <p>Data pribadi, nomor telepon, alamat domisili, dan kontak darurat.</p>
                    </div>
                    <div class="profile-kv-grid">
                        <div class="profile-kv-card">
                            <span>NIK / No. KTP</span>
                            <strong>{{ $employee->nik ?: '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Tanggal Lahir</span>
                            <strong>{{ !empty($employee->birth_date) ? \Carbon\Carbon::parse($employee->birth_date)->format('d/m/Y') : '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Jenis Kelamin</span>
                            <strong>{{ $employee->gender ?: '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Golongan Darah</span>
                            <strong>{{ $employee->blood_type ?: '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Nomor Telepon</span>
                            <strong>{{ $employee->phone ?: '—' }}</strong>
                        </div>
                        <div class="profile-kv-card">
                            <span>Kontak Darurat</span>
                            <strong>{{ $employee->emergency_contact_name ?: '—' }}{{ !empty($employee->emergency_contact_relation) ? ' (' . $employee->emergency_contact_relation . ')' : '' }}{{ !empty($employee->emergency_contact_phone) ? ' · ' . $employee->emergency_contact_phone : '' }}</strong>
                        </div>
                        <div class="profile-kv-card is-wide">
                            <span>Alamat Lengkap / Domisili</span>
                            <strong>{{ $employee->address ?: '—' }}</strong>
                        </div>
                    </div>
                </section>
            @else
                <section class="profile-row">
                    <div class="profile-row-aside">
                        <h2>Biodata Karyawan</h2>
                        <p>Keterkaitan akun ini dengan data karyawan perusahaan.</p>
                    </div>
                    <div class="profile-kv-grid">
                        <div class="profile-kv-card is-wide">
                            <span>Status Tautan</span>
                            <strong>Belum ditautkan ke Data Karyawan. Hubungi Super Admin di menu Pengguna &amp; Otorisasi jika ingin menautkan profil karyawan ke akun ini.</strong>
                        </div>
                    </div>
                </section>
            @endif
        </div>
    </div>
@endsection
