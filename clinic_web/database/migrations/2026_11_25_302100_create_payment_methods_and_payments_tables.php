<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->nullable()->constrained('clinics')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['clinic_id', 'code']);
        });

        $now = now();
        foreach (['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'insurance' => 'Insurance'] as $code => $name) {
            DB::table('payment_methods')->insert([
                'clinic_id' => null,
                'code' => $code,
                'name' => $name,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_no', 40);
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3)->default('INR');
            $table->string('status', 20)->default('completed'); // pending|completed|failed|refunded
            $table->string('reference_no')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['clinic_id', 'payment_no']);
            $table->index(['clinic_id', 'invoice_id']);
            $table->index(['clinic_id', 'patient_id', 'paid_at']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('payment_method_id')->nullable()->after('payment_method')->constrained('payment_methods')->nullOnDelete();
            $table->decimal('amount_paid', 10, 2)->default(0)->after('total');
            $table->decimal('balance_due', 10, 2)->default(0)->after('amount_paid');
        });

        DB::table('invoices')->update([
            'amount_paid' => DB::raw("CASE WHEN status = 'paid' THEN total ELSE 0 END"),
            'balance_due' => DB::raw("CASE WHEN status = 'paid' THEN 0 ELSE total END"),
        ]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['payment_method_id']);
            $table->dropColumn(['payment_method_id', 'amount_paid', 'balance_due']);
        });

        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_methods');
    }
};
