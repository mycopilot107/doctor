<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->restrictOnDelete();
            $table->date('appointment_date');
            $table->time('slot_time')->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->unsignedInteger('token_number');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'appointment_date', 'token_number'], 'appointments_clinic_date_token_unique');
            $table->index(['clinic_id', 'appointment_date']);
            $table->index(['clinic_id', 'doctor_id', 'appointment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
