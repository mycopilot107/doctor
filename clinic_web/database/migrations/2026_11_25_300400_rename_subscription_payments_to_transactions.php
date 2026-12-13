<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('subscription_payments', 'subscription_transactions');

        Schema::table('subscription_transactions', function (Blueprint $table) {
            $table->string('transaction_no', 40)->nullable()->after('id');
            $table->string('gateway', 30)->default('razorpay')->after('currency');
            $table->string('razorpay_signature')->nullable()->after('razorpay_order_id');
            $table->text('failure_reason')->nullable()->after('meta');
            $table->softDeletes();
            $table->unique(['clinic_id', 'transaction_no']);
        });
    }

    public function down(): void
    {
        Schema::table('subscription_transactions', function (Blueprint $table) {
            $table->dropUnique(['clinic_id', 'transaction_no']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'transaction_no',
                'gateway',
                'razorpay_signature',
                'failure_reason',
            ]);
        });

        Schema::rename('subscription_transactions', 'subscription_payments');
    }
};
