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
        Schema::create('letters', function (Blueprint $table): void {
            $table->id();
            $table->string('letter_number', 100)->unique();
            $table->string('letter_type', 30);
            $table->string('origin', 180);
            $table->string('destination', 180);
            $table->date('letter_date');
            $table->text('description')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime', 120)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });

        $now = now();
        $letterKeys = [
            'menu:letters',
            'action:letters.create',
            'action:letters.update',
            'action:letters.delete',
            'action:letters.download',
        ];

        DB::table('users')->orderBy('id')->select('id', 'role')->get()->each(function (object $user) use ($now, $letterKeys): void {
            $defaults = MenuAccess::defaultKeysForRole($user->role);
            $toGrant = array_values(array_intersect($letterKeys, $defaults));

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
        Schema::dropIfExists('letters');
    }
};
