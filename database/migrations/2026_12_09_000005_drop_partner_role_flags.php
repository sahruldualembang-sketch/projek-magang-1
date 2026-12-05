<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus penanda peran ganda pada Mitra Kerja Sama:
 * `partners.is_vendor` dan `partners.is_creditor`.
 *
 * Kedua kolom tidak pernah dibaca oleh kode mana pun: tidak dipakai untuk
 * filter, tidak tampil di daftar/detail, dan tidak mengubah relasi transaksi.
 * Relasi pemasok dan utang sudah ditangani lewat dropdown
 * "Mitra/Vendor terkait" (pembayaran, pengeluaran) dan
 * "Mitra Kerja Sama terkait" (utang) yang menunjuk `partners.id` langsung.
 *
 * Karena itu penghapusan tidak mengubah data atau angka apa pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->dropColumn(['is_vendor', 'is_creditor']);
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->boolean('is_vendor')->default(false);
            $table->boolean('is_creditor')->default(false);
        });
    }
};
