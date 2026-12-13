<?php

namespace Database\Seeders;

use App\Models\CmsPage;
use Illuminate\Database\Seeder;

/**
 * Runs on every deploy. Creates missing pages and refreshes pages whose
 * body is still one this seeder wrote; pages edited in Super Admin > CMS
 * are never overwritten.
 */
class CmsPageSeeder extends Seeder
{
    /**
     * Bodies shipped by earlier versions of this seeder.
     *
     * @var array<string, array<int, string>>
     */
    private const SUPERSEDED_BODIES = [
        'privacy-policy' => ['<p>Patient data is isolated per clinic. Access is role-based and audited.</p>'],
        'terms' => ['<p>Use of the platform is subject to an active subscription and acceptable use policies.</p>'],
    ];

    public function run(): void
    {
        foreach ($this->pages() as $page) {
            $existing = CmsPage::withTrashed()->where('slug', $page['slug'])->first();

            if ($existing === null) {
                CmsPage::create($page + ['published_at' => $page['is_published'] ? now() : null]);

                continue;
            }

            if ($existing->trashed() || $existing->body === $page['body']) {
                continue;
            }

            if (in_array($existing->body, self::SUPERSEDED_BODIES[$page['slug']] ?? [], true)) {
                $existing->update($page + ['published_at' => $existing->published_at ?? now()]);
            }
        }
    }

    /**
     * @return array<int, array{title: string, slug: string, excerpt: string, body: string, meta_title: string, meta_description?: string, is_published: bool}>
     */
    private function pages(): array
    {
        return [
            [
                'title' => 'Home',
                'slug' => 'home',
                'excerpt' => 'Clinic Management SaaS for modern Indian clinics.',
                'body' => '<p>Welcome to Clinic SaaS. Manage patients, appointments, prescriptions and billing from one platform.</p>',
                'meta_title' => 'Clinic SaaS — Home',
                'is_published' => true,
            ],
            [
                'title' => 'About Us',
                'slug' => 'about',
                'excerpt' => 'Built for multi-clinic healthcare teams.',
                'body' => '<p>We help clinics digitize OPD workflows with secure multi-tenant software.</p>',
                'meta_title' => 'About Clinic SaaS',
                'is_published' => true,
            ],
            [
                'title' => 'Privacy Policy',
                'slug' => 'privacy-policy',
                'excerpt' => 'How we collect, use, protect and share clinic and patient data.',
                'body' => $this->content('privacy-policy'),
                'meta_title' => 'Privacy Policy',
                'meta_description' => 'How clinic and patient data is collected, used, protected and shared, under the DPDP Act 2023 and the IT Act 2000.',
                'is_published' => true,
            ],
            [
                'title' => 'Terms & Conditions',
                'slug' => 'terms',
                'excerpt' => 'Terms for clinics and users of the platform.',
                'body' => $this->content('terms'),
                'meta_title' => 'Terms & Conditions',
                'meta_description' => 'Terms of use, subscriptions, payments and responsibilities for clinics using the platform.',
                'is_published' => true,
            ],
            [
                'title' => 'Data Retention Policy',
                'slug' => 'data-retention',
                'excerpt' => 'How long each kind of data is kept and how it is deleted.',
                'body' => $this->content('data-retention'),
                'meta_title' => 'Data Retention Policy',
                'meta_description' => 'Retention periods for medical records, logs, backups and account data.',
                'is_published' => true,
            ],
        ];
    }

    private function content(string $name): string
    {
        return trim((string) file_get_contents(__DIR__.'/content/'.$name.'.html'));
    }
}
