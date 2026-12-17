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
        Schema::create('administrative_document_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $now = now();
        $defaults = ['SOP', 'Memo', 'Berita Acara', 'Surat Keputusan', 'Notulen', 'Formulir', 'Lainnya'];
        foreach ($defaults as $name) {
            DB::table('administrative_document_categories')->insertOrIgnore([
                'name' => $name,
                'description' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('administrative_documents', function (Blueprint $table): void {
            $table->foreignId('administrative_document_category_id')
                ->nullable()
                ->after('document_name')
                ->constrained('administrative_document_categories')
                ->nullOnDelete();
        });

        $catKeys = [
            'menu:administrative_document_categories',
            'action:administrative_document_categories.create',
            'action:administrative_document_categories.update',
            'action:administrative_document_categories.delete',
        ];

        DB::table('users')->orderBy('id')->select('id', 'role')->get()->each(function (object $user) use ($now, $catKeys): void {
            $roleDefaults = MenuAccess::defaultKeysForRole($user->role);
            $toGrant = array_values(array_intersect($catKeys, $roleDefaults));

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
            ->where('permission', 'like', '%administrative_document_categories%')
            ->delete();

        Schema::table('administrative_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('administrative_document_category_id');
        });

        Schema::dropIfExists('administrative_document_categories');
    }
};
