<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('appointment_statuses')) {
            Schema::create('appointment_statuses', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->unique();
                $table->string('label');
                $table->string('color', 20)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_final')->default(false);
                $table->timestamps();
            });
        }

        $now = now();
        $statuses = [
            ['code' => 'scheduled', 'label' => 'Scheduled', 'color' => 'primary', 'sort_order' => 1, 'is_final' => false],
            ['code' => 'checked_in', 'label' => 'Checked in', 'color' => 'info', 'sort_order' => 2, 'is_final' => false],
            ['code' => 'in_consult', 'label' => 'In consultation', 'color' => 'warning', 'sort_order' => 3, 'is_final' => false],
            ['code' => 'completed', 'label' => 'Completed', 'color' => 'success', 'sort_order' => 4, 'is_final' => true],
            ['code' => 'cancelled', 'label' => 'Cancelled', 'color' => 'secondary', 'sort_order' => 5, 'is_final' => true],
            ['code' => 'no_show', 'label' => 'No show', 'color' => 'danger', 'sort_order' => 6, 'is_final' => true],
        ];

        foreach ($statuses as $status) {
            DB::table('appointment_statuses')->updateOrInsert(
                ['code' => $status['code']],
                $status + ['created_at' => $now, 'updated_at' => $now],
            );
        }

        Schema::table('appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('appointments', 'appointment_status_id')) {
                $table->foreignId('appointment_status_id')->nullable()->after('doctor_id')->constrained('appointment_statuses')->restrictOnDelete();
            }
            if (! Schema::hasColumn('appointments', 'department_id')) {
                $table->foreignId('department_id')->nullable()->after('appointment_status_id')->constrained('clinic_departments')->nullOnDelete();
            }
            if (! Schema::hasColumn('appointments', 'visit_type')) {
                $table->string('visit_type', 30)->default('opd')->after('notes');
            }
            if (! Schema::hasColumn('appointments', 'checked_in_at')) {
                $table->timestamp('checked_in_at')->nullable()->after('visit_type');
            }
            if (! Schema::hasColumn('appointments', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('checked_in_at');
            }
            if (! Schema::hasColumn('appointments', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('completed_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('appointments', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        if (! Schema::hasIndex('appointments', 'appointments_clinic_status_date_index')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->index(
                    ['clinic_id', 'appointment_status_id', 'appointment_date'],
                    'appointments_clinic_status_date_index',
                );
            });
        }

        $statusIds = DB::table('appointment_statuses')->pluck('id', 'code');
        foreach ($statusIds as $code => $id) {
            DB::table('appointments')->where('status', $code)->whereNull('appointment_status_id')->update([
                'appointment_status_id' => $id,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasIndex('appointments', 'appointments_clinic_status_date_index')) {
                $table->dropIndex('appointments_clinic_status_date_index');
            }

            if (Schema::hasColumn('appointments', 'appointment_status_id')) {
                $table->dropForeign(['appointment_status_id']);
            }
            if (Schema::hasColumn('appointments', 'department_id')) {
                $table->dropForeign(['department_id']);
            }
            if (Schema::hasColumn('appointments', 'created_by')) {
                $table->dropForeign(['created_by']);
            }

            $cols = array_filter([
                Schema::hasColumn('appointments', 'appointment_status_id') ? 'appointment_status_id' : null,
                Schema::hasColumn('appointments', 'department_id') ? 'department_id' : null,
                Schema::hasColumn('appointments', 'created_by') ? 'created_by' : null,
                Schema::hasColumn('appointments', 'visit_type') ? 'visit_type' : null,
                Schema::hasColumn('appointments', 'checked_in_at') ? 'checked_in_at' : null,
                Schema::hasColumn('appointments', 'completed_at') ? 'completed_at' : null,
            ]);

            if ($cols !== []) {
                $table->dropColumn($cols);
            }

            if (Schema::hasColumn('appointments', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::dropIfExists('appointment_statuses');
    }
};
