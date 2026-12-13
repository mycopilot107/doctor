@extends('layouts.superadmin')

@section('title', 'Dashboard')

@section('content')
    @php
        $cards = [
            ['Total clinics', $stats['total_clinics']],
            ['Active clinics', $stats['active_clinics']],
            ['Inactive clinics', $stats['inactive_clinics']],
            ['Doctors', $stats['total_doctors']],
            ['Patients', $stats['total_patients']],
            ['Appointments', $stats['total_appointments']],
            ['MRR', '₹'.number_format($stats['mrr'], 2)],
            ['Renewals due (30d)', $stats['renewals_due']],
            ['Expired subscriptions', $stats['expired_subscriptions']],
        ];
    @endphp

    <div class="row g-3 mb-4">
        @foreach ($cards as [$label, $value])
            <div class="col-6 col-md-4 col-xl-3">
                <div class="card sa-metric h-100">
                    <div class="card-body">
                        <div class="text-secondary small">{{ $label }}</div>
                        <div class="fs-3 fw-semibold">{{ $value }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">New clinics &amp; revenue (last 6 months)</div>
        <div class="card-body">
            <div style="position: relative; height: 320px;">
                <canvas id="saDashboardChart" aria-label="New clinics and revenue chart" role="img"></canvas>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Renewals due in 30 days</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Clinic</th><th>Plan</th><th>Status</th><th>Ends</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($renewals as $subscription)
                                <tr>
                                    <td>
                                        @if ($subscription->clinic)
                                            <a href="{{ route('superadmin.clinics.show', $subscription->clinic) }}" class="text-decoration-none">{{ $subscription->clinic->name }}</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ $subscription->plan?->name }}</td>
                                    <td><span class="badge text-bg-{{ $subscription->status->badgeClass() }}">{{ $subscription->status->label() }}</span></td>
                                    <td>{{ $subscription->ends_at?->format('d M Y') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">No renewals due.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Expired subscriptions</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Clinic</th><th>Plan</th><th>Expired</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($expired as $subscription)
                                <tr>
                                    <td>
                                        @if ($subscription->clinic)
                                            <a href="{{ route('superadmin.clinics.show', $subscription->clinic) }}" class="text-decoration-none">{{ $subscription->clinic->name }}</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ $subscription->plan?->name }}</td>
                                    <td>{{ $subscription->ends_at?->format('d M Y') ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-secondary py-4">No expired subscriptions.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Recent clinics</div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Name</th><th>Slug</th><th>Status</th><th class="text-end">Users</th><th>Created</th></tr>
                </thead>
                <tbody>
                    @forelse ($recentClinics as $clinic)
                        <tr>
                            <td><a href="{{ route('superadmin.clinics.show', $clinic) }}" class="text-decoration-none">{{ $clinic->name }}</a></td>
                            <td><code>{{ $clinic->slug }}</code></td>
                            <td><span class="badge text-bg-{{ $clinic->status->badgeClass() }}">{{ $clinic->status->label() }}</span></td>
                            <td class="text-end">{{ $clinic->users_count }}</td>
                            <td>{{ $clinic->created_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">No clinics yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const data = @json($chart);
            const canvas = document.getElementById('saDashboardChart');

            if (!canvas || typeof Chart === 'undefined') {
                return;
            }

            new Chart(canvas, {
                data: {
                    labels: data.labels,
                    datasets: [
                        {
                            type: 'bar',
                            label: 'New clinics',
                            data: data.clinics,
                            backgroundColor: 'rgba(20, 184, 166, 0.6)',
                            yAxisID: 'yClinics',
                        },
                        {
                            type: 'line',
                            label: 'Revenue (₹)',
                            data: data.revenue,
                            borderColor: '#111827',
                            backgroundColor: '#111827',
                            tension: 0.3,
                            yAxisID: 'yRevenue',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        yClinics: { type: 'linear', position: 'left', beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: 'Clinics' } },
                        yRevenue: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: 'Revenue' } },
                    },
                },
            });
        })();
    </script>
@endpush
