@extends('layouts.superadmin')

@section('title', 'Plans')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-secondary mb-0">Subscription plans clinics can buy.</p>
        <a href="{{ route('superadmin.plans.create') }}" class="btn btn-teal btn-sm">New plan</a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th class="text-end">Monthly</th>
                        <th class="text-end">Yearly</th>
                        <th>Limits</th>
                        <th>Features</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($plans as $plan)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $plan->name }}</div>
                                <code class="small">{{ $plan->slug }}</code>
                            </td>
                            <td class="text-end">
                                @if ($plan->is_free)
                                    <span class="badge text-bg-info">Free</span>
                                @else
                                    {{ $plan->currency }} {{ number_format($plan->price_monthly, 2) }}
                                @endif
                                @if ($plan->trial_days)
                                    <div class="small text-secondary">{{ $plan->trial_days }}-day trial</div>
                                @endif
                            </td>
                            <td class="text-end">{{ $plan->price_yearly !== null ? $plan->currency.' '.number_format($plan->price_yearly, 2) : '-' }}</td>
                            <td class="small text-nowrap">
                                Doctors: {{ $plan->max_doctors ?? '∞' }}<br>
                                Users: {{ $plan->max_users ?? '∞' }}<br>
                                Staff: {{ $plan->max_staff ?? '∞' }}<br>
                                Patients: {{ $plan->max_patients ?? '∞' }}<br>
                                Storage: {{ $plan->max_storage_mb !== null ? $plan->max_storage_mb.' MB' : '∞' }}
                            </td>
                            <td class="small">
                                @if ($plan->capabilities === null)
                                    <span class="badge text-bg-secondary">All (legacy)</span>
                                @else
                                    @forelse ($plan->capabilities as $capability)
                                        <span class="badge text-bg-light border">{{ \App\Enums\PlanFeature::tryFrom($capability)?->label() ?? $capability }}</span>
                                    @empty
                                        <span class="text-secondary">Core only</span>
                                    @endforelse
                                @endif
                            </td>
                            <td>
                                <span class="badge text-bg-{{ $plan->is_active ? 'success' : 'secondary' }}">
                                    {{ $plan->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('superadmin.plans.edit', $plan) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                <form method="POST" action="{{ route('superadmin.plans.destroy', $plan) }}" class="d-inline"
                                      onsubmit="return confirm('Delete this plan?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">No plans yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
