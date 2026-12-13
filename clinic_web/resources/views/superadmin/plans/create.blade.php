@extends('layouts.superadmin')

@section('title', 'New plan')

@section('content')
    <form method="POST" action="{{ route('superadmin.plans.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            @include('superadmin.plans._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-teal">Create plan</button>
            <a href="{{ route('superadmin.plans.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
