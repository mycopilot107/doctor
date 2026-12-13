<?php

namespace App\Http\Requests\Clinic;

use App\Enums\NotificationEvent;
use App\Models\WhatsAppTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateNotificationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('notifications.settings') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $events = [];

        foreach (NotificationEvent::values() as $event) {
            $events[$event] = filter_var($this->input("events.{$event}"), FILTER_VALIDATE_BOOLEAN);
        }

        $this->merge([
            'whatsapp_enabled' => $this->boolean('whatsapp_enabled'),
            'push_enabled' => $this->boolean('push_enabled'),
            'events' => $events,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'whatsapp_enabled' => ['boolean'],
            'push_enabled' => ['boolean'],
            'events' => ['array'],
            'appointment_reminder_hours' => ['required', 'integer', 'between:1,168'],
            'followup_reminder_days' => ['required', 'integer', 'between:0,14'],
            'templates' => ['required', 'array'],
        ];

        foreach (NotificationEvent::values() as $event) {
            $rules["events.{$event}"] = ['boolean'];
            // Meta template names: lowercase letters, digits and underscores.
            $rules["templates.{$event}.template_name"] = ['required', 'string', 'max:120', 'regex:/^[a-z0-9_]+$/'];
            $rules["templates.{$event}.language"] = ['required', 'string', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'];
            $rules["templates.{$event}.body"] = ['required', 'string', 'max:1024'];
            $rules["templates.{$event}.status"] = ['required', Rule::in(array_keys(WhatsAppTemplate::STATUSES))];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'templates.*.template_name.regex' => 'Template names may only contain lowercase letters, numbers and underscores.',
            'templates.*.language.regex' => 'Use a WhatsApp language code such as en, hi or en_US.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $allowed = array_keys(NotificationEvent::VARIABLES);

            foreach ((array) $this->input('templates', []) as $event => $template) {
                $body = trim((string) ($template['body'] ?? ''));

                preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/', $body, $matches);

                foreach ($matches[1] as $placeholder) {
                    if (! in_array($placeholder, $allowed, true)) {
                        $validator->errors()->add(
                            "templates.{$event}.body",
                            "{{{$placeholder}}} is not an allowed placeholder. Allowed: ".implode(', ', $allowed).'.',
                        );
                    }
                }

                if (preg_match('/^\{\{|\}\}$/', $body) === 1) {
                    $validator->errors()->add(
                        "templates.{$event}.body",
                        'WhatsApp does not allow a template to start or end with a placeholder.',
                    );
                }
            }
        }];
    }
}
