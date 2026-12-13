@extends('layouts.clinic')

@section('title', 'Edit '.$member->name)

@section('content')
    <h2 class="h4 mb-3">Edit staff member</h2>

    <form method="POST" action="{{ route('clinic.staff.update', $member->id) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('clinic.staff._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('clinic.staff.index') }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
