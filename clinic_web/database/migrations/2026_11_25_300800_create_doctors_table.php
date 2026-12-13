<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('clinic_departments')->nullOnDelete();
            $table->string('registration_no', 50)->nullable();
            $table->string('specialization')->nullable();
            $table->string('qualification')->nullable();
            $table->unsignedSmallInteger('experience_years')->nullable();
            $table->decimal('consultation_fee', 10, 2)->nullable();
            $table->unsignedSmallInteger('slot_duration_minutes')->default(15);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['clinic_id', 'user_id']);
            $table->unique(['clinic_id', 'registration_no']);
            $table->index(['clinic_id', 'department_id', 'is_active']);
        });

        // Backfill doctor profiles from users with role=doctor.
        $doctors = DB::table('users')->where('role', 'doctor')->whereNotNull('clinic_id')->get();
        $now = now();
        $rows = [];

        foreach ($doctors as $doctor) {
            $rows[] = [
                'clinic_id' => $doctor->clinic_id,
                'user_id' => $doctor->id,
                'department_id' => null,
                'registration_no' => null,
                'specialization' => null,
                'qualification' => null,
                'experience_years' => null,
                'consultation_fee' => null,
                'slot_duration_minutes' => 15,
                'is_active' => (bool) $doctor->is_active,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('doctors')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('doctors');
    }
};
