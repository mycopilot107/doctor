@extends('layouts.superadmin')

@section('title', $ticket->ticket_no)

@section('content')
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white">
                    <div class="fw-semibold">{{ $ticket->subject }}</div>
                    <div class="small text-secondary">
                        Opened {{ $ticket->created_at?->format('d M Y, H:i') }}
                        @if ($ticket->user) by {{ $ticket->user->name }} @endif
                    </div>
                </div>
                <div class="card-body" style="white-space: pre-wrap;">{{ $ticket->body }}</div>
            </div>

            @foreach ($ticket->replies as $reply)
                <div class="card border-0 shadow-sm mb-3 {{ $reply->is_internal ? 'border-start border-warning border-3' : '' }}">
                    <div class="card-header bg-white d-flex justify-content-between small">
                        <span class="fw-semibold">
                            {{ $reply->user?->name ?: 'Unknown' }}
                            @if ($reply->is_internal) <span class="badge text-bg-warning">Internal note</span> @endif
                        </span>
                        <span class="text-secondary">{{ $reply->created_at?->format('d M Y, H:i') }}</span>
                    </div>
                    <div class="card-body" style="white-space: pre-wrap;">{{ $reply->body }}</div>
                </div>
            @endforeach

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Reply</div>
                <form method="POST" action="{{ route('superadmin.tickets.reply', $ticket) }}" class="card-body">
                    @csrf
                    <textarea name="body" rows="4" class="form-control @error('body') is-invalid @enderror" aria-label="Reply" required>{{ old('body') }}</textarea>
                    @error('body') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="is_internal" name="is_internal" value="1" @checked(old('is_internal'))>
                            <label class="form-check-label" for="is_internal">Internal note</label>
                        </div>
                        <button class="btn btn-teal">Send reply</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Details</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-5">Clinic</dt>
                        <dd class="col-7">
                            @if ($ticket->clinic)
                                <a href="{{ route('superadmin.clinics.show', $ticket->clinic) }}">{{ $ticket->clinic->name }}</a>
                            @else
                                -
                            @endif
                        </dd>
                        <dt class="col-5">Category</dt><dd class="col-7">{{ $ticket->category ?: '-' }}</dd>
                        <dt class="col-5">Assigned to</dt><dd class="col-7">{{ $ticket->assignee?->name ?: '-' }}</dd>
                        <dt class="col-5">Resolved</dt><dd class="col-7 mb-0">{{ $ticket->resolved_at?->format('d M Y') ?? '-' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Update status</div>
                <form method="POST" action="{{ route('superadmin.tickets.status', $ticket) }}" class="card-body">
                    @csrf @method('PATCH')
                    <div class="mb-3">
                        <label for="status" class="form-label">Status</label>
                        <select id="status" name="status" class="form-select">
                            @foreach (\App\Models\SupportTicket::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected($ticket->status === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="priority" class="form-label">Priority</label>
                        <select id="priority" name="priority" class="form-select">
                            @foreach (\App\Models\SupportTicket::PRIORITIES as $value => $label)
                                <option value="{{ $value }}" @selected($ticket->priority === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn btn-outline-primary w-100">Update</button>
                </form>
            </div>
            <a href="{{ route('superadmin.tickets.index') }}" class="btn btn-link mt-2">&larr; All tickets</a>
        </div>
    </div>
@endsection
