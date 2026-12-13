<?php

namespace App\Services\Notification;

use App\Enums\NotificationEvent;
use App\Models\ClinicNotificationSetting;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NotificationSettingsService
{
    public function settings(int $clinicId): ClinicNotificationSetting
    {
        return ClinicNotificationSetting::forClinic($clinicId);
    }

    /**
     * Templates for every event, creating the suggested defaults on first use.
     *
     * @return Collection<string, WhatsAppTemplate> keyed by event value
     */
    public function templates(int $clinicId): Collection
    {
        $existing = WhatsAppTemplate::withoutGlobalScopes()
            ->where('clinic_id', $clinicId)
            ->get()
            ->keyBy(fn (WhatsAppTemplate $template): string => $template->event->value);

        foreach (NotificationEvent::cases() as $event) {
            if (! $existing->has($event->value)) {
                $existing[$event->value] = WhatsAppTemplate::withoutGlobalScopes()->create([
                    'clinic_id' => $clinicId,
                    'event' => $event,
                    'template_name' => $event->defaultTemplateName(),
                    'language' => 'en',
                    'body' => $event->defaultBody(),
                    'status' => 'draft',
                ]);
            }
        }

        return collect(NotificationEvent::cases())
            ->mapWithKeys(fn (NotificationEvent $event): array => [$event->value => $existing[$event->value]]);
    }

    public function template(int $clinicId, NotificationEvent $event): ?WhatsAppTemplate
    {
        return WhatsAppTemplate::withoutGlobalScopes()
            ->where('clinic_id', $clinicId)
            ->where('event', $event->value)
            ->first();
    }

    /**
     * @param  array{whatsapp_enabled: bool, push_enabled: bool, appointment_reminder_hours: int, followup_reminder_days: int, events?: array<string, bool>, templates?: array<string, array{template_name: string, language: string, body: string, status: string}>}  $data
     */
    public function update(int $clinicId, array $data): ClinicNotificationSetting
    {
        return DB::transaction(function () use ($clinicId, $data): ClinicNotificationSetting {
            $settings = $this->settings($clinicId);

            $events = [];

            foreach (NotificationEvent::cases() as $event) {
                $events[$event->value] = (bool) ($data['events'][$event->value] ?? false);
            }

            $settings->update([
                'whatsapp_enabled' => $data['whatsapp_enabled'],
                'push_enabled' => $data['push_enabled'],
                'events' => $events,
                'appointment_reminder_hours' => $data['appointment_reminder_hours'],
                'followup_reminder_days' => $data['followup_reminder_days'],
            ]);

            $templates = $this->templates($clinicId);

            foreach ($data['templates'] ?? [] as $eventValue => $values) {
                /** @var WhatsAppTemplate|null $template */
                $template = $templates->get($eventValue);

                if ($template === null) {
                    continue;
                }

                $template->fill($values);

                // An approved template is only valid for the exact text Meta
                // reviewed. Editing it means it must be approved again.
                if ($template->status === 'approved'
                    && $template->isDirty(['template_name', 'language', 'body'])) {
                    $template->status = 'pending';
                }

                $template->save();
            }

            return $settings->refresh();
        });
    }
}
