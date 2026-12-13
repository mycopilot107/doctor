<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prescriptions') && ! Schema::hasTable('prescription_lines_legacy')) {
            // Already restructured on a fresh install path — nothing to do.
            if (Schema::hasTable('prescription_items')) {
                return;
            }
        }

        if (Schema::hasTable('prescriptions') && ! Schema::hasTable('prescription_lines_legacy')) {
            Schema::rename('prescriptions', 'prescription_lines_legacy');
        }

        if (Schema::hasTable('prescription_lines_legacy')) {
            $this->dropForeignIfExists('prescription_lines_legacy', 'prescriptions_clinic_id_foreign');
            $this->dropForeignIfExists('prescription_lines_legacy', 'prescriptions_consultation_id_foreign');
        }

        if (Schema::hasTable('prescriptions') && ! Schema::hasTable('prescription_items')) {
            Schema::drop('prescriptions');
        }

        if (! Schema::hasTable('prescriptions')) {
            Schema::create('prescriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id');
                $table->foreignId('consultation_id');
                $table->foreignId('patient_id');
                $table->foreignId('doctor_id');
                $table->timestamp('prescribed_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->unique('consultation_id');
                $table->index(['clinic_id', 'patient_id']);
                $table->index(['clinic_id', 'doctor_id']);

                $table->foreign('clinic_id', 'rx_headers_clinic_id_foreign')
                    ->references('id')->on('clinics')->cascadeOnDelete();
                $table->foreign('consultation_id', 'rx_headers_consultation_id_foreign')
                    ->references('id')->on('consultations')->cascadeOnDelete();
                $table->foreign('patient_id', 'rx_headers_patient_id_foreign')
                    ->references('id')->on('patients')->restrictOnDelete();
                $table->foreign('doctor_id', 'rx_headers_doctor_id_foreign')
                    ->references('id')->on('users')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('prescription_items')) {
            Schema::create('prescription_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id');
                $table->foreignId('prescription_id');
                $table->foreignId('medicine_id')->nullable();
                $table->string('medicine_name');
                $table->string('dosage', 100)->nullable();
                $table->string('frequency', 100)->nullable();
                $table->string('duration', 100)->nullable();
                $table->text('instructions')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['clinic_id', 'prescription_id']);

                $table->foreign('clinic_id', 'rx_items_clinic_id_foreign')
                    ->references('id')->on('clinics')->cascadeOnDelete();
                $table->foreign('prescription_id', 'rx_items_prescription_id_foreign')
                    ->references('id')->on('prescriptions')->cascadeOnDelete();
                $table->foreign('medicine_id', 'rx_items_medicine_id_foreign')
                    ->references('id')->on('medicines')->nullOnDelete();
            });
        }

        if (Schema::hasTable('prescription_lines_legacy')) {
            $legacy = DB::table('prescription_lines_legacy')->orderBy('id')->get();
            $headers = [];
            $now = now();

            foreach ($legacy as $line) {
                $consultationId = (int) $line->consultation_id;

                if (! isset($headers[$consultationId])) {
                    $consultation = DB::table('consultations')->where('id', $consultationId)->first();
                    if ($consultation === null) {
                        continue;
                    }

                    $existing = DB::table('prescriptions')->where('consultation_id', $consultationId)->value('id');
                    if ($existing) {
                        $headers[$consultationId] = $existing;
                    } else {
                        $headers[$consultationId] = DB::table('prescriptions')->insertGetId([
                            'clinic_id' => $consultation->clinic_id,
                            'consultation_id' => $consultation->id,
                            'patient_id' => $consultation->patient_id,
                            'doctor_id' => $consultation->doctor_id,
                            'prescribed_at' => $line->created_at ?? $now,
                            'notes' => null,
                            'created_at' => $line->created_at ?? $now,
                            'updated_at' => $line->updated_at ?? $now,
                            'deleted_at' => null,
                        ]);
                    }
                }

                DB::table('prescription_items')->insert([
                    'clinic_id' => $line->clinic_id,
                    'prescription_id' => $headers[$consultationId],
                    'medicine_id' => null,
                    'medicine_name' => $line->medicine_name,
                    'dosage' => $line->dosage,
                    'frequency' => $line->frequency,
                    'duration' => $line->duration,
                    'instructions' => $line->instructions,
                    'sort_order' => 0,
                    'created_at' => $line->created_at ?? $now,
                    'updated_at' => $line->updated_at ?? $now,
                ]);
            }

            Schema::drop('prescription_lines_legacy');
        }
    }

    public function down(): void
    {
        Schema::create('prescription_lines_legacy', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->string('medicine_name');
            $table->string('dosage', 100)->nullable();
            $table->string('frequency', 100)->nullable();
            $table->string('duration', 100)->nullable();
            $table->text('instructions')->nullable();
            $table->timestamps();
        });

        foreach (DB::table('prescription_items')->orderBy('id')->get() as $item) {
            $header = DB::table('prescriptions')->where('id', $item->prescription_id)->first();
            if ($header === null) {
                continue;
            }

            DB::table('prescription_lines_legacy')->insert([
                'clinic_id' => $item->clinic_id,
                'consultation_id' => $header->consultation_id,
                'medicine_name' => $item->medicine_name,
                'dosage' => $item->dosage,
                'frequency' => $item->frequency,
                'duration' => $item->duration,
                'instructions' => $item->instructions,
                'created_at' => $item->created_at,
                'updated_at' => $item->updated_at,
            ]);
        }

        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::rename('prescription_lines_legacy', 'prescriptions');
    }

    private function dropForeignIfExists(string $table, string $constraint): void
    {
        try {
            Schema::table($table, function (Blueprint $blueprint) use ($constraint) {
                $blueprint->dropForeign($constraint);
            });
        } catch (Throwable) {
            // Constraint may already be absent (e.g. SQLite test runs).
        }
    }
};
