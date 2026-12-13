@extends('layouts.superadmin')

@section('title', 'Clinics')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <p class="text-secondary mb-0">Manage every clinic on the platform.</p>
        <a href="{{ route('superadmin.clinics.create') }}" class="btn btn-teal btn-sm">New clinic</a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-5 col-md-4">
            <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Search name, slug, email">
        </div>
        <div class="col-sm-4 col-md-3">
            <select name="status" class="form-select">
                <option value="">All statuses</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-secondary">Filter</button>
            <a href="{{ route('superadmin.clinics.index') }}" class="btn btn-link text-secondary">Reset</a>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Clinic</th>
                        <th>Status</th>
                        <th>Subscription</th>
                        <th class="text-end">Users</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($clinics as $clinic)
                        @php($sub = $subscriptions->get($clinic->id))
                        <tr>
                            <td>
                                <a href="{{ route('superadmin.clinics.show', $clinic) }}" class="fw-semibold text-decoration-none">{{ $clinic->name }}</a>
                                <code class="small">{{ $clinic->slug }}</code>
                            </td>
                            <td>
                                <span class="badge text-bg-{{ $clinic->status->badgeClass() }}">{{ $clinic->status->label() }}</span>
                            </td>
                            <td>
                                @if ($sub)
                                    {{ $sub->plan?->name }}
                                    <span class="badge text-bg-{{ $sub->status->badgeClass() }}">{{ $sub->status->label() }}</span>
                                    <div class="small text-secondary">
                                        {{ $sub->ends_at ? 'until '.$sub->ends_at->format('d M Y') : 'no end date' }}
                                    </div>
                                @else
                                    <span class="text-secondary">None</span>
                                @endif
                            </td>
                            <td class="text-end">{{ $clinic->users_count }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('superadmin.clinics.show', $clinic) }}" class="btn btn-outline-primary btn-sm">View</a>
                                <a href="{{ route('superadmin.clinics.edit', $clinic) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                @if ($clinic->status === \App\Enums\ClinicStatus::Suspended)
                                    <form method="POST" action="{{ route('superadmin.clinics.activate', $clinic) }}" class="d-inline">
                                        @csrf @method('PATCH')
                                        <button class="btn btn-outline-success btn-sm">Activate</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('superadmin.clinics.suspend', $clinic) }}" class="d-inline"
                                          onsubmit="return confirm('Suspend this clinic? Its users will be blocked.')">
                                        @csrf @method('PATCH')
                                        <button class="btn btn-outline-danger btn-sm">Suspend</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">No clinics found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $clinics->links() }}</div>
@endsection
