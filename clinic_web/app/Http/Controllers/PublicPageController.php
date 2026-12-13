<?php

namespace App\Http\Controllers;

use App\Models\CmsPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicPageController extends Controller
{
    /**
     * Published CMS page (privacy policy, terms, data retention, ...).
     * Route defaults supply the slug for the named legal routes.
     */
    public function show(string $slug): View
    {
        $page = CmsPage::query()
            ->where('slug', $slug)
            ->where('is_published', true)
            ->firstOrFail();

        return view('pages.show', [
            'page' => $page,
            'body' => $this->fillPlaceholders((string) $page->body),
        ]);
    }

    /**
     * Unmatched URLs: serve a published page whose slug is the whole path.
     */
    public function fallback(Request $request): View
    {
        $path = $request->path();

        abort_unless($request->isMethod('GET') && preg_match('/^[a-z0-9-]+$/', $path) === 1, 404);

        return $this->show($path);
    }

    /**
     * Body HTML is authored by super admins; substituted values are escaped.
     */
    private function fillPlaceholders(string $body): string
    {
        $values = [
            'app_name' => config('app.name'),
            'app_url' => config('app.url'),
            'company_name' => config('legal.company_name'),
            'company_address' => config('legal.company_address'),
            'support_email' => config('legal.support_email'),
            'grievance_officer_name' => config('legal.grievance_officer_name'),
            'grievance_officer_email' => config('legal.grievance_officer_email'),
            'jurisdiction_city' => config('legal.jurisdiction_city'),
            'data_location' => config('legal.data_location'),
            'effective_date' => config('legal.effective_date'),
            'retention_message_log_days' => config('retention.message_log_days'),
            'retention_device_token_days' => config('retention.device_token_days'),
            'retention_audit_log_days' => config('retention.audit_log_days'),
            'retention_notification_days' => config('retention.read_notification_days'),
            'backup_retention_months' => 12,
        ];

        $replacements = [];

        foreach ($values as $key => $value) {
            $replacements['{'.$key.'}'] = e((string) $value);
        }

        return strtr($body, $replacements);
    }
}
