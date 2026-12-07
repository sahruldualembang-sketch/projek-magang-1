<?php

namespace App\Http\Controllers;

use App\Support\MenuAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FinanceDebtController extends Controller
{
    private const MODULES = [
        'money_debts' => [
            'table' => 'money_debts',
            'status' => 'status',
            'label' => 'Utang Uang',
            'foreign_key' => 'money_debt_id',
        ],
        'goods_debts' => [
            'table' => 'goods_debts',
            'status' => 'payment_status',
            'label' => 'Utang Barang',
            'foreign_key' => 'goods_debt_id',
        ],
    ];

    private function config(string $module): array
    {
        abort_unless(isset(self::MODULES[$module]), 404);
        $d = config("simlji.$module");
        abort_unless($d, 404);
        abort_unless(auth()->user()->hasRole(['finance', 'super_admin']), 403, 'Anda tidak berwenang mencatat pembayaran utang.');
        abort_unless(MenuAccess::allowsAction(auth()->user(), $module, 'pay'), 403, 'Anda tidak memiliki izin tindakan pembayaran utang pada menu ini.');

        return $d;
    }

    private function row(string $module, int $id): object
    {
        $row = DB::table(self::MODULES[$module]['table'])->where('id', $id)->first();
        abort_unless($row, 404);

        return $row;
    }

    public function createPayment(string $module, int $id)
    {
        $d = $this->config($module);
        $info = self::MODULES[$module];
        $row = $this->row($module, $id);
        abort_if((float) $row->remaining_amount <= 0, 409, 'Utang sudah lunas.');
        abort_if($row->{$info['status']} === 'Dibatalkan', 409, 'Utang dibatalkan tidak dapat dibayar.');

        return view('debts.payment', compact('module', 'd', 'row', 'info'));
    }

    public function storePayment(Request $request, string $module, int $id)
    {
        $this->config($module);
        $info = self::MODULES[$module];
        $row = $this->row($module, $id);
        $remaining = round((float) $row->remaining_amount, 2);

        abort_if($remaining <= 0, 409, 'Utang sudah lunas.');
        abort_if($row->{$info['status']} === 'Dibatalkan', 409, 'Utang dibatalkan tidak dapat dibayar.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:' . $remaining],
            'payment_date' => ['required', 'date'],
            'method' => ['required', 'in:Tunai,Transfer'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $path = null;
        if (isset($data['attachment']) && $data['attachment'] instanceof \Illuminate\Http\UploadedFile) {
            $path = $data['attachment']->store('debts', 'local');
        }

        $before = (array) $row;
        $paid = round((float) $row->paid_amount + (float) $data['amount'], 2);
        $rest = round($remaining - (float) $data['amount'], 2);
        $payment = [
            $info['foreign_key'] => $id,
            'amount' => (float) $data['amount'],
            'payment_date' => $data['payment_date'],
            'method' => $data['method'],
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'recorded_by' => auth()->id(),
            'file_path' => $path,
            'file_name' => $path ? $data['attachment']->getClientOriginalName() : null,
            'file_mime' => $path ? $data['attachment']->getMimeType() : null,
            'file_size' => $path ? $data['attachment']->getSize() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $update = [
            'paid_amount' => $paid,
            'remaining_amount' => $rest,
            $info['status'] => $rest <= 0 ? 'Lunas' : 'Dibayar Sebagian',
        ];
        $after = $update + [
            'last_payment' => [
                'amount' => $payment['amount'],
                'payment_date' => $payment['payment_date'],
                'method' => $payment['method'],
            ],
        ];

        DB::transaction(function () use ($info, $id, $payment, $update, $after, $before, $module, $rest, $row): void {
            DB::table('debt_payments')->insert($payment);
            DB::table($info['table'])->where('id', $id)->update($update + ['updated_at' => now()]);
            ModuleController::recalcCreditorDueAmount($row->creditor_id ?? null);
            DB::table('audit_logs')->insert([
                'user_id' => auth()->id(),
                'module' => $module,
                'action' => 'payment_recorded',
                'record_id' => $id,
                'before_data' => json_encode($before),
                'after_data' => json_encode($after),
                'ip_address' => request()->ip(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $expense = DB::table('expenses')
                ->where('debt_module', $module)
                ->where('debt_id', $id)
                ->first();

            if ($expense && $rest <= 0 && $expense->status !== 'Dibatalkan') {
                DB::table('expenses')->where('id', $expense->id)->update([
                    'status' => 'Dibayar',
                    'payment_status' => 'Dibayar',
                    'paid_at' => $payment['payment_date'],
                    'paid_by' => auth()->id(),
                    'payment_method' => $payment['method'],
                    'payment_reference' => $payment['reference'] ?? $expense->payment_reference,
                    'updated_at' => now(),
                ]);
                DB::table('audit_logs')->insert([
                    'user_id' => auth()->id(),
                    'module' => 'expenses',
                    'action' => 'paid_from_debt',
                    'record_id' => $expense->id,
                    'before_data' => json_encode([
                        'status' => $expense->status,
                        'payment_status' => $expense->payment_status,
                    ]),
                    'after_data' => json_encode([
                        'status' => 'Dibayar',
                        'payment_status' => 'Dibayar',
                        'debt_module' => $module,
                        'debt_id' => $id,
                    ]),
                    'ip_address' => request()->ip(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        // Halaman daftar utang lama sudah tidak ada; selalu kembali ke Pusat Utang
        // dengan filter jenis yang sesuai agar pengguna tidak kehilangan konteks.
        $redirectUrl = route('debts.index', ['jenis' => $module]);

        return redirect($redirectUrl)
            ->with('success', 'Pembayaran ' . strtolower($info['label']) . ' berhasil dicatat.');
    }

    public function downloadProof(int $payment)
    {
        abort_unless(auth()->user()->hasRole(['finance', 'super_admin']), 403, 'Anda tidak berwenang mengunduh bukti pembayaran.');
        $row = DB::table('debt_payments')->where('id', $payment)->first();
        abort_unless($row && $row->file_path && Storage::disk('local')->exists($row->file_path), 404);
        if (! ($row->money_debt_id || $row->goods_debt_id)) {
            abort(404);
        }
        $module = $row->money_debt_id ? 'money_debts' : 'goods_debts';
        abort_unless(MenuAccess::allowsAction(auth()->user(), $module, 'download'), 403, 'Anda tidak memiliki izin mengunduh bukti pembayaran utang.');

        return Storage::disk('local')->download($row->file_path, $row->file_name ?: basename($row->file_path));
    }
}
