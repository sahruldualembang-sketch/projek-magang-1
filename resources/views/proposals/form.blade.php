@extends('layouts.app')
@section('title', $proposal ? 'Ubah Proposal' : 'Buat Proposal')
@section('heading', 'Proposal')

@section('content')
    @php
        $selectedType = old('proposal_type', $proposal->proposal_type ?? $defaultType);
        $selectedStatus = old('status', $proposal->status ?? 'Draft');
        $selectedClient = (string) old('client_id', $proposal->client_id ?? '');
        $productsJson = collect($products)->map(fn ($p) => [
            'id' => $p->id, 'product_code' => $p->product_code, 'name' => $p->name,
            'unit' => $p->unit, 'price' => (float) $p->price,
        ])->values()->toJson();
        $itemsJson = collect($items)->map(fn ($i) => [
            'product_id' => $i->product_id ?? '',
            'product_name' => $i->product_name ?? '',
            'item_type' => $i->item_type ?? 'Jasa',
            'description' => $i->description ?? '',
            'unit' => $i->unit ?? 'Paket',
            'quantity' => (float) ($i->quantity ?? 1),
            'unit_price' => (float) ($i->unit_price ?? 0),
            'discount' => (float) ($i->discount ?? 0),
        ])->values()->toJson();
        $templatesJson = json_encode($templates, JSON_UNESCAPED_UNICODE);
    @endphp

    <div class="page-intro">
        <div>
            <h1>{{ $proposal ? 'Ubah Proposal ' . $proposal->proposal_number : 'Buat ' . $selectedType }}</h1>
            <p>Lengkapi data umum, isi proposal, rincian harga penawaran, dan syarat kerja sama.</p>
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
          x-data="proposalForm({{ $productsJson }}, {{ $itemsJson }}, {{ $templatesJson }}, {{ (float) old('discount_amount', $proposal->discount_amount ?? 0) }}, {{ (float) old('tax_rate', $proposal->tax_rate ?? 0) }})">
        @csrf
        @if($proposal) @method('PUT') @endif

        <div class="panel-head form-panel-head">
            <div>
                <h2>1. Data Umum & Template</h2>
                <p>Kolom bertanda <em class="required-mark">*</em> wajib diisi.</p>
            </div>
        </div>

        <div class="form-grid">
            <div class="field">
                <label for="template_key">Template</label>
                <select id="template_key" name="template_key" @change="applyTemplate($event.target.value)">
                    <option value="">— Pilih template isi bawaan —</option>
                    @foreach($templates as $key => $tpl)
                        <option value="{{ $key }}" @selected(old('template_key', $proposal->template_key ?? '') === $key)>{{ $tpl['label'] }}</option>
                    @endforeach
                </select>
                <small>Memilih template otomatis mengisi draf latar belakang, ruang lingkup, fitur, jadwal, dan garansi.</small>
            </div>

            <div class="field">
                <label for="proposal_type">Jenis Proposal <em>*</em></label>
                <select id="proposal_type" name="proposal_type" required>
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
                <label for="service_type">Layanan</label>
                <select id="service_type" name="service_type" x-ref="serviceType">
                    <option value="">— Pilih jenis layanan —</option>
                    @foreach($serviceTypes as $st)
                        <option value="{{ $st }}" @selected(old('service_type', $proposal->service_type ?? '') === $st)>{{ $st }}</option>
                    @endforeach
                </select>
            </div>

            <div class="field">
                <label for="status">Status <em>*</em></label>
                <select id="status" name="status" required>
                    @foreach($statuses as $st)
                        <option value="{{ $st }}" @selected($selectedStatus === $st)>{{ $st }}</option>
                    @endforeach
                </select>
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
                <label for="valid_until">Berlaku Sampai</label>
                <input id="valid_until" type="date" name="valid_until" value="{{ old('valid_until', $proposal->valid_until ?? now()->addDays(14)->toDateString()) }}">
            </div>
        </div>

        <div class="panel-head form-panel-head" style="margin-top:16px">
            <div><h2>2. Isi Proposal</h2><p>Opsional — lengkapi bagian yang diperlukan untuk dokumen penawaran.</p></div>
        </div>

        <div class="form-grid">
            <div class="field wide"><label for="background">Latar Belakang</label><textarea id="background" x-ref="background" name="background" rows="2">{{ old('background', $proposal->background ?? '') }}</textarea></div>
            <div class="field wide"><label for="objective">Tujuan</label><textarea id="objective" x-ref="objective" name="objective" rows="2">{{ old('objective', $proposal->objective ?? '') }}</textarea></div>
            <div class="field wide"><label for="scope">Ruang Lingkup</label><textarea id="scope" x-ref="scope" name="scope" rows="2">{{ old('scope', $proposal->scope ?? '') }}</textarea></div>
            <div class="field wide"><label for="features">Fitur / Modul</label><textarea id="features" x-ref="features" name="features" rows="3">{{ old('features', $proposal->features ?? '') }}</textarea></div>
            <div class="field"><label for="methodology">Metodologi</label><textarea id="methodology" x-ref="methodology" name="methodology" rows="2">{{ old('methodology', $proposal->methodology ?? '') }}</textarea></div>
            <div class="field"><label for="timeline">Jadwal Pengerjaan</label><textarea id="timeline" x-ref="timeline" name="timeline" rows="2">{{ old('timeline', $proposal->timeline ?? '') }}</textarea></div>
            <div class="field"><label for="team_info">Tim Pelaksana</label><textarea id="team_info" x-ref="teamInfo" name="team_info" rows="2">{{ old('team_info', $proposal->team_info ?? '') }}</textarea></div>
            <div class="field"><label for="warranty">Garansi</label><textarea id="warranty" x-ref="warranty" name="warranty" rows="2">{{ old('warranty', $proposal->warranty ?? '') }}</textarea></div>
            <div class="field wide"><label for="closing">Penutup</label><textarea id="closing" x-ref="closing" name="closing" rows="2">{{ old('closing', $proposal->closing ?? '') }}</textarea></div>
        </div>

        <div class="panel-head form-panel-head" style="margin-top:16px">
            <div><h2>3. Rincian Penawaran Harga</h2><p>Baris kosong diabaikan.</p></div>
            <button class="btn secondary" type="button" @click="addItem()">+ Tambah item</button>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th style="min-width:160px">Produk / Jasa</th>
                        <th style="min-width:210px">Nama Item</th>
                        <th style="min-width:110px">Jenis</th>
                        <th style="min-width:220px">Deskripsi</th>
                        <th style="min-width:85px">Satuan</th>
                        <th style="min-width:85px">Qty</th>
                        <th style="min-width:125px">Harga</th>
                        <th style="min-width:105px">Diskon</th>
                        <th style="min-width:110px">Subtotal</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(it, i) in items" :key="i">
                        <tr>
                            <td><select :name="'items['+i+'][product_id]'" x-model="it.product_id" @change="applyProduct(i, it.product_id)"><option value="">— manual —</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->product_code }} · {{ $p->name }}</option>@endforeach</select></td>
                            <td><textarea rows="2" :name="'items['+i+'][product_name]'" x-model="it.product_name" style="min-width:200px;resize:vertical"></textarea></td>
                            <td><select :name="'items['+i+'][item_type]'" x-model="it.item_type" style="min-width:105px"><option value="Jasa">Jasa</option><option value="Produk">Produk</option></select></td>
                            <td><textarea rows="2" :name="'items['+i+'][description]'" x-model="it.description" style="min-width:210px;resize:vertical"></textarea></td>
                            <td><input type="text" :name="'items['+i+'][unit]'" x-model="it.unit" style="min-width:75px"></td>
                            <td><input type="number" step="0.001" min="0" :name="'items['+i+'][quantity]'" x-model.number="it.quantity" style="min-width:75px"></td>
                            <td><input type="number" step="0.01" min="0" :name="'items['+i+'][unit_price]'" x-model.number="it.unit_price" style="min-width:115px"></td>
                            <td><input type="number" step="0.01" min="0" :name="'items['+i+'][discount]'" x-model.number="it.discount" style="min-width:95px"></td>
                            <td><span class="strong" x-text="rupiah(lineTotal(it))"></span></td>
                            <td><button class="link-danger" type="button" @click="removeItem(i)">Hapus</button></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="form-grid" style="margin-top:12px">
            <div class="field"><label for="discount_amount">Diskon (Rp)</label><input id="discount_amount" type="number" step="0.01" min="0" name="discount_amount" x-model.number="discountAmount"></div>
            <div class="field"><label for="tax_rate">PPN (%)</label><input id="tax_rate" type="number" step="0.01" min="0" max="100" name="tax_rate" x-model.number="taxRate"></div>
            <div class="field"><label>Total</label><strong class="strong" x-text="rupiah(grandTotal())"></strong></div>
        </div>

        <div class="panel-head form-panel-head" style="margin-top:16px">
            <div><h2>4. Syarat, Tindak Lanjut &amp; File</h2></div>
        </div>

        <div class="form-grid">
            <div class="field wide"><label for="payment_terms">Syarat Pembayaran</label><input id="payment_terms" x-ref="paymentTerms" type="text" name="payment_terms" maxlength="180" value="{{ old('payment_terms', $proposal->payment_terms ?? '') }}" placeholder="Misal: DP 30%, Termin 40%, Pelunasan 30%"></div>
            <div class="field"><label for="follow_up_date">Jadwal Tindak Lanjut</label><input id="follow_up_date" type="date" name="follow_up_date" value="{{ old('follow_up_date', $proposal->follow_up_date ?? '') }}"></div>
            <div class="field"><label for="attachment">File Proposal (PDF/JPG/PNG)</label><input id="attachment" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png">@if($proposal && $proposal->file_path)<small>File tersimpan: <a class="table-link" href="{{ route('modules.file', ['proposals', $proposal->id]) }}">Lihat file</a></small>@endif</div>
            <div class="field wide"><label for="follow_up_notes">Catatan Tindak Lanjut</label><textarea id="follow_up_notes" name="follow_up_notes" rows="2">{{ old('follow_up_notes', $proposal->follow_up_notes ?? '') }}</textarea></div>
            <div class="field wide"><label for="description">Catatan</label><textarea id="description" name="description" rows="2">{{ old('description', $proposal->description ?? '') }}</textarea></div>
        </div>

        <div class="form-actions">
            <a class="btn secondary" href="{{ route('proposals.index') }}">Batal</a>
            <button class="btn primary" type="submit">{{ $proposal ? 'Simpan Perubahan' : 'Simpan Proposal' }}</button>
        </div>
    </form>

    <script>
        window.proposalForm = function (products, initialItems, templates, discountAmount, taxRate) {
            return {
                products: products || [],
                templates: templates || {},
                discountAmount: Number(discountAmount) || 0,
                taxRate: Number(taxRate) || 0,
                items: (initialItems && initialItems.length ? initialItems : [{ product_id:'', product_name:'', item_type:'Jasa', description:'', unit:'Paket', quantity:1, unit_price:0, discount:0 }]).map(function (it) {
                    return { product_id: it.product_id ?? '', product_name: it.product_name ?? '', item_type: it.item_type ?? 'Jasa', description: it.description ?? '', unit: it.unit ?? 'Paket', quantity: Number(it.quantity)||0, unit_price: Number(it.unit_price)||0, discount: Number(it.discount)||0 };
                }),
                applyTemplate(key) {
                    const t = this.templates[key];
                    if (!t) return;
                    if (this.$refs.serviceType) this.$refs.serviceType.value = t.service_type || '';
                    if (this.$refs.background && !this.$refs.background.value) this.$refs.background.value = t.background || '';
                    if (this.$refs.objective && !this.$refs.objective.value) this.$refs.objective.value = t.objective || '';
                    if (this.$refs.scope && !this.$refs.scope.value) this.$refs.scope.value = t.scope || '';
                    if (this.$refs.features && !this.$refs.features.value) this.$refs.features.value = t.features || '';
                    if (this.$refs.methodology && !this.$refs.methodology.value) this.$refs.methodology.value = t.methodology || '';
                    if (this.$refs.timeline && !this.$refs.timeline.value) this.$refs.timeline.value = t.timeline || '';
                    if (this.$refs.teamInfo && !this.$refs.teamInfo.value) this.$refs.teamInfo.value = t.team_info || '';
                    if (this.$refs.warranty && !this.$refs.warranty.value) this.$refs.warranty.value = t.warranty || '';
                    if (this.$refs.closing && !this.$refs.closing.value) this.$refs.closing.value = t.closing || '';
                    if (this.$refs.paymentTerms && !this.$refs.paymentTerms.value) this.$refs.paymentTerms.value = t.payment_terms || '';
                },
                fillClient(sel) {
                    const opt = sel.options[sel.selectedIndex];
                    if (!opt) return;
                    if (opt.dataset.name && this.$refs.prospectName && !this.$refs.prospectName.value) this.$refs.prospectName.value = opt.dataset.name;
                    if (opt.dataset.contact && this.$refs.clientContact && !this.$refs.clientContact.value) this.$refs.clientContact.value = opt.dataset.contact;
                },
                addItem() { this.items.push({ product_id:'', product_name:'', item_type:'Jasa', description:'', unit:'Paket', quantity:1, unit_price:0, discount:0 }); },
                removeItem(i) { this.items.splice(i,1); if (this.items.length===0) this.addItem(); },
                applyProduct(i, pid) { const p=this.products.find(x=>String(x.id)===String(pid)); const it=this.items[i]; it.product_id=pid; if(p){ it.product_name=p.name; it.unit=p.unit||'Paket'; it.unit_price=p.price; if(!it.quantity) it.quantity=1; } },
                lineTotal(it) { return Math.max((Number(it.quantity)||0)*(Number(it.unit_price)||0)-(Number(it.discount)||0),0); },
                itemsTotal() { return this.items.reduce((a,it)=>a+this.lineTotal(it),0); },
                grandTotal() { const t=Math.max(this.itemsTotal()-(Number(this.discountAmount)||0),0); return t+(t*((Number(this.taxRate)||0)/100)); },
                rupiah(v) { return 'Rp '+(Math.round(Number(v)||0)).toLocaleString('id-ID'); },
            };
        };
    </script>
@endsection
