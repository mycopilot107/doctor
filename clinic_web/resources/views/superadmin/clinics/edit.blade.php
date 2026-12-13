@extends('layouts.superadmin')

@section('title', 'Edit '.$clinic->name)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <span class="text-secondary">{{ $clinic->name }}</span>
        <div>
            <span class="badge text-bg-{{ $clinic->status->badgeClass() }}">{{ $clinic->status->label() }}</span>
            @if ($subscription)
                <span class="badge text-bg-{{ $subscription->status->badgeClass() }}">
                    {{ $subscription->plan?->name }} · {{ $subscription->status->label() }}
                </span>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('superadmin.clinics.update', $clinic) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('superadmin.clinics._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-teal">Save changes</button>
            <a href="{{ route('superadmin.clinics.index') }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
