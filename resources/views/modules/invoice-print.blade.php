<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $invoice->invoice_number }} · {{ \App\Support\DocumentSettings::companyName() }}</title>
    @php
        $doc = \App\Support\DocumentSettings::all();
        $invoiceNotes = \App\Support\DocumentSettings::invoiceNotes($doc);
        $logoUrl = \App\Support\DocumentSettings::logoUrl();
        $qrisUrl = \App\Support\DocumentSettings::assetUrl('qris');
        $stampUrl = \App\Support\DocumentSettings::assetUrl('stamp');
        $signatureUrl = \App\Support\DocumentSettings::assetUrl('signature');
        $sigMode = $doc['doc_signature_mode'] ?? 'both';
        $showStamp = in_array($sigMode, ['both', 'stamp_only'], true);
        $showSignature = in_array($sigMode, ['both', 'signature_only'], true);
        $rupiah = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $angka = fn ($v) => number_format((float) $v, 0, ',', '.');
        $tglIndo = fn ($v) => \App\Support\IndonesianFormat::tanggal($v);
        $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
        $dueDiff = ($invoice->issue_date && $invoice->due_date)
            ? \Illuminate\Support\Carbon::parse($invoice->issue_date)->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($invoice->due_date)->startOfDay(), false)
            : null;
        $dueText = $invoice->due_date
            ? $tglIndo($invoice->due_date) . ($dueDiff !== null && $dueDiff >= 0 ? " ({$dueDiff} Hari)" : '')
            : '—';
        $latestPayment = ($payments ?? collect())->sortByDesc('payment_date')->sortByDesc('id')->first();
        $statusStyle = match ($invoice->status) {
            'Lunas' => ['bg' => '#DCFCE7', 'fg' => '#166534', 'bd' => '#86EFAC'],
            'Sebagian Dibayar' => ['bg' => '#E0E7FF', 'fg' => '#3730A3', 'bd' => '#A5B4FC'],
            'Jatuh Tempo' => ['bg' => '#FEF3C7', 'fg' => '#92400E', 'bd' => '#FCD34D'],
            'Dibatalkan' => ['bg' => '#FEE2E2', 'fg' => '#991B1B', 'bd' => '#FCA5A5'],
            'Draft' => ['bg' => '#F1F5F9', 'fg' => '#334155', 'bd' => '#CBD5E1'],
            default => ['bg' => '#DBEAFE', 'fg' => '#1E40AF', 'bd' => '#93C5FD'],
        };
    @endphp
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            color: #0F172A;
            background: #E2E8F0;
            font-size: 12.5px;
            line-height: 1.45;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            position: sticky; top: 0; z-index: 20;
            display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;
            padding: 12px 20px; background: #0B356B; color: #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .15);
        }
        .toolbar span { font-size: 12px; color: #CBD5E1; }
        .toolbar .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn {
            display: inline-block; padding: 8px 15px; border-radius: 8px; border: 1px solid transparent;
            font-size: 12.5px; font-weight: 600; cursor: pointer; text-decoration: none; line-height: 1.2;
        }
        .btn-primary { background: #10B981; color: #fff; }
        .btn-accent { background: #0284C7; color: #fff; }
        .btn-secondary { background: transparent; color: #E2E8F0; border-color: #64748B; }

        .sheet {
            position: relative;
            max-width: 790px;
            margin: 14px auto;
            background: #FFFFFF;
            box-shadow: 0 12px 32px rgba(11, 53, 107, .16);
            overflow: hidden;
        }
        .top-ribbons {
            position: absolute;
            top: 0;
            right: 0;
            width: 130px;
            height: 75px;
            pointer-events: none;
        }
        .doc-header {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 108px 6px 16px;
            border-bottom: 2px solid #0B4B91;
        }
        .brand-logo {
            width: 48px;
            height: 42px;
            object-fit: contain;
            flex-shrink: 0;
        }
        .brand-info {
            flex: 1;
            min-width: 0;
        }
        .brand-info h1 {
            margin: 0;
            font-size: 13.5px;
            font-weight: 800;
            color: #0A3576;
            letter-spacing: .2px;
            line-height: 1.15;
        }
        .brand-info .tagline {
            margin: 0 0 3px;
            font-size: 9.5px;
            font-style: italic;
            font-weight: 500;
            color: #0284C7;
        }
        .contact-list {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 2px 12px;
            font-size: 8.6px;
            color: #1E293B;
        }
        .contact-item {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }
        .contact-item.contact-address {
            flex: 1 0 100%;
            white-space: normal;
        }
        .contact-icon {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #0B4B91;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .banner-wrap {
            position: relative;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 4px 18px 2px;
        }
        .banner-pill {
            background: linear-gradient(180deg, #0D5CB8 0%, #073B7A 100%);
            color: #fff;
            border-radius: 7px;
            padding: 3px 32px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(7, 59, 122, .18);
        }
        .banner-pill .main-title {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 1.5px;
            line-height: 1.1;
        }
        .status-badge {
            position: absolute;
            right: 18px;
            top: 5px;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 8.5px;
            font-weight: 800;
            letter-spacing: .6px;
            background: {{ $statusStyle['bg'] }};
            color: {{ $statusStyle['fg'] }};
            border: 1px solid {{ $statusStyle['bd'] }};
        }

        .meta-section {
            display: grid;
            grid-template-columns: 1.15fr 1fr;
            gap: 12px;
            align-items: start;
            padding: 3px 18px 4px;
        }
        table.meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.2px;
        }
        table.meta-table td {
            padding: 1px 0;
            vertical-align: top;
        }
        table.meta-table td.lbl {
            width: 92px;
            font-weight: 700;
            color: #0F172A;
        }
        table.meta-table td.sep {
            width: 10px;
            text-align: center;
            font-weight: 700;
        }
        .client-box {
            background: #D6E9FB;
            border-radius: 7px;
            padding: 5px 10px;
            color: #0F2942;
        }
        .client-box .kepada {
            font-size: 9px;
            font-weight: 600;
            margin-bottom: 1px;
        }
        .client-box .client-name {
            font-size: 10.5px;
            font-weight: 800;
            color: #0A2540;
            margin-bottom: 1px;
        }
        .client-box .client-meta {
            font-size: 9px;
            color: #1E3A5F;
            line-height: 1.25;
        }

        .items-box {
            margin: 2px 18px 5px;
            border: 1.2px solid #0B4B91;
            border-radius: 6px;
            overflow: hidden;
        }
        table.items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.2px;
        }
        table.items-table thead th {
            background: #0B4B91;
            color: #fff;
            padding: 3.5px 6px;
            font-weight: 700;
            border-right: 1px solid rgba(255, 255, 255, .28);
            text-align: left;
        }
        table.items-table thead th:last-child { border-right: 0; }
        table.items-table thead th.center { text-align: center; }
        table.items-table thead th.num { text-align: right; }
        table.items-table tbody td {
            padding: 3px 6px;
            border-bottom: 1px solid #CBD5E1;
            border-right: 1px solid #CBD5E1;
            vertical-align: top;
        }
        table.items-table tbody td:last-child { border-right: 0; }
        table.items-table tbody td.center { text-align: center; }
        table.items-table tbody td.num { text-align: right; white-space: nowrap; }
        table.items-table tbody tr.sum-row td {
            background: #fff;
            padding: 2.5px 6px;
            font-weight: 700;
        }
        table.items-table tbody tr.sum-row td.sum-empty {
            border-bottom: 0;
            border-right: 1px solid #CBD5E1;
        }
        table.items-table tbody tr.sum-row td.sum-label {
            text-align: right;
            color: #0F172A;
        }
        table.items-table tbody tr.total-row td {
            background: #D6E9FB;
            font-size: 10.5px;
            font-weight: 800;
            color: #0A2540;
            border-top: 1.2px solid #0B4B91;
            border-bottom: 1px solid #93C5FD;
        }
        table.items-table tbody tr.paid-row td {
            background: #F8FAFC;
            color: #047857;
            font-weight: 700;
        }
        table.items-table tbody tr.outstanding-row td {
            background: #F8FAFC;
            font-weight: 800;
            font-size: 10px;
            border-bottom: 0;
        }

        .bottom-grid {
            display: grid;
            grid-template-columns: 1fr 1.12fr;
            gap: 12px;
            align-items: start;
            padding: 2px 18px 6px;
        }
        .section-pill {
            display: inline-block;
            background: #0B4B91;
            color: #fff;
            font-size: 9.2px;
            font-weight: 700;
            padding: 2px 9px;
            border-radius: 5px;
            margin-bottom: 3px;
        }
        .notes-pill { display: block; margin-bottom: 3px; }
        .bca-row {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 2px;
        }
        .bca-text {
            font-size: 14px;
            font-weight: 900;
            font-style: italic;
            color: #0B4B91;
            letter-spacing: .4px;
            line-height: 1;
        }
        .bank-meta {
            font-size: 9px;
            font-weight: 700;
            color: #0F172A;
            line-height: 1.28;
        }
        .qris-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 5px;
        }
        .qris-caption {
            font-size: 8.8px;
            color: #1E293B;
            line-height: 1.25;
        }
        .notes-list {
            margin: 0;
            padding-left: 14px;
            font-size: 8.8px;
            color: #1E293B;
            line-height: 1.25;
        }
        .notes-list li { margin-bottom: 1.5px; }
        .lunas-note {
            margin-top: 3px;
            padding: 2px 7px;
            background: #DCFCE7;
            color: #166534;
            border: 1px solid #86EFAC;
            border-radius: 5px;
            font-size: 8.8px;
            font-weight: 700;
            display: inline-block;
        }
        .signature-block {
            margin-top: 4px;
            margin-left: auto;
            width: 180px;
            text-align: center;
            font-size: 9.2px;
            color: #0F172A;
        }
        .signature-visual {
            display: flex;
            align-items: flex-end;
            justify-content: center;
            gap: 5px;
            min-height: 0;
            margin: 2px 0 -10px;
        }
        .signature-line {
            border-top: 1.2px solid #0F172A;
            padding-top: 2px;
            font-weight: 800;
            font-size: 9.5px;
        }

        .doc-ribbon-footer {
            position: relative;
            background: #084794;
            color: #fff;
            padding: 5px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .footer-ref {
            font-size: 9px;
            color: #E2E8F0;
            font-weight: 600;
        }
        .footer-slogan {
            font-size: 9.5px;
            font-style: italic;
            font-weight: 700;
            text-align: right;
        }

        @media print {
            @page { size: A4 portrait; margin: 5mm; }
            body { background: #fff; }
            .toolbar, .no-print { display: none !important; }
            .sheet { max-width: 100%; margin: 0; box-shadow: none; page-break-inside: avoid; }
            table.items-table { page-break-inside: auto; }
            table.items-table tr { page-break-inside: avoid; }
            .bottom-grid { page-break-inside: avoid; }
        }
        @media (max-width: 680px) {
            .sheet { margin: 0; }
            .doc-header, .banner-wrap, .meta-section, .bottom-grid, .doc-ribbon-footer { padding-left: 16px; padding-right: 16px; }
            .items-box { margin-left: 16px; margin-right: 16px; overflow-x: auto; }
            table.items-table { min-width: 640px; }
            .meta-section, .bottom-grid { grid-template-columns: 1fr; gap: 14px; }
            .status-badge { position: static; margin-left: 10px; }
            .banner-wrap { flex-direction: column; gap: 8px; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <span>Pratinjau cetak Invoice — klik “Cetak / Simpan PDF”, lalu pilih <em>Simpan sebagai PDF</em> bila ingin mengunduh PDF.</span>
        <div class="actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">🖶 Cetak / Simpan PDF</button>
            @if($latestPayment)
                <a class="btn btn-accent" href="{{ route('payments.receipt', $latestPayment->id) }}" target="_blank" rel="noopener">🧾 Cetak Kwitansi Pembayaran</a>
            @endif
            <a class="btn btn-secondary" href="{{ route('invoices.detail', $invoice->id) }}">← Kembali ke detail</a>
        </div>
    </div>

    <main class="sheet">
        <svg class="top-ribbons" viewBox="0 0 240 155" preserveAspectRatio="none" aria-hidden="true">
            <polygon points="105,0 165,0 240,125 240,155 188,155" fill="#7DD3FC" opacity="0.65"/>
            <polygon points="140,0 192,0 240,95 240,145" fill="#0284C7"/>
            <polygon points="175,0 240,0 240,105" fill="#084794"/>
            <polygon points="85,112 240,112 240,122 92,122" fill="#084794" opacity="0.9"/>
        </svg>

        <header class="doc-header">
            <img class="brand-logo" src="{{ $logoUrl }}" alt="Logo {{ $doc['doc_company_name'] }}">
            <div class="brand-info">
                <h1>{{ $doc['doc_company_name'] }}</h1>
                <p class="tagline">{{ $doc['doc_company_tagline'] }}</p>
                <div class="contact-list">
                    <div class="contact-item contact-address">
                        <span class="contact-icon" aria-hidden="true">
                            <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>
                        </span>
                        <span>{{ $doc['doc_company_address'] }}</span>
                    </div>
                    <div class="contact-item">
                        <span class="contact-icon" aria-hidden="true">
                            <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1C10.61 21 3 13.39 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.46.57 3.58a1 1 0 0 1-.25 1.01l-2.2 2.2z"/></svg>
                        </span>
                        <span>{{ $doc['doc_company_phone'] }}</span>
                    </div>
                    <div class="contact-item">
                        <span class="contact-icon" aria-hidden="true">
                            <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z"/></svg>
                        </span>
                        <span>{{ $doc['doc_company_email'] }}</span>
                    </div>
                    <div class="contact-item">
                        <span class="contact-icon" aria-hidden="true">
                            <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
                        </span>
                        <span>{{ $doc['doc_company_website'] }}</span>
                    </div>
                </div>
            </div>
        </header>

        <div class="banner-wrap">
            <div class="banner-pill">
                <div class="main-title">{{ $doc['doc_invoice_title'] }}</div>
                @if(!empty($doc['doc_invoice_subtitle']) && strcasecmp(trim((string) $doc['doc_invoice_subtitle']), 'Faktur Penjualan') !== 0)
                    <div class="sub-title" style="font-size: 9.5px; opacity: .9;">{{ $doc['doc_invoice_subtitle'] }}</div>
                @endif
            </div>
            <span class="status-badge">{{ strtoupper($invoice->status) }}</span>
        </div>

        <section class="meta-section">
            <table class="meta-table">
                <tr>
                    <td class="lbl">No. Invoice</td>
                    <td class="sep">:</td>
                    <td><strong>{{ $invoice->invoice_number }}</strong></td>
                </tr>
                <tr>
                    <td class="lbl">Tanggal Invoice</td>
                    <td class="sep">:</td>
                    <td>{{ $tglIndo($invoice->issue_date) }}</td>
                </tr>
                <tr>
                    <td class="lbl">Jatuh Tempo</td>
                    <td class="sep">:</td>
                    <td>{{ $dueText }}</td>
                </tr>
                @if(! empty($order))
                    <tr>
                        <td class="lbl">No. Pesanan</td>
                        <td class="sep">:</td>
                        <td>{{ $order->order_number }}</td>
                    </tr>
                @endif
                @if(! empty($invoice->payment_scheme))
                    <tr>
                        <td class="lbl">Skema</td>
                        <td class="sep">:</td>
                        <td>{{ $invoice->payment_scheme }}{{ $invoice->payment_terms ? ' · ' . $invoice->payment_terms : '' }}</td>
                    </tr>
                @endif
            </table>

            <div class="client-box">
                <div class="kepada">Kepada Yth :</div>
                <div class="client-name">{{ $client->company_name ?? '—' }}</div>
                <div class="client-meta">
                    @if(! empty($client->contact_name) && $client->contact_name !== $client->company_name)
                        <div>Up. {{ $client->contact_name }}</div>
                    @endif
                    @if(! empty($client->address))
                        <div>{{ $client->address }}</div>
                    @endif
                    @if(! empty($client->phone) || ! empty($client->email))
                        <div>{{ collect([$client->phone, $client->email])->filter()->implode(' · ') }}</div>
                    @endif
                </div>
            </div>
        </section>

        <div class="items-box">
            <table class="items-table">
                <thead>
                    <tr>
                        <th class="center" style="width: 44px;">No</th>
                        <th>Uraian Barang / Jasa</th>
                        <th class="center" style="width: 96px;">Jumlah</th>
                        <th class="num" style="width: 132px;">Harga Satuan<br>(Rp)</th>
                        <th class="num" style="width: 132px;">Total<br>(Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $index => $it)
                        <tr>
                            <td class="center">{{ $index + 1 }}</td>
                            <td>
                                <strong>{{ $it->product_name }}</strong>
                                @if(! empty($it->description))
                                    <div style="font-size: 11px; color: #475569;">{{ $it->description }}</div>
                                @endif
                                @if((float) ($it->discount ?? 0) > 0)
                                    <div style="font-size: 11px; color: #0284C7;">Diskon item: {{ $rupiah($it->discount) }}</div>
                                @endif
                            </td>
                            <td class="center">{{ $qty($it->quantity) }}{{ ! empty($it->unit) ? ' ' . $it->unit : '' }}</td>
                            <td class="num">{{ $angka($it->unit_price) }}</td>
                            <td class="num">{{ $angka($it->total) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; color: #64748B; font-style: italic; padding: 16px;">Belum ada rincian item untuk invoice ini.</td>
                        </tr>
                    @endforelse

                    @php
                        $orderDiscount = round((float) ($order->order_discount ?? 0), 2);
                        $additionalFee = round((float) ($order->additional_fee ?? 0), 2);
                        $displaySubtotal = ($orderDiscount > 0 || $additionalFee > 0)
                            ? round($subtotal + $orderDiscount - $additionalFee, 2)
                            : $subtotal;
                    @endphp
                    <tr class="sum-row">
                        <td colspan="3" class="sum-empty"></td>
                        <td class="sum-label">Sub Total</td>
                        <td class="num">{{ $angka($displaySubtotal) }}</td>
                    </tr>
                    @if($orderDiscount > 0)
                        <tr class="sum-row">
                            <td colspan="3" class="sum-empty"></td>
                            <td class="sum-label">Diskon Pesanan</td>
                            <td class="num" style="color: #0284C7;">- {{ $angka($orderDiscount) }}</td>
                        </tr>
                    @endif
                    @if($tax > 0)
                        <tr class="sum-row">
                            <td colspan="3" class="sum-empty"></td>
                            <td class="sum-label">Pajak</td>
                            <td class="num">{{ $angka($tax) }}</td>
                        </tr>
                    @endif
                    @if($additionalFee > 0)
                        <tr class="sum-row">
                            <td colspan="3" class="sum-empty"></td>
                            <td class="sum-label">Biaya Tambahan</td>
                            <td class="num">{{ $angka($additionalFee) }}</td>
                        </tr>
                    @endif
                    <tr class="sum-row total-row">
                        <td colspan="3" style="border-right: 1px solid #93C5FD;"></td>
                        <td class="sum-label">Total Tagihan</td>
                        <td class="num">{{ $rupiah($total) }}</td>
                    </tr>
                    @if($dpPaid > 0)
                        <tr class="sum-row paid-row">
                            <td colspan="3" class="sum-empty"></td>
                            <td class="sum-label">DP Diterima{{ $total > 0 ? ' (' . rtrim(rtrim(number_format($dpPaid / $total * 100, 1, ',', '.'), '0'), ',') . '%)' : '' }}</td>
                            <td class="num">{{ $rupiah($dpPaid) }}</td>
                        </tr>
                    @endif
                    <tr class="sum-row paid-row">
                        <td colspan="3" class="sum-empty"></td>
                        <td class="sum-label">Sudah Dibayar{{ $dpPaid > 0 ? ' (termasuk DP)' : '' }}</td>
                        <td class="num">{{ $rupiah($paid) }}</td>
                    </tr>
                    <tr class="sum-row outstanding-row">
                        <td colspan="3" style="border-right: 1px solid #CBD5E1;"></td>
                        <td class="sum-label" style="color: {{ $outstanding > 0.005 ? '#B91C1C' : '#047857' }};">Sisa Tagihan</td>
                        <td class="num" style="color: {{ $outstanding > 0.005 ? '#B91C1C' : '#047857' }};">{{ $rupiah($outstanding) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <section class="bottom-grid">
            <div>
                <div class="section-pill">Informasi Pembayaran :</div>
                <div class="bca-row">
                    <svg width="28" height="28" viewBox="0 0 36 36" aria-hidden="true">
                        <rect width="36" height="36" rx="7" fill="#0B4B91"/>
                        <path d="M9 19c4-5 14-5 18 0-4 5-14 5-18 0z" fill="#fff" opacity="0.22"/>
                        <circle cx="18" cy="18" r="7" fill="none" stroke="#fff" stroke-width="2.2"/>
                        <path d="M13 18h10M18 13v10" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                    <span class="bca-text">{{ $doc['doc_bank_name'] }}</span>
                </div>
                <div class="bank-meta">
                    <div>No. Rekening : {{ $doc['doc_bank_account_number'] }}</div>
                    <div>a.n. {{ $doc['doc_bank_account_holder'] }}</div>
                </div>

                @if(($doc['doc_qris_enabled'] ?? '1') === '1')
                <div class="qris-row">
                    @if($qrisUrl)
                        <img src="{{ $qrisUrl }}" alt="QRIS {{ $doc['doc_company_name'] }}" style="width: 72px; height: 72px; object-fit: contain; border: 1px solid #CBD5E1; padding: 3px; background: #fff; flex-shrink: 0;">
                    @else
                        <svg width="68" height="68" viewBox="0 0 29 29" shape-rendering="crispEdges" style="border: 1px solid #CBD5E1; padding: 3px; background: #fff; flex-shrink: 0;" aria-label="QRIS {{ $doc['doc_company_name'] }}">
                            <rect width="29" height="29" fill="#fff"/>
                            <path fill="#0F172A" d="M1 1h7v7H1zm1 1v5h5V2zm1 1h3v3H3zM21 1h7v7h-7zm1 1v5h5V2zm1 1h3v3h-3zM1 21h7v7H1zm1 1v5h5v-5zm1 1h3v3H3zM10 2h2v2h-2zm4 0h3v1h-3zm-2 3h2v3h-2zm4 1h2v2h-2zm-6 3h1v2h-1zm3 0h2v2h-2zm4 0h2v2h-2zm-15 2h2v2H2zm4 0h3v2H6zm5 1h3v2h-3zm5-1h2v3h-2zm4 1h3v2h-3zm5-1h2v2h-2zm-22 3h3v2H3zm5 1h2v2H8zm4-1h2v3h-2zm4 1h3v2h-3zm5 0h2v2h-2zm4-1h2v3h-2zm-14 4h2v2h-2zm4 1h2v2h-2zm4-1h3v2h-3zm4 1h2v2h-2zm4-1h2v3h-2zm-16 4h2v2h-2zm5 0h2v3h-2zm4 1h3v2h-3zm4-1h2v2h-2zm4 1h3v2h-3zM12 26h2v2h-2zm5 0h3v2h-3zm5 0h2v2h-2z"/>
                        </svg>
                    @endif
                    <div class="qris-caption">{{ $doc['doc_qris_note'] }}</div>
                </div>
                @endif
            </div>

            <div>
                <div class="section-pill notes-pill">Catatan :</div>
                <ol class="notes-list">
                    @foreach($invoiceNotes as $noteLine)
                        <li>{{ $noteLine }}</li>
                    @endforeach
                </ol>
                @if($outstanding <= 0.005)
                    <div class="lunas-note">Status: LUNAS — Terima kasih atas pelunasan Anda.</div>
                @endif

                <div class="signature-block">
                    <div>{{ $doc['doc_sign_city'] }}, {{ $tglIndo($invoice->issue_date) }}</div>
                    <div>Hormat Kami,</div>
                    <div class="signature-visual">
                        @if($signatureUrl && !$stampUrl && $sigMode !== 'none')
                            <img src="{{ $signatureUrl }}" alt="Tanda Tangan &amp; Stempel {{ $doc['doc_sign_title'] }}" style="max-width: 145px; max-height: 46px; object-fit: contain; margin: 0 auto; display: block;">
                        @else
                            @if($showStamp)
                                @if($stampUrl)
                                    <img src="{{ $stampUrl }}" alt="Stempel {{ $doc['doc_company_name'] }}" style="max-width: 74px; max-height: 68px; object-fit: contain;">
                                @else
                                    <svg width="70" height="70" viewBox="0 0 90 90" aria-hidden="true">
                                        <defs>
                                            <path id="inv-stamp-top" d="M 13.5,45 A 31.5,31.5 0 1,1 76.5,45"/>
                                            <path id="inv-stamp-bot" d="M 11,45 A 34,34 0 1,0 79,45"/>
                                        </defs>
                                        <circle cx="45" cy="45" r="39" fill="none" stroke="#1D4ED8" stroke-width="2.4"/>
                                        <circle cx="45" cy="45" r="24" fill="none" stroke="#1D4ED8" stroke-width="1.3"/>
                                        <text font-family="'Segoe UI', Arial, sans-serif" font-size="6.5" font-weight="800" fill="#1D4ED8" letter-spacing="0.35">
                                            <textPath href="#inv-stamp-top" startOffset="50%" text-anchor="middle">{{ \Illuminate\Support\Str::limit($doc['doc_company_name'], 28, '') }}</textPath>
                                        </text>
                                        <text font-family="'Segoe UI', Arial, sans-serif" font-size="6.4" font-weight="800" fill="#1D4ED8" letter-spacing="0.4">
                                            <textPath href="#inv-stamp-bot" startOffset="50%" text-anchor="middle">★ {{ strtoupper($doc['doc_sign_city']) }} ★</textPath>
                                        </text>
                                        @php $invStampInitials = \App\Support\DocumentSettings::stampFallbackCode($doc['doc_company_name']); @endphp
                                        <text x="45" y="51" text-anchor="middle" font-family="'Segoe UI', Arial, sans-serif" font-size="{{ strlen($invStampInitials) > 4 ? '12' : '18' }}" font-weight="900" font-style="italic" fill="#1D4ED8">{{ $invStampInitials }}</text>
                                    </svg>
                                @endif
                            @endif
                            @if($showSignature)
                                @if($signatureUrl)
                                    <img src="{{ $signatureUrl }}" alt="Tanda Tangan {{ $doc['doc_sign_title'] }}" style="max-width: 120px; max-height: 64px; object-fit: contain;">
                                @else
                                    <svg width="112" height="58" viewBox="0 0 130 64" aria-hidden="true">
                                        <path d="M10 50 C14 14, 44 6, 36 36 C30 52, 16 44, 24 34 C34 22, 54 24, 52 40 C50 48, 62 32, 68 30 C74 28, 72 42, 78 36 C86 28, 96 14, 92 42 C90 54, 102 38, 122 28" fill="none" stroke="#0F172A" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                @endif
                            @endif
                        @endif
                    </div>
                    @if(!empty($doc['doc_sign_name']))
                        <div style="position: relative; z-index: 1; font-weight: 800; margin-bottom: 2px; line-height: 1.15;">{{ $doc['doc_sign_name'] }}</div>
                        <div class="signature-line" style="font-size: 9.5px; font-weight: 600;">{{ $doc['doc_sign_title'] }}</div>
                    @else
                        <div class="signature-line">{{ $doc['doc_sign_title'] }}</div>
                    @endif
                </div>
            </div>
        </section>

        <footer class="doc-ribbon-footer">
            <div class="footer-ref">Ref. Invoice: {{ $invoice->invoice_number }}</div>
            <div class="footer-slogan">{{ $doc['doc_footer_slogan'] }}</div>
        </footer>
    </main>
</body>
</html>
