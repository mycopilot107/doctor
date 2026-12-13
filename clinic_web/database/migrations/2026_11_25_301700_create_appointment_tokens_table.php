<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->date('token_date');
            $table->unsignedInteger('token_number');
            $table->string('status', 20)->default('waiting'); // waiting|called|served|skipped
            $table->timestamp('called_at')->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'token_date', 'token_number']);
            $table->unique(['appointment_id']);
            $table->index(['clinic_id', 'doctor_id', 'token_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_tokens');
    }
};
