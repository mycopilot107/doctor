@extends('layouts.clinic')

@section('title', 'Messages')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">WhatsApp messages</h2>
        <form method="GET" class="d-flex flex-wrap gap-2">
            <select name="event" class="form-select form-select-sm" aria-label="Message type">
                <option value="">All types</option>
                @foreach ($events as $event)
                    <option value="{{ $event->value }}" @selected($filters['event'] === $event->value)>{{ $event->label() }}</option>
                @endforeach
            </select>
            <select name="status" class="form-select form-select-sm" aria-label="Delivery status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button class="btn btn-outline-secondary btn-sm">Filter</button>
        </form>
    </div>

    @error('message') <div class="alert alert-danger">{{ $message }}</div> @enderror

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr><th>When</th><th>Patient</th><th>Type</th><th>Status</th><th>Details</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($messages as $message)
                        <tr>
                            <td class="text-nowrap">{{ $message->created_at->format('d M Y, h:i A') }}</td>
                            <td>{{ $message->patient?->name ?? '-' }}<div class="small text-secondary">{{ $message->recipientLabel() }}</div></td>
                            <td>{{ $message->event->label() }}</td>
                            <td><span class="badge text-bg-{{ $message->status->badgeClass() }}">{{ $message->status->label() }}</span></td>
                            <td class="small">
                                @if ($message->read_at)
                                    Read {{ $message->read_at->format('d M, h:i A') }}
                                @elseif ($message->delivered_at)
                                    Delivered {{ $message->delivered_at->format('d M, h:i A') }}
                                @elseif ($message->sent_at)
                                    Sent {{ $message->sent_at->format('d M, h:i A') }}
                                @endif
                                @if ($message->status_reason)
                                    <span class="text-secondary">{{ str_replace('_', ' ', $message->status_reason) }}</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @if ($message->status === \App\Enums\WhatsAppMessageStatus::Failed && auth()->user()->hasPermission('notifications.send'))
                                    <form method="POST" action="{{ route('clinic.notifications.retry', $message) }}" class="d-inline">
                                        @csrf
                                        <button class="btn btn-outline-primary btn-sm">Retry</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No WhatsApp messages yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($messages->hasPages())
            <div class="card-footer bg-white">{{ $messages->links() }}</div>
        @endif
    </div>
@endsection
