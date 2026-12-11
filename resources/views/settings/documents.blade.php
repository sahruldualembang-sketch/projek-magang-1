@extends('layouts.app')
@section('title', 'Identitas & Struk Dokumen')
@section('heading', 'Pengaturan Sistem')

@section('content')
    <div class="page-intro">
        <div>
            <h1>Pengaturan Identitas Perusahaan &amp; Struk Dokumen</h1>
            <p>Atur seluruh komponen identitas aplikasi, logo, kontak kop surat, rekening bank, QRIS, gambar TTD &amp; stempel, serta parameter cetak Invoice, Kwitansi, Slip Gaji, dan Laporan.</p>
        </div>
    </div>

    <x-module-tabs :tabs="[
        ['label' => 'Jam Kerja & Libur', 'url' => route('settings.attendance'), 'active' => false],
        ['label' => 'Ukuran Upload File', 'url' => route('settings.upload'), 'active' => false],
        ['label' => 'Format Kode', 'url' => route('settings.codes'), 'active' => false],
        ['label' => 'Identitas & Struk', 'url' => route('settings.documents'), 'active' => true],
    ]" />

    <section class="panel attendance-settings-panel">
        <form method="POST" action="{{ route('settings.documents.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <h2 style="margin: 0 0 12px; font-size: 15px; color: var(--navy);">Identitas Aplikasi &amp; Kop Perusahaan</h2>
            <div class="settings-grid">
                <label class="field">
                    <span>Nama Aplikasi / Singkatan</span>
                    <input type="text" name="doc_app_name" value="{{ old('doc_app_name', $settings['doc_app_name']) }}" maxlength="40" required data-default="{{ $defaults['doc_app_name'] }}" class="doc-setting-input">
                    <small>Tampil di sidebar kiri, judul tab browser, dan halaman login.</small>
                    @error('doc_app_name')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Subjudul Aplikasi</span>
                    <input type="text" name="doc_app_subtitle" value="{{ old('doc_app_subtitle', $settings['doc_app_subtitle']) }}" maxlength="100" required data-default="{{ $defaults['doc_app_subtitle'] }}" class="doc-setting-input">
                    @error('doc_app_subtitle')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Nama Perusahaan</span>
                    <input type="text" name="doc_company_name" value="{{ old('doc_company_name', $settings['doc_company_name']) }}" maxlength="120" required data-default="{{ $defaults['doc_company_name'] }}" class="doc-setting-input">
                    @error('doc_company_name')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Tagline Perusahaan</span>
                    <input type="text" name="doc_company_tagline" value="{{ old('doc_company_tagline', $settings['doc_company_tagline']) }}" maxlength="180" required data-default="{{ $defaults['doc_company_tagline'] }}" class="doc-setting-input">
                    @error('doc_company_tagline')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Alamat Kantor</span>
                    <input type="text" name="doc_company_address" value="{{ old('doc_company_address', $settings['doc_company_address']) }}" maxlength="250" required data-default="{{ $defaults['doc_company_address'] }}" class="doc-setting-input">
                    @error('doc_company_address')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Nomor HP / WhatsApp</span>
                    <input type="text" name="doc_company_phone" value="{{ old('doc_company_phone', $settings['doc_company_phone']) }}" maxlength="40" required data-default="{{ $defaults['doc_company_phone'] }}" class="doc-setting-input">
                    <small>Dipakai pada kop, footer, dan konfirmasi WhatsApp Invoice &amp; Kwitansi.</small>
                    @error('doc_company_phone')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Email Perusahaan</span>
                    <input type="email" name="doc_company_email" value="{{ old('doc_company_email', $settings['doc_company_email']) }}" maxlength="120" required data-default="{{ $defaults['doc_company_email'] }}" class="doc-setting-input">
                    @error('doc_company_email')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field">
                    <span>Website</span>
                    <input type="text" name="doc_company_website" value="{{ old('doc_company_website', $settings['doc_company_website']) }}" maxlength="120" required data-default="{{ $defaults['doc_company_website'] }}" class="doc-setting-input">
                    @error('doc_company_website')<small class="field-error">{{ $message }}</small>@enderror
                </label>

                <label class="field" style="grid-column: 1 / -1;">
                    <span>Slogan Footer Pita Bawah</span>
                    <input type="text" name="doc_footer_slogan" value="{{ old('doc_footer_slogan', $settings['doc_footer_slogan']) }}" maxlength="150" required data-default="{{ $defaults['doc_footer_slogan'] }}" class="doc-setting-input">
                    @error('doc_footer_slogan')<small class="field-error">{{ $message }}</small>@enderror
                </label>
            </div>

            <div style="margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--line);">
                <h2 style="margin: 0 0 12px; font-size: 15px; color: var(--navy);">Logo Perusahaan, Tanda Tangan (TTD), Stempel &amp; Gambar QRIS</h2>
                <div class="settings-grid">
                    <div class="field">
                        <span>Logo Perusahaan (PNG/JPG/WEBP, maks. 2 MB)</span>
                        <input type="file" name="logo_file" accept=".png,.jpg,.jpeg,.webp">
                        <div style="margin-top: 6px; display: flex; align-items: center; gap: 10px;">
                            <img src="{{ \App\Support\DocumentSettings::logoUrl() }}" alt="Logo aktif" style="height: 36px; object-fit: contain; border: 1px solid var(--line); padding: 2px; border-radius: 6px; background: #fff;">
                            @if(!empty($assets['logo']))
                                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12px; margin: 0;">
                                    <input type="checkbox" name="remove_logo" value="1"> Kembali ke logo bawaan
                                </label>
                            @else
                                <small>Saat ini memakai logo bawaan sistem.</small>
                            @endif
                        </div>
                        @error('logo_file')<small class="field-error">{{ $message }}</small>@enderror
                    </div>

                    <div class="field">
                        <span>Gambar Tanda Tangan / TTD (PNG/JPG/WEBP, maks. 2 MB)</span>
                        <input type="file" name="signature_file" accept=".png,.jpg,.jpeg,.webp">
                        <div style="margin-top: 6px; display: flex; align-items: center; gap: 10px;">
                            @if(!empty($assets['signature']))
                                <img src="{{ $assets['signature'] }}" alt="TTD tersimpan" style="height: 38px; object-fit: contain; border: 1px solid var(--line); padding: 2px; border-radius: 6px; background: #fff;">
                                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12px; margin: 0;">
                                    <input type="checkbox" name="remove_signature" value="1"> Hapus &amp; pakai TTD bawaan
                                </label>
                            @else
                                <small>Kosongkan untuk memakai gambar TTD bawaan (disarankan PNG transparan bila unggah baru).</small>
                            @endif
                        </div>
                        @error('signature_file')<small class="field-error">{{ $message }}</small>@enderror
                    </div>

                    <div class="field">
                        <span>Gambar Stempel Perusahaan (PNG/JPG/WEBP, maks. 2 MB)</span>
                        <input type="file" name="stamp_file" accept=".png,.jpg,.jpeg,.webp">
                        <div style="margin-top: 6px; display: flex; align-items: center; gap: 10px;">
                            @if(!empty($assets['stamp']))
                                <img src="{{ $assets['stamp'] }}" alt="Stempel tersimpan" style="height: 38px; object-fit: contain; border: 1px solid var(--line); padding: 2px; border-radius: 6px; background: #fff;">
                                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12px; margin: 0;">
                                    <input type="checkbox" name="remove_stamp" value="1"> Hapus &amp; pakai stempel bawaan
                                </label>
                            @else
                                <small>Kosongkan untuk memakai stempel bundar otomatis sesuai teks pengaturan di bawah.</small>
                            @endif
                        </div>
                        @error('stamp_file')<small class="field-error">{{ $message }}</small>@enderror
                    </div>

                    <div class="field">
                        <span>Gambar QRIS Resmi (PNG/JPG/WEBP, maks. 2 MB)</span>
                        <input type="file" name="qris_file" accept=".png,.jpg,.jpeg,.webp">
                        <div style="margin-top: 6px; display: flex; align-items: center; gap: 10px;">
                            @if(!empty($assets['qris']))
                                <img src="{{ $assets['qris'] }}" alt="QRIS tersimpan" style="height: 42px; object-fit: contain; border: 1px solid var(--line); padding: 2px; border-radius: 6px; background: #fff;">
                                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12px; margin: 0;">
                                    <input type="checkbox" name="remove_qris" value="1"> Hapus &amp; pakai QR bawaan
                                </label>
                            @else
                                <small>Unggah gambar QRIS asli perusahaan untuk ditampilkan di cetak Invoice.</small>
                            @endif
                        </div>
                        @error('qris_file')<small class="field-error">{{ $message }}</small>@enderror
                    </div>

                    <label class="field">
                        <span>Mode Tampil TTD &amp; Stempel</span>
                        <select name="doc_signature_mode" data-default="{{ $defaults['doc_signature_mode'] }}" class="doc-setting-input">
                            <option value="both" @selected(old('doc_signature_mode', $settings['doc_signature_mode']) === 'both')>Tampilkan Stempel &amp; TTD</option>
                            <option value="stamp_only" @selected(old('doc_signature_mode', $settings['doc_signature_mode']) === 'stamp_only')>Hanya Stempel</option>
                            <option value="signature_only" @selected(old('doc_signature_mode', $settings['doc_signature_mode']) === 'signature_only')>Hanya TTD</option>
                            <option value="none" @selected(old('doc_signature_mode', $settings['doc_signature_mode']) === 'none')>Kosongkan Gambar (untuk TTD &amp; Stempel Basah)</option>
                        </select>
                        @error('doc_signature_mode')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Singkatan Tengah Stempel Bawaan</span>
                        <input type="text" name="doc_stamp_code" value="{{ old('doc_stamp_code', $settings['doc_stamp_code']) }}" maxlength="10" required data-default="{{ $defaults['doc_stamp_code'] }}" class="doc-setting-input">
                        @error('doc_stamp_code')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Teks Bawah Stempel Bawaan</span>
                        <input type="text" name="doc_stamp_location" value="{{ old('doc_stamp_location', $settings['doc_stamp_location']) }}" maxlength="40" required data-default="{{ $defaults['doc_stamp_location'] }}" class="doc-setting-input">
                        @error('doc_stamp_location')<small class="field-error">{{ $message }}</small>@enderror
                    </label>
                </div>
            </div>

            <div style="margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--line);">
                <h2 style="margin: 0 0 12px; font-size: 15px; color: var(--navy);">Informasi Rekening Pembayaran &amp; QRIS</h2>
                <div class="settings-grid">
                    <label class="field">
                        <span>Nama Bank</span>
                        <input type="text" name="doc_bank_name" value="{{ old('doc_bank_name', $settings['doc_bank_name']) }}" maxlength="60" required data-default="{{ $defaults['doc_bank_name'] }}" class="doc-setting-input">
                        @error('doc_bank_name')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Nomor Rekening</span>
                        <input type="text" name="doc_bank_account_number" value="{{ old('doc_bank_account_number', $settings['doc_bank_account_number']) }}" maxlength="60" required data-default="{{ $defaults['doc_bank_account_number'] }}" class="doc-setting-input">
                        @error('doc_bank_account_number')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Atas Nama Rekening</span>
                        <input type="text" name="doc_bank_account_holder" value="{{ old('doc_bank_account_holder', $settings['doc_bank_account_holder']) }}" maxlength="120" required data-default="{{ $defaults['doc_bank_account_holder'] }}" class="doc-setting-input">
                        @error('doc_bank_account_holder')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Tampilkan Blok QRIS pada Invoice</span>
                        <select name="doc_qris_enabled" data-default="{{ $defaults['doc_qris_enabled'] }}" class="doc-setting-input">
                            <option value="1" @selected((string) old('doc_qris_enabled', $settings['doc_qris_enabled']) === '1')>Ya, tampilkan QRIS</option>
                            <option value="0" @selected((string) old('doc_qris_enabled', $settings['doc_qris_enabled']) === '0')>Sembunyikan QRIS</option>
                        </select>
                        @error('doc_qris_enabled')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field" style="grid-column: 1 / -1;">
                        <span>Teks Keterangan QRIS</span>
                        <input type="text" name="doc_qris_note" value="{{ old('doc_qris_note', $settings['doc_qris_note']) }}" maxlength="150" required data-default="{{ $defaults['doc_qris_note'] }}" class="doc-setting-input">
                        @error('doc_qris_note')<small class="field-error">{{ $message }}</small>@enderror
                    </label>
                </div>
            </div>

            <div style="margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--line);">
                <h2 style="margin: 0 0 12px; font-size: 15px; color: var(--navy);">Pengesahan, Judul &amp; Parameter Dokumen</h2>
                <div class="settings-grid">
                    <label class="field">
                        <span>Kota Penandatangan</span>
                        <input type="text" name="doc_sign_city" value="{{ old('doc_sign_city', $settings['doc_sign_city']) }}" maxlength="80" required data-default="{{ $defaults['doc_sign_city'] }}" class="doc-setting-input">
                        @error('doc_sign_city')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Jabatan Penandatangan</span>
                        <input type="text" name="doc_sign_title" value="{{ old('doc_sign_title', $settings['doc_sign_title']) }}" maxlength="80" required data-default="{{ $defaults['doc_sign_title'] }}" class="doc-setting-input">
                        @error('doc_sign_title')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Nama Penandatangan (opsional)</span>
                        <input type="text" name="doc_sign_name" value="{{ old('doc_sign_name', $settings['doc_sign_name']) }}" maxlength="120" placeholder="Kosongkan jika hanya jabatan" data-default="{{ $defaults['doc_sign_name'] }}" class="doc-setting-input">
                        @error('doc_sign_name')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Judul Utama Invoice</span>
                        <input type="text" name="doc_invoice_title" value="{{ old('doc_invoice_title', $settings['doc_invoice_title']) }}" maxlength="40" required data-default="{{ $defaults['doc_invoice_title'] }}" class="doc-setting-input">
                        @error('doc_invoice_title')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Subjudul Invoice</span>
                        <input type="text" name="doc_invoice_subtitle" value="{{ old('doc_invoice_subtitle', $settings['doc_invoice_subtitle']) }}" maxlength="80" required data-default="{{ $defaults['doc_invoice_subtitle'] }}" class="doc-setting-input">
                        @error('doc_invoice_subtitle')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Judul Utama Kwitansi</span>
                        <input type="text" name="doc_receipt_title" value="{{ old('doc_receipt_title', $settings['doc_receipt_title']) }}" maxlength="60" required data-default="{{ $defaults['doc_receipt_title'] }}" class="doc-setting-input">
                        @error('doc_receipt_title')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>Masa Jatuh Tempo Bawaan Invoice (Hari)</span>
                        <input type="number" name="doc_invoice_due_days" min="0" max="365" value="{{ old('doc_invoice_due_days', $settings['doc_invoice_due_days']) }}" required data-default="{{ $defaults['doc_invoice_due_days'] }}" class="doc-setting-input">
                        <small>Diisi otomatis saat membuat Invoice baru/dari Pesanan (`0` = kosong).</small>
                        @error('doc_invoice_due_days')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field">
                        <span>PPN Bawaan Pesanan (%)</span>
                        <input type="number" name="doc_default_tax_rate" min="0" max="100" step="0.01" value="{{ old('doc_default_tax_rate', $settings['doc_default_tax_rate']) }}" required data-default="{{ $defaults['doc_default_tax_rate'] }}" class="doc-setting-input">
                        <small>Nilai awal PPN (%) saat membuka form Tambah Pesanan.</small>
                        @error('doc_default_tax_rate')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field" style="grid-column: 1 / -1;">
                        <span>Catatan Invoice (1 baris per poin)</span>
                        <textarea name="doc_invoice_notes" rows="4" maxlength="1500" required data-default="{{ $defaults['doc_invoice_notes'] }}" class="doc-setting-input">{{ old('doc_invoice_notes', $settings['doc_invoice_notes']) }}</textarea>
                        <small>Mendukung placeholder <code>{phone}</code> (nomor HP perusahaan) dan <code>{company}</code> (nama perusahaan).</small>
                        @error('doc_invoice_notes')<small class="field-error">{{ $message }}</small>@enderror
                    </label>

                    <label class="field" style="grid-column: 1 / -1;">
                        <span>Ucapan Terima Kasih Kwitansi</span>
                        <input type="text" name="doc_receipt_thank_you" value="{{ old('doc_receipt_thank_you', $settings['doc_receipt_thank_you']) }}" maxlength="200" required data-default="{{ $defaults['doc_receipt_thank_you'] }}" class="doc-setting-input">
                        @error('doc_receipt_thank_you')<small class="field-error">{{ $message }}</small>@enderror
                    </label>
                </div>
            </div>

            <div class="filter-actions" style="margin-top: 18px;">
                <button class="btn primary" type="submit">Simpan Pengaturan Dokumen</button>
                <button class="btn secondary" type="button" onclick="document.querySelectorAll('.doc-setting-input').forEach(el => { el.value = el.dataset.default; })">Kembalikan Teks Bawaan</button>
            </div>
        </form>
    </section>
@endsection
