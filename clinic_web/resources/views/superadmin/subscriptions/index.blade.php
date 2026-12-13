@extends('layouts.superadmin')

@section('title', 'Subscriptions')

@section('content')
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">Assign a plan manually</div>
        <form method="POST" action="{{ route('superadmin.subscriptions.store') }}" class="card-body">
            @csrf
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="clinic_id" class="form-label">Clinic</label>
                    <select id="clinic_id" name="clinic_id" class="form-select" required>
                        <option value="">Select clinic</option>
                        @foreach ($clinics as $clinic)
                            <option value="{{ $clinic->id }}" @selected(old('clinic_id') == $clinic->id)>{{ $clinic->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="plan_id" class="form-label">Plan</label>
                    <select id="plan_id" name="plan_id" class="form-select" required>
                        <option value="">Select plan</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected(old('plan_id') == $plan->id)>
                                {{ $plan->name }} (₹{{ number_format($plan->price_monthly, 2) }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="status" class="form-label">As</label>
                    <select id="status" name="status" class="form-select">
                        <option value="active" @selected(old('status') === 'active')>Active</option>
                        <option value="trial" @selected(old('status') === 'trial')>Trial</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="ends_at" class="form-label">Ends on <span class="text-secondary small">(optional)</span></label>
                    <input type="date" id="ends_at" name="ends_at" value="{{ old('ends_at') }}" class="form-control"
                           min="{{ now()->addDay()->toDateString() }}">
                </div>
                <div class="col-md-2">
                    <div class="form-check mb-2">
                        <input type="checkbox" class="form-check-input" id="record_payment" name="record_payment" value="1"
                               @checked(old('record_payment', true))>
                        <label class="form-check-label" for="record_payment">Record payment</label>
                    </div>
                    <button class="btn btn-teal w-100">Assign</button>
                </div>
            </div>
            <div class="form-text mt-2">
                Defaults to one month (active) or 14 days (trial) when no end date is given. Any live subscription is replaced.
            </div>
        </form>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-6 col-md-3">
            <input type="search" name="q" value="{{ $filters['search'] }}" class="form-control" placeholder="Search clinic name">
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="status" class="form-select" aria-label="Status">
                <option value="">All statuses</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="clinic_id" class="form-select" aria-label="Clinic">
                <option value="">All clinics</option>
                @foreach ($clinics as $clinic)
                    <option value="{{ $clinic->id }}" @selected((string) $filters['clinicId'] === (string) $clinic->id)>{{ $clinic->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="plan_id" class="form-select" aria-label="Plan">
                <option value="">All plans</option>
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}" @selected((string) $filters['planId'] === (string) $plan->id)>{{ $plan->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-secondary">Filter</button>
            <a href="{{ route('superadmin.subscriptions.index') }}" class="btn btn-link text-secondary">Reset</a>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Clinic</th>
                        <th>Plan</th>
                        <th>Status</th>
                        <th>Starts</th>
                        <th>Ends</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($subscriptions as $subscription)
                        <tr>
                            <td>{{ $subscription->id }}</td>
                            <td>
                                @if ($subscription->clinic)
                                    <a href="{{ route('superadmin.clinics.show', $subscription->clinic) }}" class="text-decoration-none">{{ $subscription->clinic->name }}</a>
                                @endif
                            </td>
                            <td>{{ $subscription->plan?->name }}</td>
                            <td>
                                <span class="badge text-bg-{{ $subscription->status->badgeClass() }}">
                                    {{ $subscription->status->label() }}
                                </span>
                            </td>
                            <td>{{ $subscription->starts_at?->format('d M Y') ?? '-' }}</td>
                            <td>{{ $subscription->ends_at?->format('d M Y') ?? '-' }}</td>
                            <td class="text-end text-nowrap">
                                @if ($subscription->status !== \App\Enums\SubscriptionStatus::Pending)
                                    <form method="POST" action="{{ route('superadmin.subscriptions.renew', $subscription->id) }}" class="d-inline-flex gap-1">
                                        @csrf
                                        <select name="cycle" class="form-select form-select-sm w-auto" aria-label="Renewal period">
                                            <option value="monthly">+1 month</option>
                                            <option value="yearly">+1 year</option>
                                        </select>
                                        <button class="btn btn-outline-success btn-sm">Renew</button>
                                    </form>
                                    @if (in_array($subscription->status, [\App\Enums\SubscriptionStatus::Active, \App\Enums\SubscriptionStatus::Trial, \App\Enums\SubscriptionStatus::PastDue], true))
                                        <form method="POST" action="{{ route('superadmin.subscriptions.cancel', $subscription->id) }}" class="d-inline"
                                              onsubmit="return confirm('Cancel this subscription?')">
                                            @csrf
                                            <button class="btn btn-outline-warning btn-sm">Cancel</button>
                                        </form>
                                    @endif
                                    @if ($subscription->status !== \App\Enums\SubscriptionStatus::Expired)
                                        <form method="POST" action="{{ route('superadmin.subscriptions.expire', $subscription->id) }}" class="d-inline"
                                              onsubmit="return confirm('Expire this subscription now?')">
                                            @csrf
                                            <button class="btn btn-outline-danger btn-sm">Expire</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">No subscriptions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $subscriptions->links() }}</div>
@endsection
