<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->boolean('is_primary')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['clinic_id', 'user_id']);
            $table->index(['clinic_id', 'role_id']);
            $table->index(['user_id', 'is_active']);
        });

        $roles = DB::table('roles')->pluck('id', 'slug');

        $users = DB::table('users')
            ->whereNotNull('clinic_id')
            ->whereNotNull('role')
            ->get(['id', 'clinic_id', 'role', 'is_active', 'created_at']);

        $now = now();
        $rows = [];

        foreach ($users as $user) {
            $roleId = $roles[$user->role] ?? $roles['receptionist'] ?? null;
            if ($roleId === null) {
                continue;
            }

            $rows[] = [
                'clinic_id' => $user->clinic_id,
                'user_id' => $user->id,
                'role_id' => $roleId,
                'is_primary' => true,
                'is_active' => (bool) $user->is_active,
                'joined_at' => $user->created_at,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('clinic_users')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_users');
    }
};
