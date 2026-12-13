<?php

namespace Tests\Feature;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Jobs\SendAppointmentReminderJob;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Otp;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Patient\PatientService;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Authentication hardening, rate limiting, input handling (XSS, CSRF, SQL
 * injection, uploads), sensitive data exposure and API performance guards.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $doctor;

    private User $reception;

    private User $assistant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->clinic = Clinic::create(['name' => 'Demo', 'slug' => 'demo', 'status' => ClinicStatus::Active]);

        Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $this->clinic->id,
            'plan_id' => Plan::where('slug', 'premium')->value('id'),
            'status' => SubscriptionStatus::Active,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        $this->owner = $this->makeUser(UserRole::ClinicOwner, 'owner@t.test', '9000000001');
        $this->doctor = $this->makeUser(UserRole::Doctor, 'doc@t.test', '9000000002');
        $this->reception = $this->makeUser(UserRole::Receptionist, 'rec@t.test', '9000000003');
        $this->assistant = $this->makeUser(UserRole::ClinicAssistant, 'asst@t.test', '9000000004');
    }

    private function makeUser(UserRole $role, string $email, string $mobile): User
    {
        return User::create([
            'name' => $role->label(),
            'email' => $email,
            'mobile' => $mobile,
            'password' => 'password',
            'role' => $role,
            'clinic_id' => $this->clinic->id,
            'is_active' => true,
        ]);
    }

    private function makePatient(string $name = 'Asha Rao', string $mobile = '9876543210', ?string $notes = null): Patient
    {
        app(TenantContext::class)->set($this->clinic->id, $this->owner);

        return app(PatientService::class)->create(['name' => $name, 'mobile' => $mobile, 'notes' => $notes]);
    }

    // ---------------------------------------------------------------------
    // Authentication and password security
    // ---------------------------------------------------------------------

    public function test_api_login_locks_out_after_repeated_failures_even_with_correct_password(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'password'])
            ->assertTooManyRequests()
            ->assertJsonValidationErrors('login');
    }

    public function test_web_login_locks_out_after_repeated_failures(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login'), ['login' => 'doc@t.test', 'password' => 'wrong']);
        }

        $this->post(route('login'), ['login' => 'doc@t.test', 'password' => 'password'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_account_lockout_applies_across_ip_addresses(): void
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($attempt + 1)])
                ->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'password'])
            ->assertTooManyRequests();
    }

    public function test_successful_login_clears_failed_attempts(): void
    {
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'wrong']);
        }

        $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'password'])->assertOk();

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'wrong'])->assertUnprocessable();
        }
    }

    public function test_unknown_and_wrong_password_logins_get_the_same_generic_error(): void
    {
        $unknown = $this->postJson('/api/v1/auth/login', ['login' => 'nobody@t.test', 'password' => 'wrong'])
            ->assertUnprocessable()->json('errors.login.0');
        $wrong = $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'wrong'])
            ->assertUnprocessable()->json('errors.login.0');

        $this->assertSame($unknown, $wrong);
    }

    public function test_weak_passwords_are_rejected_everywhere_passwords_are_set(): void
    {
        $this->actingAs($this->owner)->post(route('clinic.staff.store'), [
            'name' => 'Weak',
            'email' => 'weak@t.test',
            'mobile' => '9000000011',
            'password' => 'onlyletters',
            'role' => UserRole::Receptionist->value,
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->owner)->post(route('clinic.staff.store'), [
            'name' => 'Short',
            'email' => 'short@t.test',
            'mobile' => '9000000012',
            'password' => 'ab1',
            'role' => UserRole::Receptionist->value,
        ])->assertSessionHasErrors('password');

        Sanctum::actingAs($this->doctor);
        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ])->assertJsonValidationErrors('password');

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'better-pass-9',
            'password_confirmation' => 'better-pass-9',
        ])->assertOk();
    }

    public function test_passwords_are_stored_hashed(): void
    {
        $this->assertNotSame('password', $this->doctor->getRawOriginal('password'));
        $this->assertStringStartsWith('$2y$', $this->doctor->getRawOriginal('password'));
    }

    public function test_api_tokens_expire(): void
    {
        $token = $this->postJson('/api/v1/auth/login', ['login' => 'doc@t.test', 'password' => 'password'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->travel((int) config('sanctum.expiration') + 1)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_changing_mobile_number_clears_its_verification(): void
    {
        $this->doctor->forceFill(['mobile_verified_at' => now()])->save();

        Sanctum::actingAs($this->doctor);
        $this->putJson('/api/v1/auth/profile', ['mobile' => '9000000099'])->assertOk();

        $this->assertNull($this->doctor->fresh()->mobile_verified_at);
    }

    // ---------------------------------------------------------------------
    // OTP and rate limiting
    // ---------------------------------------------------------------------

    public function test_otp_is_burned_after_too_many_wrong_codes(): void
    {
        $code = $this->postJson('/api/v1/auth/otp/send', ['identifier' => '9000000002'])
            ->assertOk()->json('debug_code');
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($attempt = 1; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/otp/verify', ['identifier' => '9000000002', 'code' => $wrong])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/otp/verify', ['identifier' => '9000000002', 'code' => $wrong])
            ->assertTooManyRequests();

        // Even the right code no longer works; a new OTP is required.
        $this->postJson('/api/v1/auth/otp/verify', ['identifier' => '9000000002', 'code' => $code])
            ->assertUnprocessable();
        $this->assertNotNull(Otp::firstOrFail()->consumed_at);
        $this->assertNull($this->doctor->fresh()->mobile_verified_at);
    }

    public function test_otp_codes_are_stored_hashed(): void
    {
        $code = $this->postJson('/api/v1/auth/otp/send', ['identifier' => '9000000002'])->json('debug_code');

        $otp = Otp::firstOrFail();
        $this->assertNotSame($code, $otp->code_hash);
        $this->assertArrayNotHasKey('code_hash', $otp->toArray());
    }

    public function test_authenticated_api_is_rate_limited_per_user(): void
    {
        config(['security.api_rate_limit' => 3]);
        Sanctum::actingAs($this->doctor);

        for ($request = 0; $request < 3; $request++) {
            $this->getJson('/api/v1/auth/me')->assertOk();
        }

        $this->getJson('/api/v1/auth/me')->assertTooManyRequests();

        // Another user has an independent budget.
        Sanctum::actingAs($this->reception);
        $this->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_password_reset_endpoints_are_throttled(): void
    {
        for ($request = 0; $request < 5; $request++) {
            $this->post(route('password.update'), ['token' => 'x', 'email' => 'doc@t.test', 'password' => 'a', 'password_confirmation' => 'a']);
        }

        $this->post(route('password.update'), ['token' => 'x', 'email' => 'doc@t.test', 'password' => 'a', 'password_confirmation' => 'a'])
            ->assertTooManyRequests();
    }

    // ---------------------------------------------------------------------
    // Access control matrix
    // ---------------------------------------------------------------------

    public function test_role_permissions_are_enforced_on_web_and_api(): void
    {
        $patient = $this->makePatient();

        // Assistants have no billing, prescription or report access.
        $this->actingAs($this->assistant)->get(route('clinic.invoices.index'))->assertForbidden();
        $this->actingAs($this->assistant)->get(route('clinic.prescriptions.index'))->assertForbidden();
        $this->actingAs($this->assistant)->get(route('clinic.reports.index'))->assertForbidden();
        $this->actingAs($this->assistant)->delete(route('clinic.patients.destroy', $patient))->assertForbidden();

        // Only the owner manages staff and the subscription.
        foreach ([$this->doctor, $this->reception, $this->assistant] as $user) {
            $this->actingAs($user)->get(route('clinic.staff.index'))->assertForbidden();
            $this->actingAs($user)->get(route('clinic.subscription.show'))->assertForbidden();

            Sanctum::actingAs($user);
            $this->postJson('/api/v1/staff', [
                'name' => 'Escalated',
                'email' => 'esc@t.test',
                'password' => 'secret-pass-1',
                'role' => UserRole::Receptionist->value,
            ])->assertForbidden();
            $this->postJson('/api/v1/subscription/order', ['plan_id' => Plan::value('id')])->assertForbidden();
        }

        // Receptionists cannot write prescriptions; doctors cannot bill.
        Sanctum::actingAs($this->reception);
        $this->postJson('/api/v1/prescriptions', ['patient_id' => $patient->id, 'items' => [['medicine_name' => 'X']]])
            ->assertForbidden();

        Sanctum::actingAs($this->doctor);
        $this->postJson('/api/v1/invoices', [
            'patient_id' => $patient->id,
            'items' => [['description' => 'X', 'qty' => 1, 'amount' => 1]],
        ])->assertForbidden();
    }

    public function test_appointment_api_hides_consultation_notes_from_front_desk_roles(): void
    {
        $patient = $this->makePatient();

        Sanctum::actingAs($this->reception);
        $appointmentId = $this->postJson('/api/v1/appointments', [
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/appointments/{$appointmentId}/status", ['status' => 'checked_in'])->assertOk();

        Sanctum::actingAs($this->doctor);
        $consultationId = $this->postJson('/api/v1/consultations', ['appointment_id' => $appointmentId])
            ->assertCreated()->json('data.id');
        $this->putJson("/api/v1/consultations/{$consultationId}", ['diagnosis' => 'Confidential diagnosis'])->assertOk();

        $this->getJson("/api/v1/appointments/{$appointmentId}")
            ->assertOk()
            ->assertJsonPath('data.consultation.id', $consultationId);

        foreach ([$this->reception, $this->assistant] as $user) {
            Sanctum::actingAs($user);
            $response = $this->getJson("/api/v1/appointments/{$appointmentId}")->assertOk();

            $this->assertStringNotContainsString('Confidential diagnosis', $response->getContent());
        }
    }

    public function test_dashboard_api_hides_revenue_from_roles_without_billing_access(): void
    {
        foreach ([$this->doctor, $this->assistant] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/dashboard/summary')
                ->assertOk()
                ->assertJsonPath('data.revenue_today', null)
                ->assertJsonPath('data.invoices_unpaid', null);
        }

        foreach ([$this->owner, $this->reception] as $user) {
            Sanctum::actingAs($user);
            $summary = $this->getJson('/api/v1/dashboard/summary')->assertOk()->json('data');

            $this->assertIsNumeric($summary['revenue_today']);
            $this->assertIsInt($summary['invoices_unpaid']);
        }
    }

    public function test_deactivated_users_lose_their_web_session(): void
    {
        $this->actingAs($this->reception)->get(route('clinic.dashboard'))->assertOk();

        $this->reception->forceFill(['is_active' => false])->save();

        $this->get(route('clinic.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('login');
        $this->assertGuest('web');
    }

    public function test_razorpay_webhook_requires_its_own_secret(): void
    {
        config(['services.razorpay.secret' => 'api-secret', 'services.razorpay.webhook_secret' => null]);

        $body = json_encode(['event' => 'payment.captured', 'payload' => []]);

        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'api-secret'),
        ], $body)->assertStatus(400);
    }

    public function test_owner_cannot_create_super_admins_or_other_owners(): void
    {
        Sanctum::actingAs($this->owner);

        foreach ([UserRole::SuperAdmin, UserRole::ClinicOwner] as $role) {
            $this->postJson('/api/v1/staff', [
                'name' => 'Escalated',
                'email' => 'esc-'.$role->value.'@t.test',
                'mobile' => '9000000020',
                'password' => 'secret-pass-1',
                'role' => $role->value,
            ])->assertJsonValidationErrors('role');
        }

        $this->assertSame(0, User::where('name', 'Escalated')->count());
    }

    public function test_clinic_users_cannot_reach_the_super_admin_panel(): void
    {
        $this->actingAs($this->owner)->get(route('superadmin.dashboard'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('superadmin.clinics.index'))->assertForbidden();
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/patients')->assertUnauthorized();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->withToken('1|not-a-real-token')->getJson('/api/v1/patients')->assertUnauthorized();
        $this->get(route('clinic.patients.index'))->assertRedirect(route('login'));
    }

    // ---------------------------------------------------------------------
    // Injection, XSS and CSRF
    // ---------------------------------------------------------------------

    public function test_patient_input_is_html_escaped(): void
    {
        $payload = '<script>alert("xss")</script>';
        $patient = $this->makePatient($payload, '9876543210', '<img src=x onerror=alert(1)>');

        $this->actingAs($this->owner)->get(route('clinic.patients.index'))
            ->assertOk()
            ->assertDontSee($payload, false)
            ->assertSee(e($payload), false);

        $this->actingAs($this->owner)->get(route('clinic.patients.show', $patient))
            ->assertOk()
            ->assertDontSee($payload, false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_sql_injection_strings_in_search_are_treated_as_text(): void
    {
        $this->makePatient('Asha Rao', '9876543210');
        $this->makePatient('Ravi Kumar', '9876543211');

        Sanctum::actingAs($this->owner);

        foreach (["' OR '1'='1", '1; DROP TABLE patients; --', '%', '_', '\\'] as $term) {
            $this->getJson('/api/v1/patients?q='.urlencode($term))
                ->assertOk()
                ->assertJsonCount(0, 'data');

            $this->actingAs($this->owner)->get(route('clinic.patients.index', ['q' => $term]))->assertOk();
        }

        $this->assertSame(2, Patient::withoutGlobalScopes()->count());
    }

    public function test_web_forms_require_a_csrf_token(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        $this->post(route('login'), ['login' => 'doc@t.test', 'password' => 'password'])->assertStatus(419);
        $this->actingAs($this->owner)->post(route('clinic.patients.store'), ['name' => 'X', 'mobile' => '9876500000'])
            ->assertStatus(419);
        $this->withHeader('Sec-Fetch-Site', 'cross-site')
            ->actingAs($this->owner)->post(route('clinic.patients.store'), ['name' => 'X', 'mobile' => '9876500000'])
            ->assertStatus(419);

        $this->assertSame(0, Patient::withoutGlobalScopes()->count());

        // Signed webhooks are the only exemption.
        $this->postJson(route('webhooks.razorpay'), [])->assertStatus(400);
    }

    public function test_malformed_query_parameters_do_not_cause_server_errors(): void
    {
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/patients?q[]=x')->assertOk();
        $this->getJson('/api/v1/staff?role[]=doctor')->assertOk();
        $this->getJson('/api/v1/prescriptions?q[]=x')->assertOk();
        $this->getJson('/api/v1/appointments?date=not-a-date')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/patients?per_page=-5')->assertOk()->assertJsonPath('meta.per_page', 1);
        $this->getJson('/api/v1/patients?per_page=100000')->assertOk()->assertJsonPath('meta.per_page', 100);
        $this->getJson('/api/v1/patients?page=-1')->assertOk();

        $this->actingAs($this->owner)->get(route('clinic.patients.index', ['from' => 'garbage', 'to' => '2026-13-45']))->assertOk();
        $this->actingAs($this->owner)->get(route('clinic.invoices.index', ['from' => 'garbage']))->assertOk();
    }

    // ---------------------------------------------------------------------
    // File uploads
    // ---------------------------------------------------------------------

    public function test_dangerous_uploads_are_rejected(): void
    {
        Storage::fake('local');
        $patient = $this->makePatient();

        $files = [
            'php script' => UploadedFile::fake()->create('shell.php', 1, 'application/x-php'),
            'php disguised as pdf mime' => UploadedFile::fake()->create('shell.php', 1, 'application/pdf'),
            'double extension' => UploadedFile::fake()->create('report.pdf.php', 1, 'application/pdf'),
            'html' => UploadedFile::fake()->create('page.html', 1, 'text/html'),
            'svg' => UploadedFile::fake()->create('image.svg', 1, 'image/svg+xml'),
            'executable' => UploadedFile::fake()->create('setup.exe', 1, 'application/x-msdownload'),
            'oversized' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf'),
        ];

        foreach ($files as $label => $file) {
            $this->actingAs($this->owner)->post(route('clinic.patients.documents.store', $patient), [
                'title' => $label,
                'file' => $file,
            ])->assertSessionHasErrors('file');
        }

        $this->assertSame(0, PatientDocument::withoutGlobalScopes()->count());

        $this->actingAs($this->owner)->post(route('clinic.patients.documents.store', $patient), [
            'title' => 'Lab report',
            'file' => UploadedFile::fake()->create('report.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $document = PatientDocument::withoutGlobalScopes()->firstOrFail();
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertStringStartsWith("patient-documents/{$this->clinic->id}/{$patient->id}/", $document->file_path);
        $this->assertStringEndsWith('.pdf', $document->file_path);
    }

    public function test_clinic_logo_must_be_a_raster_image(): void
    {
        Storage::fake('public');

        foreach ([
            UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml'),
            UploadedFile::fake()->create('logo.php', 1, 'image/png'),
        ] as $file) {
            $this->actingAs($this->owner)->put(route('clinic.profile.update'), [
                'name' => 'Demo',
                'logo' => $file,
            ])->assertSessionHasErrors('logo');
        }
    }

    public function test_patient_documents_are_only_downloadable_by_authorised_users(): void
    {
        Storage::fake('local');
        $patient = $this->makePatient();

        $this->actingAs($this->owner)->post(route('clinic.patients.documents.store', $patient), [
            'title' => 'Lab report',
            'file' => UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'),
        ]);
        $document = PatientDocument::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->owner)->get(route('clinic.patients.documents.show', [$patient, $document]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $other = $this->makePatient('Other', '9876500001');
        $this->actingAs($this->owner)->get(route('clinic.patients.documents.show', [$other, $document]))->assertNotFound();

        auth()->logout();
        $this->get(route('clinic.patients.documents.show', [$patient, $document]))->assertRedirect(route('login'));
        $this->get('/storage/'.$document->file_path)->assertNotFound();
    }

    // ---------------------------------------------------------------------
    // Sensitive data exposure
    // ---------------------------------------------------------------------

    public function test_api_responses_never_expose_secrets(): void
    {
        Storage::fake('local');
        $patient = $this->makePatient();
        $this->actingAs($this->owner)->post(route('clinic.patients.documents.store', $patient), [
            'title' => 'Lab report',
            'file' => UploadedFile::fake()->create('report.pdf', 10, 'application/pdf'),
        ]);

        $login = $this->postJson('/api/v1/auth/login', ['login' => 'owner@t.test', 'password' => 'password'])->assertOk();
        $this->assertSensitiveFieldsAbsent($login->getContent());

        Sanctum::actingAs($this->owner);

        foreach (['/api/v1/auth/me', '/api/v1/staff', '/api/v1/staff/'.$this->doctor->id, '/api/v1/patients/'.$patient->id, '/api/v1/subscription'] as $uri) {
            $this->assertSensitiveFieldsAbsent($this->getJson($uri)->assertOk()->getContent(), $uri);
        }
    }

    private function assertSensitiveFieldsAbsent(string $json, string $context = ''): void
    {
        foreach (['"password"', '"remember_token"', '$2y$', '"file_path"', 'patient-documents/', '"code_hash"', '"razorpay_signature"', '"key_secret"'] as $needle) {
            $this->assertStringNotContainsString($needle, $json, "{$context} exposes {$needle}");
        }
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        Sanctum::actingAs($this->doctor);
        $this->getJson('/api/v1/auth/me')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_production_errors_do_not_leak_internals(): void
    {
        config(['app.debug' => false]);
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/patients/999999')->assertNotFound();

        $this->assertArrayNotHasKey('exception', $response->json());
        $this->assertArrayNotHasKey('trace', $response->json());
        $this->assertStringNotContainsString('App\\Models', $response->getContent());
    }

    // ---------------------------------------------------------------------
    // Performance guards
    // ---------------------------------------------------------------------

    public function test_large_patient_lists_are_paginated(): void
    {
        for ($index = 0; $index < 30; $index++) {
            $this->makePatient('Bulk '.$index, '98765'.str_pad((string) $index, 5, '0', STR_PAD_LEFT));
        }

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/patients')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 30);

        $this->getJson('/api/v1/patients?per_page=25&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data');
    }

    public function test_date_filters_match_the_whole_day(): void
    {
        $patient = $this->makePatient();

        Sanctum::actingAs($this->reception);
        foreach ([today(), today()->addDay()] as $day) {
            $this->postJson('/api/v1/appointments', [
                'patient_id' => $patient->id,
                'doctor_id' => $this->doctor->id,
                'appointment_date' => $day->toDateString(),
            ])->assertCreated();
        }

        $this->getJson('/api/v1/appointments?date='.today()->toDateString())->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/appointments?date='.today()->addDay()->toDateString())->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/appointments?date='.today()->subDay()->toDateString())->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($this->owner)->get(route('clinic.dashboard'))->assertOk();
        $this->actingAs($this->owner)->get(route('clinic.reports.index'))->assertOk();
    }

    public function test_push_reminders_are_queued_once_per_appointment_per_day(): void
    {
        Queue::fake();
        $patient = $this->makePatient();

        Appointment::create([
            'clinic_id' => $this->clinic->id,
            'patient_id' => $patient->id,
            'doctor_id' => $this->doctor->id,
            'appointment_date' => today()->toDateString(),
            'status' => 'scheduled',
            'token_number' => 1,
        ]);

        $this->artisan('appointments:dispatch-reminders')->assertSuccessful();
        $this->artisan('appointments:dispatch-reminders')->assertSuccessful();

        Queue::assertPushed(SendAppointmentReminderJob::class, 1);
    }

    public function test_queued_jobs_retry_with_backoff(): void
    {
        $job = new SendAppointmentReminderJob(1);

        $this->assertSame(3, $job->tries);
        $this->assertNotEmpty($job->backoff());
        $this->assertLessThan((int) config('queue.connections.database.retry_after'), $job->timeout);
    }
}
