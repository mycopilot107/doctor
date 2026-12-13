@extends('layouts.clinic')

@section('title', 'Add leave')

@section('content')
    <h2 class="h4 mb-3">Add doctor leave</h2>

    <form method="POST" action="{{ route('clinic.leaves.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            @include('clinic.leaves._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save leave</button>
            <a href="{{ route('clinic.leaves.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
