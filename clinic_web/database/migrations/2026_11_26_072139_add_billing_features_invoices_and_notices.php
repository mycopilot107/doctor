<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('subscription_plans', 'capabilities')) {
            Schema::table('subscription_plans', function (Blueprint $table) {
                // Feature keys the plan includes (see PlanFeature). NULL means a
                // legacy plan with no restrictions.
                $table->json('capabilities')->nullable()->after('features');
            });
        }

        if (! Schema::hasTable('subscription_invoices')) {
            Schema::create('subscription_invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
                $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
                $table->foreignId('transaction_id')->unique()->constrained('subscription_transactions')->cascadeOnDelete();
                $table->string('invoice_no', 40)->unique();
                $table->string('plan_name');
                $table->string('billing_cycle', 10)->default('monthly');
                $table->string('description');
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->decimal('subtotal', 12, 2);
                $table->decimal('credit', 12, 2)->default(0);
                $table->decimal('tax_percent', 5, 2)->default(0);
                $table->decimal('tax', 12, 2)->default(0);
                $table->decimal('total', 12, 2);
                $table->string('currency', 3)->default('INR');
                $table->json('seller')->nullable(); // snapshot at issue time
                $table->json('buyer')->nullable();
                $table->timestamp('issued_at');
                $table->timestamps();

                $table->index(['clinic_id', 'issued_at']);
            });
        }

        if (! Schema::hasTable('subscription_notices')) {
            Schema::create('subscription_notices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
                $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
                $table->string('type', 30); // renewal_7|renewal_3|renewal_1|grace_started|expired
                $table->date('period_end')->nullable();
                $table->timestamp('sent_at');
                $table->timestamps();

                // One reminder of each kind per billing period.
                $table->unique(['subscription_id', 'type', 'period_end'], 'subscription_notices_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_notices');
        Schema::dropIfExists('subscription_invoices');

        if (Schema::hasColumn('subscription_plans', 'capabilities')) {
            Schema::table('subscription_plans', function (Blueprint $table) {
                $table->dropColumn('capabilities');
            });
        }
    }
};
