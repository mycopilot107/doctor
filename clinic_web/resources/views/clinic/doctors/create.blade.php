@extends('layouts.clinic')

@section('title', 'Add doctor')

@section('content')
    <h2 class="h4 mb-3">Add doctor</h2>

    <form method="POST" action="{{ route('clinic.doctors.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            @include('clinic.doctors._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Add doctor</button>
            <a href="{{ route('clinic.doctors.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
