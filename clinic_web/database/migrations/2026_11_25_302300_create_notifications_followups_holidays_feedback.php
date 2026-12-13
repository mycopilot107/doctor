<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('clinic_id')->nullable()->constrained('clinics')->cascadeOnDelete();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'read_at']);
        });

        Schema::create('followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('consultation_id')->nullable()->constrained('consultations')->nullOnDelete();
            $table->date('followup_date');
            $table->string('status', 20)->default('pending'); // pending|completed|cancelled|missed
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['clinic_id', 'followup_date', 'status']);
            $table->index(['clinic_id', 'patient_id']);
        });

        Schema::create('clinic_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->date('holiday_date');
            $table->string('title');
            $table->boolean('is_recurring_yearly')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'holiday_date']);
        });

        Schema::create('patient_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('rating'); // 1-5
            $table->string('title')->nullable();
            $table->text('comments')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['clinic_id', 'rating']);
            $table->index(['clinic_id', 'doctor_id']);
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('audit_logs', 'request_id')) {
                $table->string('request_id', 64)->nullable()->after('ip_address');
            }
            if (! Schema::hasColumn('audit_logs', 'user_agent')) {
                $table->string('user_agent')->nullable()->after('request_id');
            }
        });

        Schema::table('consultations', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('clinics', function (Blueprint $table) {
            $table->softDeletes();
            $table->string('timezone', 50)->default('Asia/Kolkata')->after('status');
            $table->string('currency', 3)->default('INR')->after('timezone');
        });
    }

    public function down(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['timezone', 'currency']);
        });

        Schema::table('consultations', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            if (Schema::hasColumn('audit_logs', 'user_agent')) {
                $table->dropColumn('user_agent');
            }
            if (Schema::hasColumn('audit_logs', 'request_id')) {
                $table->dropColumn('request_id');
            }
        });

        Schema::dropIfExists('patient_feedback');
        Schema::dropIfExists('clinic_holidays');
        Schema::dropIfExists('followups');
        Schema::dropIfExists('notifications');
    }
};
