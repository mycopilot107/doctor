@extends('layouts.clinic')

@section('title', 'Reports')

@section('content')
    @php
        $money = fn ($value) => '₹'.number_format($value, 2);
        $cards = [
            ['Revenue', $money($report['total_revenue']), $report['paid_invoice_count'].' paid invoices'],
            ['Outstanding', $money($report['outstanding']), 'Unpaid balance (all time)'],
            ['New patients', $report['patients']['new'], $report['patients']['total'].' registered in total'],
            ['Patients seen', $report['patients']['seen'], $report['appointments_total'].' appointments booked'],
        ];
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Reports</h2>
        @if ($scopedToDoctor)
            <span class="badge text-bg-info">Showing your visits only</span>
        @endif
    </div>

    <form method="GET" class="row g-2 mb-4 align-items-end">
        <div class="col-sm-4 col-md-3">
            <label for="from" class="form-label small text-secondary mb-1">From</label>
            <input type="date" id="from" name="from" value="{{ $from }}" class="form-control">
        </div>
        <div class="col-sm-4 col-md-3">
            <label for="to" class="form-label small text-secondary mb-1">To</label>
            <input type="date" id="to" name="to" value="{{ $to }}" class="form-control">
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-primary">Apply</button>
            <a href="{{ route('clinic.reports.index', ['from' => today()->toDateString(), 'to' => today()->toDateString()]) }}" class="btn btn-outline-secondary">Today</a>
            <a href="{{ route('clinic.reports.index') }}" class="btn btn-outline-secondary">This month</a>
        </div>
    </form>

    <div class="row g-3 mb-4">
        @foreach ($cards as [$label, $value, $hint])
            <div class="col-sm-6 col-xl-3">
                <div class="card sa-metric h-100">
                    <div class="card-body">
                        <div class="text-secondary small">{{ $label }}</div>
                        <div class="fs-3 fw-semibold">{{ $value }}</div>
                        <div class="small text-secondary">{{ $hint }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Daily revenue</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Date</th><th class="text-end">Invoices</th><th class="text-end">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($report['daily_revenue'] as $row)
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::parse($row->period)->format('D, d M Y') }}</td>
                                    <td class="text-end">{{ $row->invoices }}</td>
                                    <td class="text-end">{{ $money($row->revenue) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-secondary py-3">No paid invoices in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            @if ($advanced)
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Monthly revenue</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Month</th><th class="text-end">Invoices</th><th class="text-end">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($report['monthly_revenue'] as $row)
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $row->period)->format('F Y') }}</td>
                                    <td class="text-end">{{ $row->invoices }}</td>
                                    <td class="text-end">{{ $money($row->revenue) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-secondary py-3">No paid invoices in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @else
                @include('clinic.subscription._locked-card', ['title' => 'Monthly revenue', 'class' => 'mb-3', 'canUpgrade' => $canUpgrade])
            @endif

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Payment methods</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Method</th><th class="text-end">Invoices</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @forelse ($report['payment_methods'] as $row)
                                <tr>
                                    <td>{{ $row->label }}</td>
                                    <td class="text-end">{{ $row->invoices }}</td>
                                    <td class="text-end">{{ $money($row->revenue) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-secondary py-3">No payments in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            @if ($advanced)
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Doctor-wise revenue</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Doctor</th><th class="text-end">Invoices</th><th class="text-end">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($report['doctor_revenue'] as $row)
                                <tr>
                                    <td>{{ $row->doctor }}</td>
                                    <td class="text-end">{{ $row->invoices }}</td>
                                    <td class="text-end">{{ $money($row->revenue) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-secondary py-3">No billed visits in this range.</td></tr>
                            @endforelse
                            @if ($report['unassigned_revenue'] > 0)
                                <tr class="text-secondary">
                                    <td>Not linked to a visit</td><td></td>
                                    <td class="text-end">{{ $money($report['unassigned_revenue']) }}</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
            @else
                @include('clinic.subscription._locked-card', ['title' => 'Doctor-wise revenue', 'class' => 'h-100', 'canUpgrade' => $canUpgrade])
            @endif
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Appointments by status</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Status</th><th class="text-end">Appointments</th></tr></thead>
                        <tbody>
                            @foreach ($report['appointments_by_status'] as $row)
                                <tr>
                                    <td><span class="badge text-bg-{{ $row['badge'] }}">{{ $row['label'] }}</span></td>
                                    <td class="text-end">{{ $row['count'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
