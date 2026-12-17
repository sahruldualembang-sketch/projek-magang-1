@extends('layouts.app')
@section('title', 'Pengaturan Ukuran Upload')
@section('heading', 'Pengaturan Sistem')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Pengaturan Batas Ukuran Upload</h1>
            <p>Atur batas maksimal ukuran file yang dapat diunggah pada setiap modul sistem (dalam Megabyte / MB).</p>
        </div>
    </div>

    <x-module-tabs :tabs="[
        ['label' => 'Jam Kerja & Libur', 'url' => route('settings.attendance'), 'active' => false],
        ['label' => 'Ukuran Upload File', 'url' => route('settings.upload'), 'active' => true],
        ['label' => 'Format Kode', 'url' => route('settings.codes'), 'active' => false],
        ['label' => 'Identitas & Struk', 'url' => route('settings.documents'), 'active' => false],
    ]" />

    @php
        $phpMax = $phpLimits['effective_max_mb'];
        $exceedsPhp = $phpMax !== null && max($limits) > $phpMax;
    @endphp

    <section class="panel attendance-settings-panel">
        <form method="POST" action="{{ route('settings.upload.update') }}">
            @csrf
            @method('PUT')

            <div class="settings-grid">
                <label class="field">
                    <span>Surat Masuk &amp; Keluar (MB)</span>
                    <input type="number"
                           name="upload_max_mb_letters"
                           min="{{ \App\Support\UploadLimits::MIN_MB }}"
                           max="{{ \App\Support\UploadLimits::MAX_MB }}"
                           value="{{ old('upload_max_mb_letters', $limits['upload_max_mb_letters']) }}"
                           required>
                    <small>Berlaku untuk upload file surat pada modul Surat Masuk &amp; Keluar (bawaan: {{ $defaults['upload_max_mb_letters'] }} MB).</small>
                    @error('upload_max_mb_letters')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Dokumen &amp; Lampiran Umum (MB)</span>
                    <input type="number"
                           name="upload_max_mb_documents"
                           min="{{ \App\Support\UploadLimits::MIN_MB }}"
                           max="{{ \App\Support\UploadLimits::MAX_MB }}"
                           value="{{ old('upload_max_mb_documents', $limits['upload_max_mb_documents']) }}"
                           required>
                    <small>Berlaku untuk Kontrak, Legalitas, Dokumen Administrasi, Proposal, Invoice, Bukti Pembayaran, Pengeluaran, Utang, Foto Karyawan, Foto Inventaris, dan Lampiran (bawaan: {{ $defaults['upload_max_mb_documents'] }} MB).</small>
                    @error('upload_max_mb_documents')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Foto Laporan Kunjungan (MB per foto)</span>
                    <input type="number"
                           name="upload_max_mb_visit_photo"
                           min="{{ \App\Support\UploadLimits::MIN_MB }}"
                           max="{{ \App\Support\UploadLimits::MAX_MB }}"
                           value="{{ old('upload_max_mb_visit_photo', $limits['upload_max_mb_visit_photo']) }}"
                           required>
                    <small>Berlaku untuk foto laporan kunjungan karyawan (bawaan: {{ $defaults['upload_max_mb_visit_photo'] }} MB).</small>
                    @error('upload_max_mb_visit_photo')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Rancangan Sistem — Desain &amp; Backup (MB)</span>
                    <input type="number"
                           name="upload_max_mb_system_design"
                           min="{{ \App\Support\UploadLimits::MIN_MB }}"
                           max="{{ \App\Support\UploadLimits::MAX_MB }}"
                           value="{{ old('upload_max_mb_system_design', $limits['upload_max_mb_system_design']) }}"
                           required>
                    <small>Berlaku untuk file desain UI/UX dan arsip source code/backup (bawaan: {{ $defaults['upload_max_mb_system_design'] }} MB).</small>
                    @error('upload_max_mb_system_design')<small class="field-error">{{ $message }}</small>@enderror
                </label>
            </div>

            <div class="settings-policy-note" style="margin-top: 18px;">
                <strong>Batas server PHP saat ini:</strong>
                <code>upload_max_filesize = {{ $phpLimits['upload_max_filesize'] }}</code>,
                <code>post_max_size = {{ $phpLimits['post_max_size'] }}</code>.
                @if($exceedsPhp)
                    <br>Perhatian: salah satu batas di atas melebihi limit PHP saat ini ({{ $phpMax }} MB). Upload file yang melebihi batas PHP akan ditolak oleh server sebelum diproses aplikasi sampai konfigurasi <code>php.ini</code> dinaikkan.
                @endif
            </div>

            <div class="filter-actions" style="margin-top: 18px;">
                <button class="btn primary" type="submit">Simpan Pengaturan Upload</button>
            </div>
        </form>
    </section>
@endsection
