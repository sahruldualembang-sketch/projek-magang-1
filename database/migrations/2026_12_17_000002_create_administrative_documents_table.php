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
        Schema::create('administrative_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('document_number', 100)->unique();
            $table->string('document_name', 180);
            $table->string('category', 80)->nullable();
            $table->date('document_date');
            $table->text('description')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime', 120)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });

        $now = now();
        $docKeys = [
            'menu:administrative_documents',
            'action:administrative_documents.create',
            'action:administrative_documents.update',
            'action:administrative_documents.delete',
            'action:administrative_documents.download',
        ];

        DB::table('users')->orderBy('id')->select('id', 'role')->get()->each(function (object $user) use ($now, $docKeys): void {
            $defaults = MenuAccess::defaultKeysForRole($user->role);
            $toGrant = array_values(array_intersect($docKeys, $defaults));

            if ($toGrant === []) {
                return;
            }

            foreach ($toGrant as $permission) {
                DB::table('user_permissions')->insertOrIgnore([
                    'user_id' => $user->id,
                    'permission' => $permission,
                    'granted_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            Cache::forget("menu_access:user:{$user->id}");
        });
    }

    public function down(): void
    {
        DB::table('user_permissions')
            ->where('permission', 'like', '%administrative_documents%')
            ->delete();

        Schema::dropIfExists('administrative_documents');
    }
};
