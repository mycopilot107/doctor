@extends('layouts.clinic')

@section('title', 'Edit '.$patient->name)

@section('content')
    <h2 class="h4 mb-3">Edit patient</h2>

    <form method="POST" action="{{ route('clinic.patients.update', $patient) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('clinic.patients._form')
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('clinic.patients.show', $patient) }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>

    @can('delete', $patient)
        <form method="POST" action="{{ route('clinic.patients.destroy', $patient) }}" class="mt-3"
              data-confirm="Remove this patient? Their history is kept for recovery." data-confirm-title="Remove patient" data-confirm-button="Remove">
            @csrf @method('DELETE')
            <button class="btn btn-outline-danger btn-sm">Remove patient</button>
        </form>
    @endcan
@endsection
