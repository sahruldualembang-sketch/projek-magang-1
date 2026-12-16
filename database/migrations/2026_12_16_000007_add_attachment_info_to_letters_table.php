<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('letters', function (Blueprint $table): void {
            $table->string('attachment_info', 120)->nullable()->after('letter_number');
        });
    }

    public function down(): void
    {
        Schema::table('letters', function (Blueprint $table): void {
            $table->dropColumn('attachment_info');
        });
    }
};
