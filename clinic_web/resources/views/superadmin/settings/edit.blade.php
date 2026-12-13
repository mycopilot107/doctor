@extends('layouts.superadmin')

@section('title', 'System Settings')

@section('content')
    <form method="POST" action="{{ route('superadmin.settings.update') }}">
        @csrf
        @method('PUT')

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">General</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="app_name" class="form-label">Application name</label>
                        <input type="text" id="app_name" name="app_name" value="{{ old('app_name', $settings['app_name'] ?? $appName) }}"
                               class="form-control @error('app_name') is-invalid @enderror" required>
                        @error('app_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="support_email" class="form-label">Support email</label>
                        <input type="email" id="support_email" name="support_email" value="{{ old('support_email', $settings['support_email'] ?? '') }}"
                               class="form-control @error('support_email') is-invalid @enderror">
                        @error('support_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="support_phone" class="form-label">Support phone</label>
                        <input type="text" id="support_phone" name="support_phone" value="{{ old('support_phone', $settings['support_phone'] ?? '') }}"
                               class="form-control @error('support_phone') is-invalid @enderror">
                        @error('support_phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="default_timezone" class="form-label">Default timezone</label>
                        <input type="text" id="default_timezone" name="default_timezone" value="{{ old('default_timezone', $settings['default_timezone'] ?? 'Asia/Kolkata') }}"
                               class="form-control @error('default_timezone') is-invalid @enderror">
                        @error('default_timezone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="default_currency" class="form-label">Default currency</label>
                        <input type="text" id="default_currency" name="default_currency" maxlength="3" value="{{ old('default_currency', $settings['default_currency'] ?? 'INR') }}"
                               class="form-control text-uppercase @error('default_currency') is-invalid @enderror">
                        @error('default_currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Billing</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="razorpay_mode" class="form-label">Razorpay mode</label>
                        <select id="razorpay_mode" name="razorpay_mode" class="form-select @error('razorpay_mode') is-invalid @enderror">
                            @foreach (['test' => 'Test', 'live' => 'Live'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('razorpay_mode', $settings['razorpay_mode'] ?? 'test') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('razorpay_mode') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="invoice_prefix" class="form-label">Invoice prefix</label>
                        <input type="text" id="invoice_prefix" name="invoice_prefix" maxlength="10" value="{{ old('invoice_prefix', $settings['invoice_prefix'] ?? '') }}"
                               class="form-control @error('invoice_prefix') is-invalid @enderror">
                        @error('invoice_prefix') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="gst_percent" class="form-label">GST %</label>
                        <input type="number" step="0.01" min="0" max="100" id="gst_percent" name="gst_percent" value="{{ old('gst_percent', $settings['gst_percent'] ?? '') }}"
                               class="form-control @error('gst_percent') is-invalid @enderror">
                        @error('gst_percent') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="grace_days" class="form-label">Grace period (days)</label>
                        <input type="number" min="0" max="60" id="grace_days" name="grace_days" value="{{ old('grace_days', $settings['grace_days'] ?? '') }}"
                               placeholder="{{ config('billing.grace_days') }}"
                               class="form-control @error('grace_days') is-invalid @enderror">
                        <div class="form-text">Days of access after a plan ends, before it expires.</div>
                        @error('grace_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-8">
                        <label for="seller_name" class="form-label">Invoice issuer name</label>
                        <input type="text" id="seller_name" name="seller_name" value="{{ old('seller_name', $settings['seller_name'] ?? '') }}"
                               placeholder="{{ $appName }}" class="form-control @error('seller_name') is-invalid @enderror">
                        @error('seller_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="seller_gstin" class="form-label">Issuer GSTIN</label>
                        <input type="text" id="seller_gstin" name="seller_gstin" maxlength="15" value="{{ old('seller_gstin', $settings['seller_gstin'] ?? '') }}"
                               class="form-control text-uppercase @error('seller_gstin') is-invalid @enderror">
                        @error('seller_gstin') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-8">
                        <label for="seller_address" class="form-label">Issuer address</label>
                        <textarea id="seller_address" name="seller_address" rows="2"
                                  class="form-control @error('seller_address') is-invalid @enderror">{{ old('seller_address', $settings['seller_address'] ?? '') }}</textarea>
                        @error('seller_address') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>

        <button class="btn btn-teal">Save settings</button>
        <a href="{{ route('superadmin.notification-settings.edit') }}" class="btn btn-link">Notification settings &rarr;</a>
    </form>
@endsection
