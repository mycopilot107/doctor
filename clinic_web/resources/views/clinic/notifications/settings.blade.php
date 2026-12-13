@extends('layouts.clinic')

@section('title', 'Notification settings')

@section('content')
    <h2 class="h4 mb-3">Notification settings</h2>

    @unless ($platformConfigured)
        <div class="alert alert-warning">
            WhatsApp is not connected on this platform yet (the WhatsApp Business Cloud API credentials are missing),
            so WhatsApp messages will not be sent even if they are enabled below. Push notifications are unaffected.
        </div>
    @endunless

    <form method="POST" action="{{ route('clinic.notification-settings.update') }}">
        @csrf
        @method('PUT')

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Channels</div>
            <div class="card-body">
                <div class="form-check form-switch mb-2">
                    <input type="checkbox" class="form-check-input" role="switch" id="whatsapp_enabled" name="whatsapp_enabled" value="1"
                           @checked(old('whatsapp_enabled', $settings->whatsapp_enabled))>
                    <label class="form-check-label" for="whatsapp_enabled">
                        WhatsApp messages to patients <span class="text-secondary">(only patients who have opted in)</span>
                    </label>
                </div>
                <div class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" role="switch" id="push_enabled" name="push_enabled" value="1"
                           @checked(old('push_enabled', $settings->push_enabled))>
                    <label class="form-check-label" for="push_enabled">Push notifications to doctors in the mobile app</label>
                </div>
                <p class="small text-secondary mt-3 mb-0">
                    WhatsApp messages use pre-approved templates and never include diagnosis, clinical notes or prescription details.
                    Patients can reply STOP at any time to opt out.
                </p>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Messages and timing</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-6">
                        @foreach ($events as $event)
                            <div class="form-check form-switch mb-2">
                                <input type="checkbox" class="form-check-input" role="switch" id="event_{{ $event->value }}"
                                       name="events[{{ $event->value }}]" value="1"
                                       @checked(old("events.{$event->value}", $settings->isEventEnabled($event)))>
                                <label class="form-check-label" for="event_{{ $event->value }}">{{ $event->label() }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div class="col-lg-6">
                        <label for="appointment_reminder_hours" class="form-label">Send appointment reminder (hours before the visit)</label>
                        <input type="number" id="appointment_reminder_hours" name="appointment_reminder_hours" min="1" max="168"
                               value="{{ old('appointment_reminder_hours', $settings->appointment_reminder_hours) }}"
                               class="form-control mb-3 @error('appointment_reminder_hours') is-invalid @enderror">
                        @error('appointment_reminder_hours') <div class="invalid-feedback d-block mb-2">{{ $message }}</div> @enderror

                        <label for="followup_reminder_days" class="form-label">Send follow-up reminder (days before the follow-up date)</label>
                        <input type="number" id="followup_reminder_days" name="followup_reminder_days" min="0" max="14"
                               value="{{ old('followup_reminder_days', $settings->followup_reminder_days) }}"
                               class="form-control @error('followup_reminder_days') is-invalid @enderror">
                        @error('followup_reminder_days') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        <div class="form-text">Follow-up reminders go out after 9:00 AM clinic time.</div>
                    </div>
                </div>
            </div>
        </div>

        <h3 class="h5 mb-2">WhatsApp message templates</h3>
        <p class="text-secondary small">
            WhatsApp only allows business-initiated messages that use a template approved by Meta. Submit each template in
            WhatsApp Manager exactly as shown under &ldquo;Submit to Meta as&rdquo;, then set its status to
            <strong>Approved</strong> here. A template is only sent once approved, and editing an approved template sets it back to
            <strong>Pending approval</strong>.
            Allowed placeholders:
            @foreach ($variables as $key => $label)
                <code title="{{ $label }}">&#123;&#123;{{ $key }}&#125;&#125;</code>@if (! $loop->last), @endif
            @endforeach
        </p>

        @foreach ($events as $event)
            @php($template = $templates[$event->value])
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    {{ $event->label() }}
                    <span class="badge text-bg-{{ $template->isApproved() ? 'success' : 'secondary' }}">{{ $statuses[$template->status] ?? $template->status }}</span>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label" for="tpl_name_{{ $event->value }}">Template name</label>
                            <input type="text" id="tpl_name_{{ $event->value }}" name="templates[{{ $event->value }}][template_name]"
                                   value="{{ old("templates.{$event->value}.template_name", $template->template_name) }}"
                                   class="form-control @error("templates.{$event->value}.template_name") is-invalid @enderror">
                            @error("templates.{$event->value}.template_name") <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="tpl_lang_{{ $event->value }}">Language</label>
                            <input type="text" id="tpl_lang_{{ $event->value }}" name="templates[{{ $event->value }}][language]"
                                   value="{{ old("templates.{$event->value}.language", $template->language) }}"
                                   class="form-control @error("templates.{$event->value}.language") is-invalid @enderror">
                            @error("templates.{$event->value}.language") <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="tpl_status_{{ $event->value }}">Meta approval status</label>
                            <select id="tpl_status_{{ $event->value }}" name="templates[{{ $event->value }}][status]" class="form-select">
                                @foreach ($statuses as $value => $label)
                                    <option value="{{ $value }}" @selected(old("templates.{$event->value}.status", $template->status) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="tpl_body_{{ $event->value }}">Message text</label>
                            <textarea id="tpl_body_{{ $event->value }}" name="templates[{{ $event->value }}][body]" rows="3"
                                      class="form-control @error("templates.{$event->value}.body") is-invalid @enderror">{{ old("templates.{$event->value}.body", $template->body) }}</textarea>
                            @error("templates.{$event->value}.body") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <div class="form-text">Submit to Meta as: <code>{{ $template->metaBody() }}</code></div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        <button class="btn btn-primary">Save settings</button>
    </form>
@endsection
