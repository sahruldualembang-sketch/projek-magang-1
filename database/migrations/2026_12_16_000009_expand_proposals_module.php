<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table): void {
            $table->string('service_type', 120)->nullable()->after('title');
            $table->string('prospect_name', 180)->nullable()->after('client_id');
            $table->string('client_contact', 150)->nullable()->after('prospect_name');
            $table->string('status', 40)->default('Draft')->after('proposal_date');
            $table->foreignId('author_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->string('template_key', 60)->nullable()->after('author_id');
            $table->text('background')->nullable()->after('description');
            $table->text('objective')->nullable()->after('background');
            $table->text('scope')->nullable()->after('objective');
            $table->text('features')->nullable()->after('scope');
            $table->text('methodology')->nullable()->after('features');
            $table->text('timeline')->nullable()->after('methodology');
            $table->text('team_info')->nullable()->after('timeline');
            $table->text('warranty')->nullable()->after('team_info');
            $table->text('closing')->nullable()->after('warranty');
            $table->date('valid_until')->nullable()->after('closing');
            $table->string('payment_terms', 180)->nullable()->after('valid_until');
            $table->decimal('subtotal', 15, 2)->default(0)->after('payment_terms');
            $table->decimal('discount_amount', 15, 2)->default(0)->after('subtotal');
            $table->decimal('tax_rate', 5, 2)->default(0)->after('discount_amount');
            $table->decimal('tax_amount', 15, 2)->default(0)->after('tax_rate');
            $table->decimal('total_amount', 15, 2)->default(0)->after('tax_amount');
            $table->date('follow_up_date')->nullable()->after('total_amount');
            $table->text('follow_up_notes')->nullable()->after('follow_up_date');
            $table->text('revision_note')->nullable()->after('follow_up_notes');
            $table->foreignId('approved_by')->nullable()->after('revision_note')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->timestamp('sent_at')->nullable()->after('approved_at');
            $table->unsignedInteger('version')->default(1)->after('sent_at');
            $table->boolean('is_archived')->default(false)->after('version');
            $table->unsignedBigInteger('converted_order_id')->nullable()->after('is_archived');
        });

        Schema::create('proposal_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('item_type', 20)->default('Jasa');
            $table->string('product_name', 180);
            $table->text('description')->nullable();
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('discount', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('proposal_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('snapshot')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_versions');
        Schema::dropIfExists('proposal_items');
        Schema::table('proposals', function (Blueprint $table): void {
            $table->dropForeign(['author_id']);
            $table->dropForeign(['approved_by']);
            $table->dropColumn([
                'service_type', 'prospect_name', 'client_contact', 'status',
                'author_id', 'template_key', 'background', 'objective', 'scope',
                'features', 'methodology', 'timeline', 'team_info', 'warranty',
                'closing', 'valid_until', 'payment_terms', 'subtotal',
                'discount_amount', 'tax_rate', 'tax_amount', 'total_amount',
                'follow_up_date', 'follow_up_notes', 'revision_note',
                'approved_by', 'approved_at', 'sent_at', 'version',
                'is_archived', 'converted_order_id',
            ]);
        });
    }
};
