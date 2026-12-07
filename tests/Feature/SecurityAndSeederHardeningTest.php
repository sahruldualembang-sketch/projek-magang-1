<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MenuAccess;
use Carbon\Carbon;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityAndSeederHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, ?int $employeeId = null): User
    {
        static $seq = 0;
        $seq++;

        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)) . " {$seq}",
            'email' => "{$role}-hardening-{$seq}@example.test",
            'password' => 'LongPassphrase!2026',
            'role' => $role,
            'employee_id' => $employeeId,
            'is_active' => true,
        ]);
    }

    private function makeEmployee(string $name): int
    {
        return DB::table('employees')->insertGetId([
            'employee_code' => 'KRY-SEC-' . uniqid(),
            'name' => $name,
            'employment_status' => 'Tetap',
            'base_salary' => 5000000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_audit_history_enforces_menu_access_and_staff_ownership(): void
    {
        $empA = $this->makeEmployee('Staff Satu');
        $empB = $this->makeEmployee('Staff Dua');

        $admin = $this->makeUser('super_admin');
        $staffA = $this->makeUser('staff', $empA);
        $finance = $this->makeUser('finance');

        $payrollOwn = DB::table('payrolls')->insertGetId([
            'employee_id' => $empA,
            'payroll_period' => '2026-12',
            'basic_salary' => 5000000,
            'net_salary' => 5000000,
            'status' => 'Draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payrollOther = DB::table('payrolls')->insertGetId([
            'employee_id' => $empB,
            'payroll_period' => '2026-12',
            'basic_salary' => 7000000,
            'net_salary' => 7000000,
            'status' => 'Draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $expenseId = DB::table('expenses')->insertGetId([
            'expense_number' => 'EXP-SEC-01',
            'expense_date' => '2026-12-01',
            'category' => 'Operasional',
            'description' => 'Biaya sensitif',
            'amount' => 1500000,
            'status' => 'Draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $visitOwn = DB::table('activity_reports')->insertGetId([
            'user_id' => $staffA->id,
            'employee_id' => $empA,
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-01',
            'title' => 'Kunjungan Sendiri',
            'visited_name' => 'Pak Andi',
            'company_name' => 'PT Sendiri',
            'status' => 'Draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $visitOther = DB::table('activity_reports')->insertGetId([
            'user_id' => $admin->id,
            'employee_id' => $empB,
            'report_type' => 'kunjungan',
            'report_date' => '2026-12-01',
            'title' => 'Kunjungan Orang Lain',
            'visited_name' => 'Bu Sari',
            'company_name' => 'PT Lain',
            'status' => 'Draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-AUD-1',
            'company_name' => 'PT Klien Audit',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-AUD-1',
            'client_id' => $clientId,
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-15',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'total_amount' => 500000,
            'amount_paid' => 0,
            'status' => 'Draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Staff ditolak untuk modul yang bukan haknya atau milik karyawan lain
        $this->actingAs($staffA)->get(route('audit.show', ['payrolls', $payrollOther]))->assertForbidden();
        $this->actingAs($staffA)->get(route('audit.show', ['expenses', $expenseId]))->assertForbidden();
        $this->actingAs($staffA)->get(route('audit.show', ['users', $admin->id]))->assertForbidden();
        $this->actingAs($staffA)->get(route('audit.show', ['activity_reports', $visitOther]))->assertForbidden();

        // Staff diizinkan untuk datanya sendiri
        $this->actingAs($staffA)->get(route('audit.show', ['activity_reports', $visitOwn]))->assertOk();
        $this->actingAs($staffA)->get(route('audit.show', ['payrolls', $payrollOwn]))->assertOk();

        // Finance awalnya boleh lihat riwayat invoice, tetapi saat menu:invoices dicabut menjadi 403
        $this->actingAs($finance)->get(route('audit.show', ['invoices', $invoiceId]))->assertOk();
        $withoutInvoices = array_values(array_diff(MenuAccess::permissions($finance), ['menu:invoices']));
        MenuAccess::sync($finance, $withoutInvoices, $admin->id);
        $this->actingAs($finance->fresh())->get(route('audit.show', ['invoices', $invoiceId]))->assertForbidden();

        // Super Admin tetap dapat mengakses semua modul
        $this->actingAs($admin)->get(route('audit.show', ['users', $staffA->id]))->assertOk();
        $this->actingAs($admin)->get(route('audit.show', ['expenses', $expenseId]))->assertOk();
    }

    public function test_attachments_respect_menu_access_and_validate_parent_record(): void
    {
        Storage::fake('local');

        $admin = $this->makeUser('super_admin');
        $ops = $this->makeUser('operations');
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-ATT-1',
            'company_name' => 'PT Klien Lampiran',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $contractId = DB::table('contracts')->insertGetId([
            'contract_number' => 'KTR-ATT-01',
            'client_id' => $clientId,
            'title' => 'Kontrak Lampiran',
            'start_date' => '2026-12-01',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Unggah ke ID induk yang tidak ada harus 404
        $missingFile = UploadedFile::fake()->create('orphan.pdf', 50, 'application/pdf');
        $this->actingAs($ops)->post(route('attachments.store', ['contracts', 999999]), [
            'file' => $missingFile,
        ])->assertNotFound();

        // Ops memiliki akses kontrak -> bisa unggah & unduh
        $file = UploadedFile::fake()->create('kontrak.pdf', 50, 'application/pdf');
        $this->actingAs($ops)->post(route('attachments.store', ['contracts', $contractId]), [
            'file' => $file,
            'category' => 'Kontrak',
        ])->assertRedirect();

        $attachment = DB::table('attachments')->where('attachable_type', 'contracts')->where('attachable_id', $contractId)->first();
        $this->assertNotNull($attachment);
        $this->actingAs($ops)->get(route('attachments.download', $attachment->id))->assertOk();

        // Cabut menu:contracts dari akun ops -> upload, download, dan delete harus 403
        $revoked = array_values(array_filter(
            MenuAccess::permissions($ops),
            fn (string $p): bool => $p !== 'menu:contracts' && ! str_starts_with($p, 'action:contracts.')
        ));
        MenuAccess::sync($ops, $revoked, $admin->id);
        $opsFresh = $ops->fresh();

        $this->actingAs($opsFresh)->post(route('attachments.store', ['contracts', $contractId]), [
            'file' => UploadedFile::fake()->create('baru.pdf', 50, 'application/pdf'),
        ])->assertForbidden();
        $this->actingAs($opsFresh)->get(route('attachments.download', $attachment->id))->assertForbidden();
        $this->actingAs($opsFresh)->delete(route('attachments.destroy', $attachment->id))->assertForbidden();
    }

    public function test_invoice_from_order_requires_post_and_create_permission(): void
    {
        $admin = $this->makeUser('super_admin');
        $finance = $this->makeUser('finance');
        $clientId = DB::table('clients')->insertGetId([
            'client_code' => 'CL-POST-1',
            'company_name' => 'PT Klien POST',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'order_number' => 'ORD-POST-01',
            'client_id' => $clientId,
            'order_date' => '2026-12-01',
            'description' => 'Pesanan POST',
            'quantity' => 1,
            'unit_price' => 1000000,
            'total_amount' => 1000000,
            'status' => 'Disetujui',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // GET ditolak (405 Method Not Allowed) dan tidak membuat invoice
        $this->actingAs($finance)->get('/modul/invoices/dari-pesanan/' . $orderId)->assertStatus(405);
        $this->assertDatabaseCount('invoices', 0);

        // User punya menu:invoices tapi dicabut action:invoices.create -> 403
        $withoutCreate = array_values(array_diff(MenuAccess::permissions($finance), ['action:invoices.create']));
        MenuAccess::sync($finance, $withoutCreate, $admin->id);
        $this->actingAs($finance->fresh())->post(route('invoices.from-order', $orderId))->assertForbidden();
        $this->assertDatabaseCount('invoices', 0);

        // Super Admin / user berhak via POST -> berhasil
        $this->actingAs($admin)->post(route('invoices.from-order', $orderId))
            ->assertRedirect(route('modules.index', 'invoices'));
        $this->assertDatabaseHas('invoices', ['order_id' => $orderId]);
    }

    public function test_demo_seeder_does_not_duplicate_records_when_run_on_different_days(): void
    {
        try {
            Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0));
            $this->seed(DemoDataSeeder::class);

            $visitsDay1 = DB::table('activity_reports')->count();
            $schedulesDay1 = DB::table('employee_work_schedules')->count();
            $debtPaymentsDay1 = DB::table('debt_payments')->count();

            Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0));
            $this->seed(DemoDataSeeder::class);

            $this->assertSame($visitsDay1, DB::table('activity_reports')->count());
            $this->assertSame($schedulesDay1, DB::table('employee_work_schedules')->count());
            $this->assertSame($debtPaymentsDay1, DB::table('debt_payments')->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_deactivated_user_is_logged_out_immediately_on_next_request(): void
    {
        $user = $this->makeUser('operations');

        $this->actingAs($user)->get('/')->assertOk();

        DB::table('users')->where('id', $user->id)->update(['is_active' => false]);

        $response = $this->actingAs($user->fresh())->get('/');

        $response->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_password_change_regenerates_session_and_rotates_remember_token(): void
    {
        $user = $this->makeUser('finance');
        $user->forceFill([
            'password' => 'OldPassphrase!2026',
            'remember_token' => 'old-remember-token-123',
        ])->save();

        $this->actingAs($user)->get(route('profile.password.edit'))->assertOk();
        $sessionBefore = session()->getId();

        $this->actingAs($user)->put(route('profile.password.update'), [
            'current_password' => 'OldPassphrase!2026',
            'password' => 'NewPassphrase!2026',
            'password_confirmation' => 'NewPassphrase!2026',
        ])->assertRedirect(route('profile.password.edit'));

        $sessionAfter = session()->getId();
        $user->refresh();

        $this->assertNotSame($sessionBefore, $sessionAfter);
        $this->assertNotSame('old-remember-token-123', $user->remember_token);
        $this->assertNotEmpty($user->remember_token);
    }

    public function test_security_headers_are_attached_to_web_responses(): void
    {
        $guestResponse = $this->get(route('login'));
        $guestResponse->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $admin = $this->makeUser('super_admin');
        $authResponse = $this->actingAs($admin)->get('/');
        $authResponse->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
