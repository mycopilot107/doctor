<?php

namespace Tests\Feature;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\Patient\PatientService;
use App\Services\Subscription\RazorpayService;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Smoke tests across Phases 1-6 (runs on in-memory SQLite, see phpunit.xml).
 */
class ClinicModulesTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    private User $doctor;

    private User $reception;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->clinic = $this->makeClinic('demo');
        $this->owner = $this->makeUser($this->clinic, UserRole::ClinicOwner, 'owner@t.test', '9000000001');
        $this->doctor = $this->makeUser($this->clinic, UserRole::Doctor, 'doc@t.test', '9000000002');
        $this->reception = $this->makeUser($this->clinic, UserRole::Receptionist, 'rec@t.test', '9000000003');
    }

    private function makeClinic(string $slug, bool $subscribed = true): Clinic
    {
        $clinic = Clinic::create(['name' => ucfirst($slug), 'slug' => $slug, 'status' => ClinicStatus::Active]);

        if ($subscribed) {
            Subscription::withoutGlobalScopes()->create([
                'clinic_id' => $clinic->id,
                'plan_id' => Plan::where('slug', 'premium')->value('id'),
                'status' => SubscriptionStatus::Active,
                'starts_at' => now(),
                'ends_at' => now()->addMonth(),
            ]);
        }

        return $clinic;
    }

    private function makeUser(?Clinic $clinic, UserRole $role, string $email, ?string $mobile = null): User
    {
        return User::create([
            'name' => $role->label(),
            'email' => $email,
            'mobile' => $mobile,
            'password' => 'password',
            'role' => $role,
            'clinic_id' => $clinic?->id,
            'is_active' => true,
        ]);
    }

    private function expireSubscription(): void
    {
        Subscription::withoutGlobalScopes()->where('clinic_id', $this->clinic->id)->update([
            'status' => SubscriptionStatus::Expired->value,
            'ends_at' => now()->subDay(),
        ]);
    }

    private function createPatient(string $mobile = '9876543210'): int
    {
        Sanctum::actingAs($this->reception);

        return $this->postJson('/api/v1/patients', ['name' => 'Asha Rao', 'mobile' => $mobile, 'gender' => 'female'])
            ->assertCreated()
            ->json('data.id');
    }

    public function test_staff_api_is_owner_only_and_clinic_scoped(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/staff', [
            'name' => 'New Doc',
            'email' => 'new@t.test',
            'mobile' => '9111111111',
            'password' => 'secret-pass-1',
            'role' => 'doctor',
        ])->assertCreated()->assertJsonPath('data.role', 'doctor');

        $this->getJson('/api/v1/staff')->assertOk()->assertJsonCount(3, 'data');

        $other = $this->makeClinic('other');
        $stranger = $this->makeUser($other, UserRole::Doctor, 'stranger@t.test');
        $this->getJson('/api/v1/staff/'.$stranger->id)->assertNotFound();

        $this->putJson('/api/v1/staff/'.$this->doctor->id, ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);

        Sanctum::actingAs($this->reception);
        $this->getJson('/api/v1/staff')->assertForbidden();
        $this->postJson('/api/v1/staff', [])->assertForbidden();
    }

    public function test_patients_get_sequential_uhid_and_are_isolated_by_clinic(): void
    {
        $first = $this->createPatient('9876543210');
        $second = $this->createPatient('9876543211');

        $this->assertSame(
            ['C'.sprintf('%03d', $this->clinic->id).'-00001', 'C'.sprintf('%03d', $this->clinic->id).'-00002'],
            [Patient::find($first)->uhid, Patient::find($second)->uhid],
        );

        $this->getJson('/api/v1/patients?q=9876543211')->assertOk()->assertJsonCount(1, 'data');

        $other = $this->makeClinic('other');
        $outsider = $this->makeUser($other, UserRole::Receptionist, 'out@t.test');
        Sanctum::actingAs($outsider);

        $this->getJson('/api/v1/patients/'.$first)->assertNotFound();
        $this->getJson('/api/v1/patients')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_full_visit_flow_appointment_consultation_invoice(): void
    {
        $patientId = $this->createPatient();

        // Book two appointments: tokens increment per clinic + day.
        $payload = ['patient_id' => $patientId, 'doctor_id' => $this->doctor->id, 'appointment_date' => today()->toDateString()];
        $a1 = $this->postJson('/api/v1/appointments', $payload)->assertCreated()->assertJsonPath('data.token_number', 1)->json('data.id');
        $this->postJson('/api/v1/appointments', $payload)->assertCreated()->assertJsonPath('data.token_number', 2);

        // Invalid transition is rejected.
        $this->patchJson("/api/v1/appointments/{$a1}/status", ['status' => 'completed'])->assertStatus(422);
        $this->patchJson("/api/v1/appointments/{$a1}/status", ['status' => 'checked_in'])
            ->assertOk()->assertJsonPath('data.status', 'checked_in');

        // Receptionist cannot write consultations.
        $this->postJson('/api/v1/consultations', ['appointment_id' => $a1])->assertForbidden();

        // Doctor can, with prescriptions, and completes the visit.
        Sanctum::actingAs($this->doctor);
        $consultationId = $this->postJson('/api/v1/consultations', [
            'appointment_id' => $a1,
            'chief_complaint' => 'Fever',
            'diagnosis' => 'Viral',
            'mark_completed' => true,
            'prescriptions' => [['medicine_name' => 'Paracetamol', 'dosage' => '500mg', 'frequency' => '1-0-1', 'duration' => '3 days']],
        ])->assertCreated()->assertJsonCount(1, 'data.prescriptions')->json('data.id');

        $this->getJson("/api/v1/appointments/{$a1}")->assertJsonPath('data.status', 'completed');
        $this->postJson('/api/v1/consultations', ['appointment_id' => $a1])->assertStatus(422);
        $this->postJson("/api/v1/consultations/{$consultationId}/prescriptions", ['medicine_name' => 'ORS'])->assertCreated();

        // Doctors do not see billing.
        $this->getJson('/api/v1/invoices')->assertForbidden();

        // Receptionist bills the visit.
        Sanctum::actingAs($this->reception);
        $invoice = $this->postJson('/api/v1/invoices', [
            'appointment_id' => $a1,
            'tax_percent' => 18,
            'items' => [
                ['description' => 'Consultation', 'qty' => 1, 'amount' => 500],
                ['description' => 'Injection', 'qty' => 2, 'amount' => 100.5],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.invoice_no', 'INV-00001')
            ->assertJsonPath('data.subtotal', '701.00')
            ->assertJsonPath('data.tax', '126.18')
            ->assertJsonPath('data.total', '827.18')
            ->assertJsonPath('data.status', 'unpaid')
            ->json('data.id');

        $this->postJson("/api/v1/invoices/{$invoice}/pay", ['payment_method' => 'upi'])
            ->assertOk()->assertJsonPath('data.status', 'paid');
        $this->postJson("/api/v1/invoices/{$invoice}/pay", ['payment_method' => 'cash'])->assertStatus(422);
        $this->putJson("/api/v1/invoices/{$invoice}", ['items' => [['description' => 'x', 'qty' => 1, 'amount' => 1]]])
            ->assertForbidden();
    }

    public function test_subscription_gate_blocks_clinic_api_but_not_billing_portal(): void
    {
        $this->expireSubscription();

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/patients')->assertStatus(402)->assertJsonPath('code', 'subscription_inactive');
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('subscription.has_access', false);

        // Not configured, no manual activation -> clear error.
        $this->postJson('/api/v1/subscription/order', ['plan_id' => Plan::first()->id])->assertStatus(422);

        config(['services.razorpay.allow_manual_activation' => true]);
        $this->postJson('/api/v1/subscription/order', ['plan_id' => Plan::where('slug', 'premium')->value('id')])
            ->assertOk()->assertJsonPath('mode', 'manual');
        $this->getJson('/api/v1/patients')->assertOk();

        // Non-owners cannot touch the billing portal.
        Sanctum::actingAs($this->reception);
        $this->getJson('/api/v1/subscription')->assertForbidden();
    }

    public function test_razorpay_signature_verification_and_webhook(): void
    {
        config(['services.razorpay.key' => 'rzp_test_key', 'services.razorpay.secret' => 'topsecret', 'services.razorpay.webhook_secret' => 'topsecret']);

        $subscriptions = app(SubscriptionService::class);
        $this->expireSubscription();

        $pending = $subscriptions->startPending($this->clinic, Plan::where('slug', 'starter')->first());
        $payment = SubscriptionPayment::withoutGlobalScopes()->create([
            'subscription_id' => $pending->id,
            'clinic_id' => $this->clinic->id,
            'amount' => 999,
            'razorpay_order_id' => 'order_123',
            'status' => SubscriptionPayment::STATUS_CREATED,
        ]);

        // Bad checkout signature.
        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/subscription/verify', [
            'razorpay_order_id' => 'order_123',
            'razorpay_payment_id' => 'pay_1',
            'razorpay_signature' => 'nope',
        ])->assertStatus(422);

        // Webhook without / with a wrong signature is rejected (and CSRF-exempt).
        $body = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => 'order_123', 'amount' => 99900, 'currency' => 'INR']]],
        ]);
        $this->call('POST', '/webhooks/razorpay', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(400);
        $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => 'bad',
        ], $body)->assertStatus(400);

        $signature = hash_hmac('sha256', $body, 'topsecret');
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $signature];

        $this->call('POST', '/webhooks/razorpay', [], [], [], $server, $body)->assertOk()->assertJsonPath('handled', true);
        // Idempotent replay.
        $this->call('POST', '/webhooks/razorpay', [], [], [], $server, $body)->assertOk();

        $this->assertTrue($payment->fresh()->isPaid());
        $this->assertSame('pay_1', $payment->fresh()->razorpay_payment_id);
        $this->assertSame(1, Subscription::withoutGlobalScopes()->where('clinic_id', $this->clinic->id)->where('status', 'active')->count());
        $this->assertTrue($subscriptions->hasAccess($this->clinic));

        // Checkout callback signature helper.
        $razorpay = app(RazorpayService::class);
        $good = hash_hmac('sha256', 'order_9|pay_9', 'topsecret');
        $this->assertTrue($razorpay->verifyPaymentSignature('order_9', 'pay_9', $good));
        $this->assertFalse($razorpay->verifyPaymentSignature('order_9', 'pay_9', 'x'));
    }

    public function test_clinic_web_pages_render(): void
    {
        $this->actingAs($this->owner);

        $patientId = $this->createPatientViaService();

        foreach ([
            'clinic.dashboard', 'clinic.staff.index', 'clinic.staff.create', 'clinic.patients.index',
            'clinic.patients.create', 'clinic.appointments.index', 'clinic.appointments.create',
            'clinic.consultations.index', 'clinic.invoices.index', 'clinic.invoices.create',
            'clinic.subscription.show',
        ] as $name) {
            $this->get(route($name))->assertOk();
        }

        $this->get(route('clinic.patients.show', $patientId))->assertOk();
        $this->get(route('clinic.patients.edit', $patientId))->assertOk();
        $this->get(route('clinic.staff.edit', $this->doctor->id))->assertOk();

        $this->post(route('clinic.patients.store'), ['name' => 'Web Patient', 'mobile' => '9000011111'])
            ->assertRedirect();
        $this->assertDatabaseHas('patients', ['name' => 'Web Patient', 'clinic_id' => $this->clinic->id]);

        // Receptionist cannot open staff pages; expired owner is sent to billing.
        $this->actingAs($this->reception)->get(route('clinic.staff.index'))->assertForbidden();

        $this->expireSubscription();
        $this->actingAs($this->owner)->get(route('clinic.patients.index'))->assertRedirect(route('clinic.subscription.show'));
        $this->actingAs($this->owner)->get(route('clinic.subscription.show'))->assertOk();
        $this->actingAs($this->reception)->get(route('clinic.patients.index'))->assertForbidden();
    }

    private function createPatientViaService(): int
    {
        app(TenantContext::class)->set($this->clinic->id, $this->owner);

        return app(PatientService::class)
            ->create(['name' => 'Seed Patient', 'mobile' => '9000099999'])
            ->id;
    }

    public function test_super_admin_platform_pages_and_actions(): void
    {
        $admin = $this->makeUser(null, UserRole::SuperAdmin, 'admin@t.test');
        $this->actingAs($admin);

        foreach ([
            'superadmin.dashboard', 'superadmin.clinics.index', 'superadmin.clinics.create',
            'superadmin.plans.index', 'superadmin.plans.create', 'superadmin.subscriptions.index',
        ] as $name) {
            $this->get(route($name))->assertOk();
        }

        $starter = Plan::where('slug', 'starter')->first();

        $this->post(route('superadmin.clinics.store'), [
            'name' => 'Sunrise Clinic',
            'owner_name' => 'Dr Sun',
            'owner_email' => 'sun@t.test',
            'owner_password' => 'password123',
            'plan_id' => $starter->id,
            'trial_days' => 7,
        ])->assertRedirect(route('superadmin.clinics.index'));

        $clinic = Clinic::where('slug', 'sunrise-clinic')->firstOrFail();
        $this->assertDatabaseHas('users', ['email' => 'sun@t.test', 'clinic_id' => $clinic->id, 'role' => 'clinic_owner']);
        $this->assertDatabaseHas('subscriptions', ['clinic_id' => $clinic->id, 'status' => 'trial']);

        $this->get(route('superadmin.clinics.edit', $clinic))->assertOk();
        $this->patch(route('superadmin.clinics.suspend', $clinic))->assertRedirect();
        $this->assertSame(ClinicStatus::Suspended, $clinic->fresh()->status);
        $this->patch(route('superadmin.clinics.activate', $clinic))->assertRedirect();

        $this->post(route('superadmin.subscriptions.store'), [
            'clinic_id' => $clinic->id,
            'plan_id' => $starter->id,
            'status' => 'active',
            'record_payment' => '1',
        ])->assertRedirect(route('superadmin.subscriptions.index'));
        $this->assertDatabaseHas('subscription_transactions', ['clinic_id' => $clinic->id, 'status' => 'paid']);

        $this->post(route('superadmin.plans.store'), [
            'name' => 'Enterprise', 'price_monthly' => 5999, 'features' => "One\nTwo", 'is_active' => '1',
        ])->assertRedirect(route('superadmin.plans.index'));
        $this->assertSame(['One', 'Two'], Plan::where('slug', 'enterprise')->first()->features);

        // A plan with subscriptions cannot be deleted.
        $this->delete(route('superadmin.plans.destroy', $starter))->assertSessionHasErrors('plan');

        // Clinic users cannot reach the platform area.
        $this->actingAs($this->owner)->get(route('superadmin.clinics.index'))->assertForbidden();
    }
}
