<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clinic_notification_settings')) {
            Schema::create('clinic_notification_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->unique()->constrained('clinics')->cascadeOnDelete();
                $table->boolean('whatsapp_enabled')->default(false);
                $table->boolean('push_enabled')->default(true);
                $table->json('events')->nullable(); // {event: bool}; a missing key means enabled
                $table->unsignedSmallInteger('appointment_reminder_hours')->default(24);
                $table->unsignedTinyInteger('followup_reminder_days')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('whatsapp_templates')) {
            Schema::create('whatsapp_templates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
                $table->string('event', 40);
                $table->string('template_name', 120); // name as approved in Meta Business Manager
                $table->string('language', 10)->default('en');
                $table->text('body'); // named {{placeholders}}; sent as ordered body parameters
                $table->string('status', 20)->default('draft'); // draft|pending|approved|rejected
                $table->timestamps();

                $table->unique(['clinic_id', 'event']);
            });
        }

        if (! Schema::hasTable('patient_notification_consents')) {
            Schema::create('patient_notification_consents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
                $table->string('channel', 20)->default('whatsapp');
                $table->string('status', 20); // opted_in|opted_out
                $table->string('source', 30); // registration|clinic_staff|patient_reply
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notes')->nullable();
                $table->timestamp('recorded_at');
                $table->timestamps();

                $table->index(['patient_id', 'channel', 'recorded_at'], 'consents_patient_channel_idx');
                $table->index(['clinic_id', 'status']);
            });
        }

        if (! Schema::hasTable('whatsapp_messages')) {
            Schema::create('whatsapp_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
                $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
                $table->foreignId('doctor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
                $table->foreignId('followup_id')->nullable()->constrained('followups')->nullOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
                $table->string('event', 40);
                $table->string('recipient', 20)->nullable();
                $table->string('template_name', 120)->nullable();
                $table->string('language', 10)->nullable();
                $table->json('variables')->nullable();
                $table->text('body')->nullable(); // rendered, non-clinical text for the log
                $table->string('status', 20)->default('queued');
                $table->string('status_reason')->nullable();
                $table->string('wamid', 191)->nullable()->unique(); // Meta message id
                $table->string('error_code', 20)->nullable();
                $table->string('dedupe_key', 120)->nullable()->unique();
                $table->timestamp('queued_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->timestamps();

                $table->index(['clinic_id', 'status']);
                $table->index(['clinic_id', 'created_at']);
                $table->index('recipient');
            });
        }

        if (! Schema::hasColumn('patients', 'whatsapp_consent_status')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->string('whatsapp_consent_status', 20)->default('unknown')->after('email');
                $table->timestamp('whatsapp_consent_at')->nullable()->after('whatsapp_consent_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('patients', 'whatsapp_consent_status')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->dropColumn(['whatsapp_consent_status', 'whatsapp_consent_at']);
            });
        }

        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('patient_notification_consents');
        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('clinic_notification_settings');
    }
};
