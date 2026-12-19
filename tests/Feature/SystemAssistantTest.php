<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SystemAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_query_workflows_locations_and_live_database_records(): void
    {
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin.assistant@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-ASST-01',
            'company_name' => 'PT Uji Asisten',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('invoices')->insert([
            'invoice_number' => 'INV-2026-901',
            'client_id' => $clientId,
            'issue_date' => now()->toDateString(),
            'subtotal' => 2500000,
            'tax_amount' => 0,
            'total_amount' => 2500000,
            'amount_paid' => 500000,
            'payment_scheme' => 'Tunai',
            'status' => 'Sebagian Dibayar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Alur payroll bagaimana?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Penggajian']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Di mana pembayaran masuk?'])
            ->assertOk()
            ->assertJsonFragment(['label' => 'Buka Pembayaran Masuk']);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Cek INV-2026-901'])
            ->assertOk()
            ->assertJsonPath('answer', 'Invoice INV-2026-901 (PT Uji Asisten) berstatus Sebagian Dibayar.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Apakah PT Uji Asisten sudah lunas?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Klien PT Uji Asisten belum lunas: 1 dari 1 invoice masih ada sisa tagihan Rp 2.000.000.')
            ->assertJsonFragment(['label' => 'Detail INV-2026-901']);

        DB::table('expenses')->insert([
            'expense_number' => 'EXP-2026-901',
            'expense_date' => now()->year . '-10-12',
            'category' => 'Operasional',
            'description' => 'Listrik Oktober',
            'amount' => 750000,
            'status' => 'Dibayar',
            'payment_status' => 'Dibayar',
            'obligation_status' => 'Dibayar Langsung',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa pengeluaran bulan oktober?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Total pengeluaran diakui + gaji dibayar bulan Oktober ' . now()->year . ': Rp 750.000.');

        $this->actingAs($admin)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa pemasukan bulan oktober?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Pemasukan (penerimaan kas) bulan Oktober ' . now()->year . ': Rp 0.');
    }

    public function test_staff_cannot_query_unauthorized_financial_data_via_assistant(): void
    {
        $empId = DB::table('employees')->insertGetId([
            'employee_code' => 'KRY-ASST-01',
            'name' => 'Staff Uji',
            'employment_status' => 'Tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $staff = User::create([
            'name' => 'Staff Test',
            'email' => 'staff.assistant@example.test',
            'password' => 'LongPassphrase!2026',
            'role' => 'staff',
            'employee_id' => $empId,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->postJson(route('assistant.ask'), ['question' => 'Berapa invoice belum lunas?'])
            ->assertOk()
            ->assertJsonPath('answer', 'Akun Anda tidak memiliki izin akses untuk melihat Data Invoice.')
            ->assertJsonPath('links', []);
    }
}
