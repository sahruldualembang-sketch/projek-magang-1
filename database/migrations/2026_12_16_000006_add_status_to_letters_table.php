<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('letters', function (Blueprint $table): void {
            $table->string('status', 30)->default('Biasa')->after('letter_date');
        });
    }

    public function down(): void
    {
        Schema::table('letters', function (Blueprint $table): void {
            $table->dropColumn('status');
        });
    }
};
