@extends('layouts.superadmin')

@section('title', 'Reports')

@section('content')
    <div class="row g-3 mb-4">
        @foreach ([
            'Total clinics' => $summary['total_clinics'],
            'Active subscriptions' => $summary['active_subscriptions'],
            'Active plans' => $summary['active_plans'],
            'Total revenue' => '₹'.number_format($summary['total_revenue'], 2),
            'Refunded' => '₹'.number_format($summary['refunded'], 2),
        ] as $label => $value)
            <div class="col-6 col-lg">
                <div class="card sa-metric h-100">
                    <div class="card-body">
                        <div class="text-secondary small">{{ $label }}</div>
                        <div class="fs-4 fw-semibold">{{ $value }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Clinics by status</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Status</th><th class="text-end">Clinics</th></tr></thead>
                        <tbody>
                            @foreach ($clinicsByStatus as $row)
                                <tr>
                                    <td><span class="badge text-bg-{{ $row['status']->badgeClass() }}">{{ $row['status']->label() }}</span></td>
                                    <td class="text-end">{{ $row['count'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Revenue by month (paid)</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Month</th><th class="text-end">Transactions</th><th class="text-end">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($revenueByMonth as $row)
                                <tr>
                                    <td>{{ $row['month'] }}</td>
                                    <td class="text-end">{{ $row['count'] }}</td>
                                    <td class="text-end">₹{{ number_format($row['total'], 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-secondary py-4">No paid transactions yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
