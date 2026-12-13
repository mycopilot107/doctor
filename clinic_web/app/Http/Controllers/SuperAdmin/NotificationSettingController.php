<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\UpdateNotificationSettingsRequest;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NotificationSettingController extends Controller
{
    private const BOOLEAN_KEYS = ['notify_email_enabled', 'notify_sms_enabled', 'notify_push_enabled'];

    private const VALUE_KEYS = ['notify_renewal_days', 'notify_from_email'];

    public function edit(): View
    {
        return view('superadmin.settings.notifications', [
            'settings' => SystemSetting::valuesForGroup('notifications'),
        ]);
    }

    public function update(UpdateNotificationSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();

        foreach (self::VALUE_KEYS as $key) {
            SystemSetting::put('notifications', $key, isset($data[$key]) ? (string) $data[$key] : null);
        }

        foreach (self::BOOLEAN_KEYS as $key) {
            SystemSetting::put('notifications', $key, $data[$key] ? '1' : '0', 'boolean');
        }

        return redirect()
            ->route('superadmin.notification-settings.edit')
            ->with('status', 'Notification settings saved.');
    }
}
