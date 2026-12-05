<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Invoice harus menampilkan berapa DP (uang muka) yang sudah dibayar klien.
 *
 * Sumber angkanya adalah tabel `payments` dengan `payment_type = 'DP'`
 * (atau `is_dp = true`) — tidak ada angka rencana DP yang disimpan di
 * pesanan atau invoice.
 */
class InvoiceDownPaymentDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new DemoDataSeeder())->run();
    }

    private function admin(): User
    {
        return User::firstOrCreate(
            ['email' => 'admin-dp@test.local'],
            [
                'name' => 'Admin Uji DP',
                'password' => bcrypt('rahasia12345'),
                'role' => 'super_admin',
                'is_active' => true,
            ]
        );
    }

    /** Buat satu transaksi pembayaran pada invoice tertentu. */
    private function addPayment(int $invoiceId, float $amount, string $type, ?User $by = null): int
    {
        return DB::table('payments')->insertGetId([
            'payment_number' => 'UJI-DP-' . uniqid(),
            'invoice_id' => $invoiceId,
            'payment_date' => now()->toDateString(),
            'amount' => $amount,
            'payment_type' => $type,
            'payment_method' => 'Transfer',
            'is_dp' => $type === 'DP',
            'recorded_by' => ($by ?? $this->admin())->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_invoice_detail_menampilkan_dp_yang_sudah_dibayar(): void
    {
        $invoice = DB::table('invoices')->where('invoice_number', 'DEMO-INV-005/2026')->first();
        $this->assertNotNull($invoice);
        $total = (float) $invoice->total_amount; // 17.316.000

        // DP 30% lalu cicilan 10%.
        $this->addPayment($invoice->id, round($total * 0.3, 2), 'DP');
        $this->addPayment($invoice->id, round($total * 0.1, 2), 'Cicilan');

        $response = $this->actingAs($this->admin())
            ->get(route('invoices.detail', $invoice->id))
            ->assertOk();

        $html = $response->getContent();

        // Label DP harus ada dan nilainya = 30% dari total (5.194.800).
        $this->assertStringContainsString('DP (Uang Muka) Dibayar', $html);
        $this->assertStringContainsString('Rp 5.194.800', $html);
        $this->assertStringContainsString('30% dari total', $html);
        $this->assertStringContainsString('1 transaksi berjenis DP', $html);

        // Total pembayaran = DP + cicilan (40%).
        $this->assertStringContainsString('Rp 6.926.400', $html);
    }

    public function test_invoice_tanpa_dp_menampilkan_nol_dan_petunjuk(): void
    {
        $invoice = DB::table('invoices')->where('invoice_number', 'DEMO-INV-006/2026')->first();

        $html = $this->actingAs($this->admin())
            ->get(route('invoices.detail', $invoice->id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('DP (Uang Muka) Dibayar', $html);
        $this->assertStringContainsString('Rp 0', $html);
        $this->assertStringContainsString('Belum ada DP', $html);
        // Tidak boleh mengklaim ada transaksi DP.
        $this->assertStringNotContainsString('transaksi berjenis DP', $html);
    }

    public function test_dp_dihitung_dari_payments_bukan_kolom_invoice(): void
    {
        $invoice = DB::table('invoices')->where('invoice_number', 'DEMO-INV-007/2026')->first();

        // Kolom amount_paid di invoice sengaja diisi, tetapi belum ada uang
        // masuk yang tercatat di tabel payments.
        DB::table('invoices')->where('id', $invoice->id)->update(['amount_paid' => 5_000_000]);

        $html = $this->actingAs($this->admin())
            ->get(route('invoices.detail', $invoice->id))
            ->assertOk()
            ->getContent();

        // Yang dihitung hanya baris payments: DP tetap Rp 0.
        $this->assertStringContainsString('Belum ada DP', $html);
        $this->assertStringNotContainsString('Rp 5.000.000', $html);
    }

    public function test_cetak_invoice_memuat_baris_dp(): void
    {
        $invoice = DB::table('invoices')->where('invoice_number', 'DEMO-INV-005/2026')->first();
        $total = (float) $invoice->total_amount;
        $this->addPayment($invoice->id, round($total * 0.5, 2), 'DP');

        $html = $this->actingAs($this->admin())
            ->get(route('invoices.print', $invoice->id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('DP Diterima (50%)', $html);
        $this->assertStringContainsString('Rp 8.658.000', $html);
        $this->assertStringContainsString('Sudah Dibayar (termasuk DP)', $html);
    }

    public function test_cetak_invoice_tanpa_dp_tidak_memunculkan_baris_dp(): void
    {
        $invoice = DB::table('invoices')->where('invoice_number', 'DEMO-INV-006/2026')->first();

        $html = $this->actingAs($this->admin())
            ->get(route('invoices.print', $invoice->id))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('DP Diterima', $html);
        $this->assertStringNotContainsString('termasuk DP', $html);
        $this->assertStringContainsString('Sudah Dibayar', $html);
    }
}
