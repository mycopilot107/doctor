<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ClinicStatus;
use App\Enums\ConsentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\NotificationEvent;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Enums\WhatsAppMessageStatus;
use App\Exceptions\WhatsAppApiException;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicNotificationSetting;
use App\Models\DeviceToken;
use App\Models\Followup;
use App\Models\Patient;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use App\Services\Appointment\AppointmentService;
use App\Services\Billing\InvoiceService;
use App\Services\Notification\FcmService;
use App\Services\Notification\NotificationSettingsService;
use App\Services\Notification\PatientConsentService;
use App\Services\Notification\WhatsAppNotificationService;
use App\Services\Patient\PatientService;
use App\Support\PhoneNumber;
use App\Support\TenantContext;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * WhatsApp Cloud API integration: consent, templates, delivery tracking,
 * reminders, settings permissions and Firebase push.
 */
class WhatsAppNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'app-secret';

    private Clinic $clinic;

    /** Set a response here to make the Graph API fail instead of succeed. */
    private mixed $graphResponse = null;

    private User $owner;

    private User $doctor;

    private User $reception;

    private User $assistant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->clinic = Clinic::create(['name' => 'Demo Clinic', 'slug' => 'demo', 'phone' => '0120-555-0100', 'status' => ClinicStatus::Active]);

        Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $this->clinic->id,
            'plan_id' => Plan::where('slug', 'premium')->value('id'),
            'status' => SubscriptionStatus::Active,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $this->owner = $this->makeUser(UserRole::ClinicOwner, 'owner@t.test');
        $this->doctor = $this->makeUser(UserRole::Doctor, 'doc@t.test');
        $this->reception = $this->makeUser(UserRole::Receptionist, 'rec@t.test');
        $this->assistant = $this->makeUser(UserRole::ClinicAssistant, 'asst@t.test');

        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.access_token' => 'token',
            'services.whatsapp.phone_number_id' => '1234567890',
            'services.whatsapp.app_secret' => self::SECRET,
            'services.whatsapp.verify_token' => 'verify-me',
        ]);

        Http::fake([
            'graph.facebook.com/*' => fn () => $this->graphResponse
                ?? Http::response(['messages' => [['id' => 'wamid.'.Str::uuid()]]]),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeUser(UserRole $role, string $email): User
    {
        return User::create([
            'name' => $role->label(),
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'clinic_id' => $this->clinic->id,
            'is_active' => true,
        ]);
    }

    private function asClinic(): void
    {
        app(TenantContext::class)->set($this->clinic->id, $this->owner);
    }

    private function enableWhatsApp(bool $approveTemplates = true): void
    {
        $settings = app(NotificationSettingsService::class);
        $settings->settings($this->clinic->id)->update(['whatsapp_enabled' => true]);
        $settings->templates($this->clinic->id);

        if ($approveTemplates) {
            WhatsAppTemplate::withoutGlobalScopes()->where('clinic_id', $this->clinic->id)->update(['status' => 'approved']);
        }
    }

    private function makePatient(?ConsentStatus $consent = ConsentStatus::OptedIn, string $mobile = '9876543210', string $name = 'Asha Rao'): Patient
    {
        $this->asClinic();

        $patient = app(PatientService::class)->create(['name' => $name, 'mobile' => $mobile]);

        if ($consent !== null) {
            app(PatientConsentService::class)->record($patient, $consent, 'clinic_staff', $this->reception->id);
        }

        return $patient->refresh();
    }

    private function book(Patient $patient, array $overrides = []): Appointment
    {
        $this->asClinic();

        return app(AppointmentService::class)->create($overrides + [
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->addDay()->toDateString(),
            'slot_time' => '10:30',
        ]);
    }

    private function templateSent(string $templateName): int
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), '/messages')
            && ($request['template']['name'] ?? null) === $templateName)->count();
    }

    private function anyWhatsAppCalls(): int
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), 'graph.facebook.com'))->count();
    }

    private function signedPost(array $payload): TestResponse
    {
        $json = json_encode($payload);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, self::SECRET),
        ], $json);
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsPayload(array $override = []): array
    {
        $templates = [];
        $events = [];

        foreach (NotificationEvent::cases() as $event) {
            $events[$event->value] = 1;
            $templates[$event->value] = [
                'template_name' => $event->defaultTemplateName(),
                'language' => 'en',
                'body' => $event->defaultBody(),
                'status' => 'approved',
            ];
        }

        return array_replace_recursive([
            'whatsapp_enabled' => 1,
            'push_enabled' => 1,
            'events' => $events,
            'appointment_reminder_hours' => 6,
            'followup_reminder_days' => 2,
            'templates' => $templates,
        ], $override);
    }

    // ------------------------------------------------------------------
    // Sending rules
    // ------------------------------------------------------------------

    public function test_confirmation_is_sent_with_approved_template_and_no_clinical_data(): void
    {
        $this->enableWhatsApp();
        $patient = $this->makePatient();

        $appointment = $this->book($patient);

        $this->assertSame(1, $this->templateSent('clinic_appointment_confirmation'));

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/1234567890/messages')) {
                return false;
            }

            $params = collect($request['template']['components'][0]['parameters'])->pluck('text')->all();

            return $request['to'] === '919876543210'
                && $request['type'] === 'template'
                && $request['template']['language']['code'] === 'en'
                && $params[0] === 'Asha Rao'
                && in_array('Demo Clinic', $params, true);
        });

        $message = WhatsAppMessage::firstOrFail();
        $this->assertSame(WhatsAppMessageStatus::Sent, $message->status);
        $this->assertNotNull($message->wamid);
        $this->assertSame($appointment->id, $message->appointment_id);
        $this->assertSame($this->doctor->id, $message->doctor_id);
        $this->assertStringContainsString('Asha Rao', $message->body);
        $this->assertStringContainsString('Reply STOP to opt out', $message->body);
    }

    public function test_nothing_is_sent_or_logged_when_the_clinic_has_not_enabled_whatsapp(): void
    {
        $patient = $this->makePatient();

        $this->book($patient);

        $this->assertSame(0, $this->anyWhatsAppCalls());
        $this->assertSame(0, WhatsAppMessage::count());
    }

    public function test_event_toggle_turns_off_one_message_type(): void
    {
        $this->enableWhatsApp();
        ClinicNotificationSetting::forClinic($this->clinic->id)->update([
            'events' => [NotificationEvent::AppointmentConfirmation->value => false],
        ]);

        $this->book($this->makePatient());

        $this->assertSame(0, $this->anyWhatsAppCalls());
    }

    public function test_patient_without_consent_is_skipped_and_logged(): void
    {
        $this->enableWhatsApp();

        $this->book($this->makePatient(null));

        $this->assertSame(0, $this->anyWhatsAppCalls());
        $this->assertDatabaseHas('whatsapp_messages', ['status' => 'skipped', 'status_reason' => 'no_consent']);
    }

    public function test_opted_out_patient_is_never_messaged(): void
    {
        $this->enableWhatsApp();

        $this->book($this->makePatient(ConsentStatus::OptedOut));

        $this->assertSame(0, $this->anyWhatsAppCalls());
        $this->assertDatabaseHas('whatsapp_messages', ['status' => 'skipped', 'status_reason' => 'patient_opted_out']);
    }

    public function test_unapproved_template_is_never_sent(): void
    {
        $this->enableWhatsApp(approveTemplates: false);

        $this->book($this->makePatient());

        $this->assertSame(0, $this->anyWhatsAppCalls());
        $this->assertDatabaseHas('whatsapp_messages', ['status' => 'skipped', 'status_reason' => 'template_not_approved']);
    }

    public function test_walk_in_visits_do_not_get_a_confirmation(): void
    {
        $this->enableWhatsApp();

        $this->book($this->makePatient(), ['walk_in' => true]);

        $this->assertSame(0, $this->anyWhatsAppCalls());
    }

    public function test_cancellation_message_is_sent(): void
    {
        $this->enableWhatsApp();
        $appointment = $this->book($this->makePatient());

        app(AppointmentService::class)->transition($appointment, AppointmentStatus::Cancelled, 'Doctor unavailable');

        $this->assertSame(1, $this->templateSent('clinic_appointment_cancellation'));
        $this->assertDatabaseHas('whatsapp_messages', ['event' => 'appointment_cancellation', 'status' => 'sent']);
    }

    public function test_reschedule_message_includes_the_previous_and_new_slot(): void
    {
        $this->enableWhatsApp();
        $appointment = $this->book($this->makePatient());
        $newDate = today()->addDays(3)->toDateString();

        app(AppointmentService::class)->update($appointment, ['appointment_date' => $newDate, 'slot_time' => '16:00']);

        $this->assertSame(1, $this->templateSent('clinic_appointment_rescheduled'));

        $body = WhatsAppMessage::where('event', 'appointment_rescheduled')->firstOrFail()->body;
        $this->assertStringContainsString(today()->addDay()->format('d M Y'), $body);
        $this->assertStringContainsString('10:30 AM', $body);
        $this->assertStringContainsString(today()->addDays(3)->format('d M Y'), $body);
        $this->assertStringContainsString('04:00 PM', $body);
    }

    public function test_editing_only_notes_is_not_a_reschedule(): void
    {
        $this->enableWhatsApp();
        $appointment = $this->book($this->makePatient());

        app(AppointmentService::class)->update($appointment, ['notes' => 'Bring old reports']);

        $this->assertSame(0, $this->templateSent('clinic_appointment_rescheduled'));
    }

    public function test_payment_receipt_message_is_sent_when_an_invoice_is_paid(): void
    {
        $this->enableWhatsApp();
        $patient = $this->makePatient();
        $this->asClinic();

        $invoice = app(InvoiceService::class)->create([
            'patient_id' => $patient->id,
            'items' => [['description' => 'Consultation', 'qty' => 1, 'amount' => 500]],
        ]);
        app(InvoiceService::class)->markPaid($invoice, 'upi');

        $this->assertSame(1, $this->templateSent('clinic_payment_receipt'));

        $message = WhatsAppMessage::where('event', 'payment_receipt')->firstOrFail();
        $this->assertSame($invoice->id, $message->invoice_id);
        $this->assertStringContainsString('RCP-00001', $message->body);
        $this->assertStringContainsString('500.00', $message->body);
        // Line items (what was treated) are not part of the receipt message.
        $this->assertStringNotContainsString('Consultation', $message->body);
    }

    public function test_a_message_is_not_sent_twice_for_the_same_event(): void
    {
        $this->enableWhatsApp();
        $appointment = $this->book($this->makePatient());

        app(WhatsAppNotificationService::class)->handle(NotificationEvent::AppointmentConfirmation, $appointment->id);

        $this->assertSame(1, $this->templateSent('clinic_appointment_confirmation'));
        $this->assertSame(1, WhatsAppMessage::count());
    }

    public function test_transient_api_error_is_retried_and_permanent_error_is_recorded(): void
    {
        $this->enableWhatsApp();
        $this->asClinic();
        $appointment = Appointment::create([
            'patient_id' => $this->makePatient()->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->addDay(),
            'slot_time' => '10:30',
            'status' => AppointmentStatus::Scheduled,
            'visit_type' => 'opd',
            'token_number' => 1,
        ]);

        $this->graphResponse = Http::response(['error' => ['code' => 131056, 'message' => 'Pair rate limit hit']], 429);

        try {
            app(WhatsAppNotificationService::class)->handle(NotificationEvent::AppointmentConfirmation, $appointment->id, [], false);
            $this->fail('A transient error on a non-final attempt must be rethrown so the queue retries it.');
        } catch (WhatsAppApiException $e) {
            $this->assertTrue($e->retryable);
        }

        $this->assertSame(WhatsAppMessageStatus::Queued, WhatsAppMessage::firstOrFail()->status);

        // The final attempt gives up and records the failure.
        app(WhatsAppNotificationService::class)->handle(NotificationEvent::AppointmentConfirmation, $appointment->id, [], true);
        $this->assertSame(WhatsAppMessageStatus::Failed, WhatsAppMessage::firstOrFail()->status);
        $this->assertSame('131056', WhatsAppMessage::firstOrFail()->error_code);
    }

    // ------------------------------------------------------------------
    // Reminders
    // ------------------------------------------------------------------

    private function scheduledAppointment(Patient $patient, string $date, string $slot): Appointment
    {
        $this->asClinic();

        return Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => $date,
            'slot_time' => $slot,
            'status' => AppointmentStatus::Scheduled,
            'visit_type' => 'opd',
            'token_number' => 1,
        ]);
    }

    public function test_appointment_reminder_goes_out_once_inside_the_configured_window(): void
    {
        $this->enableWhatsApp();
        ClinicNotificationSetting::forClinic($this->clinic->id)->update(['appointment_reminder_hours' => 24]);
        $this->scheduledAppointment($this->makePatient(), '2026-12-02', '09:00'); // 09:00 IST

        // 28.5 hours before: too early.
        Carbon::setTestNow(Carbon::parse('2026-11-30 23:00:00', 'UTC'));
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->assertSame(0, $this->templateSent('clinic_appointment_reminder'));

        // 18.5 hours before: due.
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'UTC'));
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->assertSame(1, $this->templateSent('clinic_appointment_reminder'));

        // Running again must not send a second reminder.
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->assertSame(1, $this->templateSent('clinic_appointment_reminder'));
    }

    public function test_reminder_timing_is_configurable_per_clinic(): void
    {
        $this->enableWhatsApp();
        ClinicNotificationSetting::forClinic($this->clinic->id)->update(['appointment_reminder_hours' => 2]);
        $this->scheduledAppointment($this->makePatient(), '2026-12-02', '09:00');

        // 18.5 hours before is outside a 2 hour window.
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'UTC'));
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->assertSame(0, $this->templateSent('clinic_appointment_reminder'));

        // 1.5 hours before is inside it.
        Carbon::setTestNow(Carbon::parse('2026-12-02 02:00:00', 'UTC'));
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->assertSame(1, $this->templateSent('clinic_appointment_reminder'));
    }

    public function test_reminders_skip_patients_who_have_not_opted_in_without_logging_noise(): void
    {
        $this->enableWhatsApp();
        $this->scheduledAppointment($this->makePatient(null), '2026-12-02', '09:00');

        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'UTC'));
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();

        $this->assertSame(0, $this->anyWhatsAppCalls());
        $this->assertSame(0, WhatsAppMessage::count());
    }

    public function test_followup_reminder_is_sent_the_configured_days_before(): void
    {
        $this->enableWhatsApp();
        $patient = $this->makePatient();
        $this->asClinic();

        Followup::create([
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'followup_date' => '2026-12-02',
            'status' => 'pending',
            'notes' => 'Review blood sugar results',
        ]);

        // Before 9:00 AM clinic time nothing goes out.
        Carbon::setTestNow(Carbon::parse('2026-12-01 01:00:00', 'UTC')); // 06:30 IST
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->assertSame(0, $this->templateSent('clinic_followup_reminder'));

        Carbon::setTestNow(Carbon::parse('2026-12-01 05:00:00', 'UTC')); // 10:30 IST
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->artisan('notifications:dispatch-reminders')->assertSuccessful();
        $this->assertSame(1, $this->templateSent('clinic_followup_reminder'));

        $body = WhatsAppMessage::where('event', 'followup_reminder')->firstOrFail()->body;
        $this->assertStringContainsString('02 Dec 2026', $body);
        $this->assertStringNotContainsString('blood sugar', $body);
    }

    // ------------------------------------------------------------------
    // Webhook: verification, delivery tracking, opt-out
    // ------------------------------------------------------------------

    public function test_webhook_verification_handshake(): void
    {
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=98765')
            ->assertOk()
            ->assertSee('98765');

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=98765')
            ->assertForbidden();
    }

    public function test_webhook_rejects_unsigned_and_badly_signed_requests(): void
    {
        $this->postJson('/webhooks/whatsapp', ['entry' => []])->assertForbidden();

        $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=deadbeef',
        ], '{"entry":[]}')->assertForbidden();
    }

    private function statusPayload(string $wamid, string $status, ?array $errors = null): array
    {
        return ['entry' => [['changes' => [['value' => ['statuses' => [[
            'id' => $wamid,
            'status' => $status,
            'timestamp' => (string) now()->getTimestamp(),
            'recipient_id' => '919876543210',
        ] + ($errors === null ? [] : ['errors' => $errors])]]]]]]];
    }

    public function test_delivery_status_is_tracked_and_never_moves_backwards(): void
    {
        $message = WhatsAppMessage::factory()->create([
            'clinic_id' => $this->clinic->id,
            'status' => WhatsAppMessageStatus::Sent,
            'wamid' => 'wamid.TRACK',
            'sent_at' => now(),
        ]);

        $this->signedPost($this->statusPayload('wamid.TRACK', 'delivered'))->assertOk();
        $this->assertSame(WhatsAppMessageStatus::Delivered, $message->fresh()->status);
        $this->assertNotNull($message->fresh()->delivered_at);

        $this->signedPost($this->statusPayload('wamid.TRACK', 'read'))->assertOk();
        $this->assertSame(WhatsAppMessageStatus::Read, $message->fresh()->status);

        // A late "sent" or "delivered" must not downgrade a read message.
        $this->signedPost($this->statusPayload('wamid.TRACK', 'sent'));
        $this->signedPost($this->statusPayload('wamid.TRACK', 'delivered'));
        $this->assertSame(WhatsAppMessageStatus::Read, $message->fresh()->status);
    }

    public function test_failed_delivery_status_records_the_error(): void
    {
        $message = WhatsAppMessage::factory()->create([
            'clinic_id' => $this->clinic->id,
            'status' => WhatsAppMessageStatus::Sent,
            'wamid' => 'wamid.FAIL',
        ]);

        $this->signedPost($this->statusPayload('wamid.FAIL', 'failed', [['code' => 131026, 'title' => 'Message undeliverable']]))->assertOk();

        $message->refresh();
        $this->assertSame(WhatsAppMessageStatus::Failed, $message->status);
        $this->assertSame('131026', $message->error_code);
        $this->assertSame('Message undeliverable', $message->status_reason);
    }

    public function test_unknown_message_ids_are_ignored(): void
    {
        $this->signedPost($this->statusPayload('wamid.UNKNOWN', 'delivered'))
            ->assertOk()
            ->assertJson(['statuses' => 0]);
    }

    private function inboundPayload(string $from, string $text): array
    {
        return ['entry' => [['changes' => [['value' => ['messages' => [[
            'from' => $from,
            'id' => 'wamid.IN',
            'type' => 'text',
            'text' => ['body' => $text],
        ]]]]]]]];
    }

    public function test_patient_can_opt_out_and_back_in_by_replying(): void
    {
        $this->enableWhatsApp();
        $patient = $this->makePatient(ConsentStatus::OptedIn, '98765 43210');

        $this->signedPost($this->inboundPayload('919876543210', ' stop. '))
            ->assertOk()
            ->assertJson(['consents' => 1]);

        $patient->refresh();
        $this->assertSame(ConsentStatus::OptedOut, $patient->whatsapp_consent_status);
        $this->assertDatabaseHas('patient_notification_consents', [
            'patient_id' => $patient->id, 'status' => 'opted_out', 'source' => 'patient_reply',
        ]);
        // The patient messaged us first, so a free-text acknowledgement is allowed.
        Http::assertSent(fn (Request $request) => ($request['type'] ?? null) === 'text'
            && str_contains($request['text']['body'], 'unsubscribed'));

        // Opted-out patients get nothing.
        $this->book($patient);
        $this->assertSame(0, $this->templateSent('clinic_appointment_confirmation'));
        $this->assertDatabaseHas('whatsapp_messages', ['status' => 'skipped', 'status_reason' => 'patient_opted_out']);

        $this->signedPost($this->inboundPayload('919876543210', 'START'))->assertOk();
        $this->assertSame(ConsentStatus::OptedIn, $patient->fresh()->whatsapp_consent_status);
    }

    public function test_ordinary_replies_do_not_change_consent(): void
    {
        $patient = $this->makePatient();

        $this->signedPost($this->inboundPayload('919876543210', 'Please cancel my appointment'))
            ->assertOk()
            ->assertJson(['consents' => 0]);

        $this->assertSame(ConsentStatus::OptedIn, $patient->fresh()->whatsapp_consent_status);
    }

    // ------------------------------------------------------------------
    // Consent management (web)
    // ------------------------------------------------------------------

    public function test_receptionist_and_doctor_can_record_consent_with_history(): void
    {
        $patient = $this->makePatient(null);

        $this->actingAs($this->reception)
            ->post(route('clinic.patients.consent.store', $patient), ['status' => 'opted_in', 'notes' => 'Agreed at front desk'])
            ->assertRedirect();

        $this->assertSame(ConsentStatus::OptedIn, $patient->fresh()->whatsapp_consent_status);

        $this->actingAs($this->doctor)
            ->post(route('clinic.patients.consent.store', $patient), ['status' => 'opted_out'])
            ->assertRedirect();

        $this->assertSame(ConsentStatus::OptedOut, $patient->fresh()->whatsapp_consent_status);
        $this->assertSame(2, $patient->notificationConsents()->count());

        // Repeating the current state adds nothing to the history.
        $this->post(route('clinic.patients.consent.store', $patient), ['status' => 'opted_out']);
        $this->assertSame(2, $patient->notificationConsents()->count());

        $this->get(route('clinic.patients.show', ['patient' => $patient, 'tab' => 'messaging']))
            ->assertOk()
            ->assertSee('WhatsApp consent')
            ->assertSee('Agreed at front desk');
    }

    public function test_assistant_can_view_but_not_change_consent(): void
    {
        $patient = $this->makePatient(null);

        $this->actingAs($this->assistant)
            ->post(route('clinic.patients.consent.store', $patient), ['status' => 'opted_in'])
            ->assertForbidden();

        $this->get(route('clinic.patients.show', $patient))->assertOk()->assertSee('Messaging');
        $this->assertSame(ConsentStatus::Unknown, $patient->fresh()->whatsapp_consent_status);
    }

    public function test_registration_checkbox_records_opt_in_only_when_ticked(): void
    {
        $this->actingAs($this->reception)->post(route('clinic.patients.store'), [
            'name' => 'Consenting Patient', 'mobile' => '9000011111', 'whatsapp_consent' => '1',
        ])->assertRedirect();
        $this->actingAs($this->reception)->post(route('clinic.patients.store'), [
            'name' => 'Silent Patient', 'mobile' => '9000022222', 'whatsapp_consent' => '0',
        ])->assertRedirect();

        $this->assertSame(ConsentStatus::OptedIn, Patient::where('mobile', '9000011111')->firstOrFail()->whatsapp_consent_status);
        $this->assertSame(ConsentStatus::Unknown, Patient::where('mobile', '9000022222')->firstOrFail()->whatsapp_consent_status);
        $this->assertDatabaseHas('patient_notification_consents', ['source' => 'registration', 'status' => 'opted_in']);
    }

    public function test_registration_checkbox_is_ignored_without_consent_permission(): void
    {
        $this->actingAs($this->assistant)->post(route('clinic.patients.store'), [
            'name' => 'Sneaky', 'mobile' => '9000033333', 'whatsapp_consent' => '1',
        ])->assertRedirect();

        $this->assertSame(ConsentStatus::Unknown, Patient::where('mobile', '9000033333')->firstOrFail()->whatsapp_consent_status);
    }

    // ------------------------------------------------------------------
    // Settings, templates and permissions
    // ------------------------------------------------------------------

    public function test_only_the_owner_can_manage_notification_settings(): void
    {
        $this->actingAs($this->owner)->get(route('clinic.notification-settings.edit'))
            ->assertOk()
            ->assertSee('Notification settings')
            ->assertSee('clinic_appointment_confirmation')
            ->assertSee('Submit to Meta as:', false);

        foreach ([$this->doctor, $this->reception, $this->assistant] as $user) {
            $this->actingAs($user)->get(route('clinic.notification-settings.edit'))->assertForbidden();
            $this->put(route('clinic.notification-settings.update'), $this->settingsPayload())->assertForbidden();
        }
    }

    public function test_owner_configures_channels_timing_and_templates(): void
    {
        $payload = $this->settingsPayload([
            'whatsapp_enabled' => 1,
            'push_enabled' => 0,
            'appointment_reminder_hours' => 3,
            'followup_reminder_days' => 4,
            'templates' => [
                'appointment_reminder' => [
                    'template_name' => 'my_reminder_v2',
                    'body' => 'Hi {{patient_name}}, see you at {{clinic_name}} on {{appointment_date}}. Reply STOP to opt out.',
                    'status' => 'pending',
                ],
            ],
        ]);
        unset($payload['events'][NotificationEvent::PaymentReceipt->value]);

        $this->actingAs($this->owner)->put(route('clinic.notification-settings.update'), $payload)
            ->assertRedirect(route('clinic.notification-settings.edit'));

        $settings = ClinicNotificationSetting::forClinic($this->clinic->id);
        $this->assertTrue($settings->whatsapp_enabled);
        $this->assertFalse($settings->push_enabled);
        $this->assertSame(3, $settings->appointment_reminder_hours);
        $this->assertSame(4, $settings->followup_reminder_days);
        $this->assertTrue($settings->isEventEnabled(NotificationEvent::AppointmentReminder));
        $this->assertFalse($settings->isEventEnabled(NotificationEvent::PaymentReceipt));

        $template = WhatsAppTemplate::where('event', 'appointment_reminder')->firstOrFail();
        $this->assertSame('my_reminder_v2', $template->template_name);
        $this->assertSame('pending', $template->status);
        $this->assertSame('Hi {{1}}, see you at {{2}} on {{3}}. Reply STOP to opt out.', $template->metaBody());
    }

    public function test_templates_cannot_reference_clinical_data(): void
    {
        $payload = $this->settingsPayload(['templates' => ['appointment_reminder' => [
            'body' => 'Hi {{patient_name}}, your diagnosis is {{diagnosis}}. Reply STOP to opt out.',
        ]]]);

        $this->actingAs($this->owner)->put(route('clinic.notification-settings.update'), $payload)
            ->assertSessionHasErrors('templates.appointment_reminder.body');

        $payload = $this->settingsPayload(['templates' => ['payment_receipt' => [
            'body' => 'Hi {{prescription}}, thanks. Reply STOP to opt out.',
        ]]]);

        $this->put(route('clinic.notification-settings.update'), $payload)
            ->assertSessionHasErrors('templates.payment_receipt.body');
    }

    public function test_template_cannot_start_or_end_with_a_placeholder_or_use_a_bad_name(): void
    {
        $this->actingAs($this->owner)->put(route('clinic.notification-settings.update'), $this->settingsPayload([
            'templates' => ['appointment_reminder' => ['body' => '{{patient_name}} is booked at {{clinic_name}}']],
        ]))->assertSessionHasErrors('templates.appointment_reminder.body');

        $this->put(route('clinic.notification-settings.update'), $this->settingsPayload([
            'templates' => ['appointment_reminder' => ['template_name' => 'Bad Name!']],
        ]))->assertSessionHasErrors('templates.appointment_reminder.template_name');

        $this->put(route('clinic.notification-settings.update'), $this->settingsPayload(['appointment_reminder_hours' => 0]))
            ->assertSessionHasErrors('appointment_reminder_hours');
    }

    public function test_editing_an_approved_template_requires_approval_again(): void
    {
        $this->actingAs($this->owner)->put(route('clinic.notification-settings.update'), $this->settingsPayload())->assertRedirect();
        $this->assertSame('approved', WhatsAppTemplate::where('event', 'payment_receipt')->value('status'));

        $this->put(route('clinic.notification-settings.update'), $this->settingsPayload(['templates' => ['payment_receipt' => [
            'body' => 'Hi {{patient_name}}, we got Rs. {{amount}} at {{clinic_name}}. Reply STOP to opt out.',
        ]]]))->assertRedirect();

        $this->assertSame('pending', WhatsAppTemplate::where('event', 'payment_receipt')->value('status'));
    }

    // ------------------------------------------------------------------
    // Message log
    // ------------------------------------------------------------------

    public function test_doctor_sees_only_their_own_messages_and_receptionist_sees_all(): void
    {
        $other = $this->makeUser(UserRole::Doctor, 'other@t.test');

        WhatsAppMessage::factory()->create(['clinic_id' => $this->clinic->id, 'doctor_id' => $this->doctor->id, 'recipient' => '919000000001']);
        WhatsAppMessage::factory()->create(['clinic_id' => $this->clinic->id, 'doctor_id' => $other->id, 'recipient' => '919000000002']);

        $this->actingAs($this->doctor)->get(route('clinic.notifications.index'))
            ->assertOk()
            ->assertSee('+919000000001')
            ->assertDontSee('+919000000002');

        $this->actingAs($this->reception)->get(route('clinic.notifications.index'))
            ->assertOk()
            ->assertSee('+919000000001')
            ->assertSee('+919000000002');

        $this->actingAs($this->assistant)->get(route('clinic.notifications.index'))->assertForbidden();
    }

    public function test_receptionist_can_retry_a_failed_message(): void
    {
        $this->enableWhatsApp();
        $patient = $this->makePatient();

        $message = WhatsAppMessage::factory()->create([
            'clinic_id' => $this->clinic->id,
            'patient_id' => $patient->id,
            'event' => NotificationEvent::PaymentReceipt,
            'recipient' => '919876543210',
            'variables' => ['patient_name' => 'Asha Rao', 'clinic_name' => 'Demo Clinic', 'amount' => '500.00', 'receipt_no' => 'RCP-00001'],
            'status' => WhatsAppMessageStatus::Failed,
            'status_reason' => 'Timeout',
            'failed_at' => now(),
        ]);

        $this->actingAs($this->reception)->post(route('clinic.notifications.retry', $message))->assertRedirect();

        $this->assertSame(WhatsAppMessageStatus::Sent, $message->fresh()->status);
        $this->assertNotNull($message->fresh()->wamid);

        // Only failed messages can be retried, and doctors cannot retry at all.
        $this->post(route('clinic.notifications.retry', $message))->assertSessionHasErrors('message');
        $this->actingAs($this->doctor)->post(route('clinic.notifications.retry', $message))->assertForbidden();
    }

    public function test_messages_of_another_clinic_are_not_reachable(): void
    {
        $other = Clinic::create(['name' => 'Other', 'slug' => 'other', 'status' => ClinicStatus::Active]);
        $foreign = WhatsAppMessage::factory()->create([
            'clinic_id' => $other->id,
            'status' => WhatsAppMessageStatus::Failed,
            'recipient' => '919111111111',
        ]);

        $this->actingAs($this->reception)->post(route('clinic.notifications.retry', $foreign))->assertNotFound();
        $this->get(route('clinic.notifications.index'))->assertOk()->assertDontSee('+919111111111');
    }

    // ------------------------------------------------------------------
    // Firebase push
    // ------------------------------------------------------------------

    public function test_doctor_gets_a_push_when_an_appointment_is_booked(): void
    {
        DeviceToken::create(['clinic_id' => $this->clinic->id, 'user_id' => $this->doctor->id, 'token' => 'device-token-1', 'platform' => 'android']);

        $this->mock(FcmService::class, function ($mock): void {
            $mock->shouldReceive('send')->once()->withArgs(function ($tokens, string $title, string $body, array $data): bool {
                return $title === 'New appointment'
                    && str_contains($body, 'Asha Rao')
                    && $data['type'] === 'appointment_booked';
            })->andReturnTrue();
        });

        $this->book($this->makePatient());
    }

    public function test_push_respects_the_clinic_setting(): void
    {
        DeviceToken::create(['clinic_id' => $this->clinic->id, 'user_id' => $this->doctor->id, 'token' => 'device-token-1', 'platform' => 'android']);
        ClinicNotificationSetting::forClinic($this->clinic->id)->update(['push_enabled' => false]);

        $this->mock(FcmService::class, function ($mock): void {
            $mock->shouldReceive('send')->never();
        });

        $this->book($this->makePatient());
    }

    private function fakeFirebaseCredentials(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        $path = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($path, json_encode(['client_email' => 'svc@demo.iam.gserviceaccount.com', 'private_key' => $pem, 'project_id' => 'demo-project']));

        config(['services.fcm.credentials' => $path, 'services.fcm.project_id' => null]);
    }

    public function test_fcm_sends_through_the_http_v1_api(): void
    {
        $this->fakeFirebaseCredentials();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/demo-project/messages/1']),
        ]);

        $this->assertTrue(app(FcmService::class)->send(['tok-a', 'tok-b'], 'Hello', 'World', ['appointment_id' => 5]));

        Http::assertSentCount(3); // one OAuth exchange, two messages
        Http::assertSent(fn (Request $request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/demo-project/messages:send'
            && $request->hasHeader('Authorization', 'Bearer ya29.test')
            && $request['message']['token'] === 'tok-a'
            && $request['message']['data'] === ['appointment_id' => '5']);
    }

    public function test_fcm_forgets_tokens_google_reports_as_unregistered(): void
    {
        $this->fakeFirebaseCredentials();
        DeviceToken::create(['clinic_id' => $this->clinic->id, 'user_id' => $this->doctor->id, 'token' => 'dead-token', 'platform' => 'android']);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNREGISTERED']], 404),
        ]);

        $this->assertFalse(app(FcmService::class)->send(['dead-token'], 'Hello', 'World'));
        $this->assertDatabaseMissing('device_tokens', ['token' => 'dead-token']);
    }

    public function test_fcm_is_a_quiet_no_op_without_credentials(): void
    {
        config(['services.fcm.credentials' => null]);
        Http::fake();

        $this->assertTrue(app(FcmService::class)->send(['tok'], 'Hello', 'World'));
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    public function test_mobile_numbers_are_normalised_for_whatsapp(): void
    {
        $this->assertSame('919876543210', PhoneNumber::toWhatsAppId('98765 43210'));
        $this->assertSame('919876543210', PhoneNumber::toWhatsAppId('+91-98765-43210'));
        $this->assertSame('919876543210', PhoneNumber::toWhatsAppId('09876543210'));
        $this->assertSame('14155550123', PhoneNumber::toWhatsAppId('+1 415 555 0123'));
        $this->assertNull(PhoneNumber::toWhatsAppId('12345'));
        $this->assertNull(PhoneNumber::toWhatsAppId(null));
    }

    public function test_no_receipt_message_is_sent_for_an_unpaid_invoice(): void
    {
        $this->enableWhatsApp();
        $patient = $this->makePatient();
        $this->asClinic();

        $invoice = app(InvoiceService::class)->create([
            'patient_id' => $patient->id,
            'items' => [['description' => 'Consultation', 'qty' => 1, 'amount' => 500]],
        ]);

        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertNull(app(WhatsAppNotificationService::class)->handle(NotificationEvent::PaymentReceipt, $invoice->id));
        $this->assertSame(0, WhatsAppMessage::count());
    }
}
