@extends('layouts.app')
@section('title', $proposal ? 'Ubah Proposal' : 'Buat Proposal')
@section('heading', 'Proposal')

@section('content')
    @php
        $selectedType = old('proposal_type', $proposal->proposal_type ?? $defaultType);
        $selectedStatus = old('status', $proposal->status ?? 'Draft');
        $selectedClient = (string) old('client_id', $proposal->client_id ?? '');
    @endphp

    <div class="page-intro">
        <div>
            <h1>{{ $proposal ? 'Ubah Proposal ' . $proposal->proposal_number : 'Tambah ' . $selectedType }}</h1>
            <p>Isi data ringkas dan unggah file proposal.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            @if($proposal)
                <a class="btn secondary" href="{{ route('proposals.show', $proposal->id) }}">Lihat Detail</a>
            @endif
            <a class="btn secondary" href="{{ route('proposals.index', ['proposal_type' => $selectedType]) }}">← Kembali ke daftar</a>
        </div>
    </div>

    <form class="panel form-panel" method="POST" enctype="multipart/form-data"
          action="{{ $proposal ? route('proposals.update', $proposal->id) : route('proposals.store') }}"
          x-data="{
              proposalType: @js($selectedType),
              fillClient(sel) {
                  const opt = sel.options[sel.selectedIndex];
                  if (!opt) return;
                  if (opt.dataset.name && this.$refs.prospectName && !this.$refs.prospectName.value) this.$refs.prospectName.value = opt.dataset.name;
                  if (opt.dataset.contact && this.$refs.clientContact && !this.$refs.clientContact.value) this.$refs.clientContact.value = opt.dataset.contact;
              }
          }">
        @csrf
        @if($proposal) @method('PUT') @endif

        <div class="panel-head form-panel-head">
            <div>
                <h2>Data Proposal &amp; Unggah File</h2>
                <p>Kolom bertanda <em class="required-mark">*</em> wajib diisi.</p>
            </div>
        </div>

        <div class="form-grid">
            <div class="field">
                <label for="proposal_type">Jenis Proposal <em>*</em></label>
                <select id="proposal_type" name="proposal_type" x-model="proposalType" required>
                    <option value="Draft Proposal" @selected($selectedType === 'Draft Proposal')>Draft Proposal</option>
                    <option value="Proposal Fix" @selected($selectedType === 'Proposal Fix')>Proposal Fix</option>
                </select>
            </div>

            <div class="field">
                <label for="proposal_number">Nomor Proposal</label>
                <input id="proposal_number" type="text" name="proposal_number" value="{{ old('proposal_number', $defaultNumber) }}">
                <small>Terisi otomatis oleh sistem. Boleh diubah bila perlu.</small>
                @error('proposal_number')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="proposal_date">Tanggal Proposal <em>*</em></label>
                <input id="proposal_date" type="date" name="proposal_date" value="{{ old('proposal_date', $proposal->proposal_date ?? now()->toDateString()) }}" required>
            </div>

            <div class="field wide">
                <label for="title">Judul Proposal <em>*</em></label>
                <input id="title" type="text" name="title" maxlength="180" value="{{ old('title', $proposal->title ?? '') }}" required placeholder="Misal: Penawaran Sistem Informasi Manajemen">
                @error('title')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="field">
                <label for="client_id">Klien</label>
                <select id="client_id" name="client_id" @change="fillClient($event.target)">
                    <option value="">— Calon klien baru / belum terdaftar —</option>
                    @foreach($clients as $cl)
                        <option value="{{ $cl->id }}" data-name="{{ $cl->company_name }}" data-contact="{{ trim(($cl->contact_name ? $cl->contact_name . ' · ' : '') . ($cl->phone ?: $cl->email ?: '')) }}" @selected($selectedClient === (string) $cl->id)>{{ $cl->company_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="field">
                <label for="prospect_name">Nama Instansi / Klien</label>
                <input id="prospect_name" x-ref="prospectName" type="text" name="prospect_name" maxlength="180" value="{{ old('prospect_name', $proposal->prospect_name ?? '') }}" placeholder="Isi jika belum terdaftar di Data Klien">
            </div>

            <div class="field">
                <label for="client_contact">Kontak Klien</label>
                <input id="client_contact" x-ref="clientContact" type="text" name="client_contact" maxlength="150" value="{{ old('client_contact', $proposal->client_contact ?? '') }}" placeholder="Misal: Pak Budi · 0812xxxx">
            </div>

            <div class="field">
                <label for="attachment">File Proposal (PDF/Word/JPG/PNG, maks. {{ \App\Support\UploadLimits::maxMb('documents') }} MB)</label>
                <input id="attachment" type="file" name="attachment" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                <small x-text="proposalType === 'Draft Proposal' ? 'Disarankan unggah file Word (.doc/.docx) agar mudah diedit; format lain tetap diterima.' : 'Disarankan unggah file PDF (.pdf) untuk versi final; format lain tetap diterima.'"></small>
                @error('attachment')<small class="field-error">{{ $message }}</small>@enderror
                @if($proposal && $proposal->file_path)
                    <small>
                        File tersimpan:
                        <a class="table-link" href="{{ route('modules.file', ['proposals', $proposal->id, 'preview' => 1]) }}" target="_blank" rel="noopener">Lihat file saat ini</a>
                        · <a class="table-link" href="{{ route('modules.file', ['proposals', $proposal->id]) }}">Unduh file</a>
                    </small>
                @endif
            </div>

            <div class="field wide">
                <label for="description">Catatan</label>
                <textarea id="description" name="description" rows="2">{{ old('description', $proposal->description ?? '') }}</textarea>
            </div>
        </div>

        <div class="form-actions">
            <a class="btn secondary" href="{{ route('proposals.index', ['proposal_type' => $selectedType]) }}">Batal</a>
            <button class="btn primary" type="submit">{{ $proposal ? 'Simpan Perubahan' : 'Simpan Proposal' }}</button>
        </div>
    </form>
@endsection
