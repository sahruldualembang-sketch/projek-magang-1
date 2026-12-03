<?php

namespace App\Http\Controllers;

use App\Services\ProfitLossReportService;
use App\Services\ReportExportService;
use App\Support\MenuAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pusat Laporan Terpadu (Tim 4).
 *
 * Laporan hanya membaca data yang sudah ada. Tidak ada tabel saldo baru,
 * sehingga angka tidak tercatat ganda. Definisi tiap laporan dijelaskan pada
 * halaman agar pendapatan yang ditagihkan, kas yang diterima, biaya yang
 * diakui, dan kewajiban yang belum dibayar tidak dicampur.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ProfitLossReportService $profitLossService) {}

    private const TYPES = [
        'ringkasan' => 'Ringkasan Manajemen',
        'laba-rugi' => 'Laporan Laba/Rugi',
        'penjualan' => 'Laporan Penjualan',
        'penerimaan' => 'Laporan Penerimaan Kas',
        'piutang' => 'Laporan Piutang',
        'pengeluaran' => 'Laporan Pengeluaran',
        'utang' => 'Laporan Utang',
        'penggajian' => 'Laporan Penggajian',
        'karyawan' => 'Laporan Karyawan & Aktivitas',
        'mitra' => 'Laporan Mitra Kerja Sama',
    ];

    public function index(Request $request)
    {
        [$start, $end, $type] = $this->filters($request);
        $report = $this->build($type, $start, $end);
        $summary = $this->summary($start, $end);
        $profitLoss = $type === 'laba-rugi' ? $this->profitLossService->build($start, $end, false) : null;
        $types = self::TYPES;

        return view('reports.index', compact(
            'start',
            'end',
            'type',
            'types',
            'report',
            'summary',
            'profitLoss'
        ));
    }

    public function export(Request $request)
    {
        abort_unless(MenuAccess::allowsAction($request->user(), 'reports', 'export'), 403, 'Anda tidak memiliki izin mengekspor laporan.');

        $format = $request->validate([
            'format' => ['nullable', Rule::in(['csv', 'xlsx', 'pdf'])],
        ])['format'] ?? 'csv';

        [$start, $end, $type] = $this->filters($request);
        if ($type === 'ringkasan') {
            $type = 'penjualan';
        }
        $report = $this->build($type, $start, $end);
        $exporter = new ReportExportService();
        $base = 'laporan-' . $type . '-' . $start . '-s.d-' . $end;

        if ($format === 'xlsx') {
            abort_unless(ReportExportService::xlsxAvailable(), 422, 'Ekspor Excel belum tersedia: pustaka PhpSpreadsheet belum terinstal.');
            return response($exporter->toXlsx($report), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $base . '.xlsx"',
            ]);
        }
        if ($format === 'pdf') {
            abort_unless(ReportExportService::pdfAvailable(), 422, 'Ekspor PDF belum tersedia: pustaka Dompdf belum terinstal.');
            return response($exporter->toPdf($report), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $base . '.pdf"',
            ]);
        }

        $filename = $base . '.csv';

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_column($report['columns'], 'label'), ',', '"', '');
            foreach ($report['rows'] as $row) {
                $line = [];
                foreach ($report['columns'] as $column) {
                    $line[] = $row[$column['key']] ?? '';
                }
                fputcsv($handle, $line, ',', '"', '');
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::in(array_keys(self::TYPES))],
        ]);

        $start = $validated['start'] ?? now()->startOfMonth()->toDateString();
        $end = $validated['end'] ?? now()->endOfMonth()->toDateString();
        if ($end < $start) {
            throw ValidationException::withMessages([
                'end' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            ]);
        }

        return [$start, $end, $validated['type'] ?? 'ringkasan'];
    }

    private function summary(string $start, string $end): array
    {
        $periodStart = substr($start, 0, 7);
        $periodEnd = substr($end, 0, 7);

        $invoiced = (float) DB::table('invoices')
            ->where('status', '!=', 'Dibatalkan')
            ->whereBetween('issue_date', [$start, $end])
            ->sum('total_amount');
        // Kas diterima = jumlah transaksi pembayaran tercatat pada periode,
        // bukan total invoice berstatus lunas (supaya DP/cicilan dihitung
        // sesuai kas yang benar-benar masuk). 'Lunas' adalah label resmi
        // (migrasi 2026_12_02); 'Terbayar' diterima sebagai label lama.
        $received = (float) DB::table('payments')
            ->whereBetween('payment_date', [$start, $end])
            ->sum('amount');
        $receivable = (float) DB::table('invoices')
            // Sama seperti modul Piutang: invoice Draft belum diterbitkan
            // ke klien sehingga bukan piutang; Lunas/Terbayar sudah lunas.
            ->whereNotIn('status', ['Lunas', 'Terbayar', 'Dibatalkan', 'Draft'])
            ->sum(DB::raw('total_amount - amount_paid'));
        $expenses = (float) DB::table('expenses')
            ->whereIn('status', ['Disetujui', 'Dibayar'])
            ->whereBetween('expense_date', [$start, $end])
            ->sum('amount');
        $payroll = (float) DB::table('payrolls')
            ->whereIn('status', ['Disetujui', 'Disetujui Direktur', 'Dibayar'])
            ->whereBetween('payroll_period', [$periodStart, $periodEnd])
            ->sum('net_salary');
        $moneyDebt = (float) DB::table('money_debts')
            ->whereNotIn('status', ['Lunas', 'Dibatalkan'])
            ->sum('remaining_amount');
        $goodsDebt = (float) DB::table('goods_debts')
            ->whereNotIn('payment_status', ['Lunas', 'Dibatalkan'])
            ->sum('remaining_amount');

        return [
            'invoiced' => $invoiced,
            'received' => $received,
            'receivable' => $receivable,
            'expenses' => $expenses,
            'payroll' => $payroll,
            'debts' => $moneyDebt + $goodsDebt,
            'orders' => (int) DB::table('orders')->whereBetween('order_date', [$start, $end])->count(),
            'period' => $periodStart . ' s.d. ' . $periodEnd,
        ];
    }

    private function build(string $type, string $start, string $end): array
    {
        return match ($type) {
            'laba-rugi' => $this->profitLoss($start, $end),
            'penjualan' => $this->sales($start, $end),
            'penerimaan' => $this->receipts($start, $end),
            'piutang' => $this->receivables($start, $end),
            'pengeluaran' => $this->expenses($start, $end),
            'utang' => $this->debts($start, $end),
            'penggajian' => $this->payrolls($start, $end),
            'karyawan' => $this->employees($start, $end),
            'mitra' => $this->partners(),
            default => $this->overview($start, $end),
        };
    }

    private function profitLoss(string $start, string $end): array
    {
        return [
            'title' => 'Laporan Laba/Rugi Manajerial',
            'note' => 'Pendapatan dihitung dari pesanan berstatus Selesai; beban operasional dan penggajian diambil dari transaksi berstatus Disetujui atau Dibayar tanpa penghitungan ganda.',
            'columns' => [
                ['key' => 'kelompok', 'label' => 'Kelompok'],
                ['key' => 'komponen', 'label' => 'Komponen'],
                ['key' => 'nilai', 'label' => 'Nilai', 'money' => true],
            ],
            'rows' => $this->profitLossService->summaryRows($start, $end),
        ];
    }

    private function overview(string $start, string $end): array
    {
        return [
            'title' => 'Ringkasan Manajemen',
            'note' => 'Ringkasan ini memisahkan nilai yang ditagihkan, kas yang diterima, biaya yang diakui, dan kewajiban yang belum dibayar. Gunakan tab laporan di atas untuk rincian.',
            'columns' => [
                ['key' => 'komponen', 'label' => 'Komponen'],
                ['key' => 'nilai', 'label' => 'Nilai'],
                ['key' => 'penjelasan', 'label' => 'Penjelasan'],
            ],
            'rows' => [],
        ];
    }

    private function sales(string $start, string $end): array
    {
        $rows = DB::table('orders')
            ->join('clients', 'clients.id', '=', 'orders.client_id')
            ->whereBetween('orders.order_date', [$start, $end])
            ->select([
                'orders.order_number',
                'orders.order_date',
                'clients.company_name',
                'orders.description',
                'orders.total_amount',
                'orders.status',
            ])
            ->orderByDesc('orders.order_date')
            ->orderByDesc('orders.id')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'nomor' => $row->order_number,
                'tanggal' => $row->order_date,
                'klien' => $row->company_name,
                'deskripsi' => $row->description,
                'total' => (float) $row->total_amount,
                'status' => $row->status,
            ])->all();

        return [
            'title' => 'Laporan Penjualan / Pesanan',
            'note' => 'Nilai pesanan berasal dari total pesanan. Status "Selesai" belum tentu sudah dibayar; lihat Laporan Penerimaan dan Piutang untuk kas.',
            'columns' => [
                ['key' => 'nomor', 'label' => 'No. Pesanan'],
                ['key' => 'tanggal', 'label' => 'Tanggal'],
                ['key' => 'klien', 'label' => 'Klien'],
                ['key' => 'deskripsi', 'label' => 'Deskripsi'],
                ['key' => 'total', 'label' => 'Nilai Pesanan', 'money' => true],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
        ];
    }

    private function receipts(string $start, string $end): array
    {
        // Satu baris per transaksi pembayaran tercatat (bukan per invoice),
        // supaya DP dan cicilan tampil terpisah dengan nominal sebenarnya.
        $rows = DB::table('payments')
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereBetween('payments.payment_date', [$start, $end])
            ->select([
                'payments.payment_number',
                'payments.payment_date',
                'payments.amount',
                'payments.payment_method',
                'invoices.invoice_number',
                'invoices.issue_date',
                'clients.company_name',
            ])
            ->orderByDesc('payments.payment_date')
            ->orderByDesc('payments.id')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'invoice' => $row->invoice_number,
                'pembayaran' => $row->payment_number,
                'terbit' => $row->issue_date,
                'klien' => $row->company_name,
                'dibayar' => $row->payment_date,
                'metode' => $row->payment_method ?? '—',
                'total' => (float) $row->amount,
            ])->all();

        return [
            'title' => 'Laporan Penerimaan Kas dari Invoice',
            'note' => 'Diambil dari tabel transaksi pembayaran invoice: setiap DP/cicilan/pelunasan tercatat sebagai satu baris dengan nominal sebenarnya.',
            'columns' => [
                ['key' => 'invoice', 'label' => 'No. Invoice'],
                ['key' => 'pembayaran', 'label' => 'No. Pembayaran'],
                ['key' => 'terbit', 'label' => 'Tanggal Terbit'],
                ['key' => 'klien', 'label' => 'Klien'],
                ['key' => 'dibayar', 'label' => 'Tanggal Bayar'],
                ['key' => 'metode', 'label' => 'Metode'],
                ['key' => 'total', 'label' => 'Nominal Diterima', 'money' => true],
            ],
            'rows' => $rows,
        ];
    }

    private function receivables(string $start, string $end): array
    {
        $rows = DB::table('invoices')
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->whereNotIn('invoices.status', ['Lunas', 'Terbayar', 'Dibatalkan', 'Draft'])
            ->whereBetween('invoices.issue_date', [$start, $end])
            ->select([
                'invoices.invoice_number',
                'invoices.issue_date',
                'invoices.due_date',
                'clients.company_name',
                'invoices.total_amount',
                'invoices.amount_paid',
                'invoices.status',
            ])
            ->orderBy('invoices.due_date')
            ->limit(300)
            ->get()
            ->map(function ($row): array {
                $age = $row->due_date ? now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($row->due_date)->startOfDay(), false) : null;
                return [
                    'invoice' => $row->invoice_number,
                    'klien' => $row->company_name,
                    'terbit' => $row->issue_date,
                    'jatuh_tempo' => $row->due_date,
                    'umur' => $age === null ? '—' : ($age < 0 ? abs($age) . ' hari terlambat' : $age . ' hari lagi'),
                    'sisa' => (float) $row->total_amount - (float) $row->amount_paid,
                    'status' => $row->status,
                ];
            })->all();

        return [
            'title' => 'Laporan Piutang',
            'note' => 'Piutang berasal dari invoice yang belum lunas. Tidak ada tabel piutang terpisah agar saldo tidak ganda. Sisa = total invoice dikurangi pembayaran tercatat (kolom Terbayar). Invoice Draft tidak dihitung karena belum diterbitkan ke klien.',
            'columns' => [
                ['key' => 'invoice', 'label' => 'No. Invoice'],
                ['key' => 'klien', 'label' => 'Klien'],
                ['key' => 'terbit', 'label' => 'Terbit'],
                ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo'],
                ['key' => 'umur', 'label' => 'Umur'],
                ['key' => 'sisa', 'label' => 'Sisa Piutang', 'money' => true],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
        ];
    }

    private function expenses(string $start, string $end): array
    {
        $rows = DB::table('expenses')
            ->whereBetween('expense_date', [$start, $end])
            ->select([
                'expense_number', 'expense_date', 'category', 'description', 'recipient',
                'pic_name', 'amount', 'payment_method', 'obligation_status', 'status', 'payment_status',
            ])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'nomor' => $row->expense_number,
                'tanggal' => $row->expense_date,
                'kategori' => $row->category,
                'uraian' => $row->description,
                'penerima' => $row->recipient ?: '—',
                'penanggung_jawab' => $row->pic_name ?: '—',
                'nilai' => (float) $row->amount,
                'metode' => $row->payment_method ?: '—',
                'kewajiban' => $row->obligation_status ?: '—',
                'persetujuan' => $row->status,
                'pembayaran' => $row->payment_status ?: '—',
            ])->all();

        return [
            'title' => 'Laporan Pengeluaran Perusahaan',
            'note' => 'Status persetujuan terpisah dari status pembayaran. Pengeluaran Diutang tidak dihitung sebagai kas keluar; lihat Laporan Utang.',
            'columns' => [
                ['key' => 'nomor', 'label' => 'No. Pengeluaran'],
                ['key' => 'tanggal', 'label' => 'Tanggal'],
                ['key' => 'kategori', 'label' => 'Kategori'],
                ['key' => 'uraian', 'label' => 'Uraian'],
                ['key' => 'penerima', 'label' => 'Penerima/Vendor'],
                ['key' => 'penanggung_jawab', 'label' => 'Penanggung Jawab'],
                ['key' => 'nilai', 'label' => 'Nilai', 'money' => true],
                ['key' => 'metode', 'label' => 'Metode'],
                ['key' => 'kewajiban', 'label' => 'Kewajiban'],
                ['key' => 'persetujuan', 'label' => 'Persetujuan'],
                ['key' => 'pembayaran', 'label' => 'Pembayaran'],
            ],
            'rows' => $rows,
        ];
    }

    private function debts(string $start, string $end): array
    {
        $money = DB::table('money_debts')
            ->whereBetween('transaction_date', [$start, $end])
            ->get()
            ->map(fn ($row): array => [
                'jenis' => 'Utang Uang',
                'nomor' => $row->debt_number,
                'pihak' => $row->creditor,
                'tanggal' => $row->transaction_date,
                'jatuh_tempo' => $row->due_date,
                'nilai' => (float) $row->principal,
                'dibayar' => (float) $row->paid_amount,
                'sisa' => (float) $row->remaining_amount,
                'status' => $row->status,
            ]);

        $goods = DB::table('goods_debts')
            ->whereBetween('received_date', [$start, $end])
            ->get()
            ->map(fn ($row): array => [
                'jenis' => 'Utang Barang',
                'nomor' => $row->debt_number,
                'pihak' => $row->supplier . ' · ' . $row->item_name,
                'tanggal' => $row->received_date,
                'jatuh_tempo' => $row->due_date,
                'nilai' => (float) $row->total_value,
                'dibayar' => (float) $row->paid_amount,
                'sisa' => (float) $row->remaining_amount,
                'status' => $row->payment_status,
            ]);

        $rows = $money->concat($goods)->sortByDesc('tanggal')->take(300)->values()->all();

        return [
            'title' => 'Laporan Utang Uang & Utang Barang',
            'note' => 'Utang barang diterima tetapi belum dibayar dicatat sebagai kewajiban, bukan pengeluaran tunai. Setiap cicilan tersimpan pada tabel pembayaran terpisah.',
            'columns' => [
                ['key' => 'jenis', 'label' => 'Jenis'],
                ['key' => 'nomor', 'label' => 'No. Utang'],
                ['key' => 'pihak', 'label' => 'Kreditur/Pemasok'],
                ['key' => 'tanggal', 'label' => 'Tanggal'],
                ['key' => 'jatuh_tempo', 'label' => 'Jatuh Tempo'],
                ['key' => 'nilai', 'label' => 'Nilai', 'money' => true],
                ['key' => 'dibayar', 'label' => 'Dibayar', 'money' => true],
                ['key' => 'sisa', 'label' => 'Sisa', 'money' => true],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
        ];
    }

    private function payrolls(string $start, string $end): array
    {
        $rows = DB::table('payrolls')
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->whereBetween('payrolls.payroll_period', [substr($start, 0, 7), substr($end, 0, 7)])
            ->select([
                'payrolls.payroll_period', 'employees.name', 'payrolls.basic_salary',
                'payrolls.allowance', 'payrolls.deduction', 'payrolls.net_salary',
                'payrolls.status', 'payrolls.paid_at',
            ])
            ->orderByDesc('payrolls.payroll_period')
            ->orderBy('employees.name')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'periode' => $row->payroll_period,
                'karyawan' => $row->name,
                'pokok' => (float) $row->basic_salary,
                'tunjangan' => (float) $row->allowance,
                'potongan' => (float) $row->deduction,
                'bersih' => (float) $row->net_salary,
                'status' => $row->status,
                'dibayar' => $row->paid_at ?: '—',
            ])->all();

        return [
            'title' => 'Laporan Penggajian',
            'note' => 'Status Disetujui bukan bukti gaji sudah dibayar. Rincian komponen tunjangan/insentif per alasan belum tersedia karena masih menjadi pekerjaan Tim 1.',
            'columns' => [
                ['key' => 'periode', 'label' => 'Periode'],
                ['key' => 'karyawan', 'label' => 'Karyawan'],
                ['key' => 'pokok', 'label' => 'Gaji Pokok', 'money' => true],
                ['key' => 'tunjangan', 'label' => 'Tunjangan', 'money' => true],
                ['key' => 'potongan', 'label' => 'Potongan', 'money' => true],
                ['key' => 'bersih', 'label' => 'Gaji Bersih', 'money' => true],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'dibayar', 'label' => 'Tanggal Dibayar'],
            ],
            'rows' => $rows,
        ];
    }

    private function employees(string $start, string $end): array
    {
        $rows = DB::table('employees')
            ->leftJoin('attendances', function ($join) use ($start, $end): void {
                $join->on('attendances.employee_id', '=', 'employees.id')
                    ->whereBetween('attendances.attendance_date', [$start, $end]);
            })
            ->leftJoin('activities', function ($join) use ($start, $end): void {
                $join->on('activities.employee_id', '=', 'employees.id')
                    ->whereBetween('activities.activity_date', [$start, $end]);
            })
            ->select([
                'employees.name',
                'employees.department',
                'employees.position',
                DB::raw("SUM(CASE WHEN attendances.status = 'Hadir' THEN 1 ELSE 0 END) as hadir"),
                DB::raw("SUM(CASE WHEN attendances.status IN ('Izin','Sakit') THEN 1 ELSE 0 END) as izin_sakit"),
                DB::raw("SUM(CASE WHEN attendances.status = 'Alpha' THEN 1 ELSE 0 END) as alpha"),
                DB::raw('COUNT(DISTINCT activities.id) as aktivitas'),
                DB::raw('COALESCE(ROUND(AVG(activities.progress), 1), 0) as rata_progres'),
            ])
            ->groupBy('employees.id', 'employees.name', 'employees.department', 'employees.position')
            ->orderBy('employees.name')
            ->limit(300)
            ->get()
            ->map(fn ($row): array => [
                'karyawan' => $row->name,
                'departemen' => $row->department ?: '—',
                'jabatan' => $row->position ?: '—',
                'hadir' => (int) $row->hadir,
                'izin_sakit' => (int) $row->izin_sakit,
                'alpha' => (int) $row->alpha,
                'aktivitas' => (int) $row->aktivitas,
                'rata_progres' => (float) $row->rata_progres . '%',
            ])->all();

        return [
            'title' => 'Laporan Karyawan, Absensi & Aktivitas',
            'note' => 'Angka kehadiran dihitung dari tanggal absensi pada periode. Foto dan koordinat kunjungan belum tersedia karena masih menjadi pekerjaan Tim 1.',
            'columns' => [
                ['key' => 'karyawan', 'label' => 'Karyawan'],
                ['key' => 'departemen', 'label' => 'Departemen'],
                ['key' => 'jabatan', 'label' => 'Jabatan'],
                ['key' => 'hadir', 'label' => 'Hadir'],
                ['key' => 'izin_sakit', 'label' => 'Izin/Sakit'],
                ['key' => 'alpha', 'label' => 'Alpha'],
                ['key' => 'aktivitas', 'label' => 'Aktivitas'],
                ['key' => 'rata_progres', 'label' => 'Rata-rata Progres'],
            ],
            'rows' => $rows,
        ];
    }

    private function partners(): array
    {
        return [
            'title' => 'Laporan Mitra Kerja Sama',
            'note' => 'Menu dan tabel Mitra Kerja Sama belum tersedia pada repositori ini (pekerjaan Tim 2). Katalog otorisasi Tim 4 sudah menyiapkan slug "partners"; laporan ini akan otomatis terisi setelah modul tersebut ditambahkan.',
            'columns' => [
                ['key' => 'nama', 'label' => 'Nama Mitra'],
                ['key' => 'bidang', 'label' => 'Bidang Kerja Sama'],
                ['key' => 'pic', 'label' => 'PIC Internal'],
                ['key' => 'periode', 'label' => 'Periode'],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => [],
        ];
    }
}