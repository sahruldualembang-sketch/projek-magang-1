<?php

use App\Support\MenuAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table): void {
            $table->id();
            $table->string('proposal_number', 100)->unique();
            $table->string('proposal_type', 30);
            $table->string('title', 180);
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->date('proposal_date');
            $table->text('description')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime', 120)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });

        $now = now();
        $proposalKeys = [
            'menu:proposals',
            'action:proposals.create',
            'action:proposals.update',
            'action:proposals.delete',
            'action:proposals.download',
        ];

        DB::table('users')->orderBy('id')->select('id', 'role')->get()->each(function (object $user) use ($now, $proposalKeys): void {
            $defaults = MenuAccess::defaultKeysForRole($user->role);
            $toGrant = array_values(array_intersect($proposalKeys, $defaults));

            if ($toGrant === []) {
                return;
            }

            foreach ($toGrant as $permission) {
                DB::table('user_permissions')->insertOrIgnore([
                    'user_id' => $user->id,
                    'permission' => $permission,
                    'granted_by' => null,
                    'granted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            Cache::forget('user_permissions:' . $user->id);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};
