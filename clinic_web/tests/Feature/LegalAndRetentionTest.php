<?php

namespace Tests\Feature;

use App\Enums\ClinicStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\CmsPage;
use App\Models\User;
use Database\Seeders\CmsPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Public legal pages, the CMS page seeder and data:prune retention.
 */
class LegalAndRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_pages_are_public_and_fill_in_company_details(): void
    {
        config([
            'legal.company_name' => 'Acme Health <Pvt> Ltd',
            'legal.grievance_officer_email' => 'grievance@acme.test',
        ]);
        $this->seed(CmsPageSeeder::class);

        $this->get('/privacy-policy')
            ->assertOk()
            ->assertSee('Digital Personal Data Protection Act, 2023')
            ->assertSee('Acme Health &lt;Pvt&gt; Ltd', false)
            ->assertSee('grievance@acme.test')
            ->assertDontSee('{company_name}');

        $this->get('/terms')->assertOk()->assertSee('Terms &amp; Conditions', false);
        $this->get('/data-retention')->assertOk()->assertSee('never deleted automatically', false);
        $this->get('/pages/about')->assertOk();
    }

    public function test_every_published_page_is_served_at_its_slug_without_shadowing_app_routes(): void
    {
        $this->seed(CmsPageSeeder::class);

        $this->get('/home')->assertRedirect('/');
        $this->get('/')->assertOk()
            ->assertSee('Welcome to Best Clinic System')
            ->assertSee('Best Clinic System | Clinic Management Software', false)
            ->assertSee('application/ld+json', false);
        $this->get('/about')->assertOk()->assertSee('About Us');

        CmsPage::create(['title' => 'Fake login', 'slug' => 'login', 'body' => 'cms', 'is_published' => true]);
        $this->get('/login')->assertOk()->assertDontSee('Fake login');
        $this->get('/clinic')->assertRedirect(route('login'));

        CmsPage::where('slug', 'about')->update(['is_published' => false]);
        $this->get('/about')->assertNotFound();
        $this->get('/about/team')->assertNotFound();
        $this->getJson('/api/v1/missing')->assertNotFound();
    }

    public function test_cms_list_links_published_pages_to_their_public_url(): void
    {
        $this->seed(CmsPageSeeder::class);
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'clinic_id' => null]);

        $this->actingAs($admin)
            ->get(route('superadmin.cms-pages.index'))
            ->assertOk()
            ->assertSee(url('/about'))
            ->assertSee(url('/privacy-policy'));
    }

    public function test_unpublished_and_unknown_pages_are_not_found(): void
    {
        $this->seed(CmsPageSeeder::class);
        CmsPage::where('slug', 'terms')->update(['is_published' => false]);

        $this->get('/terms')->assertNotFound();
        $this->get('/pages/does-not-exist')->assertNotFound();
    }

    public function test_login_page_links_to_the_legal_pages(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee(route('legal.privacy-policy'))
            ->assertSee(route('legal.terms'))
            ->assertSee(route('legal.data-retention'));
    }

    public function test_seeder_upgrades_old_placeholders_but_keeps_admin_edits(): void
    {
        CmsPage::create([
            'title' => 'Terms of Service',
            'slug' => 'terms',
            'body' => '<p>Use of the platform is subject to an active subscription and acceptable use policies.</p>',
            'is_published' => false,
        ]);
        CmsPage::create([
            'title' => 'Privacy Policy',
            'slug' => 'privacy-policy',
            'body' => '<p>Our lawyer-approved policy.</p>',
            'is_published' => true,
        ]);

        $this->seed(CmsPageSeeder::class);
        $this->seed(CmsPageSeeder::class);

        $terms = CmsPage::where('slug', 'terms')->sole();
        $this->assertSame('Terms & Conditions', $terms->title);
        $this->assertTrue($terms->is_published);
        $this->assertStringContainsString('Governing law', $terms->body);

        $this->assertSame('<p>Our lawyer-approved policy.</p>', CmsPage::where('slug', 'privacy-policy')->value('body'));
        $this->assertSame(1, CmsPage::where('slug', 'data-retention')->count());
    }

    public function test_data_prune_deletes_only_expired_operational_data(): void
    {
        $clinic = Clinic::create(['name' => 'Demo', 'slug' => 'demo', 'status' => ClinicStatus::Active]);
        $user = User::factory()->create(['clinic_id' => $clinic->id]);

        DB::table('otps')->insert([
            $this->otp('old', now()->subDays(2), null),
            $this->otp('used', now()->addMinutes(5), now()->subDays(2)),
            $this->otp('fresh', now()->addMinutes(5), null),
        ]);

        DB::table('device_tokens')->insert([
            ['clinic_id' => $clinic->id, 'user_id' => $user->id, 'token' => 'stale', 'last_used_at' => now()->subDays(200), 'created_at' => now()->subDays(300), 'updated_at' => now()->subDays(200)],
            ['clinic_id' => $clinic->id, 'user_id' => $user->id, 'token' => 'never-used', 'last_used_at' => null, 'created_at' => now()->subDays(300), 'updated_at' => now()->subDays(300)],
            ['clinic_id' => $clinic->id, 'user_id' => $user->id, 'token' => 'active', 'last_used_at' => now()->subDay(), 'created_at' => now()->subDays(300), 'updated_at' => now()->subDay()],
        ]);

        DB::table('audit_logs')->insert([
            ['clinic_id' => $clinic->id, 'user_id' => $user->id, 'action' => 'old', 'created_at' => now()->subDays(1100), 'updated_at' => now()->subDays(1100)],
            ['clinic_id' => $clinic->id, 'user_id' => $user->id, 'action' => 'recent', 'created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10)],
        ]);

        DB::table('notifications')->insert([
            $this->notification($user, now()->subDays(200)),
            $this->notification($user, null, now()->subDays(400)),
        ]);

        $this->artisan('data:prune', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(3, DB::table('otps')->count());

        $this->artisan('data:prune')->assertSuccessful();

        $this->assertSame(['fresh'], DB::table('otps')->pluck('identifier')->all());
        $this->assertSame(['active'], DB::table('device_tokens')->pluck('token')->all());
        $this->assertSame(['recent'], DB::table('audit_logs')->pluck('action')->all());
        $this->assertSame(1, DB::table('notifications')->whereNull('read_at')->count());
        $this->assertSame(1, DB::table('notifications')->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function otp(string $identifier, \DateTimeInterface $expiresAt, ?\DateTimeInterface $consumedAt): array
    {
        return [
            'identifier' => $identifier,
            'code_hash' => 'hash',
            'purpose' => 'login',
            'expires_at' => $expiresAt,
            'consumed_at' => $consumedAt,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notification(User $user, ?\DateTimeInterface $readAt, ?\DateTimeInterface $createdAt = null): array
    {
        return [
            'id' => (string) Str::uuid(),
            'clinic_id' => $user->clinic_id,
            'type' => 'test',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => '{}',
            'read_at' => $readAt,
            'created_at' => $createdAt ?? now()->subDays(250),
            'updated_at' => $createdAt ?? now()->subDays(250),
        ];
    }
}
