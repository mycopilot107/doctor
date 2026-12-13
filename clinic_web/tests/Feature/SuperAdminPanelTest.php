<?php

namespace Tests\Feature;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\CmsPage;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, PlanSeeder::class]);

        $this->superAdmin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'clinic_id' => null,
        ]);

        $this->clinic = Clinic::create(['name' => 'Demo Clinic', 'slug' => 'demo', 'status' => ClinicStatus::Active]);
    }

    private function makeSubscription(SubscriptionStatus $status = SubscriptionStatus::Active): Subscription
    {
        return Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $this->clinic->id,
            'plan_id' => Plan::query()->value('id'),
            'status' => $status,
            'starts_at' => now(),
            'ends_at' => now()->addDays(10),
        ]);
    }

    private function makePayment(string $status = SubscriptionPayment::STATUS_PAID): SubscriptionPayment
    {
        return SubscriptionPayment::withoutGlobalScopes()->create([
            'subscription_id' => $this->makeSubscription()->id,
            'clinic_id' => $this->clinic->id,
            'transaction_no' => 'TXN-1',
            'amount' => 999,
            'currency' => 'INR',
            'status' => $status,
            'paid_at' => now(),
        ]);
    }

    public function test_super_admin_can_view_dashboard(): void
    {
        $this->makeSubscription();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.dashboard'))
            ->assertOk()
            ->assertSee('Renewals due in 30 days')
            ->assertSee('MRR');
    }

    public function test_non_super_admin_is_forbidden(): void
    {
        $owner = User::factory()->create([
            'role' => UserRole::ClinicOwner,
            'clinic_id' => $this->clinic->id,
        ]);

        $this->actingAs($owner)->get(route('superadmin.dashboard'))->assertForbidden();
        $this->actingAs($owner)->get(route('superadmin.payments.index'))->assertForbidden();
    }

    public function test_super_admin_can_create_plan_with_yearly_price_and_limits(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.plans.store'), [
                'name' => 'Enterprise',
                'description' => 'For large groups',
                'price_monthly' => 4999,
                'price_yearly' => 49990,
                'currency' => 'inr',
                'max_users' => 50,
                'max_doctors' => 20,
                'max_staff' => 30,
                'max_patients' => 10000,
                'max_storage_mb' => 5120,
                'trial_days' => 14,
                'is_active' => 1,
            ])
            ->assertRedirect(route('superadmin.plans.index'));

        $plan = Plan::where('slug', 'enterprise')->firstOrFail();

        $this->assertSame('49990.00', $plan->price_yearly);
        $this->assertSame('INR', $plan->currency);
        $this->assertSame(20, $plan->max_doctors);
        $this->assertSame(5120, $plan->max_storage_mb);
        $this->assertSame(14, $plan->trial_days);
        $this->assertFalse($plan->is_free);
    }

    public function test_free_plan_has_no_price(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.plans.store'), [
                'name' => 'Free',
                'price_monthly' => 500,
                'price_yearly' => 5000,
                'is_free' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('superadmin.plans.index'));

        $plan = Plan::where('slug', 'free')->firstOrFail();

        $this->assertTrue($plan->is_free);
        $this->assertSame('0.00', $plan->price_monthly);
        $this->assertNull($plan->price_yearly);
    }

    public function test_super_admin_can_view_payments_index_and_refund(): void
    {
        $payment = $this->makePayment();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.payments.index', ['status' => 'paid']))
            ->assertOk()
            ->assertSee('TXN-1');

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.payments.show', $payment->id))
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.payments.refund', $payment->id), ['note' => 'Duplicate charge'])
            ->assertRedirect(route('superadmin.payments.show', $payment->id));

        $payment->refresh();

        $this->assertSame(SubscriptionPayment::STATUS_REFUNDED, $payment->status);
        $this->assertSame('Duplicate charge', $payment->meta['refund_note']);
    }

    public function test_super_admin_can_create_cms_page(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.cms-pages.store'), [
                'title' => 'Privacy Policy',
                'body' => 'We respect your privacy.',
                'is_published' => 1,
            ])
            ->assertRedirect(route('superadmin.cms-pages.index'));

        $page = CmsPage::where('slug', 'privacy-policy')->firstOrFail();

        $this->assertTrue($page->is_published);
        $this->assertNotNull($page->published_at);
        $this->assertSame($this->superAdmin->id, $page->updated_by);

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.cms-pages.index'))
            ->assertOk()
            ->assertSee('Privacy Policy');
    }

    public function test_clinic_detail_page_shows_usage_and_assigns_subscription(): void
    {
        $plan = Plan::where('slug', 'starter')->firstOrFail();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.clinics.show', $this->clinic))
            ->assertOk()
            ->assertSee('Usage vs plan limits');

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.clinics.subscription', $this->clinic), [
                'plan_id' => $plan->id,
                'status' => 'active',
                'record_payment' => 1,
            ])
            ->assertRedirect(route('superadmin.clinics.show', $this->clinic));

        $this->assertDatabaseHas('subscriptions', [
            'clinic_id' => $this->clinic->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('subscription_transactions', [
            'clinic_id' => $this->clinic->id,
            'status' => SubscriptionPayment::STATUS_PAID,
        ]);
    }

    public function test_subscription_can_be_renewed_cancelled_and_expired(): void
    {
        $subscription = $this->makeSubscription();
        $endsAt = $subscription->ends_at->copy();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.subscriptions.renew', $subscription->id), ['cycle' => 'yearly'])
            ->assertRedirect();

        $subscription->refresh();
        $this->assertSame($endsAt->copy()->addYear()->toDateString(), $subscription->ends_at->toDateString());
        $this->assertSame('yearly', $subscription->billing_cycle);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.subscriptions.cancel', $subscription->id))
            ->assertRedirect();
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->refresh()->status);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.subscriptions.expire', $subscription->id))
            ->assertRedirect();
        $this->assertSame(SubscriptionStatus::Expired, $subscription->refresh()->status);
    }

    public function test_ticket_numbers_are_sequential(): void
    {
        foreach (['First', 'Second'] as $subject) {
            $this->actingAs($this->superAdmin)
                ->post(route('superadmin.tickets.store'), [
                    'clinic_id' => $this->clinic->id,
                    'subject' => $subject,
                    'body' => 'Help needed',
                    'priority' => 'high',
                ])
                ->assertRedirect();
        }

        $this->assertSame(['TKT-00001', 'TKT-00002'], SupportTicket::orderBy('id')->pluck('ticket_no')->all());

        $ticket = SupportTicket::firstOrFail();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.tickets.reply', $ticket), ['body' => 'On it'])
            ->assertRedirect();
        $this->assertSame(SupportTicket::STATUS_IN_PROGRESS, $ticket->refresh()->status);

        $this->actingAs($this->superAdmin)
            ->patch(route('superadmin.tickets.status', $ticket), ['status' => 'resolved'])
            ->assertRedirect();
        $this->assertNotNull($ticket->refresh()->resolved_at);
    }

    public function test_settings_and_profile_can_be_updated(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.settings.update'), [
                'app_name' => 'ClinicHub',
                'support_email' => 'help@example.test',
                'razorpay_mode' => 'test',
            ])
            ->assertRedirect(route('superadmin.settings.edit'));

        $this->assertDatabaseHas('system_settings', ['key' => 'app_name', 'group' => 'general', 'value' => 'ClinicHub']);
        $this->assertDatabaseHas('system_settings', ['key' => 'razorpay_mode', 'group' => 'billing', 'value' => 'test']);

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.notification-settings.update'), [
                'notify_renewal_days' => 10,
                'notify_email_enabled' => 1,
            ])
            ->assertRedirect(route('superadmin.notification-settings.edit'));

        $this->assertDatabaseHas('system_settings', ['key' => 'notify_renewal_days', 'group' => 'notifications', 'value' => '10']);
        $this->assertDatabaseHas('system_settings', ['key' => 'notify_sms_enabled', 'value' => '0']);

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.profile.update'), [
                'name' => 'Root',
                'email' => $this->superAdmin->email,
                'password' => 'new-password-1',
                'password_confirmation' => 'new-password-1',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.profile.update'), [
                'name' => 'Root',
                'email' => $this->superAdmin->email,
                'current_password' => 'password',
                'password' => 'new-password-1',
                'password_confirmation' => 'new-password-1',
            ])
            ->assertRedirect(route('superadmin.profile.show'));

        $this->assertSame('Root', $this->superAdmin->refresh()->name);
    }

    public function test_reports_audit_logs_and_settings_pages_render(): void
    {
        foreach (['reports.index', 'audit-logs.index', 'tickets.index', 'tickets.create', 'cms-pages.create', 'settings.edit', 'notification-settings.edit', 'profile.show', 'subscriptions.index', 'plans.index', 'clinics.index'] as $name) {
            $this->actingAs($this->superAdmin)->get(route('superadmin.'.$name))->assertOk();
        }
    }
}
