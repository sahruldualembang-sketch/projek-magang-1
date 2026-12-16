<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Proposal {{ $proposal->proposal_number }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #1e293b; margin: 32px; font-size: 13px; line-height: 1.55; }
        .no-print { margin-bottom: 16px; display: flex; gap: 8px; }
        .btn { padding: 8px 14px; border: 1px solid #cbd5e1; background: #fff; border-radius: 6px; cursor: pointer; text-decoration: none; color: #0f172a; font-size: 13px; }
        .btn.primary { background: #0f172a; color: #fff; border-color: #0f172a; }
        .kop { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 20px; }
        .kop h1 { margin: 0; font-size: 18px; }
        .kop p { margin: 2px 0; font-size: 12px; color: #475569; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 24px; background: #f8fafc; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
        .section { margin-bottom: 14px; }
        .section h3 { margin: 0 0 4px; font-size: 14px; color: #0f172a; border-bottom: 1px solid #e2e8f0; padding-bottom: 2px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; font-size: 12px; }
        th { background: #f1f5f9; }
        .right { text-align: right; }
        .totals { margin-top: 10px; text-align: right; }
        .sign { margin-top: 36px; display: flex; justify-content: space-between; }
        .sign-box { width: 220px; text-align: center; }
        @media print { .no-print { display: none; } body { margin: 16px; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn primary" onclick="window.print()">Cetak / Simpan PDF</button>
        <a class="btn" href="{{ route('proposals.show', $proposal->id) }}">Kembali ke Detail</a>
    </div>

    <div class="kop">
        <div>
            <h1>{{ $company['doc_company_name'] ?? 'Perusahaan' }}</h1>
            @if(!empty($company['doc_company_address']))<p>{{ $company['doc_company_address'] }}</p>@endif
            @if(!empty($company['doc_company_phone']) || !empty($company['doc_company_email']))
                <p>{{ $company['doc_company_phone'] ?? '' }} {{ !empty($company['doc_company_email']) ? '· ' . $company['doc_company_email'] : '' }}</p>
            @endif
        </div>
        <div style="text-align:right">
            <strong style="font-size:16px">PROPOSAL PENAWARAN</strong><br>
            <span>{{ $proposal->proposal_number }} (v{{ $proposal->version ?? 1 }})</span>
        </div>
    </div>

    <div class="meta">
        <div><strong>Judul:</strong> {{ $proposal->title }}</div>
        <div><strong>Tanggal:</strong> {{ \Carbon\Carbon::parse($proposal->proposal_date)->format('d/m/Y') }}</div>
        <div><strong>Kepada:</strong> {{ $proposal->client_company ?: ($proposal->prospect_name ?: '—') }}</div>
        <div><strong>Berlaku s/d:</strong> {{ $proposal->valid_until ? \Carbon\Carbon::parse($proposal->valid_until)->format('d/m/Y') : '—' }}</div>
        <div><strong>Layanan:</strong> {{ $proposal->service_type ?: '—' }}</div>
        <div><strong>Kontak:</strong> {{ $proposal->client_contact ?: '—' }}</div>
    </div>

    @foreach([
        'Latar Belakang' => $proposal->background,
        'Tujuan' => $proposal->objective,
        'Ruang Lingkup' => $proposal->scope,
        'Fitur / Modul' => $proposal->features,
        'Metodologi' => $proposal->methodology,
        'Jadwal Pengerjaan' => $proposal->timeline,
        'Tim Pelaksana' => $proposal->team_info,
        'Garansi & Dukungan' => $proposal->warranty,
    ] as $heading => $body)
        @if(!empty($body))
            <div class="section">
                <h3>{{ $heading }}</h3>
                <div style="white-space:pre-line">{{ $body }}</div>
            </div>
        @endif
    @endforeach

    @if($items->count() > 0)
        <div class="section">
            <h3>Rincian Penawaran Harga</h3>
            <table>
                <thead>
                    <tr>
                        <th>No</th><th>Item</th><th>Deskripsi</th><th class="right">Qty</th><th>Satuan</th><th class="right">Harga</th><th class="right">Diskon</th><th class="right">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($items as $idx => $it)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td>{{ $it->product_name }}</td>
                            <td>{{ $it->description ?: '—' }}</td>
                            <td class="right">{{ rtrim(rtrim(number_format((float) $it->quantity, 3, ',', '.'), '0'), ',') }}</td>
                            <td>{{ $it->unit ?: '—' }}</td>
                            <td class="right">Rp {{ number_format((float) $it->unit_price, 0, ',', '.') }}</td>
                            <td class="right">Rp {{ number_format((float) $it->discount, 0, ',', '.') }}</td>
                            <td class="right">Rp {{ number_format((float) $it->total, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="totals">
                <div>Subtotal: Rp {{ number_format((float) $proposal->subtotal, 0, ',', '.') }}</div>
                @if((float) $proposal->discount_amount > 0)<div>Diskon: - Rp {{ number_format((float) $proposal->discount_amount, 0, ',', '.') }}</div>@endif
                @if((float) $proposal->tax_rate > 0)<div>PPN ({{ number_format((float) $proposal->tax_rate, 0) }}%): Rp {{ number_format((float) $proposal->tax_amount, 0, ',', '.') }}</div>@endif
                <div style="font-size:15px; margin-top:4px;"><strong>Total Penawaran: Rp {{ number_format((float) $proposal->total_amount, 0, ',', '.') }}</strong></div>
            </div>
        </div>
    @endif

    @if($proposal->payment_terms)
        <div class="section"><h3>Syarat & Termin Pembayaran</h3><div>{{ $proposal->payment_terms }}</div></div>
    @endif
    @if($proposal->closing)
        <div class="section"><h3>Penutup</h3><div style="white-space:pre-line">{{ $proposal->closing }}</div></div>
    @endif

    <div class="sign">
        <div class="sign-box">
            <div>Penyusun,</div>
            <div style="height:56px"></div>
            <div><strong>{{ $proposal->author_name ?: 'Tim Penawaran' }}</strong></div>
        </div>
        <div class="sign-box">
            <div>Disetujui oleh,</div>
            <div style="height:56px"></div>
            <div><strong>{{ $proposal->approver_name ?: 'Pimpinan' }}</strong></div>
        </div>
    </div>
</body>
</html>
