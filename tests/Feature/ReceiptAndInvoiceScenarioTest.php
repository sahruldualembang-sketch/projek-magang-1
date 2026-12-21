<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\IndonesianFormat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReceiptAndInvoiceScenarioTest extends TestCase
{
    use RefreshDatabase;

    private function finance(): User
    {
        return User::create([
            'name' => 'Finance LJI',
            'email' => 'finance-receipt@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'finance',
            'is_active' => true,
        ]);
    }

    public function test_indonesian_format_helpers(): void
    {
        $this->assertSame('09 Desember 2026', IndonesianFormat::tanggal('2026-12-09'));
        $this->assertSame('Enam Juta Rupiah', IndonesianFormat::terbilangRupiah(6_000_000));
        $this->assertSame('Tiga Juta Rupiah', IndonesianFormat::terbilangRupiah(3_000_000));
        $this->assertSame(
            'Dua Puluh Lima Juta Lima Ratus Tiga Puluh Ribu Rupiah',
            IndonesianFormat::terbilangRupiah(25_530_000)
        );
        $this->assertSame('005/KWI/PT-LJI/XII/2026', IndonesianFormat::receiptNumber((object) [
            'id' => 5,
            'payment_date' => '2026-12-11',
        ]));
    }

    public function test_scenario_ibu_mita_m_sistem_esbest_3jt_lunas_and_kwitansi(): void
    {
        $finance = $this->finance();
        $this->actingAs($finance);

        $this->post('/modul/clients', [
            'company_name' => 'Ibu Mita M',
            'contact_name' => 'Ibu Mita M',
            'address' => 'Makale, Tana Toraja',
            'status' => 'Aktif',
        ])->assertRedirect('/modul/clients');

        $clientId = (int) DB::table('clients')->where('company_name', 'Ibu Mita M')->value('id');
        $this->assertGreaterThan(0, $clientId);

        $this->post('/modul/orders', [
            'order_number' => 'ORD-MITA-001',
            'client_id' => $clientId,
            'order_date' => '2026-12-11',
            'status' => 'Disetujui',
            'payment_scheme' => 'Tunai',
            'items' => [
                [
                    'product_name' => 'Sistem Esbest',
                    'item_type' => 'Produk',
                    'quantity' => 1,
                    'unit_price' => 3_000_000,
                    'discount' => 0,
                ],
            ],
        ])->assertRedirect('/modul/orders');

        $orderId = (int) DB::table('orders')->where('order_number', 'ORD-MITA-001')->value('id');
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'total_amount' => 3_000_000,
        ]);

        $this->post(route('invoices.from-order', $orderId))->assertRedirect();
        $invoice = DB::table('invoices')->where('order_id', $orderId)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals(3_000_000.0, (float) $invoice->total_amount);

        $this->post('/modul/payments', [
            'payment_number' => 'PAY-MITA-001',
            'invoice_id' => $invoice->id,
            'payment_date' => '2026-12-11',
            'amount' => 3_000_000,
            'payment_type' => 'Pelunasan',
            'payment_method' => 'Transfer',
            'reference' => 'TRF-ESBEST-01',
        ])->assertRedirect('/modul/payments');

        $invoice = DB::table('invoices')->where('id', $invoice->id)->first();
        $this->assertSame('Lunas', $invoice->status);
        $this->assertEquals(3_000_000.0, (float) $invoice->amount_paid);

        $payment = DB::table('payments')->where('invoice_id', $invoice->id)->first();
        $this->assertNotNull($payment);

        $this->get(route('invoices.print', $invoice->id))
            ->assertOk()
            ->assertSee('assets/logo.webp', false)
            ->assertSee('PT LINY JAYA INFORMATIKA')
            ->assertSee('Software Solution for a Better Future')
            ->assertDontSee('Faktur Penjualan')
            ->assertSee('Ibu Mita M')
            ->assertSee('Sistem Esbest')
            ->assertSee('Rp 3.000.000')
            ->assertSee('LUNAS');

        $this->get(route('payments.receipt', $payment->id))
            ->assertOk()
            ->assertSee('assets/logo.webp', false)
            ->assertSee('KWITANSI PEMBAYARAN')
            ->assertSee('Ibu Mita M')
            ->assertSee('Rp 3.000.000,-')
            ->assertSee('Tiga Juta Rupiah')
            ->assertSee($invoice->invoice_number)
            ->assertSee('Sistem Esbest')
            ->assertSee('1234 5678 90')
            ->assertSee('Status Pembayaran: LUNAS');
    }

    public function test_scenario_ibu_mita_multi_item_8jt_bayar_6jt_sisa_2jt_print_invoice_and_kwitansi(): void
    {
        $finance = $this->finance();
        $this->actingAs($finance);

        $this->post('/modul/clients', [
            'company_name' => 'Ibu Mita',
            'contact_name' => 'Ibu Mita',
            'address' => 'Rantepao, Tana Toraja',
            'status' => 'Aktif',
        ])->assertRedirect('/modul/clients');

        $clientId = (int) DB::table('clients')->where('company_name', 'Ibu Mita')->value('id');

        $this->post('/modul/orders', [
            'order_number' => 'ORD-MITA-002',
            'client_id' => $clientId,
            'order_date' => '2026-12-11',
            'status' => 'Diproses',
            'payment_scheme' => 'Kredit',
            'payment_terms' => '2x Termin',
            'items' => [
                [
                    'product_name' => 'Sistem Konveksi',
                    'item_type' => 'Produk',
                    'quantity' => 1,
                    'unit_price' => 3_000_000,
                    'discount' => 0,
                ],
                [
                    'product_name' => 'Web Ecommerce',
                    'item_type' => 'Produk',
                    'quantity' => 1,
                    'unit_price' => 5_000_000,
                    'discount' => 0,
                ],
            ],
        ])->assertRedirect('/modul/orders');

        $orderId = (int) DB::table('orders')->where('order_number', 'ORD-MITA-002')->value('id');
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'total_amount' => 8_000_000,
        ]);

        $this->post(route('invoices.from-order', $orderId))->assertRedirect();
        $invoice = DB::table('invoices')->where('order_id', $orderId)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals(8_000_000.0, (float) $invoice->total_amount);

        // Pemesan membayar 6 juta dari 8 juta -> sisa pembayaran 2 juta.
        $this->post('/modul/payments', [
            'payment_number' => 'PAY-MITA-002',
            'invoice_id' => $invoice->id,
            'payment_date' => '2026-12-11',
            'amount' => 6_000_000,
            'payment_type' => 'DP',
            'payment_method' => 'Transfer',
            'reference' => 'TRF-MITA-6JT',
        ])->assertRedirect('/modul/payments');

        $invoice = DB::table('invoices')->where('id', $invoice->id)->first();
        $this->assertSame('Sebagian Dibayar', $invoice->status);
        $this->assertEquals(6_000_000.0, (float) $invoice->amount_paid);

        $payment = DB::table('payments')->where('invoice_id', $invoice->id)->first();
        $this->assertNotNull($payment);

        // Dari Detail Invoice bisa print Invoice & Kwitansi pembayaran 6 juta.
        $this->get(route('invoices.detail', $invoice->id))
            ->assertOk()
            ->assertSee(route('invoices.print', $invoice->id), false)
            ->assertSee(route('payments.receipt', $payment->id), false)
            ->assertSee('Rp 8.000.000')
            ->assertSee('Rp 6.000.000')
            ->assertSee('Rp 2.000.000');

        // Print Invoice menunjukkan 2 item, total 8 jt, terbayar 6 jt, sisa 2 jt.
        $this->get(route('invoices.print', $invoice->id))
            ->assertOk()
            ->assertSee('Ibu Mita')
            ->assertSee('Sistem Konveksi')
            ->assertSee('Web Ecommerce')
            ->assertSee('Rp 8.000.000')
            ->assertSee('Rp 6.000.000')
            ->assertSee('Rp 2.000.000')
            ->assertSee(route('payments.receipt', $payment->id), false);

        // Print Kwitansi pembayaran 6 juta menunjukkan terbilang & sisa 2 juta.
        $this->get(route('payments.receipt', $payment->id))
            ->assertOk()
            ->assertSee('assets/logo.webp', false)
            ->assertSee('KWITANSI PEMBAYARAN')
            ->assertSee('Ibu Mita')
            ->assertSee('Rp 6.000.000,-')
            ->assertSee('Enam Juta Rupiah')
            ->assertSee('Sistem Konveksi, Web Ecommerce')
            ->assertSee('Sisa Pembayaran Rp 2.000.000');

        // Menu Kwitansi Pembayaran di sidebar & halaman daftar Kwitansi.
        $receiptNo = IndonesianFormat::receiptNumber($payment);
        $this->get(route('receipts.index'))
            ->assertOk()
            ->assertSee('Kwitansi Pembayaran')
            ->assertSee($receiptNo)
            ->assertSee('Ibu Mita')
            ->assertSee('Rp 6.000.000')
            ->assertSee('Sisa: Rp 2.000.000')
            ->assertSee(route('payments.receipt', $payment->id), false)
            ->assertSee(route('invoices.print', $invoice->id), false);

        // Pencarian berdasarkan nomor KWI- bekerja.
        $this->get(route('receipts.index', ['q' => $receiptNo]))
            ->assertOk()
            ->assertSee($receiptNo)
            ->assertSee('Ibu Mita');
    }

    public function test_staff_cannot_access_receipts_menu_or_print(): void
    {
        $finance = $this->finance();
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-2026-9901',
            'company_name' => 'Klien Tes',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-SEC-001',
            'client_id' => $clientId,
            'issue_date' => '2026-12-11',
            'subtotal' => 1_000_000,
            'tax_amount' => 0,
            'total_amount' => 1_000_000,
            'amount_paid' => 1_000_000,
            'status' => 'Lunas',
            'payment_scheme' => 'Tunai',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $paymentId = DB::table('payments')->insertGetId([
            'payment_number' => 'PAY-SEC-001',
            'invoice_id' => $invoiceId,
            'payment_date' => '2026-12-11',
            'amount' => 1_000_000,
            'payment_type' => 'Pelunasan',
            'payment_method' => 'Transfer',
            'recorded_by' => $finance->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $staff = User::create([
            'name' => 'Staff LJI',
            'email' => 'staff-receipt@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'is_active' => true,
        ]);

        $this->actingAs($staff)->get(route('receipts.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('payments.receipt', $paymentId))->assertForbidden();
    }
}
