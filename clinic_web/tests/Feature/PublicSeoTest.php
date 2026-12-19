<?php

namespace Tests\Feature;

use Database\Seeders\CmsPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_expose_seo_tags_and_sitemap(): void
    {
        $this->seed(CmsPageSeeder::class);

        $this->get('/about')
            ->assertOk()
            ->assertSee('About Best Clinic System', false)
            ->assertSee('rel="canonical"', false)
            ->assertSee('property="og:site_name"', false)
            ->assertSee('Best Clinic System', false);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.url('/').'</loc>', false)
            ->assertSee('<loc>'.url('/about').'</loc>', false)
            ->assertSee('<loc>'.url('/privacy-policy').'</loc>', false)
            ->assertDontSee('<loc>'.url('/home').'</loc>', false);

        $this->get('/terms')
            ->assertOk()
            ->assertSee('<title>Terms &amp; Conditions | Best Clinic System</title>', false)
            ->assertDontSee('Terms &amp;amp; Conditions', false);

        $this->get('/login')
            ->assertOk()
            ->assertSee('noindex,nofollow', false);
    }
}
