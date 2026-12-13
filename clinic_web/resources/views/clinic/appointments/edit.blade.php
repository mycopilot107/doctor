@extends('layouts.clinic')

@section('title', 'Edit appointment')

@section('content')
    <h2 class="h4 mb-3">Edit appointment <span class="text-secondary">#{{ $appointment->token_number }}</span></h2>

    <form method="POST" action="{{ route('clinic.appointments.update', $appointment) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('clinic.appointments._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('clinic.appointments.show', $appointment) }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
