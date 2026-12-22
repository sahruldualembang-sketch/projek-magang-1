<?php

use App\Support\CodePrefixes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        $orders = DB::table('orders')
            ->select('id', 'order_number', 'order_date', 'created_at')
            ->orderByRaw('COALESCE(order_date, created_at) ASC')
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        $prefix = CodePrefixes::prefix('orders') ?: 'ORD';
        $pattern = '/^' . preg_quote($prefix, '/') . '-(\d{8})-(\d+)$/i';

        $usedSeqByDate = [];
        $needsUpdate = [];

        foreach ($orders as $order) {
            $date = ! empty($order->order_date)
                ? Carbon::parse($order->order_date)
                : (! empty($order->created_at) ? Carbon::parse($order->created_at) : now());
            $ymd = $date->format('Ymd');
            $usedSeqByDate[$ymd] ??= [];

            $number = (string) $order->order_number;
            if (preg_match($pattern, $number, $m) && $m[1] === $ymd) {
                $usedSeqByDate[$ymd][(int) $m[2]] = true;
            } else {
                $needsUpdate[] = ['row' => $order, 'ymd' => $ymd];
            }
        }

        foreach ($needsUpdate as $item) {
            $order = $item['row'];
            $ymd = $item['ymd'];

            $maxSeq = empty($usedSeqByDate[$ymd]) ? 0 : max(array_keys($usedSeqByDate[$ymd]));
            $seq = $maxSeq + 1;
            while (isset($usedSeqByDate[$ymd][$seq])) {
                $seq++;
            }

            $usedSeqByDate[$ymd][$seq] = true;
            $newNumber = $prefix . '-' . $ymd . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);

            DB::table('orders')
                ->where('id', $order->id)
                ->update([
                    'order_number' => $newNumber,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Penomoran yang sudah dinormalisasi tidak dikembalikan ke format lama.
    }
};
