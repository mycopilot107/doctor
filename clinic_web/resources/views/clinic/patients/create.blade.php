@extends('layouts.clinic')

@section('title', 'Register patient')

@section('content')
    <h2 class="h4 mb-3">Register patient</h2>

    <form method="POST" action="{{ route('clinic.patients.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            @include('clinic.patients._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Register</button>
            <a href="{{ route('clinic.patients.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
