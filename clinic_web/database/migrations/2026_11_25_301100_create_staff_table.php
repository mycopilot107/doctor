<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('clinic_departments')->nullOnDelete();
            $table->string('employee_code', 30)->nullable();
            $table->string('designation')->nullable();
            $table->date('joined_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['clinic_id', 'user_id']);
            $table->unique(['clinic_id', 'employee_code']);
            $table->index(['clinic_id', 'is_active']);
        });

        $staffUsers = DB::table('users')
            ->whereIn('role', ['clinic_owner', 'receptionist'])
            ->whereNotNull('clinic_id')
            ->get();

        $now = now();
        $rows = [];

        foreach ($staffUsers as $user) {
            $rows[] = [
                'clinic_id' => $user->clinic_id,
                'user_id' => $user->id,
                'department_id' => null,
                'employee_code' => null,
                'designation' => $user->role === 'clinic_owner' ? 'Owner' : 'Receptionist',
                'joined_on' => null,
                'is_active' => (bool) $user->is_active,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('staff')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff');
    }
};
