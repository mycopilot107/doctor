@extends('layouts.clinic')

@section('title', 'Add staff member')

@section('content')
    <h2 class="h4 mb-3">Add staff member</h2>

    <form method="POST" action="{{ route('clinic.staff.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            @include('clinic.staff._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Add staff member</button>
            <a href="{{ route('clinic.staff.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
