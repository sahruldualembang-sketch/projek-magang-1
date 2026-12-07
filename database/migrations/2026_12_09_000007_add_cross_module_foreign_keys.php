<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contracts', 'order_id')) {
            Schema::table('contracts', function (Blueprint $table): void {
                $table->foreignId('order_id')->nullable()->after('partner_id')
                    ->constrained('orders')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('activity_reports', 'client_id') || ! Schema::hasColumn('activity_reports', 'partner_id')) {
            Schema::table('activity_reports', function (Blueprint $table): void {
                if (! Schema::hasColumn('activity_reports', 'client_id')) {
                    $table->foreignId('client_id')->nullable()->after('activity_id')
                        ->constrained('clients')->nullOnDelete();
                }
                if (! Schema::hasColumn('activity_reports', 'partner_id')) {
                    $table->foreignId('partner_id')->nullable()->after('client_id')
                        ->constrained('partners')->nullOnDelete();
                }
            });
        }

        if (! Schema::hasColumn('assets', 'assigned_employee_id')) {
            Schema::table('assets', function (Blueprint $table): void {
                $table->foreignId('assigned_employee_id')->nullable()->after('assigned_to')
                    ->constrained('employees')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('partners', 'pic_employee_id')) {
            Schema::table('partners', function (Blueprint $table): void {
                $table->foreignId('pic_employee_id')->nullable()->after('internal_pic')
                    ->constrained('employees')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('expenses', 'pic_employee_id')) {
            Schema::table('expenses', function (Blueprint $table): void {
                $table->foreignId('pic_employee_id')->nullable()->after('pic_name')
                    ->constrained('employees')->nullOnDelete();
            });
        }

        foreach (['money_debts', 'goods_debts'] as $debtTable) {
            if (! Schema::hasColumn($debtTable, 'creditor_id') || ! Schema::hasColumn($debtTable, 'partner_id')) {
                Schema::table($debtTable, function (Blueprint $table) use ($debtTable): void {
                    if (! Schema::hasColumn($debtTable, 'creditor_id')) {
                        $table->foreignId('creditor_id')->nullable()->after('requested_by')
                            ->constrained('utang')->nullOnDelete();
                    }
                    if (! Schema::hasColumn($debtTable, 'partner_id')) {
                        $table->foreignId('partner_id')->nullable()->after('creditor_id')
                            ->constrained('partners')->nullOnDelete();
                    }
                });
            }
        }

        // Backfill relasi untuk baris lama yang namanya cocok persis.
        $employeesByName = DB::table('employees')->pluck('id', 'name');
        foreach ($employeesByName as $name => $empId) {
            DB::table('assets')->whereNull('assigned_employee_id')->where('assigned_to', $name)->update(['assigned_employee_id' => $empId]);
            DB::table('partners')->whereNull('pic_employee_id')->where('internal_pic', $name)->update(['pic_employee_id' => $empId]);
            DB::table('expenses')->whereNull('pic_employee_id')->where('pic_name', $name)->update(['pic_employee_id' => $empId]);
        }

        foreach (DB::table('clients')->pluck('id', 'company_name') as $company => $clientId) {
            DB::table('activity_reports')->whereNull('client_id')->where('company_name', $company)->update(['client_id' => $clientId]);
        }

        foreach (DB::table('partners')->pluck('id', 'name') as $partnerName => $partnerId) {
            DB::table('activity_reports')->whereNull('partner_id')->where('company_name', $partnerName)->update(['partner_id' => $partnerId]);
        }

        foreach (DB::table('utang')->pluck('id', 'name') as $creditorName => $creditorId) {
            DB::table('money_debts')->whereNull('creditor_id')->where('creditor', $creditorName)->update(['creditor_id' => $creditorId]);
            DB::table('goods_debts')->whereNull('creditor_id')->where('supplier', $creditorName)->update(['creditor_id' => $creditorId]);
        }
    }

    public function down(): void
    {
        foreach (['money_debts', 'goods_debts'] as $debtTable) {
            Schema::table($debtTable, function (Blueprint $table) use ($debtTable): void {
                if (Schema::hasColumn($debtTable, 'partner_id')) {
                    $table->dropForeign([$debtTable === 'money_debts' ? 'partner_id' : 'partner_id']);
                    $table->dropColumn('partner_id');
                }
                if (Schema::hasColumn($debtTable, 'creditor_id')) {
                    $table->dropForeign(['creditor_id']);
                    $table->dropColumn('creditor_id');
                }
            });
        }

        if (Schema::hasColumn('expenses', 'pic_employee_id')) {
            Schema::table('expenses', function (Blueprint $table): void {
                $table->dropForeign(['pic_employee_id']);
                $table->dropColumn('pic_employee_id');
            });
        }

        if (Schema::hasColumn('partners', 'pic_employee_id')) {
            Schema::table('partners', function (Blueprint $table): void {
                $table->dropForeign(['pic_employee_id']);
                $table->dropColumn('pic_employee_id');
            });
        }

        if (Schema::hasColumn('assets', 'assigned_employee_id')) {
            Schema::table('assets', function (Blueprint $table): void {
                $table->dropForeign(['assigned_employee_id']);
                $table->dropColumn('assigned_employee_id');
            });
        }

        Schema::table('activity_reports', function (Blueprint $table): void {
            if (Schema::hasColumn('activity_reports', 'partner_id')) {
                $table->dropForeign(['partner_id']);
                $table->dropColumn('partner_id');
            }
            if (Schema::hasColumn('activity_reports', 'client_id')) {
                $table->dropForeign(['client_id']);
                $table->dropColumn('client_id');
            }
        });

        if (Schema::hasColumn('contracts', 'order_id')) {
            Schema::table('contracts', function (Blueprint $table): void {
                $table->dropForeign(['order_id']);
                $table->dropColumn('order_id');
            });
        }
    }
};
