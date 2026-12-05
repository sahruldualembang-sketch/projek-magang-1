<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus angka rencana DP pada pesanan dan invoice:
 * `orders.dp_amount`, `orders.dp_percent`, dan `invoices.dp_amount`.
 *
 * Ketiga kolom hanya menyimpan rencana saat pesanan dibuat, tidak pernah
 * dipakai untuk perhitungan, validasi, atau laporan apa pun. DP yang benar
 * adalah uang yang benar-benar masuk, yaitu baris `payments` dengan
 * `payment_type = 'DP'`. Jumlah DP itu sekarang ditampilkan pada halaman
 * detail dan cetak invoice, dihitung dari tabel `payments`.
 *
 * Menyimpan dua angka DP (rencana vs realisasi) membuat user mengira angka
 * rencana memengaruhi sisa tagihan, padahal tidak. Karena itu rencananya
 * dihapus dan hanya realisasi yang dipakai.
 *
 * `payment_scheme` (Tunai/Kredit) dan `payment_terms` (teks bebas, mis.
 * "Net 30") TETAP ADA karena keduanya sah sebagai informasi kontrak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['dp_amount', 'dp_percent']);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn('dp_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->decimal('dp_amount', 15, 2)->default(0);
            $table->decimal('dp_percent', 5, 2)->default(0);
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->decimal('dp_amount', 15, 2)->default(0);
        });
    }
};
