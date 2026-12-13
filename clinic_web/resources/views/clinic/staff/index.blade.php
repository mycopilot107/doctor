@extends('layouts.clinic')

@section('title', 'Staff')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Staff</h2>
        <div class="d-flex align-items-center gap-2">
            @include('clinic.subscription._usage-note', ['usage' => $planUsage, 'noun' => 'staff'])
            <a href="{{ route('clinic.doctors.index') }}" class="btn btn-outline-secondary btn-sm">Manage doctors</a>
            <a href="{{ route('clinic.staff.create') }}" class="btn btn-primary btn-sm @if ($planUsage['at_limit']) disabled @endif"
               @if ($planUsage['at_limit']) aria-disabled="true" @endif>Add staff member</a>
        </div>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-4 col-md-3">
            <select name="role" class="form-select">
                <option value="">All roles</option>
                @foreach ($roleOptions as $option)
                    <option value="{{ $option->value }}" @selected($role === $option->value)>{{ $option->label() }}s</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-outline-secondary">Filter</button></div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Name</th><th>Role</th><th>Email</th><th>Mobile</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($members as $member)
                        <tr>
                            <td class="fw-semibold">{{ $member->name }}</td>
                            <td>{{ $member->role->label() }}</td>
                            <td>{{ $member->email ?? '-' }}</td>
                            <td>{{ $member->mobile ?? '-' }}</td>
                            <td>
                                <span class="badge text-bg-{{ $member->is_active ? 'success' : 'secondary' }}">
                                    {{ $member->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('clinic.staff.edit', $member->id) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                @if ($member->is_active)
                                    <form method="POST" action="{{ route('clinic.staff.deactivate', $member->id) }}" class="d-inline"
                                          data-confirm="{{ $member->name }} will no longer be able to sign in." data-confirm-title="Deactivate staff member" data-confirm-button="Deactivate">
                                        @csrf @method('PATCH')
                                        <button class="btn btn-outline-danger btn-sm">Deactivate</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('clinic.staff.activate', $member->id) }}" class="d-inline">
                                        @csrf @method('PATCH')
                                        <button class="btn btn-outline-success btn-sm">Activate</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No staff members yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $members->links() }}</div>
@endsection
