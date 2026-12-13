<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescriptions', function (Blueprint $table) {
            // Allow standalone prescriptions (patient+doctor) without a consultation.
            // SQLite (used by the test suite) cannot drop a foreign key by name.
            $table->dropForeign(DB::getDriverName() === 'sqlite' ? ['consultation_id'] : 'rx_headers_consultation_id_foreign');
            $table->dropUnique(['consultation_id']);
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->foreignId('consultation_id')->nullable()->change();
            $table->foreign('consultation_id', 'rx_headers_consultation_id_foreign')
                ->references('id')->on('consultations')->nullOnDelete();

            $table->string('prescription_no', 40)->nullable()->after('id');
            $table->text('symptoms')->nullable()->after('notes');
            $table->text('diagnosis')->nullable()->after('symptoms');
            $table->text('clinical_notes')->nullable()->after('diagnosis');
            $table->text('lab_recommendations')->nullable()->after('clinical_notes');
            $table->date('follow_up_date')->nullable()->after('lab_recommendations');
            $table->text('follow_up_instructions')->nullable()->after('follow_up_date');
            $table->string('status', 20)->default('draft')->after('follow_up_instructions'); // draft|final|amended|void
            $table->foreignId('amended_from_id')->nullable()->after('status')->constrained('prescriptions')->nullOnDelete();
            $table->text('amendment_reason')->nullable()->after('amended_from_id');
            $table->string('doctor_signature_name')->nullable()->after('amendment_reason');
            $table->timestamp('finalized_at')->nullable()->after('doctor_signature_name');
            $table->foreignId('finalized_by')->nullable()->after('finalized_at')->constrained('users')->nullOnDelete();

            $table->unique(['clinic_id', 'prescription_no']);
            $table->index(['clinic_id', 'status', 'prescribed_at']);
            $table->index(['clinic_id', 'patient_id', 'prescribed_at']);
        });

        // Backfill prescription numbers for existing rows.
        $rows = DB::table('prescriptions')->orderBy('id')->get(['id', 'clinic_id']);
        $counters = [];
        foreach ($rows as $row) {
            $clinicId = (int) $row->clinic_id;
            $counters[$clinicId] = ($counters[$clinicId] ?? 0) + 1;
            DB::table('prescriptions')->where('id', $row->id)->update([
                'prescription_no' => sprintf('RX-%05d', $counters[$clinicId]),
                'status' => 'final',
                'finalized_at' => now(),
            ]);
        }

        Schema::table('prescription_items', function (Blueprint $table) {
            $table->string('food_timing', 20)->nullable()->after('duration'); // before_food|after_food|with_food|anytime
        });

        Schema::create('prescription_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('prescription_id')->constrained('prescriptions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 40); // created|updated|finalized|amended|voided|pdf_downloaded|shared
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->text('note')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'prescription_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_audits');

        Schema::table('prescription_items', function (Blueprint $table) {
            $table->dropColumn('food_timing');
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropForeign(['amended_from_id']);
            $table->dropForeign(['finalized_by']);
            $table->dropUnique(['clinic_id', 'prescription_no']);
            $table->dropForeign(DB::getDriverName() === 'sqlite' ? ['consultation_id'] : 'rx_headers_consultation_id_foreign');
            $table->dropColumn([
                'prescription_no',
                'symptoms',
                'diagnosis',
                'clinical_notes',
                'lab_recommendations',
                'follow_up_date',
                'follow_up_instructions',
                'status',
                'amended_from_id',
                'amendment_reason',
                'doctor_signature_name',
                'finalized_at',
                'finalized_by',
            ]);
        });

        // Restore non-null unique consultation_id (best-effort).
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->foreignId('consultation_id')->nullable(false)->change();
            $table->unique('consultation_id');
            $table->foreign('consultation_id', 'rx_headers_consultation_id_foreign')
                ->references('id')->on('consultations')->cascadeOnDelete();
        });
    }
};
