<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('address');
            $table->string('website')->nullable()->after('logo_path');
            $table->json('timings')->nullable()->after('website');
            $table->decimal('default_consultation_fee', 10, 2)->nullable()->after('timings');
            $table->decimal('gst_percent', 5, 2)->default(0)->after('default_consultation_fee');
            $table->boolean('gst_enabled')->default(false)->after('gst_percent');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('discount', 10, 2)->default(0)->after('subtotal');
            $table->decimal('tax_percent', 5, 2)->default(0)->after('discount');
            $table->string('receipt_no', 40)->nullable()->after('invoice_no');
        });

        // Clinic assistant role for front-desk helpers.
        $now = now();
        DB::table('roles')->updateOrInsert(
            ['slug' => 'clinic_assistant'],
            [
                'name' => 'Clinic Assistant',
                'scope' => 'clinic',
                'description' => 'Clinic assistant with limited front-desk access',
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['discount', 'tax_percent', 'receipt_no']);
        });

        Schema::table('clinics', function (Blueprint $table) {
            $table->dropColumn([
                'logo_path',
                'website',
                'timings',
                'default_consultation_fee',
                'gst_percent',
                'gst_enabled',
            ]);
        });

        DB::table('roles')->where('slug', 'clinic_assistant')->delete();
    }
};
