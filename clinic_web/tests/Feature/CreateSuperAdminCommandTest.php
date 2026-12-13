<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_super_admin_with_a_prompted_password(): void
    {
        $this->artisan('app:create-super-admin', ['--name' => 'Ops Admin', '--email' => 'ops@example.com'])
            ->expectsQuestion('Password', 'Str0ngPassw0rd')
            ->expectsOutputToContain('Super Admin ops@example.com created.')
            ->assertSuccessful();

        $user = User::where('email', 'ops@example.com')->sole();
        $this->assertSame(UserRole::SuperAdmin, $user->role);
        $this->assertNull($user->clinic_id);
        $this->assertTrue(Hash::check('Str0ngPassw0rd', $user->password));
    }

    public function test_it_rejects_weak_passwords_and_duplicate_emails(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->artisan('app:create-super-admin', ['--name' => 'Ops', '--email' => 'taken@example.com'])
            ->expectsQuestion('Password', 'short')
            ->assertFailed();

        $this->assertSame(1, User::where('email', 'taken@example.com')->count());
        $this->assertFalse(User::where('role', UserRole::SuperAdmin)->exists());
    }
}
