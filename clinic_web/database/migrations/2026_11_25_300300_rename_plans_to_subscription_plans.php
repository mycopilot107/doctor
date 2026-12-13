<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['plan_id']);
        });

        Schema::rename('plans', 'subscription_plans');

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->unsignedInteger('max_users')->nullable()->after('features');
            $table->unsignedInteger('max_patients')->nullable()->after('max_users');
            $table->string('currency', 3)->default('INR')->after('price_monthly');
            $table->decimal('price_yearly', 10, 2)->nullable()->after('currency');
            $table->text('description')->nullable()->after('name');
            $table->softDeletes();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreign('plan_id')
                ->references('id')
                ->on('subscription_plans')
                ->restrictOnDelete();
            $table->string('billing_cycle', 20)->default('monthly')->after('status');
            $table->timestamp('trial_ends_at')->nullable()->after('ends_at');
            $table->timestamp('cancelled_at')->nullable()->after('trial_ends_at');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['plan_id']);
            $table->dropSoftDeletes();
            $table->dropColumn(['billing_cycle', 'trial_ends_at', 'cancelled_at']);
        });

        Schema::table('subscription_plans', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['max_users', 'max_patients', 'currency', 'price_yearly', 'description']);
        });

        Schema::rename('subscription_plans', 'plans');

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreign('plan_id')->references('id')->on('plans')->restrictOnDelete();
        });
    }
};
