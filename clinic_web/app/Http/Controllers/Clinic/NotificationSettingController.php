<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\NotificationEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\UpdateNotificationSettingsRequest;
use App\Models\WhatsAppTemplate;
use App\Services\Notification\NotificationSettingsService;
use App\Services\Notification\WhatsAppCloudService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NotificationSettingController extends Controller
{
    public function __construct(
        private readonly NotificationSettingsService $settings,
        private readonly TenantContext $tenant,
    ) {}

    public function edit(WhatsAppCloudService $whatsApp): View
    {
        $clinicId = $this->tenant->id();

        return view('clinic.notifications.settings', [
            'settings' => $this->settings->settings($clinicId),
            'templates' => $this->settings->templates($clinicId),
            'events' => NotificationEvent::cases(),
            'variables' => NotificationEvent::VARIABLES,
            'statuses' => WhatsAppTemplate::STATUSES,
            'platformConfigured' => $whatsApp->isConfigured(),
        ]);
    }

    public function update(UpdateNotificationSettingsRequest $request): RedirectResponse
    {
        $this->settings->update($this->tenant->id(), $request->validated());

        return redirect()
            ->route('clinic.notification-settings.edit')
            ->with('status', 'Notification settings saved.');
    }
}
