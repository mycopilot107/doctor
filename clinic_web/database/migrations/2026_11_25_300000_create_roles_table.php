<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('scope', 20)->default('clinic'); // platform|clinic
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(true);
            $table->timestamps();

            $table->index(['scope', 'slug']);
        });

        $now = now();

        DB::table('roles')->insert([
            ['name' => 'Super Admin', 'slug' => 'super_admin', 'scope' => 'platform', 'description' => 'Platform administrator', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Clinic Owner', 'slug' => 'clinic_owner', 'scope' => 'clinic', 'description' => 'Clinic owner / administrator', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Doctor', 'slug' => 'doctor', 'scope' => 'clinic', 'description' => 'Consulting doctor', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Receptionist', 'slug' => 'receptionist', 'scope' => 'clinic', 'description' => 'Front-desk staff', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
