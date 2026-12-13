@extends('layouts.superadmin')

@section('title', 'Notification Settings')

@section('content')
    <form method="POST" action="{{ route('superadmin.notification-settings.update') }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="notify_renewal_days" class="form-label">Renewal reminder (days before expiry)</label>
                    <input type="number" min="1" max="90" id="notify_renewal_days" name="notify_renewal_days"
                           value="{{ old('notify_renewal_days', $settings['notify_renewal_days'] ?? 7) }}"
                           class="form-control @error('notify_renewal_days') is-invalid @enderror" required>
                    @error('notify_renewal_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-8">
                    <label for="notify_from_email" class="form-label">Sender email</label>
                    <input type="email" id="notify_from_email" name="notify_from_email"
                           value="{{ old('notify_from_email', $settings['notify_from_email'] ?? '') }}"
                           class="form-control @error('notify_from_email') is-invalid @enderror">
                    @error('notify_from_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    @foreach (['notify_email_enabled' => 'Email notifications', 'notify_sms_enabled' => 'SMS notifications', 'notify_push_enabled' => 'Push notifications'] as $key => $label)
                        <div class="form-check form-switch mb-2">
                            <input type="checkbox" class="form-check-input" role="switch" id="{{ $key }}" name="{{ $key }}" value="1"
                                   @checked(old($key, ($settings[$key] ?? ($key === 'notify_email_enabled' ? '1' : '0')) === '1'))>
                            <label class="form-check-label" for="{{ $key }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="card-footer bg-white">
            <button class="btn btn-teal">Save notification settings</button>
        </div>
    </form>
@endsection
