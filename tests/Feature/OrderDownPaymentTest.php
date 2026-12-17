<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderDownPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new DemoDataSeeder())->run();
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin Uji DP',
            'email' => 'admin-dp-test@test.local',
            'password' => bcrypt('rahasia12345'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    public function test_order_with_dp_automatically_creates_invoice_and_dp_payment(): void
    {
        $clientId = DB::table('clients')->value('id');
        $this->actingAs($this->admin());

        $response = $this->post('/modul/orders', [
            'client_id' => $clientId,
            'order_date' => '2026-12-16',
            'status' => 'Pesanan Baru',
            'payment_scheme' => 'Cash',
            'payment_method' => 'QRIS',
            'payment_terms' => 'DP 500rb tunai, sisa saat serah terima',
            'dp_amount' => 500000,
            'items' => [
                [
                    'product_name' => 'Pembuatan Aplikasi',
                    'item_type' => 'Jasa',
                    'unit' => 'Paket',
                    'quantity' => 1,
                    'unit_price' => 2000000,
                    'discount' => 0,
                ],
            ],
        ]);

        $response->assertRedirect('/modul/orders');

        $order = DB::table('orders')->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame('Tunai', $order->payment_scheme);
        $this->assertSame('QRIS', $order->payment_method);
        $this->assertEquals(2000000.0, (float) $order->total_amount);

        $invoice = DB::table('invoices')->where('order_id', $order->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals(2000000.0, (float) $invoice->total_amount);
        $this->assertEquals(500000.0, (float) $invoice->amount_paid);
        $this->assertSame('Sebagian Dibayar', $invoice->status);

        $payment = DB::table('payments')->where('invoice_id', $invoice->id)->first();
        $this->assertNotNull($payment);
        $this->assertEquals(500000.0, (float) $payment->amount);
        $this->assertSame('DP', $payment->payment_type);
        $this->assertSame('QRIS', $payment->payment_method);
    }

    public function test_order_without_dp_still_auto_creates_invoice_unless_penawaran(): void
    {
        $clientId = DB::table('clients')->value('id');
        $this->actingAs($this->admin());

        $beforeInvoices = DB::table('invoices')->count();

        // Penawaran tanpa DP tidak membuat invoice otomatis
        $this->post('/modul/orders', [
            'client_id' => $clientId,
            'order_date' => '2026-12-16',
            'status' => 'Penawaran',
            'payment_scheme' => 'Tunai',
            'items' => [
                [
                    'product_name' => 'Penawaran Website',
                    'item_type' => 'Jasa',
                    'unit' => 'Paket',
                    'quantity' => 1,
                    'unit_price' => 1500000,
                    'discount' => 0,
                ],
            ],
        ])->assertRedirect('/modul/orders');

        $this->assertSame($beforeInvoices, DB::table('invoices')->count());

        // Pesanan Baru tanpa DP tetap otomatis membuat invoice Draft
        $this->post('/modul/orders', [
            'client_id' => $clientId,
            'order_date' => '2026-12-16',
            'status' => 'Pesanan Baru',
            'payment_scheme' => 'Tunai',
            'items' => [
                [
                    'product_name' => 'Pembuatan Website',
                    'item_type' => 'Jasa',
                    'unit' => 'Paket',
                    'quantity' => 1,
                    'unit_price' => 1500000,
                    'discount' => 0,
                ],
            ],
        ])->assertRedirect('/modul/orders');

        $this->assertSame($beforeInvoices + 1, DB::table('invoices')->count());
        $order = DB::table('orders')->latest('id')->first();
        $invoice = DB::table('invoices')->where('order_id', $order->id)->first();
        $this->assertNotNull($invoice);
        $this->assertSame('Draft', $invoice->status);
        $this->assertEquals(0.0, (float) $invoice->amount_paid);
    }

    public function test_dp_exceeding_order_total_is_rejected(): void
    {
        $clientId = DB::table('clients')->value('id');
        $this->actingAs($this->admin());

        $response = $this->post('/modul/orders', [
            'client_id' => $clientId,
            'order_date' => '2026-12-16',
            'status' => 'Pesanan Baru',
            'dp_amount' => 3000000,
            'dp_payment_method' => 'Transfer',
            'items' => [
                [
                    'product_name' => 'Pembuatan Aplikasi',
                    'item_type' => 'Jasa',
                    'unit' => 'Paket',
                    'quantity' => 1,
                    'unit_price' => 2000000,
                    'discount' => 0,
                ],
            ],
        ]);

        $response->assertSessionHasErrors('dp_amount');
    }

    public function test_updating_penawaran_to_disetujui_automatically_creates_invoice(): void
    {
        $clientId = DB::table('clients')->value('id');
        $this->actingAs($this->admin());

        $this->post('/modul/orders', [
            'client_id' => $clientId,
            'order_date' => '2026-12-16',
            'status' => 'Penawaran',
            'payment_scheme' => 'Tunai',
            'items' => [
                [
                    'product_name' => 'Penawaran Sistem',
                    'item_type' => 'Jasa',
                    'unit' => 'Paket',
                    'quantity' => 1,
                    'unit_price' => 3000000,
                    'discount' => 0,
                ],
            ],
        ])->assertRedirect('/modul/orders');

        $order = DB::table('orders')->latest('id')->first();
        $this->assertNull(DB::table('invoices')->where('order_id', $order->id)->first());

        $this->put("/modul/orders/{$order->id}", [
            'client_id' => $clientId,
            'order_date' => '2026-12-16',
            'status' => 'Disetujui',
            'payment_scheme' => 'Tunai',
            'items' => [
                [
                    'product_name' => 'Penawaran Sistem',
                    'item_type' => 'Jasa',
                    'unit' => 'Paket',
                    'quantity' => 1,
                    'unit_price' => 3000000,
                    'discount' => 0,
                ],
            ],
        ])->assertRedirect('/modul/orders');

        $invoice = DB::table('invoices')->where('order_id', $order->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals(3000000.0, (float) $invoice->total_amount);
    }
}
