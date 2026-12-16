<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('nik', 30)->nullable()->after('name');
            $table->date('birth_date')->nullable()->after('nik');
            $table->string('gender', 20)->nullable()->after('birth_date');
            $table->string('blood_type', 20)->nullable()->after('gender');
            $table->text('address')->nullable()->after('phone');
            $table->string('emergency_contact_name', 150)->nullable()->after('address');
            $table->string('emergency_contact_relation', 50)->nullable()->after('emergency_contact_name');
            $table->string('emergency_contact_phone', 30)->nullable()->after('emergency_contact_relation');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'nik',
                'birth_date',
                'gender',
                'blood_type',
                'address',
                'emergency_contact_name',
                'emergency_contact_relation',
                'emergency_contact_phone',
            ]);
        });
    }
};
