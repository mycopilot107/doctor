<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->unsignedInteger('max_doctors')->nullable()->after('max_users');
            $table->unsignedInteger('max_staff')->nullable()->after('max_doctors');
            $table->unsignedInteger('max_storage_mb')->nullable()->after('max_patients');
            $table->unsignedSmallInteger('trial_days')->default(0)->after('max_storage_mb');
            $table->boolean('is_free')->default(false)->after('trial_days');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropColumn([
                'max_doctors',
                'max_staff',
                'max_storage_mb',
                'trial_days',
                'is_free',
            ]);
        });
    }
};
