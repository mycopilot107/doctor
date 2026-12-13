<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('otps', 'attempts')) {
            Schema::table('otps', function (Blueprint $table) {
                $table->unsignedTinyInteger('attempts')->default(0)->after('code_hash');
            });
        }

        if (! Schema::hasIndex('invoices', 'invoices_clinic_status_paid_index')) {
            Schema::table('invoices', function (Blueprint $table) {
                // Revenue reports and the dashboard filter paid invoices by date.
                $table->index(['clinic_id', 'status', 'paid_at'], 'invoices_clinic_status_paid_index');
            });
        }

        if (! Schema::hasIndex('invoices', 'invoices_clinic_created_index')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->index(['clinic_id', 'created_at'], 'invoices_clinic_created_index');
            });
        }

        if (! Schema::hasIndex('patients', 'patients_clinic_created_index')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->index(['clinic_id', 'created_at'], 'patients_clinic_created_index');
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'patients' => 'patients_clinic_created_index',
            'invoices' => 'invoices_clinic_created_index',
        ] as $tableName => $index) {
            if (Schema::hasIndex($tableName, $index)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex($index));
            }
        }

        if (Schema::hasIndex('invoices', 'invoices_clinic_status_paid_index')) {
            Schema::table('invoices', fn (Blueprint $table) => $table->dropIndex('invoices_clinic_status_paid_index'));
        }

        if (Schema::hasColumn('otps', 'attempts')) {
            Schema::table('otps', fn (Blueprint $table) => $table->dropColumn('attempts'));
        }
    }
};
