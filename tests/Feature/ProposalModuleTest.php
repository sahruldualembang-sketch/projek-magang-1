<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProposalModuleTest extends TestCase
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
            'name' => 'Admin Proposal',
            'email' => 'admin-proposal@test.local',
            'password' => bcrypt('rahasia12345'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    public function test_proposal_lifecycle_pricing_versioning_duplicate_and_convert_to_order(): void
    {
        $this->actingAs($this->admin());

        $this->get('/modul/proposals')->assertOk()->assertSee('Draft Proposal')->assertSee('Proposal Fix');
        $this->get('/modul/proposals/buat')->assertOk()->assertSee('File Proposal');

        // 1. Create Draft Proposal with items, discount, and 11% PPN
        $this->post('/modul/proposals', [
            'proposal_type' => 'Draft Proposal',
            'title' => 'Sistem Informasi Daerah',
            'service_type' => 'Aplikasi Pemerintah Daerah',
            'prospect_name' => 'Diskominfo Kab. Uji',
            'client_contact' => 'Pak Andi · 08123456789',
            'proposal_date' => '2026-12-16',
            'status' => 'Draft',
            'background' => 'Latar belakang uji.',
            'discount_amount' => 1000000,
            'tax_rate' => 11,
            'items' => [
                [
                    'product_name' => 'Pengembangan Aplikasi',
                    'item_type' => 'Jasa',
                    'unit' => 'Paket',
                    'quantity' => 1,
                    'unit_price' => 11000000,
                    'discount' => 0,
                ],
            ],
        ])->assertRedirect();

        $proposal = DB::table('proposals')->latest('id')->first();
        $this->assertNotNull($proposal);
        $this->assertSame('Draft Proposal', $proposal->proposal_type);
        $this->assertEquals(11000000.0, (float) $proposal->subtotal);
        $this->assertEquals(1100000.0, (float) $proposal->tax_amount); // (11M - 1M) * 11%
        $this->assertEquals(11100000.0, (float) $proposal->total_amount);
        $this->assertSame(1, (int) $proposal->version);

        // 2. Update -> increments version to v2
        $this->put("/modul/proposals/{$proposal->id}", [
            'proposal_type' => 'Draft Proposal',
            'title' => 'Sistem Informasi Daerah Revisi',
            'service_type' => 'Aplikasi Pemerintah Daerah',
            'prospect_name' => 'Diskominfo Kab. Uji',
            'proposal_date' => '2026-12-16',
            'status' => 'Review',
            'discount_amount' => 1000000,
            'tax_rate' => 11,
            'items' => [
                [
                    'product_name' => 'Pengembangan Aplikasi',
                    'item_type' => 'Jasa',
                    'unit' => 'Paket',
                    'quantity' => 1,
                    'unit_price' => 11000000,
                    'discount' => 0,
                ],
            ],
        ])->assertRedirect(route('proposals.show', $proposal->id));

        $this->assertSame(2, (int) DB::table('proposals')->where('id', $proposal->id)->value('version'));
        $this->assertSame(2, DB::table('proposal_versions')->where('proposal_id', $proposal->id)->count());

        // 3. Approve, promote to Proposal Fix, and print
        $this->post(route('proposals.transition', $proposal->id), ['status' => 'Disetujui'])->assertRedirect();
        $this->post(route('proposals.promote', $proposal->id))->assertRedirect();
        $this->assertSame('Proposal Fix', DB::table('proposals')->where('id', $proposal->id)->value('proposal_type'));
        $this->get(route('proposals.print', $proposal->id))->assertOk()->assertSee('Sistem Informasi Daerah Revisi');

        // 4. Duplicate
        $this->post(route('proposals.duplicate', $proposal->id))->assertRedirect();
        $this->assertSame(2, DB::table('proposals')->count());

        // 5. Convert to Order
        $this->post(route('proposals.convert-order', $proposal->id))->assertRedirect();
        $updated = DB::table('proposals')->where('id', $proposal->id)->first();
        $this->assertNotNull($updated->converted_order_id);
        $this->assertSame('Menang', $updated->status);
        $this->assertDatabaseHas('orders', [
            'id' => $updated->converted_order_id,
            'total_amount' => 11100000.0,
        ]);

        // 6. Archive & restore
        $this->post(route('proposals.archive', $proposal->id))->assertRedirect();
        $this->assertTrue((bool) DB::table('proposals')->where('id', $proposal->id)->value('is_archived'));

        // 7. Audit logs recorded in central audit_logs table
        $this->assertDatabaseHas('audit_logs', ['module' => 'proposals', 'record_id' => $proposal->id, 'action' => 'created']);
        $this->assertDatabaseHas('audit_logs', ['module' => 'proposals', 'record_id' => $proposal->id, 'action' => 'converted_to_order']);
    }
}
