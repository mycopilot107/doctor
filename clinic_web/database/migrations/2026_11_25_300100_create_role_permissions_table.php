<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['role_id', 'permission_id']);
        });

        // Migrate legacy role_permission (role slug string) into role_id FKs.
        if (Schema::hasTable('role_permission')) {
            $roles = DB::table('roles')->pluck('id', 'slug');

            $rows = DB::table('role_permission')->get();
            $insert = [];
            $now = now();

            foreach ($rows as $row) {
                $roleId = $roles[$row->role] ?? null;
                if ($roleId === null) {
                    continue;
                }

                $insert[] = [
                    'role_id' => $roleId,
                    'permission_id' => $row->permission_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($insert, 100) as $chunk) {
                DB::table('role_permissions')->insertOrIgnore($chunk);
            }

            Schema::drop('role_permission');
        }
    }

    public function down(): void
    {
        Schema::create('role_permission', function (Blueprint $table) {
            $table->id();
            $table->string('role', 30);
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->unique(['role', 'permission_id']);
        });

        $roles = DB::table('roles')->pluck('slug', 'id');
        foreach (DB::table('role_permissions')->get() as $row) {
            DB::table('role_permission')->insert([
                'role' => $roles[$row->role_id] ?? 'receptionist',
                'permission_id' => $row->permission_id,
            ]);
        }

        Schema::dropIfExists('role_permissions');
    }
};
