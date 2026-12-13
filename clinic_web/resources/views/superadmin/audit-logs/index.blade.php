@extends('layouts.superadmin')

@section('title', 'Audit Logs')

@section('content')
    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-6 col-md-3">
            <input type="search" name="action" value="{{ $filters['action'] }}" class="form-control" placeholder="Action contains…">
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="clinic_id" class="form-select" aria-label="Clinic">
                <option value="">All clinics</option>
                @foreach ($clinics as $clinic)
                    <option value="{{ $clinic->id }}" @selected((string) $filters['clinicId'] === (string) $clinic->id)>{{ $clinic->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="From date">
        </div>
        <div class="col-6 col-md-2">
            <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="To date">
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-secondary">Filter</button>
            <a href="{{ route('superadmin.audit-logs.index') }}" class="btn btn-link text-secondary">Reset</a>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>When</th><th>Action</th><th>User</th><th>Clinic</th><th>Subject</th><th>IP</th></tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="text-nowrap">{{ $log->created_at?->format('d M Y H:i') }}</td>
                            <td><code>{{ $log->action }}</code></td>
                            <td>{{ $log->user?->name ?: '-' }}</td>
                            <td>{{ $log->clinic?->name ?: '-' }}</td>
                            <td class="small">{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '-' }}</td>
                            <td class="small">{{ $log->ip_address ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No audit logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $logs->links() }}</div>
@endsection
