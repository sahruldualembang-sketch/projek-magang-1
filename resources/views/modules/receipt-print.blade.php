<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kwitansi {{ $receiptNumber }} · {{ \App\Support\DocumentSettings::companyName() }}</title>
    @php
        $doc = \App\Support\DocumentSettings::all();
        $logoUrl = \App\Support\DocumentSettings::logoUrl();
        $stampUrl = \App\Support\DocumentSettings::assetUrl('stamp');
        $signatureUrl = \App\Support\DocumentSettings::assetUrl('signature');
        $sigMode = $doc['doc_signature_mode'] ?? 'both';
        $showStamp = in_array($sigMode, ['both', 'stamp_only'], true);
        $showSignature = in_array($sigMode, ['both', 'signature_only'], true);
        $rupiahKwi = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.') . ',-';
        $rupiah = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $tglIndo = fn ($v) => \App\Support\IndonesianFormat::tanggal($v);
        $terbilang = \App\Support\IndonesianFormat::terbilangRupiah($payment->amount);
        $method = trim((string) ($payment->payment_method ?: 'Transfer'));
        $isTransfer = strcasecmp($method, 'Transfer') === 0 || stripos($method, 'Transfer') !== false;
        $itemNames = collect($items ?? [])->pluck('product_name')->filter()->unique()->values();
        $itemSummary = $itemNames->isNotEmpty()
            ? $itemNames->implode(', ')
            : ($order->description ?? $payment->notes ?? ('Layanan ' . $doc['doc_company_name']));
    @endphp
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            color: #0F172A;
            background: #E2E8F0;
            font-size: 13px;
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
            max-width: 860px;
            margin: 24px auto;
            background: #FFFFFF;
            box-shadow: 0 12px 32px rgba(11, 53, 107, .16);
            overflow: hidden;
        }
        .top-ribbons {
            position: absolute;
            top: 0;
            right: 0;
            width: 240px;
            height: 130px;
            pointer-events: none;
        }
        .doc-header {
            position: relative;
            z-index: 1;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
            padding: 22px 36px 14px;
            border-bottom: 3px solid #0B4B91;
            flex-wrap: wrap;
        }
        .brand-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .brand-logo {
            width: 92px;
            height: 76px;
            object-fit: contain;
            flex-shrink: 0;
        }
        .brand-info h1 {
            margin: 0;
            font-size: 20px;
            font-weight: 800;
            color: #0A3576;
            letter-spacing: .3px;
        }
        .brand-info .tagline {
            margin: 1px 0 6px;
            font-size: 13.5px;
            font-style: italic;
            font-weight: 500;
            color: #0284C7;
        }
        .contact-list {
            display: flex;
            flex-direction: column;
            gap: 2.5px;
            font-size: 11.5px;
            color: #1E293B;
        }
        .contact-item {
            display: flex;
            align-items: center;
            gap: 7px;
        }
        .contact-icon {
            width: 15px;
            height: 15px;
            border-radius: 50%;
            background: #0B4B91;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .receipt-no-pill {
            background: #E6F0FA;
            border: 1.5px solid #93C5FD;
            border-radius: 999px;
            padding: 6px 16px;
            font-size: 12.5px;
            font-weight: 700;
            color: #0B356B;
            white-space: nowrap;
        }

        .title-row {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px 36px 14px;
        }
        .title-line {
            flex: 1;
            height: 2.5px;
            background: #0B4B91;
        }
        .title-pill {
            background: linear-gradient(180deg, #0D5CB8 0%, #073B7A 100%);
            color: #fff;
            border-radius: 14px;
            padding: 8px 34px;
            font-size: 22px;
            font-weight: 800;
            letter-spacing: 1px;
            white-space: nowrap;
            box-shadow: 0 3px 10px rgba(7, 59, 122, .20);
        }

        .receipt-body {
            padding: 4px 36px 10px;
        }
        .kv-grid {
            display: grid;
            grid-template-columns: 170px 16px 1fr;
            row-gap: 13px;
            align-items: center;
            font-size: 13.5px;
        }
        .kv-label {
            font-weight: 700;
            color: #0F172A;
            align-self: start;
            padding-top: 2px;
        }
        .kv-sep {
            font-weight: 700;
            text-align: center;
            align-self: start;
            padding-top: 2px;
        }
        .kv-val {
            color: #0F172A;
        }
        .payer-name {
            font-size: 15px;
            font-weight: 800;
            color: #0A2540;
        }
        .amount-row {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .amount-box {
            display: inline-block;
            background: #D6E9FB;
            border: 1.5px solid #3B82F6;
            border-radius: 11px;
            padding: 6px 20px;
            font-size: 21px;
            font-weight: 900;
            color: #0B356B;
            letter-spacing: .2px;
        }
        .amount-words {
            font-size: 13px;
            font-style: italic;
            font-weight: 600;
            color: #1E293B;
        }
        .purpose-text {
            line-height: 1.45;
        }
        .purpose-status {
            margin-top: 4px;
            font-size: 12px;
            font-weight: 700;
        }
        .terbilang-line {
            border-bottom: 1.8px solid #0B4B91;
            padding-bottom: 4px;
            font-style: italic;
            font-weight: 700;
            font-size: 13.5px;
            color: #0A2540;
        }

        .bottom-grid {
            display: grid;
            grid-template-columns: 1.18fr 0.82fr;
            gap: 28px;
            align-items: end;
            padding: 14px 36px 20px;
        }
        .method-pill {
            display: inline-block;
            background: #0B4B91;
            color: #fff;
            font-size: 12.5px;
            font-weight: 700;
            padding: 4px 18px;
            border-radius: 8px 8px 0 0;
        }
        .method-box {
            background: #D6E9FB;
            border-radius: 0 12px 12px 12px;
            padding: 13px 16px;
            display: flex;
            align-items: center;
            gap: 14px;
            color: #0F2942;
        }
        .method-details {
            font-size: 12.5px;
            line-height: 1.45;
        }
        .thank-you {
            margin-top: 14px;
            font-family: Georgia, 'Times New Roman', serif;
            font-style: italic;
            font-weight: 700;
            font-size: 15.5px;
            color: #0A3576;
            line-height: 1.35;
        }
        .signature-block {
            text-align: center;
            font-size: 12.5px;
            color: #0F172A;
            width: 245px;
            margin-left: auto;
        }
        .signature-visual {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 70px;
            margin: 2px 0;
        }
        .signature-line {
            border-top: 1.5px solid #0F172A;
            padding-top: 4px;
            font-weight: 800;
        }

        .doc-ribbon-footer {
            position: relative;
            background: linear-gradient(125deg, #38BDF8 0%, #0284C7 28%, #084794 55%, #063570 100%);
            color: #fff;
            padding: 11px 36px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .footer-ref {
            font-size: 11px;
            opacity: .92;
        }
        .footer-slogan {
            font-size: 13.5px;
            font-style: italic;
            font-weight: 700;
            margin-left: auto;
        }

        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            body { background: #fff; }
            .toolbar, .no-print { display: none !important; }
            .sheet { max-width: 100%; margin: 0; box-shadow: none; }
            .bottom-grid { page-break-inside: avoid; }
        }
        @media (max-width: 680px) {
            .sheet { margin: 0; }
            .doc-header, .title-row, .receipt-body, .bottom-grid, .doc-ribbon-footer { padding-left: 16px; padding-right: 16px; }
            .kv-grid { grid-template-columns: 1fr; row-gap: 6px; }
            .kv-sep { display: none; }
            .bottom-grid { grid-template-columns: 1fr; }
            .signature-block { margin-left: 0; width: 100%; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <span>Pratinjau cetak Kwitansi Pembayaran — klik “Cetak / Simpan PDF” untuk mencetak atau menyimpan PDF.</span>
        <div class="actions">
            <button type="button" class="btn btn-primary" onclick="window.print()">🖶 Cetak / Simpan PDF</button>
            <a class="btn btn-accent" href="{{ route('invoices.print', $invoice->id) }}" target="_blank" rel="noopener">🧾 Cetak Invoice</a>
            <a class="btn btn-secondary" href="{{ route('invoices.detail', $invoice->id) }}">Detail Invoice</a>
            <a class="btn btn-secondary" href="{{ route('receipts.index') }}">← Daftar Kwitansi</a>
        </div>
    </div>

    <main class="sheet">
        <svg class="top-ribbons" viewBox="0 0 240 130" preserveAspectRatio="none" aria-hidden="true">
            <polygon points="105,0 165,0 240,105 240,130 188,130" fill="#7DD3FC" opacity="0.65"/>
            <polygon points="140,0 192,0 240,80 240,122" fill="#0284C7"/>
            <polygon points="175,0 240,0 240,90" fill="#084794"/>
        </svg>

        <header class="doc-header">
            <div class="brand-left">
                <img class="brand-logo" src="{{ $logoUrl }}" alt="Logo {{ $doc['doc_company_name'] }}">
                <div class="brand-info">
                    <h1>{{ $doc['doc_company_name'] }}</h1>
                    <p class="tagline">{{ $doc['doc_company_tagline'] }}</p>
                    <div class="contact-list">
                        <div class="contact-item">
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
            </div>

            <div class="receipt-no-pill">No. Kwitansi : {{ $receiptNumber }}</div>
        </header>

        <div class="title-row">
            <div class="title-line"></div>
            <div class="title-pill">{{ $doc['doc_receipt_title'] }}</div>
            <div class="title-line"></div>
        </div>

        <section class="receipt-body">
            <div class="kv-grid">
                <div class="kv-label">Telah diterima dari</div>
                <div class="kv-sep">:</div>
                <div class="kv-val payer-name">
                    {{ $client->company_name ?? '—' }}
                    @if(! empty($client->contact_name) && $client->contact_name !== $client->company_name)
                        <span style="font-weight: 500; font-size: 13px; color: #334155;">({{ $client->contact_name }})</span>
                    @endif
                </div>

                <div class="kv-label" style="align-self: center; padding-top: 0;">Jumlah Pembayaran</div>
                <div class="kv-sep" style="align-self: center; padding-top: 0;">:</div>
                <div class="kv-val amount-row">
                    <span class="amount-box">{{ $rupiahKwi($payment->amount) }}</span>
                    <span class="amount-words">({{ $terbilang }})</span>
                </div>

                <div class="kv-label">Untuk Pembayaran</div>
                <div class="kv-sep">:</div>
                <div class="kv-val purpose-text">
                    <div><strong>Invoice No. {{ $invoice->invoice_number }}</strong>@if(! empty($payment->payment_type)) ({{ $payment->payment_type }})@endif</div>
                    <div>{{ $itemSummary }}</div>
                    @if($outstanding <= 0.005)
                        <div class="purpose-status" style="color: #047857;">
                            Status Pembayaran: LUNAS (Total Tagihan {{ $rupiah($total) }})
                        </div>
                    @else
                        <div class="purpose-status" style="color: #B45309;">
                            Total Tagihan {{ $rupiah($total) }} · Total Sudah Dibayar {{ $rupiah($paid) }} · Sisa Pembayaran {{ $rupiah($outstanding) }}
                        </div>
                    @endif
                </div>

                <div class="kv-label">Terbilang</div>
                <div class="kv-sep">:</div>
                <div class="kv-val terbilang-line">Sebesar {{ $rupiahKwi($payment->amount) }}</div>
            </div>
        </section>

        <section class="bottom-grid">
            <div>
                <div class="method-pill">Metode Pembayaran :</div>
                <div class="method-box">
                    <svg width="42" height="42" viewBox="0 0 24 24" fill="#0B4B91" style="flex-shrink: 0;" aria-hidden="true">
                        <path d="M12 2L2 7v2h20V7L12 2zM4 10v7h3v-7H4zm6 0v7h4v-7h-4zm7 0v7h3v-7h-3zM2 19v2h20v-2H2z"/>
                    </svg>
                    <div class="method-details">
                        @if($isTransfer)
                            <div><strong>Transfer Bank</strong></div>
                            <div><strong>Bank {{ $doc['doc_bank_name'] }}</strong></div>
                            <div>No. Rekening : {{ $doc['doc_bank_account_number'] }}</div>
                            <div>a.n. {{ $doc['doc_bank_account_holder'] }}</div>
                        @else
                            <div><strong>{{ $method }}</strong></div>
                            <div>{{ $doc['doc_company_name'] }}</div>
                        @endif
                        @if(! empty($payment->reference))
                            <div style="margin-top: 2px; font-size: 11.5px; color: #1E3A5F;">Referensi: {{ $payment->reference }}</div>
                        @endif
                        @if(! empty($payment->payment_number))
                            <div style="font-size: 11px; color: #334155;">No. Transaksi: {{ $payment->payment_number }}</div>
                        @endif
                    </div>
                </div>

                <div class="thank-you">{{ $doc['doc_receipt_thank_you'] }}</div>
            </div>

            <div class="signature-block">
                <div>{{ $doc['doc_sign_city'] }}, {{ $tglIndo($payment->payment_date) }}</div>
                <div style="font-weight: 800;">{{ $doc['doc_company_name'] }}</div>
                <div class="signature-visual">
                    @if($signatureUrl && !$stampUrl && $sigMode !== 'none')
                        <img src="{{ $signatureUrl }}" alt="Tanda Tangan &amp; Stempel {{ $doc['doc_sign_title'] }}" style="max-width: 165px; max-height: 68px; object-fit: contain; margin: 0 auto; display: block;">
                    @else
                        @if($showStamp)
                            @if($stampUrl)
                                <img src="{{ $stampUrl }}" alt="Stempel {{ $doc['doc_company_name'] }}" style="max-width: 74px; max-height: 68px; object-fit: contain;">
                            @else
                                <svg width="70" height="70" viewBox="0 0 90 90" aria-hidden="true">
                                    <defs>
                                        <path id="kwi-stamp-top" d="M 13.5,45 A 31.5,31.5 0 1,1 76.5,45"/>
                                        <path id="kwi-stamp-bot" d="M 11,45 A 34,34 0 1,0 79,45"/>
                                    </defs>
                                    <circle cx="45" cy="45" r="39" fill="none" stroke="#1D4ED8" stroke-width="2.4"/>
                                    <circle cx="45" cy="45" r="24" fill="none" stroke="#1D4ED8" stroke-width="1.3"/>
                                    <text font-family="'Segoe UI', Arial, sans-serif" font-size="6.5" font-weight="800" fill="#1D4ED8" letter-spacing="0.35">
                                        <textPath href="#kwi-stamp-top" startOffset="50%" text-anchor="middle">{{ \Illuminate\Support\Str::limit($doc['doc_company_name'], 28, '') }}</textPath>
                                    </text>
                                    <text font-family="'Segoe UI', Arial, sans-serif" font-size="6.4" font-weight="800" fill="#1D4ED8" letter-spacing="0.4">
                                        <textPath href="#kwi-stamp-bot" startOffset="50%" text-anchor="middle">★ {{ strtoupper($doc['doc_sign_city']) }} ★</textPath>
                                    </text>
                                    @php $kwiStampInitials = \App\Support\DocumentSettings::stampFallbackCode($doc['doc_company_name']); @endphp
                                    <text x="45" y="51" text-anchor="middle" font-family="'Segoe UI', Arial, sans-serif" font-size="{{ strlen($kwiStampInitials) > 4 ? '12' : '18' }}" font-weight="900" font-style="italic" fill="#1D4ED8">{{ $kwiStampInitials }}</text>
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
                    <div style="font-weight: 800; margin-bottom: 3px;">{{ $doc['doc_sign_name'] }}</div>
                    <div class="signature-line" style="font-size: 11px; font-weight: 600;">{{ $doc['doc_sign_title'] }}</div>
                @else
                    <div class="signature-line">{{ $doc['doc_sign_title'] }}</div>
                @endif
            </div>
        </section>

        <footer class="doc-ribbon-footer">
            <span class="footer-ref">Ref. Pembayaran: {{ $payment->payment_number ?: ('PAY-'.$payment->id) }}</span>
            <span class="footer-slogan">{{ $doc['doc_footer_slogan'] }}</span>
        </footer>
    </main>
</body>
</html>
