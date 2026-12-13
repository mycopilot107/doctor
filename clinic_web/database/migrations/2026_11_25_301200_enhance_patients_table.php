<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->string('blood_group', 5)->nullable()->after('gender');
            $table->string('emergency_contact_name')->nullable()->after('address');
            $table->string('emergency_contact_mobile', 20)->nullable()->after('emergency_contact_name');
            $table->string('id_proof_type', 30)->nullable()->after('emergency_contact_mobile');
            $table->string('id_proof_number')->nullable()->after('id_proof_type');
            $table->text('notes')->nullable()->after('id_proof_number');
            $table->boolean('is_active')->default(true)->after('notes');

            // Deduplicate active patients by mobile within a clinic (application also enforces).
            $table->unique(['clinic_id', 'mobile'], 'patients_clinic_mobile_unique');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique('patients_clinic_mobile_unique');
            $table->dropColumn([
                'blood_group',
                'emergency_contact_name',
                'emergency_contact_mobile',
                'id_proof_type',
                'id_proof_number',
                'notes',
                'is_active',
            ]);
        });
    }
};
