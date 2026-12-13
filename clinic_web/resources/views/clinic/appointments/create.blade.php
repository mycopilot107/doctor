@extends('layouts.clinic')

@section('title', 'Book appointment')

@section('content')
    <h2 class="h4 mb-3">Book appointment</h2>

    <form method="POST" action="{{ route('clinic.appointments.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            @include('clinic.appointments._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Book &amp; issue token</button>
            <a href="{{ route('clinic.appointments.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
