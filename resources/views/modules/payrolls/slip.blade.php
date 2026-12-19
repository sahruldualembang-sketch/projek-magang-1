@extends('layouts.app')
@section('title', 'Slip Gaji · ' . $payroll->employee_name . ' (' . $payroll->payroll_period . ')')
@section('heading', 'Slip Gaji Karyawan')

@section('content')
@php
    $itemsCollection = collect($items ?? []);
    $allowanceItems = $itemsCollection->where('component_type', 'allowance');
    $incentiveItems = $itemsCollection->where('component_type', 'incentive');
    $deductionItems = $itemsCollection->where('component_type', 'deduction');
    $totalAllowance = (float) ($payroll->allowance ?? 0);
    $totalIncentive = (float) ($payroll->total_incentive ?? 0);
    $totalDeduction = (float) ($payroll->deduction ?? 0);
    $grossSalary = (float) ($payroll->gross_salary ?? ((float) $payroll->basic_salary + $totalAllowance + $totalIncentive));
    $approverName = $payroll->approved_by_name ?? ($payroll->approver_user_name ?? null);
    $payerName = $payroll->payer_user_name ?? null;
    $doc = \App\Support\DocumentSettings::all();
@endphp

<div class="page-intro no-print">
    <div>
        <h1>Slip Pembayaran Gaji</h1>
        <p>Dokumen resmi bukti pembayaran gaji karyawan {{ $doc['doc_company_name'] }}.</p>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <button class="btn primary" type="button" onclick="window.print()">🖶 Cetak / Simpan PDF</button>
        <a class="btn secondary" href="{{ route('tim1.payroll.index') }}">← Daftar Penggajian</a>
    </div>
</div>

