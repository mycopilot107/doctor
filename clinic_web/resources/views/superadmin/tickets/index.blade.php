@extends('layouts.superadmin')

@section('title', 'Support Tickets')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-secondary mb-0">Tickets raised by clinics or created by the team.</p>
        <a href="{{ route('superadmin.tickets.create') }}" class="btn btn-teal btn-sm">New ticket</a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-6 col-md-3">
            <input type="search" name="q" value="{{ $filters['search'] }}" class="form-control" placeholder="Ticket no or subject">
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="status" class="form-select" aria-label="Status">
                <option value="">All statuses</option>
                @foreach (\App\Models\SupportTicket::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="priority" class="form-select" aria-label="Priority">
                <option value="">All priorities</option>
                @foreach (\App\Models\SupportTicket::PRIORITIES as $value => $label)
                    <option value="{{ $value }}" @selected($filters['priority'] === $value)>{{ $label }}</option>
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
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-secondary">Filter</button>
            <a href="{{ route('superadmin.tickets.index') }}" class="btn btn-link text-secondary">Reset</a>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Ticket</th><th>Subject</th><th>Clinic</th><th>Priority</th><th>Status</th><th class="text-end">Replies</th><th>Created</th></tr>
                </thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td><a href="{{ route('superadmin.tickets.show', $ticket) }}" class="fw-semibold text-decoration-none">{{ $ticket->ticket_no }}</a></td>
                            <td>{{ \Illuminate\Support\Str::limit($ticket->subject, 60) }}</td>
                            <td>{{ $ticket->clinic?->name ?: '-' }}</td>
                            <td><span class="badge text-bg-{{ $ticket->priorityBadgeClass() }}">{{ ucfirst($ticket->priority) }}</span></td>
                            <td><span class="badge text-bg-{{ $ticket->statusBadgeClass() }}">{{ \App\Models\SupportTicket::STATUSES[$ticket->status] ?? $ticket->status }}</span></td>
                            <td class="text-end">{{ $ticket->replies_count }}</td>
                            <td>{{ $ticket->created_at?->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">No tickets found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $tickets->links() }}</div>
@endsection
