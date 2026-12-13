@extends('layouts.clinic')

@section('title', 'Edit '.$doctor->displayName())

@section('content')
    <h2 class="h4 mb-3">Edit doctor</h2>

    <form method="POST" action="{{ route('clinic.doctors.update', $doctor) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('clinic.doctors._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('clinic.doctors.show', $doctor) }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
