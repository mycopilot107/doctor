<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Step 1: drop the existing NOT NULL unique email constraint.
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });

        // Step 2: make email nullable.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        // Step 3: re-add unique (multiple NULLs are allowed) and new columns.
        Schema::table('users', function (Blueprint $table) {
            $table->unique('email');

            $table->foreignId('clinic_id')
                ->nullable()
                ->after('id')
                ->constrained('clinics')
                ->cascadeOnDelete();
            $table->string('mobile', 20)->nullable()->unique()->after('email');
            $table->string('role', 30)->default('receptionist')->after('password')->index();
            $table->boolean('is_active')->default(true)->after('role');
            $table->timestamp('mobile_verified_at')->nullable()->after('email_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['clinic_id']);
            $table->dropUnique(['mobile']);
            $table->dropIndex(['role']);
            $table->dropColumn([
                'clinic_id',
                'mobile',
                'role',
                'is_active',
                'mobile_verified_at',
            ]);
            $table->dropUnique(['email']);
        });

        // Rows with a NULL email must be fixed manually before rolling back.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('email');
        });
    }
};
