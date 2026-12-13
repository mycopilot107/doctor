@extends('layouts.superadmin')

@section('title', 'Edit plan')

@section('content')
    <form method="POST" action="{{ route('superadmin.plans.update', $plan) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('superadmin.plans._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-teal">Save changes</button>
            <a href="{{ route('superadmin.plans.index') }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
