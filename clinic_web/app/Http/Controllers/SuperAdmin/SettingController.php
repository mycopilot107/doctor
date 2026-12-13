<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\UpdateSettingsRequest;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Setting keys stored per group.
     *
     * @var array<string, array<int, string>>
     */
    private const GROUPS = [
        'general' => ['app_name', 'support_email', 'support_phone', 'default_timezone', 'default_currency'],
        'billing' => ['razorpay_mode', 'invoice_prefix', 'gst_percent', 'grace_days', 'seller_name', 'seller_gstin', 'seller_address'],
    ];

    public function edit(): View
    {
        return view('superadmin.settings.edit', [
            'settings' => array_merge(
                SystemSetting::valuesForGroup('general'),
                SystemSetting::valuesForGroup('billing'),
            ),
            'appName' => config('app.name'),
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();

        foreach (self::GROUPS as $group => $keys) {
            foreach ($keys as $key) {
                SystemSetting::put($group, $key, isset($data[$key]) ? (string) $data[$key] : null);
            }
        }

        return redirect()
            ->route('superadmin.settings.edit')
            ->with('status', 'Settings saved.');
    }
}
