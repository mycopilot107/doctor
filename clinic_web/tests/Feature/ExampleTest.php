<?php

namespace Tests\Feature;

use Database\Seeders\CmsPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Guests see the public home page when it is published.
     */
    public function test_guests_see_the_public_home_page(): void
    {
        $this->seed(CmsPageSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertSee('Best Clinic System')
            ->assertSee('index,follow', false);
    }

    /**
     * An empty install still sends guests to login.
     */
    public function test_guests_are_redirected_to_login_when_home_is_missing(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }
}