<article class="panel payslip-card" style="max-width: 820px; margin: 0 auto; background: #fff; padding: 32px; border-radius: 14px; border: 1px solid var(--border); box-shadow: var(--shadow-card);">
    <header class="payslip-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #14243A; padding-bottom: 20px; margin-bottom: 24px; gap: 16px; flex-wrap: wrap;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <img src="{{ \App\Support\DocumentSettings::logoUrl() }}" alt="Logo {{ $doc['doc_company_name'] }}" style="width: 50px; height: 50px; object-fit: contain;">
            <div>
                <h2 style="font-size: 18px; margin: 0; color: #14243A; font-weight: 800; letter-spacing: 0.5px;">{{ $doc['doc_company_name'] }}</h2>
                <p style="margin: 3px 0 0; font-size: 11px; color: #64748b;">Sistem Informasi Manajemen & Penggajian Karyawan</p>
                <p style="margin: 2px 0 0; font-size: 10px; color: #94a3b8;">{{ $doc['doc_company_address'] }} · {{ $doc['doc_company_website'] }}</p>
            </div>
        </div>
        <div style="text-align: right;">
            <span style="display: inline-block; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; background: #d1fae5; color: #047857; border: 1px solid #a7f3d0;">
                SLIP GAJI RESMI
            </span>
            <p style="margin: 6px 0 0; font-size: 13px; font-weight: 700; color: #0f172a;">
                Periode: {{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $payroll->payroll_period)->translatedFormat('F Y') }}
            </p>
            <p style="margin: 2px 0 0; font-size: 10px; color: #64748b;">
                Status: <strong style="color: {{ $payroll->status === 'Dibayar' ? '#047857' : (str_contains((string) $payroll->status, 'Disetujui') ? '#047857' : '#b45309') }};">{{ $payroll->status }}</strong>
                @if($payroll->paid_at)
                    · Tgl Bayar: {{ \Illuminate\Support\Carbon::parse($payroll->paid_at)->format('d/m/Y') }}
                @endif
            </p>
        </div>
    </header>

    <section class="payslip-employee" style="margin-bottom: 24px;">
        <table style="width: 100%; font-size: 12px; border-collapse: collapse;">
            <tbody>
                <tr>
                    <td style="padding: 4px 0; color: #64748b; width: 145px;">Nama Karyawan</td>
                    <td style="padding: 4px 0; font-weight: 700; color: #0f172a;">: {{ $payroll->employee_name }}</td>
                    <td style="padding: 4px 0; color: #64748b; width: 145px;">Departemen</td>
                    <td style="padding: 4px 0; font-weight: 600; color: #0f172a;">: {{ $payroll->department ?: '—' }}</td>
                </tr>
                <tr>
                    <td style="padding: 4px 0; color: #64748b;">Kode Karyawan / NIK</td>
                    <td style="padding: 4px 0; font-weight: 600; color: #0f172a;">: {{ $payroll->employee_code }}</td>
                    <td style="padding: 4px 0; color: #64748b;">Jabatan</td>
                    <td style="padding: 4px 0; font-weight: 600; color: #0f172a;">: {{ $payroll->position ?: '—' }}</td>
                </tr>
                <tr>
                    <td style="padding: 4px 0; color: #64748b;">Status Kepegawaian</td>
                    <td style="padding: 4px 0; font-weight: 600; color: #0f172a;">: {{ $payroll->employment_status }}</td>
                    <td style="padding: 4px 0; color: #64748b;">Tanggal Cetak</td>
                    <td style="padding: 4px 0; color: #0f172a;">: {{ now()->translatedFormat('d F Y, H:i') }} WITA</td>
                </tr>
                @if(!empty($payroll->payment_method) || !empty($payroll->payment_reference))
                    <tr>
                        <td style="padding: 4px 0; color: #64748b;">Metode Pembayaran</td>
                        <td style="padding: 4px 0; font-weight: 600; color: #0f172a;">: {{ $payroll->payment_method ?: '—' }}</td>
                        <td style="padding: 4px 0; color: #64748b;">Referensi Transaksi</td>
                        <td style="padding: 4px 0; font-weight: 600; color: #0f172a;">: {{ $payroll->payment_reference ?: '—' }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </section>

    <section class="payslip-breakdown" style="margin-bottom: 28px;">
        <table style="width: 100%; border-collapse: collapse; font-size: 12px; border: 1px solid #e2e8f0;">
            <thead>
                <tr style="background: #f8fafc; border-bottom: 2px solid #cbd5e1; text-align: left;">
                    <th style="padding: 10px 14px; color: #334155; font-weight: 700;">KOMPONEN PENGHASILAN</th>
                    <th style="padding: 10px 14px; color: #334155; font-weight: 700;">KETERANGAN / ALASAN</th>
                    <th style="padding: 10px 14px; text-align: right; color: #334155; font-weight: 700; width: 170px;">JUMLAH (RP)</th>
                </tr>
            </thead>
            <tbody>
                <tr style="border-bottom: 1px solid #e2e8f0;">
                    <td style="padding: 10px 14px; color: #1e293b;">Gaji Pokok (Basic Salary)</td>
                    <td style="padding: 10px 14px; color: #64748b;">Gaji pokok karyawan saat periode ini</td>
                    <td style="padding: 10px 14px; text-align: right; font-weight: 600; color: #0f172a;">
                        Rp {{ number_format((float) $payroll->basic_salary, 0, ',', '.') }}
                    </td>
                </tr>

                @if($allowanceItems->isNotEmpty())
                    @foreach($allowanceItems as $item)
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 10px 14px; color: #1e293b;">Tunjangan · {{ $item->name }}</td>
                            <td style="padding: 10px 14px; color: #64748b;">{{ $item->note ?: 'Keterangan belum tersedia' }}</td>
                            <td style="padding: 10px 14px; text-align: right; font-weight: 600; color: #0f172a;">
                                Rp {{ number_format((float) $item->amount, 0, ',', '.') }}
                            </td>
                        </tr>
                    @endforeach
                @else
                    <tr style="border-bottom: 1px solid #e2e8f0;">
                        <td style="padding: 10px 14px; color: #1e293b;">Tunjangan (Allowance)</td>
                        <td style="padding: 10px 14px; color: #64748b;">{{ $totalAllowance > 0 ? 'Keterangan belum tersedia' : '—' }}</td>
                        <td style="padding: 10px 14px; text-align: right; font-weight: 600; color: #0f172a;">
                            Rp {{ number_format($totalAllowance, 0, ',', '.') }}
                        </td>
                    </tr>
                @endif

                @foreach($incentiveItems as $item)
                    <tr style="border-bottom: 1px solid #e2e8f0;">
                        <td style="padding: 10px 14px; color: #1e293b;">Insentif · {{ $item->name }}</td>
                        <td style="padding: 10px 14px; color: #64748b;">{{ $item->note ?: 'Keterangan belum tersedia' }}</td>
                        <td style="padding: 10px 14px; text-align: right; font-weight: 600; color: #0f172a;">
                            Rp {{ number_format((float) $item->amount, 0, ',', '.') }}
                        </td>
                    </tr>
                @endforeach

                @if($incentiveItems->isEmpty() && $totalIncentive > 0)
                    <tr style="border-bottom: 1px solid #e2e8f0;">
                        <td style="padding: 10px 14px; color: #1e293b;">Insentif</td>
                        <td style="padding: 10px 14px; color: #64748b;">Keterangan belum tersedia</td>
                        <td style="padding: 10px 14px; text-align: right; font-weight: 600; color: #0f172a;">
                            Rp {{ number_format($totalIncentive, 0, ',', '.') }}
                        </td>
                    </tr>
                @endif

                <tr style="background: #f1f5f9; font-weight: 700; border-bottom: 2px solid #cbd5e1;">
                    <td colspan="2" style="padding: 10px 14px; color: #0f172a;">Total Penghasilan Kotor</td>
                    <td style="padding: 10px 14px; text-align: right; color: #0f172a;">
                        Rp {{ number_format($grossSalary, 0, ',', '.') }}
                    </td>
                </tr>

                <tr style="background: #f8fafc; border-bottom: 2px solid #cbd5e1; text-align: left;">
                    <th style="padding: 10px 14px; color: #334155; font-weight: 700;">KOMPONEN POTONGAN</th>
                    <th style="padding: 10px 14px; color: #334155; font-weight: 700;">KETERANGAN / ALASAN</th>
                    <th style="padding: 10px 14px; text-align: right; color: #334155; font-weight: 700;">JUMLAH (RP)</th>
                </tr>

                @if($deductionItems->isNotEmpty())
                    @foreach($deductionItems as $item)
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 10px 14px; color: #1e293b;">Potongan · {{ $item->name }}</td>
                            <td style="padding: 10px 14px; color: #64748b;">{{ $item->note ?: 'Keterangan belum tersedia' }}</td>
                            <td style="padding: 10px 14px; text-align: right; font-weight: 600; color: #b91c1c;">
                                - Rp {{ number_format((float) $item->amount, 0, ',', '.') }}
                            </td>
                        </tr>
                    @endforeach
                @else
                    <tr style="border-bottom: 1px solid #e2e8f0;">
                        <td style="padding: 10px 14px; color: #1e293b;">Potongan Gaji</td>
                        <td style="padding: 10px 14px; color: #64748b;">{{ $totalDeduction > 0 ? 'Keterangan belum tersedia' : '—' }}</td>
                        <td style="padding: 10px 14px; text-align: right; font-weight: 600; color: #b91c1c;">
                            - Rp {{ number_format($totalDeduction, 0, ',', '.') }}
                        </td>
                    </tr>
                @endif

                <tr style="background: #fef2f2; font-weight: 700; border-bottom: 2px solid #cbd5e1;">
                    <td colspan="2" style="padding: 10px 14px; color: #991b1b;">Total Potongan</td>
                    <td style="padding: 10px 14px; text-align: right; color: #991b1b;">
                        - Rp {{ number_format($totalDeduction, 0, ',', '.') }}
                    </td>
                </tr>
                <tr style="background: #ecfdf5; font-size: 14px; font-weight: 800; border-top: 2px solid #059669;">
                    <td colspan="2" style="padding: 14px; color: #065f46;">GAJI BERSIH (TAKE HOME PAY)</td>
                    <td style="padding: 14px; text-align: right; color: #047857; font-size: 16px;">
                        Rp {{ number_format((float) $payroll->net_salary, 0, ',', '.') }}
                    </td>
                </tr>
            </tbody>
        </table>
    </section>

    <footer class="payslip-signatures" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; text-align: center; font-size: 11px; color: #475569; margin-top: 40px; padding-top: 20px; border-top: 1px dashed #cbd5e1;">
        <div>
            <p style="margin-bottom: 44px;">Disiapkan oleh,<br><strong>Human Resources (HRD)</strong></p>
            <p style="border-top: 1px solid #94a3b8; display: inline-block; padding-top: 4px; min-width: 140px;">HRD</p>
        </div>
        <div>
            <p style="margin-bottom: 6px;">Disetujui oleh,<br><strong>{{ $doc['doc_sign_title'] }}</strong></p>
            @php
                $slipSignatureUrl = \App\Support\DocumentSettings::assetUrl('signature');
                $slipStampUrl = \App\Support\DocumentSettings::assetUrl('stamp');
                $slipSigMode = $doc['doc_signature_mode'] ?? 'both';
            @endphp
            <div style="height: 52px; display: flex; align-items: center; justify-content: center; gap: 6px; margin: 4px 0;">
                @if($slipSigMode !== 'none')
                    @if($slipSignatureUrl && !$slipStampUrl)
                        <img src="{{ $slipSignatureUrl }}" alt="TTD &amp; Stempel" style="max-width: 140px; max-height: 50px; object-fit: contain; margin: 0 auto; display: block;">
                    @else
                        @if(in_array($slipSigMode, ['both', 'stamp_only'], true) && $slipStampUrl)
                            <img src="{{ $slipStampUrl }}" alt="Stempel" style="max-width: 56px; max-height: 50px; object-fit: contain;">
                        @endif
                        @if(in_array($slipSigMode, ['both', 'signature_only'], true) && $slipSignatureUrl)
                            <img src="{{ $slipSignatureUrl }}" alt="Tanda Tangan" style="max-width: 110px; max-height: 48px; object-fit: contain;">
                        @endif
                    @endif
                @endif
            </div>
            <div style="font-weight: 700; color: #0f172a; border-bottom: 1px solid #94a3b8; display: inline-block; padding-bottom: 3px; min-width: 140px;">
                {{ $approverName ?: ($doc['doc_sign_name'] ?: ($doc['doc_sign_title'] . ' ' . $doc['doc_company_name'])) }}
            </div>
            <p style="margin-top: 4px; padding-top: 0;">
                {{ $doc['doc_sign_title'] }}
                @if(!empty($payroll->approved_at))
                    <br><small style="color: #64748b;">{{ \Illuminate\Support\Carbon::parse($payroll->approved_at)->format('d/m/Y H:i') }}</small>
                @endif
            </p>
        </div>
        <div>
            <p style="margin-bottom: 44px;">Dibayar / Diterima,<br><strong>{{ $payerName ? 'Finance: ' . $payerName : 'Karyawan Bersangkutan' }}</strong></p>
            <p style="border-top: 1px solid #94a3b8; display: inline-block; padding-top: 4px; min-width: 140px;">{{ $payroll->employee_name }}</p>
        </div>
    </footer>

    <div style="margin-top: 32px; padding: 10px; background: #f8fafc; border-radius: 6px; font-size: 10px; color: #94a3b8; text-align: center;">
        Dokumen ini diterbitkan secara elektronik oleh Sistem Informasi Manajemen {{ $doc['doc_company_name'] }} ({{ $doc['doc_app_name'] }}) dan sah tanpa tanda tangan basah bila disertai verifikasi data sistem.
    </div>
</article>

<style>
@media print {
    body { background: #fff !important; color: #000 !important; }
    .no-print, header, aside, nav, .sidebar, .page-header { display: none !important; }
    .payslip-card { box-shadow: none !important; border: 1px solid #ccc !important; padding: 20px !important; max-width: 100% !important; margin: 0 !important; }
    main { padding: 0 !important; margin: 0 !important; }
}
</style>
@endsection
