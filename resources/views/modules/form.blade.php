@php($staffActivity = auth()->user()->role === 'staff' && $module === 'activities')
@php($lockedLetterType = ($module === 'letters' && ! $row && in_array(request('letter_type', old('from_letter_type', '')), ['Surat Masuk', 'Surat Keluar'], true)) ? request('letter_type', old('from_letter_type')) : null)
@php($lockedProposalType = ($module === 'proposals' && ! $row && in_array(request('proposal_type', old('from_proposal_type', '')), ['Draft Proposal', 'Proposal Fix'], true)) ? request('proposal_type', old('from_proposal_type')) : null)
@php($lockedSubType = $lockedLetterType ?: $lockedProposalType)
@extends('layouts.app')
@section('title', $lockedSubType ? "Tambah {$lockedSubType}" : (($row ? 'Ubah ' : 'Tambah ') . $d['singular']))
@section('heading', $d['title'])

@section('content')
    <div class="page-intro">
        <div>
            <h1>{{ $lockedSubType ? "Tambah {$lockedSubType}" : (($row ? 'Ubah' : 'Tambah') . ' ' . $d['singular']) }}</h1>
            <p>
                @if($staffActivity)
                    Perbarui progres dan status aktivitas Anda.
                @elseif($row)
                    Perbarui informasi yang diperlukan.
                @else
                    Masukkan informasi dengan lengkap dan benar.
                @endif
            </p>
        </div>
        @php($fromUtang = in_array($module, ['money_debts', 'goods_debts'], true) && (request('from') === 'utang' || old('from') === 'utang'))
        @php($backUrl = $fromUtang ? route('debts.index', ['jenis' => $module]) : ($lockedLetterType ? route('modules.index', ['module' => $module, 'letter_type' => $lockedLetterType]) : ($lockedProposalType ? route('modules.index', ['module' => $module, 'proposal_type' => $lockedProposalType]) : route('modules.index', $module))))
        <a class="btn secondary" href="{{ $backUrl }}">← Kembali ke daftar</a>
    </div>

    <form class="panel form-panel" method="POST" enctype="multipart/form-data"
          action="{{ $row ? route('modules.update', [$module, $row->id]) : route('modules.store', $module) }}">
        @csrf
        @if($row) @method('PUT') @endif
        @if($fromUtang) <input type="hidden" name="from" value="utang"> @endif
        @if($lockedLetterType)
            <input type="hidden" name="letter_type" value="{{ $lockedLetterType }}">
            <input type="hidden" name="from_letter_type" value="{{ $lockedLetterType }}">
        @endif
        @if($lockedProposalType)
            <input type="hidden" name="proposal_type" value="{{ $lockedProposalType }}">
            <input type="hidden" name="from_proposal_type" value="{{ $lockedProposalType }}">
        @endif

        <div class="panel-head form-panel-head">
            <div>
                <h2>Informasi {{ $lockedSubType ?: $d['singular'] }}</h2>
                <p>Kolom bertanda <em class="required-mark">*</em> wajib diisi.</p>
            </div>
        </div>

        @if($staffActivity)
            <p class="form-hint">
                <strong>{{ $row->title }}</strong><br>
                Tanggal aktivitas: {{ \Carbon\Carbon::parse($row->activity_date)->format('d/m/Y') }}<br>
                Hanya <strong>progres</strong> dan <strong>status</strong> yang dapat Anda ubah.
            </p>
        @endif

        <div class="form-grid">
            @foreach($d['fields'] as $f)
                @if(!($f['calculated'] ?? false) && (($f['form'] ?? true) !== false) && !(isset($d['workflow']) && in_array($f['name'], ['status', 'paid_at'], true)) && !($module === 'invoices' && $f['name'] === 'paid_at') && !($module === 'expenses' && in_array($f['name'], ['paid_account', 'payment_reference', 'payment_note'], true)) && (! $staffActivity || in_array($f['name'], ['progress', 'status'], true)) && !($lockedLetterType && $f['name'] === 'letter_type') && !($lockedProposalType && $f['name'] === 'proposal_type'))
                    <div class="field {{ $f['type'] === 'textarea' ? 'wide' : '' }}">
                        <label for="{{ $f['name'] }}">
                            @php($fieldLabel = $f['type'] === 'file' ? \App\Support\UploadLimits::formatFieldLabel($f['label'], $module) : ($module === 'letters' && $f['name'] === 'letter_date' ? (($lockedLetterType ?? ($row->letter_type ?? null)) === 'Surat Keluar' ? 'Tanggal Keluar' : (($lockedLetterType ?? ($row->letter_type ?? null)) === 'Surat Masuk' ? 'Tanggal Masuk' : 'Tanggal Surat')) : $f['label']))
                            {{ $fieldLabel }}
                            @if(str_contains($f['rules'], 'required')) <em>*</em> @endif
                        </label>

                        @php($value = old($f['name'], $row->{$f['name']} ?? ($defaults[$f['name']] ?? '')))

                        @if($f['type'] === 'file')
                            <input id="{{ $f['name'] }}" type="file" name="{{ $f['name'] }}" data-preview-target="preview-{{ $f['name'] }}" accept="{{ in_array($module, ['employees', 'assets'], true) ? '.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png' }}">
                            <div id="preview-{{ $f['name'] }}" hidden style="margin-top:8px;"></div>
                            @if($row && $row->file_path)
                                @php($isImageFile = in_array(strtolower(pathinfo((string) $row->file_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true))
                                @if($isImageFile)
                                    <img src="{{ route('modules.file', [$module, $row->id, 'preview' => 1]) }}" alt="{{ $module === 'assets' ? 'Foto Barang / Aset' : ($module === 'employees' ? 'Foto Karyawan' : 'Pratinjau Dokumen') }}" style="max-width:160px;max-height:160px;object-fit:cover;border-radius:8px;border:1px solid var(--border);display:block;margin-top:8px;">
                                @endif
                                <small>File tersimpan: <a class="table-link" href="{{ route('modules.file', [$module, $row->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat file saat ini</a> · <a class="table-link" href="{{ route('modules.file', [$module, $row->id]) }}">Unduh file</a></small>
                            @endif
                        @elseif($f['type'] === 'textarea')
                            <textarea id="{{ $f['name'] }}" name="{{ $f['name'] }}" rows="4" @if(str_contains($f['rules'], 'required')) required @endif @error($f['name']) aria-invalid="true" aria-describedby="{{ $f['name'] }}-error" @enderror>{{ $value }}</textarea>
                        @elseif($f['type'] === 'select')
                            <select id="{{ $f['name'] }}" name="{{ $f['name'] }}" @if(str_contains($f['rules'], 'required')) required @endif @error($f['name']) aria-invalid="true" aria-describedby="{{ $f['name'] }}-error" @enderror>
                                <option value="">Pilih {{ strtolower($f['label']) }}</option>
                                @foreach($f['options'] as $opt)
                                    @continue($module === 'invoices' && $f['name'] === 'status' && in_array($opt, ['Sebagian Dibayar', 'Lunas'], true) && (!$row || $value !== $opt))
                                    @continue($row && $module === 'invoices' && $f['name'] === 'status' && (float) ($row->amount_paid ?? 0) > 0.005 && $opt === 'Dibatalkan' && $value !== $opt)
                                    @continue(!$row && $module === 'employees' && $f['name'] === 'employment_status' && $opt === 'Nonaktif')
                                    @continue($row && in_array($module, ['money_debts', 'goods_debts'], true) && in_array($f['name'], ['status', 'payment_status'], true) && $opt === 'Lunas' && (float) ($row->remaining_amount ?? 0) > 0.005)
                                    @continue($row && in_array($module, ['money_debts', 'goods_debts'], true) && in_array($f['name'], ['status', 'payment_status'], true) && in_array($opt, ['Belum Dibayar', 'Dibatalkan'], true) && (float) ($row->paid_amount ?? 0) > 0.005 && $value !== $opt)
                                    <option value="{{ $opt }}" @selected($value === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                        @elseif($f['type'] === 'relation')
                            <select id="{{ $f['name'] }}" name="{{ $f['name'] }}" @if(str_contains($f['rules'], 'required')) required @endif @error($f['name']) aria-invalid="true" aria-describedby="{{ $f['name'] }}-error" @enderror>
                                <option value="">Pilih {{ strtolower($f['label']) }}</option>
                                @foreach($relations[$f['name']] ?? [] as $id => $label)
                                    <option value="{{ $id }}" @selected((string) $value === (string) $id)>{{ $label }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="{{ $f['name'] }}"
                                   type="{{ $f['type'] === 'number' ? 'number' : $f['type'] }}"
                                   name="{{ $f['name'] }}" value="{{ $value }}"
                                   @if($f['type'] === 'number') step="0.01" min="0" @endif
                                   @if($f['readonly'] ?? false) readonly @endif
                                   @if(str_contains($f['rules'], 'required')) required @endif
                                   @error($f['name']) aria-invalid="true" aria-describedby="{{ $f['name'] }}-error" @enderror>
                        @endif

                        @if($f['auto'] ?? false)
                            <small>Terisi otomatis oleh sistem saat menambah data. Boleh diubah bila diperlukan.</small>
                        @endif
                        @if(!empty($f['hint']))
                            <small>{{ $f['hint'] }}</small>
                        @endif

                        @if($module === 'payments' && $f['name'] === 'invoice_id')
                            {{-- Total dan sisa tagihan tampil sebagai isian terkunci
                                 (readonly) begitu invoice dipilih, sehingga terlihat
                                 seperti kolom form biasa. Hanya informasi: nominal
                                 pembayaran tetap diisi manual agar sistem tidak
                                 mencatat uang masuk yang belum benar-benar diterima. --}}
                            <div class="payment-outstanding" id="payment-outstanding" hidden>
                                <div class="payment-outstanding-grid">
                                    <div class="payment-outstanding-item">
                                        <label for="payment-outstanding-total">Total Tagihan</label>
                                        <input id="payment-outstanding-total" type="text" readonly tabindex="-1" aria-readonly="true" autocomplete="off">
                                    </div>
                                    <div class="payment-outstanding-item">
                                        <label for="payment-outstanding-remaining">Sisa Pembayaran</label>
                                        <input id="payment-outstanding-remaining" type="text" readonly tabindex="-1" aria-readonly="true" autocomplete="off">
                                    </div>
                                </div>
                                <small class="payment-outstanding-note" id="payment-outstanding-note" aria-live="polite"></small>
                            </div>
                        @endif

                        @error($f['name'])
                            <small class="field-error" id="{{ $f['name'] }}-error">{{ $message }}</small>
                        @enderror
                    </div>
                @endif
            @endforeach

            @if($module === 'employees' && ! $row && auth()->user()->hasRole(['hr', 'super_admin']))
                <div class="field">
                    <label for="account_password">Kata Sandi Akun Karyawan</label>
                    <input id="account_password" type="password" name="account_password" minlength="12"
                           autocomplete="new-password" placeholder="Kosongkan untuk dibuat otomatis"
                           @error('account_password') aria-invalid="true" aria-describedby="account_password-help account_password-error" @enderror>
                    <small id="account_password-help">Opsional, minimal 12 karakter. Jika diisi, kata sandi awal akun memakai nilai ini; jika kosong, sistem membuat acak dan menampilkannya sekali.</small>
                    @error('account_password')<small class="field-error" id="account_password-error">{{ $message }}</small>@enderror
                </div>
            @endif
        </div>

        @if($module === 'payments' && ! empty($invoiceBalances ?? []))
            {{-- Data sisa tagihan per invoice untuk teks bantuan di atas.
                 Dikirim sebagai JSON (bukan atribut data-) agar bebas XSS:
                 nomor invoice diperlakukan sebagai teks, bukan HTML. --}}
            <script type="application/json" id="payment-outstanding-data" data-mode="{{ $row ? 'edit' : 'create' }}">@json($invoiceBalances)</script>
        @endif

        @if(in_array($module, ['orders', 'invoices']))
            <p class="form-hint">
                @if($module === 'orders')
                    Total pesanan dihitung otomatis dari jumlah dikalikan harga satuan.
                @else
                    Total invoice dihitung otomatis dari subtotal ditambah pajak.
                @endif
            </p>
        @endif

    @if($module === 'activities')
            <p class="form-hint">
                Progres dan status dijaga tetap konsisten: <strong>0%</strong> berarti <strong>Belum Dimulai</strong>,
                <strong>1–99%</strong> berarti <strong>Proses</strong> atau <strong>Tertunda</strong>, dan
                <strong>100%</strong> otomatis menjadi <strong>Selesai</strong>. Memilih status Selesai otomatis
                mengisi progres 100%, memilih Belum Dimulai mengembalikan progres ke 0%.
            </p>
        @endif

        @if(isset($d['workflow']))
            <p class="form-hint workflow-hint">
                <strong>Status tidak diisi manual.</strong>
                Data baru disimpan sebagai Draft oleh Operations. Ajukan dari daftar data, lalu Finance akan menyetujui dan menandai pembayaran.
                Data yang sudah diajukan atau disetujui tidak dapat diubah.
            </p>
        @endif

        <div class="form-actions">
            <a class="btn secondary" href="{{ $backUrl }}">Batal</a>
            <button class="btn primary" type="submit">{{ $row ? 'Simpan Perubahan' : 'Simpan Data' }}</button>
        </div>
    </form>

    @if($module === 'activities')
        <script>
            (function () {
                const progress = document.getElementById('progress');
                const status = document.getElementById('status');
                if (!progress || !status) return;

                progress.addEventListener('input', function () {
                    const value = Number(this.value);
                    if (value >= 100) status.value = 'Selesai';
                    else if (value === 0) status.value = 'Belum Dimulai';
                    else if (status.value === 'Selesai' || status.value === 'Belum Dimulai') status.value = 'Proses';
                });

                status.addEventListener('change', function () {
                    if (this.value === 'Selesai') progress.value = 100;
                    if (this.value === 'Belum Dimulai') progress.value = 0;
                });
            })();
        </script>
    @endif

    @if($module === 'payments' && ! empty($invoiceBalances ?? []))
        <script>
            (function () {
                const dataEl = document.getElementById('payment-outstanding-data');
                const invoiceSelect = document.getElementById('invoice_id');
                const box = document.getElementById('payment-outstanding');
                const totalInput = document.getElementById('payment-outstanding-total');
                const remainingInput = document.getElementById('payment-outstanding-remaining');
                const note = document.getElementById('payment-outstanding-note');
                const amountInput = document.getElementById('amount');
                if (!dataEl || !invoiceSelect || !box || !totalInput || !remainingInput || !note) return;

                let balances = {};
                try { balances = JSON.parse(dataEl.textContent || '{}') || {}; } catch (e) { balances = {}; }

                const rupiah = (value) => 'Rp ' + Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });

                function render() {
                    const item = balances[String(invoiceSelect.value || '')];
                    if (!item) {
                        box.hidden = true;
                        box.classList.remove('is-over');
                        totalInput.value = '';
                        remainingInput.value = '';
                        note.textContent = '';
                        if (amountInput) amountInput.removeAttribute('aria-describedby');
                        return;
                    }

                    const remaining = Number(item.remaining || 0);
                    const paidOthers = Number(item.paid || 0);
                    const isEdit = dataEl.dataset.mode === 'edit';
                    const over = amountInput && amountInput.value !== '' && Number(amountInput.value) > remaining + 0.005;

                    totalInput.value = rupiah(item.total);
                    remainingInput.value = rupiah(remaining);

                    if (remaining <= 0) {
                        note.textContent = 'Invoice ' + item.number + ' sudah lunas; pembayaran tambahan akan ditolak sistem.';
                    } else if (isEdit) {
                        // Saat mengubah, nominal transaksi ini sendiri tidak dihitung,
                        // jadi sisa di sini = batas maksimum yang boleh disimpan.
                        note.textContent = 'Invoice ' + item.number + ' · Terbayar dari transaksi lain ' + rupiah(paidOthers)
                            + '. Sisa di atas adalah batas maksimum yang dapat disimpan.';
                    } else if (paidOthers <= 0) {
                        note.textContent = 'Invoice ' + item.number + ' · Belum ada pembayaran. Jenis DP hanya dapat dipakai untuk transaksi pertama.';
                    } else {
                        note.textContent = 'Invoice ' + item.number + ' · Terbayar ' + rupiah(paidOthers) + '.';
                    }

                    box.hidden = false;

                    if (amountInput) {
                        amountInput.setAttribute('aria-describedby', 'payment-outstanding');
                        box.classList.toggle('is-over', !!over);
                        if (over) note.textContent += ' Nominal yang Anda isi melebihi sisa tagihan.';
                    }
                }

                invoiceSelect.addEventListener('change', render);
                if (amountInput) amountInput.addEventListener('input', render);
                render();
            })();
        </script>
    @endif
@if($row && in_array($module, ['contracts', 'partners', 'letters'], true))
        @include('components.attachments', ['attachableType' => $module, 'attachableId' => $row->id])
    @endif
    <script>
        (function () {
            document.querySelectorAll('input[type="file"][data-preview-target]').forEach(function (input) {
                var box = document.getElementById(input.dataset.previewTarget);
                if (!box) return;
                var activeUrl = null;
                input.addEventListener('change', function () {
                    if (activeUrl) {
                        URL.revokeObjectURL(activeUrl);
                        activeUrl = null;
                    }
                    box.innerHTML = '';
                    var file = input.files && input.files[0];
                    if (!file) {
                        box.hidden = true;
                        return;
                    }
                    if (file.type && file.type.indexOf('image/') === 0) {
                        activeUrl = URL.createObjectURL(file);
                        var img = document.createElement('img');
                        img.src = activeUrl;
                        img.alt = 'Pratinjau ' + file.name;
                        img.style.cssText = 'max-width:160px;max-height:160px;object-fit:cover;border-radius:8px;border:1px solid var(--border);display:block;';
                        box.appendChild(img);
                    }
                    var info = document.createElement('small');
                    info.textContent = 'File dipilih: ' + file.name + ' (' + Math.max(1, Math.round(file.size / 1024)) + ' KB)';
                    info.style.display = 'block';
                    info.style.marginTop = '4px';
                    box.appendChild(info);
                    box.hidden = false;
                });
            });
        })();
    </script>
@endsection
