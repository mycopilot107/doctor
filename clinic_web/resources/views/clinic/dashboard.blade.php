@extends('layouts.clinic')

@section('title', $clinic->name)

@section('content')
    @php
        $user = auth()->user();
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h2 class="h4 mb-1">Welcome back, {{ $user->name }}</h2>
            <div class="text-secondary small">{{ today()->format('l, d M Y') }}</div>
        </div>
        <span class="badge text-bg-{{ $clinic->status->badgeClass() }}">{{ $clinic->status->label() }}</span>
    </div>

    <div class="row g-3 mb-4">
        @php
            $cards = [
                ['Appointments today', $metrics['today_appointments'], null],
                ['Total patients', $metrics['total_patients'], null],
                ['New patients today', $metrics['new_patients'], null],
                ['Returning patients', $metrics['returning_patients'], 'More than one visit'],
            ];

            if ($metrics['today_revenue'] !== null) {
                $cards[] = ['Revenue today', '₹'.number_format($metrics['today_revenue'], 2), 'Paid invoices'];
                $cards[] = ['Pending payments', '₹'.number_format($metrics['pending_payments'], 2), 'Unpaid balance'];
            }
        @endphp

        @foreach ($cards as [$label, $value, $hint])
            <div class="col-sm-6 col-xl-3">
                <div class="card sa-metric h-100">
                    <div class="card-body">
                        <div class="text-secondary small">{{ $label }}</div>
                        <div class="fs-3 fw-semibold">{{ $value }}</div>
                        @if ($hint)
                            <div class="small text-secondary">{{ $hint }}</div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Visits, last 7 days</div>
                <div class="card-body">
                    <canvas id="visitsChart" height="220" aria-label="Visits in the last 7 days" role="img"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Upcoming appointments</span>
                    @can('create', \App\Models\Appointment::class)
                        <a href="{{ route('clinic.appointments.create') }}" class="btn btn-primary btn-sm">Book</a>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Date</th><th>Token</th><th>Patient</th><th>Doctor</th><th></th></tr>
                        </thead>
                        <tbody>
                            @forelse ($metrics['upcoming_appointments'] as $appointment)
                                <tr>
                                    <td>
                                        {{ $appointment->appointment_date->isToday() ? 'Today' : $appointment->appointment_date->format('d M') }}
                                        <span class="small text-secondary">{{ $appointment->slotLabel() }}</span>
                                    </td>
                                    <td class="fw-semibold">#{{ $appointment->token_number }}</td>
                                    <td>{{ $appointment->patient?->name }}</td>
                                    <td>{{ $appointment->doctor?->name }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('clinic.appointments.show', $appointment) }}" class="btn btn-outline-secondary btn-sm">View</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-4">No upcoming appointments.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const canvas = document.getElementById('visitsChart');

            if (!canvas || typeof Chart === 'undefined') {
                return;
            }

            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: @json($metrics['visit_stats']['labels']),
                    datasets: [{
                        label: 'Visits',
                        data: @json($metrics['visit_stats']['counts']),
                        backgroundColor: '#0f766e',
                        borderRadius: 4,
                    }],
                },
                options: {
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                },
            });
        })();
    </script>
@endpush
