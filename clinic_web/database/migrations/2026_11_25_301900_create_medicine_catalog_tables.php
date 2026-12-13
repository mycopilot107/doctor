<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicine_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->nullable()->constrained('clinics')->cascadeOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            // Global categories use clinic_id NULL; clinic-specific are unique per clinic.
            $table->unique(['clinic_id', 'name']);
        });

        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->nullable()->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('medicine_category_id')->nullable()->constrained('medicine_categories')->nullOnDelete();
            $table->string('name');
            $table->string('generic_name')->nullable();
            $table->string('brand_name')->nullable();
            $table->string('form', 50)->nullable(); // tablet|syrup|injection
            $table->string('strength', 50)->nullable();
            $table->string('unit', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['clinic_id', 'name', 'strength']);
            $table->index(['clinic_id', 'medicine_category_id', 'is_active']);
        });

        Schema::create('medicine_dosages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->nullable()->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('medicine_id')->nullable()->constrained('medicines')->cascadeOnDelete();
            $table->string('label'); // e.g. 1-0-1 after food
            $table->string('frequency', 100)->nullable();
            $table->string('timing', 100)->nullable();
            $table->string('duration', 100)->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['clinic_id', 'medicine_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medicine_dosages');
        Schema::dropIfExists('medicines');
        Schema::dropIfExists('medicine_categories');
    }
};
