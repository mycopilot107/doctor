@extends('layouts.superadmin')

@section('title', $clinic->name)

@section('content')
    @php
        $usageRows = [
            ['Doctors', $usage['doctors'], $limits['doctors']],
            ['Staff', $usage['staff'], $limits['staff']],
            ['Users', $usage['users'], $limits['users']],
            ['Patients', $usage['patients'], $limits['patients']],
        ];
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <span class="badge text-bg-{{ $clinic->status->badgeClass() }}">{{ $clinic->status->label() }}</span>
            @if ($subscription)
                <span class="badge text-bg-{{ $subscription->status->badgeClass() }}">
                    {{ $subscription->plan?->name }} · {{ $subscription->status->label() }}
                </span>
            @endif
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('superadmin.clinics.edit', $clinic) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
            @if ($clinic->status === \App\Enums\ClinicStatus::Suspended)
                <form method="POST" action="{{ route('superadmin.clinics.activate', $clinic) }}">
                    @csrf @method('PATCH')
                    <button class="btn btn-outline-success btn-sm">Activate</button>
                </form>
            @else
                <form method="POST" action="{{ route('superadmin.clinics.suspend', $clinic) }}"
                      onsubmit="return confirm('Suspend this clinic? Its users will be blocked.')">
                    @csrf @method('PATCH')
                    <button class="btn btn-outline-danger btn-sm">Suspend</button>
                </form>
            @endif
            <a href="{{ route('superadmin.clinics.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" id="clinicTabs" role="tablist">
        @foreach (['details' => 'Details', 'subscription' => 'Subscription', 'doctors' => 'Doctors ('.$doctors->count().')', 'staff' => 'Staff ('.$staff->count().')', 'usage' => 'Usage'] as $key => $label)
            <li class="nav-item" role="presentation">
                <button class="nav-link @if ($loop->first) active @endif" id="tab-{{ $key }}" data-bs-toggle="tab"
                        data-bs-target="#pane-{{ $key }}" type="button" role="tab" aria-controls="pane-{{ $key }}"
                        aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="pane-details" role="tabpanel" aria-labelledby="tab-details">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-3">Name</dt><dd class="col-sm-9">{{ $clinic->name }}</dd>
                        <dt class="col-sm-3">Slug</dt><dd class="col-sm-9"><code>{{ $clinic->slug }}</code></dd>
                        <dt class="col-sm-3">Phone</dt><dd class="col-sm-9">{{ $clinic->phone ?: '-' }}</dd>
                        <dt class="col-sm-3">Email</dt><dd class="col-sm-9">{{ $clinic->email ?: '-' }}</dd>
                        <dt class="col-sm-3">GSTIN</dt><dd class="col-sm-9">{{ $clinic->gstin ?: '-' }}</dd>
                        <dt class="col-sm-3">Address</dt><dd class="col-sm-9">{{ $clinic->address ?: '-' }}</dd>
                        <dt class="col-sm-3">Timezone / currency</dt><dd class="col-sm-9">{{ $clinic->timezone ?: '-' }} / {{ $clinic->currency ?: '-' }}</dd>
                        <dt class="col-sm-3">Created</dt><dd class="col-sm-9 mb-0">{{ $clinic->created_at?->format('d M Y, H:i') }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="pane-subscription" role="tabpanel" aria-labelledby="tab-subscription">
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white fw-semibold">Current subscription</div>
                        <div class="card-body">
                            @if ($subscription)
                                <dl class="row mb-3">
                                    <dt class="col-sm-4">Plan</dt><dd class="col-sm-8">{{ $subscription->plan?->name }}</dd>
                                    <dt class="col-sm-4">Status</dt>
                                    <dd class="col-sm-8"><span class="badge text-bg-{{ $subscription->status->badgeClass() }}">{{ $subscription->status->label() }}</span></dd>
                                    <dt class="col-sm-4">Billing</dt><dd class="col-sm-8">{{ ucfirst($subscription->billing_cycle ?? 'monthly') }}</dd>
                                    <dt class="col-sm-4">Starts</dt><dd class="col-sm-8">{{ $subscription->starts_at?->format('d M Y') ?? '-' }}</dd>
                                    <dt class="col-sm-4">Ends</dt><dd class="col-sm-8 mb-0">{{ $subscription->ends_at?->format('d M Y') ?? '-' }}</dd>
                                </dl>
                                <div class="d-flex flex-wrap gap-2">
                                    <form method="POST" action="{{ route('superadmin.subscriptions.renew', $subscription->id) }}" class="d-flex gap-1">
                                        @csrf
                                        <select name="cycle" class="form-select form-select-sm" aria-label="Renewal period">
                                            <option value="monthly">1 month</option>
                                            <option value="yearly">1 year</option>
                                        </select>
                                        <button class="btn btn-outline-success btn-sm">Renew</button>
                                    </form>
                                    <form method="POST" action="{{ route('superadmin.subscriptions.cancel', $subscription->id) }}"
                                          onsubmit="return confirm('Cancel this subscription?')">
                                        @csrf
                                        <button class="btn btn-outline-warning btn-sm">Cancel</button>
                                    </form>
                                    <form method="POST" action="{{ route('superadmin.subscriptions.expire', $subscription->id) }}"
                                          onsubmit="return confirm('Expire this subscription now?')">
                                        @csrf
                                        <button class="btn btn-outline-danger btn-sm">Expire</button>
                                    </form>
                                </div>
                            @else
                                <p class="text-secondary mb-0">No subscription yet.</p>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white fw-semibold">Assign / change plan</div>
                        <form method="POST" action="{{ route('superadmin.clinics.subscription', $clinic) }}" class="card-body">
                            @csrf
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="plan_id" class="form-label">Plan</label>
                                    <select id="plan_id" name="plan_id" class="form-select" required>
                                        <option value="">Select plan</option>
                                        @foreach ($plans as $plan)
                                            <option value="{{ $plan->id }}" @selected(old('plan_id', $subscription?->plan_id) == $plan->id)>
                                                {{ $plan->name }} (₹{{ number_format($plan->price_monthly, 2) }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="status" class="form-label">As</label>
                                    <select id="status" name="status" class="form-select">
                                        <option value="active" @selected(old('status') === 'active')>Active</option>
                                        <option value="trial" @selected(old('status') === 'trial')>Trial</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="ends_at" class="form-label">Ends on <span class="text-secondary small">(optional)</span></label>
                                    <input type="date" id="ends_at" name="ends_at" value="{{ old('ends_at') }}" class="form-control"
                                           min="{{ now()->addDay()->toDateString() }}">
                                </div>
                                <div class="col-md-6 d-flex align-items-end">
                                    <div class="form-check">
                                        <input type="checkbox" class="form-check-input" id="record_payment" name="record_payment" value="1"
                                               @checked(old('record_payment', true))>
                                        <label class="form-check-label" for="record_payment">Record payment</label>
                                    </div>
                                </div>
                            </div>
                            <button class="btn btn-teal mt-3">Assign plan</button>
                            <div class="form-text mt-2">Any live subscription is replaced.</div>
                        </form>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white fw-semibold">History</div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light"><tr><th>#</th><th>Plan</th><th>Status</th><th>Starts</th><th>Ends</th></tr></thead>
                                <tbody>
                                    @forelse ($history as $item)
                                        <tr>
                                            <td>{{ $item->id }}</td>
                                            <td>{{ $item->plan?->name }}</td>
                                            <td><span class="badge text-bg-{{ $item->status->badgeClass() }}">{{ $item->status->label() }}</span></td>
                                            <td>{{ $item->starts_at?->format('d M Y') ?? '-' }}</td>
                                            <td>{{ $item->ends_at?->format('d M Y') ?? '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-secondary py-3">No history.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="pane-doctors" role="tabpanel" aria-labelledby="tab-doctors">
            <div class="card border-0 shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Name</th><th>Email</th><th>Mobile</th><th>Specialization</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($doctors as $doctor)
                                <tr>
                                    <td>{{ $doctor->name }}</td>
                                    <td>{{ $doctor->email ?: '-' }}</td>
                                    <td>{{ $doctor->mobile ?: '-' }}</td>
                                    <td>{{ $doctor->doctorProfile?->specialization ?: '-' }}</td>
                                    <td><span class="badge text-bg-{{ $doctor->is_active ? 'success' : 'secondary' }}">{{ $doctor->is_active ? 'Active' : 'Inactive' }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-4">No doctors.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="pane-staff" role="tabpanel" aria-labelledby="tab-staff">
            <div class="card border-0 shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Name</th><th>Role</th><th>Email</th><th>Mobile</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($staff as $member)
                                <tr>
                                    <td>{{ $member->name }}</td>
                                    <td>{{ $member->role->label() }}</td>
                                    <td>{{ $member->email ?: '-' }}</td>
                                    <td>{{ $member->mobile ?: '-' }}</td>
                                    <td><span class="badge text-bg-{{ $member->is_active ? 'success' : 'secondary' }}">{{ $member->is_active ? 'Active' : 'Inactive' }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-4">No staff.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="pane-usage" role="tabpanel" aria-labelledby="tab-usage">
            <div class="row g-3 mb-3">
                @foreach ([
                    'Patients' => $usage['patients'],
                    'Appointments this month' => $usage['appointments_month'],
                    'Invoices' => $usage['invoices_count'],
                    'Invoice total' => '₹'.number_format($usage['invoices_total'], 2),
                ] as $label => $value)
                    <div class="col-6 col-lg-3">
                        <div class="card sa-metric h-100">
                            <div class="card-body">
                                <div class="text-secondary small">{{ $label }}</div>
                                <div class="fs-4 fw-semibold">{{ $value }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Usage vs plan limits</div>
                <div class="card-body">
                    @foreach ($usageRows as [$label, $used, $max])
                        @php($percent = $max ? min(100, (int) round($used / $max * 100)) : 0)
                        <div class="mb-3">
                            <div class="d-flex justify-content-between small mb-1">
                                <span>{{ $label }}</span>
                                <span>{{ $used }} / {{ $max ?? 'Unlimited' }}</span>
                            </div>
                            <div class="progress" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $label }} usage">
                                <div class="progress-bar {{ $percent >= 100 ? 'bg-danger' : ($percent >= 80 ? 'bg-warning' : 'bg-success') }}" style="width: {{ $max ? $percent : 0 }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endsection
