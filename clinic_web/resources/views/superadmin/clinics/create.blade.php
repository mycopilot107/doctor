@extends('layouts.superadmin')

@section('title', 'New clinic')

@section('content')
    <form method="POST" action="{{ route('superadmin.clinics.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            @include('superadmin.clinics._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-teal">Create clinic</button>
            <a href="{{ route('superadmin.clinics.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
