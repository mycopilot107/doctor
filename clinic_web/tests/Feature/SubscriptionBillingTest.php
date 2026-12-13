<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\ClinicStatus;
use App\Enums\NotificationEvent;
use App\Enums\PlanFeature;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Exceptions\PlanRestrictedException;
use App\Models\Clinic;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\SubscriptionBillingNotification;
use App\Services\Doctor\DoctorService;
use App\Services\Notification\WhatsAppNotificationService;
use App\Services\Subscription\PlanAccessService;
use App\Services\Subscription\SubscriptionLifecycleService;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Plan limits and features, Razorpay checkout / webhook handling, invoices
 * and the subscription lifecycle.
 */
class SubscriptionBillingTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private User $owner;

    /** What the faked Razorpay "fetch payment" endpoint returns. */
    private array $gatewayPayment = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->clinic = Clinic::create(['name' => 'Demo', 'slug' => 'demo', 'status' => ClinicStatus::Active]);
        $this->owner = $this->makeUser($this->clinic, UserRole::ClinicOwner, 'owner@t.test', '9000000001');

        config([
            'services.razorpay.key' => 'rzp_test_key',
            'services.razorpay.secret' => 'topsecret',
            'services.razorpay.webhook_secret' => 'topsecret',
        ]);

        Http::fake([
            'api.razorpay.com/v1/orders' => fn ($request) => Http::response([
                'id' => 'order_'.substr(md5((string) microtime(true)), 0, 10),
                'amount' => $request['amount'],
                'currency' => 'INR',
            ]),
            'api.razorpay.com/v1/payments/*' => fn ($request) => str_ends_with($request->url(), '/capture')
                ? Http::response(['status' => 'captured'])
                : Http::response($this->gatewayPayment),
        ]);
    }

    private function makeUser(Clinic $clinic, UserRole $role, string $email, ?string $mobile = null): User
    {
        return User::create([
            'name' => $role->label(),
            'email' => $email,
            'mobile' => $mobile,
            'password' => 'password',
            'role' => $role,
            'clinic_id' => $clinic->id,
            'is_active' => true,
        ]);
    }

    private function plan(string $slug): Plan
    {
        return Plan::where('slug', $slug)->firstOrFail();
    }

    private function subscribe(string $slug, ?\DateTimeInterface $endsAt = null, SubscriptionStatus $status = SubscriptionStatus::Active, ?Clinic $clinic = null): Subscription
    {
        return Subscription::withoutGlobalScopes()->create([
            'clinic_id' => ($clinic ?? $this->clinic)->id,
            'plan_id' => $this->plan($slug)->id,
            'status' => $status,
            'billing_cycle' => 'monthly',
            'starts_at' => now()->subDays(5),
            'ends_at' => $endsAt ?? now()->addDays(25),
        ]);
    }

    private function useTenant(?User $user = null): void
    {
        app(TenantContext::class)->set($this->clinic->id, $user ?? $this->owner);
    }

    /**
     * @return array<string, mixed>
     */
    private function staffPayload(string $role, string $key): array
    {
        return [
            'name' => ucfirst($key),
            'email' => "{$key}@t.test",
            'mobile' => '9'.str_pad((string) abs(crc32($key)) % 1000000000, 9, '0'),
            'password' => 'secret-pass-1',
            'role' => $role,
        ];
    }

    private function signedWebhook(array $payload): array
    {
        $body = json_encode($payload);

        return [$body, ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'topsecret')]];
    }

    /**
     * Start a checkout through the API and return the local transaction.
     */
    private function startCheckout(string $slug, string $cycle = 'monthly'): SubscriptionPayment
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/subscription/order', ['plan_id' => $this->plan($slug)->id, 'billing_cycle' => $cycle])
            ->assertOk()
            ->assertJsonPath('mode', 'razorpay');

        return SubscriptionPayment::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function gatewayReports(SubscriptionPayment $payment, string $status, ?int $amount = null): void
    {
        $this->gatewayPayment = [
            'id' => 'pay_abc',
            'order_id' => $payment->razorpay_order_id,
            'amount' => $amount ?? (int) round((float) $payment->amount * 100),
            'currency' => 'INR',
            'status' => $status,
        ];
    }

    private function verifyBody(SubscriptionPayment $payment, ?string $signature = null): array
    {
        return [
            'razorpay_order_id' => $payment->razorpay_order_id,
            'razorpay_payment_id' => 'pay_abc',
            'razorpay_signature' => $signature ?? hash_hmac('sha256', $payment->razorpay_order_id.'|pay_abc', 'topsecret'),
        ];
    }

    // ------------------------------------------------------------------
    // Plan limits and features
    // ------------------------------------------------------------------

    public function test_starter_plan_allows_one_doctor_and_no_front_desk_staff(): void
    {
        $this->subscribe('starter');
        $this->useTenant();

        $doctors = app(DoctorService::class);
        $doctors->create($this->staffPayload('doctor', 'first'));

        try {
            $doctors->create($this->staffPayload('doctor', 'second'));
            $this->fail('A second doctor should not fit the Starter plan.');
        } catch (PlanRestrictedException $e) {
            $this->assertSame(PlanRestrictedException::LIMIT_REACHED, $e->reason);
            $this->assertSame('doctors', $e->resource);
            $this->assertSame(1, $e->limit);
        }

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/staff', $this->staffPayload('receptionist', 'desk'))
            ->assertStatus(402)
            ->assertJsonPath('code', 'plan_feature_unavailable')
            ->assertJsonPath('upgrade_required', true);

        $this->assertSame(0, User::where('email', 'desk@t.test')->count());
    }

    public function test_professional_plan_caps_doctors_at_three_and_reactivation_counts(): void
    {
        $this->subscribe('professional');
        Sanctum::actingAs($this->owner);

        foreach (['a', 'b', 'c'] as $key) {
            $this->postJson('/api/v1/staff', $this->staffPayload('doctor', $key))->assertCreated();
        }

        $this->postJson('/api/v1/staff', $this->staffPayload('doctor', 'd'))
            ->assertStatus(402)
            ->assertJsonPath('code', 'plan_limit_reached')
            ->assertJsonPath('resource', 'doctors')
            ->assertJsonPath('limit', 3);

        $first = User::where('email', 'a@t.test')->firstOrFail();
        $this->putJson('/api/v1/staff/'.$first->id, ['is_active' => false])->assertOk();
        $this->postJson('/api/v1/staff', $this->staffPayload('doctor', 'd'))->assertCreated();

        // The freed seat is gone again, so the first doctor cannot come back.
        $this->putJson('/api/v1/staff/'.$first->id, ['is_active' => true])
            ->assertStatus(402)
            ->assertJsonPath('code', 'plan_limit_reached');
    }

    public function test_super_admin_changing_plan_limits_takes_effect_immediately(): void
    {
        $plan = $this->plan('professional');
        $this->subscribe('professional');
        $superAdmin = User::create([
            'name' => 'Root', 'email' => 'root@t.test', 'password' => 'password',
            'role' => UserRole::SuperAdmin, 'is_active' => true,
        ]);

        $this->actingAs($superAdmin)->put(route('superadmin.plans.update', $plan), [
            'name' => $plan->name,
            'slug' => $plan->slug,
            'price_monthly' => '2499',
            'price_yearly' => '24990',
            'currency' => 'INR',
            'trial_days' => 0,
            'max_doctors' => 1,
            'max_staff' => 0,
            'is_active' => 1,
            'capabilities_submitted' => 1,
            'capabilities' => ['prescriptions', 'reports'],
        ])->assertRedirect();

        $plan->refresh();
        $this->assertSame(1, $plan->max_doctors);
        $this->assertSame(['prescriptions', 'reports'], $plan->capabilities);

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/staff', $this->staffPayload('doctor', 'a'))->assertCreated();
        $this->postJson('/api/v1/staff', $this->staffPayload('doctor', 'b'))->assertStatus(402);

        // Billing was switched off for the plan.
        $this->getJson('/api/v1/invoices')->assertStatus(402)->assertJsonPath('code', 'plan_feature_unavailable');
    }

    public function test_patient_and_storage_limits_are_enforced(): void
    {
        $this->plan('premium')->update(['max_patients' => 1, 'max_storage_mb' => 1]);
        $this->subscribe('premium');

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/patients', ['name' => 'One', 'mobile' => '9876500001', 'gender' => 'male'])->assertCreated();
        $this->postJson('/api/v1/patients', ['name' => 'Two', 'mobile' => '9876500002', 'gender' => 'male'])
            ->assertStatus(402)
            ->assertJsonPath('code', 'plan_limit_reached')
            ->assertJsonPath('resource', 'patients');

        $access = app(PlanAccessService::class);
        $access->assertCanStore($this->clinic, 500 * 1024);

        $this->expectException(PlanRestrictedException::class);
        $access->assertCanStore($this->clinic, 2 * 1048576);
    }

    public function test_features_are_gated_on_web_and_api_with_upgrade_prompts(): void
    {
        $this->subscribe('starter');

        $this->actingAs($this->owner)
            ->get(route('clinic.invoices.index'))
            ->assertRedirect(route('clinic.subscription.show', ['feature' => 'billing']));

        $this->get(route('clinic.subscription.show', ['feature' => 'billing']))
            ->assertOk()
            ->assertSee('Billing &amp; invoices', false)
            ->assertSee('Professional');

        // Starter still has prescriptions and the dashboard, with locked links visible.
        $this->get(route('clinic.prescriptions.index'))->assertOk();
        $this->get(route('clinic.dashboard'))->assertOk()->assertSee('Locked');

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/invoices')->assertStatus(402)->assertJsonPath('code', 'plan_feature_unavailable');
        $this->getJson('/api/v1/prescriptions')->assertOk();
    }

    public function test_reports_split_basic_and_advanced(): void
    {
        $this->subscribe('professional');
        $this->actingAs($this->owner)->get(route('clinic.reports.index'))
            ->assertOk()
            ->assertSee('Daily revenue')
            ->assertSee('Not included in your current plan.');

        Subscription::withoutGlobalScopes()->where('clinic_id', $this->clinic->id)->delete();
        $this->subscribe('premium');
        $this->actingAs($this->owner)->get(route('clinic.reports.index'))
            ->assertOk()
            ->assertSee('Doctor-wise revenue')
            ->assertDontSee('Not included in your current plan.');
    }

    public function test_whatsapp_is_skipped_when_plan_lacks_reminders(): void
    {
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.access_token' => 'token',
            'services.whatsapp.phone_number_id' => '123',
        ]);
        $access = app(PlanAccessService::class);
        $whatsApp = app(WhatsAppNotificationService::class);

        $this->subscribe('starter');
        $this->assertFalse($access->hasFeature($this->clinic, PlanFeature::WhatsAppReminders));
        $this->assertSame(
            'plan_feature_unavailable',
            $whatsApp->skipReason($this->clinic->id, NotificationEvent::AppointmentReminder, null),
        );

        Subscription::withoutGlobalScopes()->where('clinic_id', $this->clinic->id)->delete();
        $this->subscribe('professional');
        $this->assertNotSame(
            'plan_feature_unavailable',
            $whatsApp->skipReason($this->clinic->id, NotificationEvent::AppointmentReminder, null),
        );
    }

    // ------------------------------------------------------------------
    // Razorpay checkout
    // ------------------------------------------------------------------

    public function test_order_amount_comes_from_the_server_with_gst_for_the_chosen_cycle(): void
    {
        SystemSetting::put('billing', 'gst_percent', '18');
        $this->subscribe('starter');
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/subscription/order', [
            'plan_id' => $this->plan('professional')->id,
            'billing_cycle' => 'yearly',
            'amount' => 1, // ignored
        ])->assertOk()->assertJsonPath('amount', 2948820);

        $payment = SubscriptionPayment::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame('29488.20', $payment->amount);
        $this->assertSame('yearly', Subscription::withoutGlobalScopes()->findOrFail($payment->subscription_id)->billing_cycle);
        $this->assertSame(SubscriptionStatus::Pending, Subscription::withoutGlobalScopes()->findOrFail($payment->subscription_id)->status);
    }

    public function test_yearly_is_refused_when_plan_has_no_yearly_price(): void
    {
        $this->plan('premium')->update(['price_yearly' => null]);
        $this->subscribe('starter');
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/subscription/order', ['plan_id' => $this->plan('premium')->id, 'billing_cycle' => 'yearly'])
            ->assertStatus(422);
    }

    public function test_payment_success_is_never_trusted_from_the_browser_alone(): void
    {
        Notification::fake();
        $this->subscribe('starter');
        $payment = $this->startCheckout('professional');

        // A forged signature never activates anything.
        $this->postJson('/api/v1/subscription/verify', $this->verifyBody($payment, 'forged'))->assertStatus(422);

        // A valid signature is not enough while Razorpay says the payment is not captured.
        $this->gatewayReports($payment, 'created');
        $this->postJson('/api/v1/subscription/verify', $this->verifyBody($payment))->assertStatus(422);

        // ...nor when Razorpay reports a different amount than the order.
        $this->gatewayReports($payment, 'captured', 100);
        $this->postJson('/api/v1/subscription/verify', $this->verifyBody($payment))->assertStatus(422);

        $this->assertFalse($payment->fresh()->isPaid());
        $this->assertSame('Starter', app(SubscriptionService::class)->currentFor($this->clinic)->plan->name);

        // Confirmed by Razorpay: now it activates and an invoice is issued.
        $this->gatewayReports($payment, 'captured');
        $this->postJson('/api/v1/subscription/verify', $this->verifyBody($payment))->assertOk();

        $current = app(SubscriptionService::class)->currentFor($this->clinic);
        $this->assertSame('Professional', $current->plan->name);
        $this->assertSame(SubscriptionStatus::Active, $current->status);
        $this->assertTrue($current->ends_at->between(now()->addDays(29), now()->addDays(32)));

        $invoice = SubscriptionInvoice::withoutGlobalScopes()->where('transaction_id', $payment->id)->firstOrFail();
        $this->assertStringStartsWith('SINV-', $invoice->invoice_no);

        Notification::assertSentTo($this->owner, SubscriptionBillingNotification::class, fn ($n) => $n->type === SubscriptionBillingNotification::PAYMENT_RECEIVED);

        // Retrying the callback is harmless and does not issue a second invoice.
        $this->postJson('/api/v1/subscription/verify', $this->verifyBody($payment))->assertOk();
        $this->assertSame(1, SubscriptionInvoice::withoutGlobalScopes()->count());
    }

    public function test_authorised_payments_are_captured_before_activation(): void
    {
        $this->subscribe('starter');
        $payment = $this->startCheckout('professional');

        $this->gatewayReports($payment, 'authorized');
        $this->postJson('/api/v1/subscription/verify', $this->verifyBody($payment))->assertOk();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/payments/pay_abc/capture') && (int) $request['amount'] === (int) round((float) $payment->amount * 100));
        $this->assertTrue($payment->fresh()->isPaid());
    }

    public function test_failed_payments_are_recorded_and_the_owner_is_told_once(): void
    {
        Notification::fake();
        $this->subscribe('starter');
        $payment = $this->startCheckout('professional');

        $failed = [
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_f1', 'order_id' => $payment->razorpay_order_id,
                'amount' => (int) round((float) $payment->amount * 100), 'error_description' => 'Card declined',
            ]]],
        ];
        [$body, $server] = $this->signedWebhook($failed);

        $this->call('POST', '/webhooks/razorpay', [], [], [], $server, $body)->assertOk();
        $this->call('POST', '/webhooks/razorpay', [], [], [], $server, $body)->assertOk();

        $payment->refresh();
        $this->assertSame(SubscriptionPayment::STATUS_FAILED, $payment->status);
        $this->assertSame('Card declined', $payment->failure_reason);
        $this->assertSame('Starter', app(SubscriptionService::class)->currentFor($this->clinic)->plan->name);
        $this->assertCount(1, Notification::sent($this->owner, SubscriptionBillingNotification::class)
            ->filter(fn ($n) => $n->type === SubscriptionBillingNotification::PAYMENT_FAILED));

        // A retry on the same order can still succeed...
        [$body, $server] = $this->signedWebhook([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_ok', 'order_id' => $payment->razorpay_order_id,
                'amount' => (int) round((float) $payment->amount * 100), 'currency' => 'INR',
            ]]],
        ]);
        $this->call('POST', '/webhooks/razorpay', [], [], [], $server, $body)->assertOk()->assertJsonPath('handled', true);
        $this->assertTrue($payment->fresh()->isPaid());

        // ...and a late failure event can never undo a paid transaction.
        [$failBody, $failServer] = $this->signedWebhook($failed);
        $this->call('POST', '/webhooks/razorpay', [], [], [], $failServer, $failBody)->assertOk();
        $this->assertTrue($payment->fresh()->isPaid());
    }

    public function test_webhook_with_a_mismatched_amount_does_not_activate(): void
    {
        $this->subscribe('starter');
        $payment = $this->startCheckout('professional');

        [$body, $server] = $this->signedWebhook([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_x', 'order_id' => $payment->razorpay_order_id, 'amount' => 100, 'currency' => 'INR',
            ]]],
        ]);

        $this->call('POST', '/webhooks/razorpay', [], [], [], $server, $body)->assertOk()->assertJsonPath('handled', false);
        $this->assertFalse($payment->fresh()->isPaid());
    }

    // ------------------------------------------------------------------
    // Periods, upgrades and invoices
    // ------------------------------------------------------------------

    public function test_renewing_the_same_plan_stacks_after_the_current_period(): void
    {
        $service = app(SubscriptionService::class);
        $current = $this->subscribe('professional', now()->addDays(10));
        $endsAt = $current->ends_at->copy();

        $payment = $this->startCheckout('professional');
        $service->markPaymentPaid($payment, 'pay_stack');

        $renewed = $service->currentFor($this->clinic);
        $this->assertNotSame($current->id, $renewed->id);
        $this->assertTrue($renewed->starts_at->equalTo($endsAt));
        $this->assertTrue($renewed->ends_at->equalTo($endsAt->copy()->addMonthNoOverflow()));
        $this->assertTrue($renewed->grantsAccess());

        // The replaced period keeps its end date: nothing paid for is lost.
        $this->assertSame(SubscriptionStatus::Cancelled, $current->fresh()->status);
        $this->assertTrue($current->fresh()->ends_at->equalTo($endsAt));
    }

    public function test_changing_plan_credits_unused_time_and_starts_immediately(): void
    {
        $service = app(SubscriptionService::class);
        $old = Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $this->clinic->id,
            'plan_id' => $this->plan('professional')->id,
            'status' => SubscriptionStatus::Active,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);
        SubscriptionPayment::withoutGlobalScopes()->create([
            'subscription_id' => $old->id,
            'clinic_id' => $this->clinic->id,
            'amount' => 2499,
            'status' => SubscriptionPayment::STATUS_PAID,
            'meta' => ['subtotal' => 2499, 'credit' => 0, 'tax' => 0],
            'paid_at' => now(),
        ]);

        $quote = $service->quote($this->clinic, $this->plan('premium'), BillingCycle::Monthly);
        $this->assertEqualsWithDelta(2499, $quote['credit'], 5);
        $this->assertEqualsWithDelta(4999 - 2499, $quote['total'], 5);
        $this->assertFalse($quote['is_renewal']);

        $payment = $this->startCheckout('premium');
        $service->markPaymentPaid($payment, 'pay_up');

        $current = $service->currentFor($this->clinic);
        $this->assertSame('Premium', $current->plan->name);
        $this->assertTrue($current->starts_at->diffInSeconds(now(), true) < 5);
        $this->assertTrue($old->fresh()->ends_at->diffInSeconds(now(), true) < 5);

        $invoice = SubscriptionInvoice::withoutGlobalScopes()->firstOrFail();
        $this->assertEqualsWithDelta(2499, (float) $invoice->credit, 5);

        // The old time was used up by this upgrade, so only the net amount
        // paid for the new period can be credited again, never the old 2499.
        $this->assertEqualsWithDelta(4999 - (float) $invoice->credit, $service->unusedCredit($this->clinic), 5);
    }

    public function test_downgrade_is_refused_while_usage_exceeds_the_new_plan(): void
    {
        $this->subscribe('premium');
        $this->useTenant();
        $doctors = app(DoctorService::class);
        $doctors->create($this->staffPayload('doctor', 'a'));
        $doctors->create($this->staffPayload('doctor', 'b'));

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/subscription/order', ['plan_id' => $this->plan('starter')->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan_id');

        // Renewing the plan the clinic is already on is always possible.
        $this->postJson('/api/v1/subscription/order', ['plan_id' => $this->plan('premium')->id])->assertOk();
    }

    public function test_invoice_pdf_is_downloadable_only_by_its_own_clinic(): void
    {
        $this->subscribe('starter');
        $payment = $this->startCheckout('professional');
        app(SubscriptionService::class)->markPaymentPaid($payment, 'pay_inv');
        $invoice = SubscriptionInvoice::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($this->owner)
            ->get(route('clinic.subscription.invoices.download', $invoice->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $other = Clinic::create(['name' => 'Other', 'slug' => 'other', 'status' => ClinicStatus::Active]);
        $stranger = $this->makeUser($other, UserRole::ClinicOwner, 'other@t.test');
        $this->subscribe('starter', clinic: $other);

        $this->actingAs($stranger)
            ->get(route('clinic.subscription.invoices.download', $invoice->id))
            ->assertNotFound();

        // Only the owner may use the billing portal.
        $receptionist = $this->makeUser($this->clinic, UserRole::Receptionist, 'rec@t.test');
        $this->actingAs($receptionist)
            ->get(route('clinic.subscription.invoices.download', $invoice->id))
            ->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Lifecycle: reminders, grace and expiry
    // ------------------------------------------------------------------

    public function test_renewal_reminders_go_out_once_per_window(): void
    {
        Notification::fake();
        $this->subscribe('professional', now()->addDays(2));

        $lifecycle = app(SubscriptionLifecycleService::class);
        $this->assertSame(1, $lifecycle->sendRenewalReminders());
        $this->assertSame(0, $lifecycle->sendRenewalReminders());

        Notification::assertSentToTimes($this->owner, SubscriptionBillingNotification::class, 1);

        // A subscription that is far from ending is left alone.
        Subscription::withoutGlobalScopes()->update(['ends_at' => now()->addDays(40)]);
        $this->assertSame(0, $lifecycle->sendRenewalReminders());
    }

    public function test_ended_subscription_gets_a_grace_period_and_then_expires(): void
    {
        Notification::fake();
        $subscription = $this->subscribe('professional', now()->subDay());
        $lifecycle = app(SubscriptionLifecycleService::class);
        $service = app(SubscriptionService::class);

        $this->assertTrue($service->hasAccess($this->clinic));

        $this->assertSame(['grace' => 1, 'expired' => 0], $lifecycle->processExpiries());
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->fresh()->status);
        $this->assertTrue($service->hasAccess($this->clinic));
        $this->assertSame(['grace' => 0, 'expired' => 0], $lifecycle->processExpiries());

        $this->actingAs($this->owner)->get(route('clinic.dashboard'))
            ->assertOk()
            ->assertSee('Your subscription has ended');

        Notification::assertSentToTimes($this->owner, SubscriptionBillingNotification::class, 1);

        // Past the grace period: expired and blocked, gracefully.
        $subscription->forceFill(['ends_at' => now()->subDays(5)])->save();
        $this->assertSame(['grace' => 0, 'expired' => 1], $lifecycle->processExpiries());
        $this->assertSame(SubscriptionStatus::Expired, $subscription->fresh()->status);
        $this->assertFalse($service->hasAccess($this->clinic));

        $this->actingAs($this->owner)->get(route('clinic.patients.index'))->assertRedirect(route('clinic.subscription.show'));
        $this->get(route('clinic.subscription.show'))->assertOk()->assertSee('Your subscription has expired');

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/patients')->assertStatus(402)->assertJsonPath('code', 'subscription_inactive');
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('subscription.has_access', false);
    }

    public function test_grace_period_length_is_configurable_by_the_super_admin(): void
    {
        SystemSetting::put('billing', 'grace_days', '0');
        $this->subscribe('professional', now()->subHour());

        $this->assertFalse(app(SubscriptionService::class)->hasAccess($this->clinic));

        SystemSetting::put('billing', 'grace_days', '7');
        $this->assertTrue(app(SubscriptionService::class)->hasAccess($this->clinic));
    }

    public function test_renewing_during_grace_restores_a_full_period(): void
    {
        $service = app(SubscriptionService::class);
        $this->subscribe('professional', now()->subDay(), SubscriptionStatus::PastDue);

        $service->markPaymentPaid($this->startCheckout('professional'), 'pay_renew');

        $current = $service->currentFor($this->clinic);
        $this->assertSame(SubscriptionStatus::Active, $current->status);
        $this->assertTrue($current->ends_at->between(now()->addDays(29), now()->addDays(32)));
    }
}
