@extends('layouts.clinic')

@section('title', 'Edit consultation')

@section('content')
    <h2 class="h4 mb-3">Edit consultation</h2>

    <form method="POST" action="{{ route('clinic.consultations.update', $consultation) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            @include('clinic.consultations._form')

            @if ($appointment->status === \App\Enums\AppointmentStatus::InConsult)
                <div class="form-check mt-4">
                    <input type="checkbox" class="form-check-input" id="mark_completed" name="mark_completed" value="1">
                    <label class="form-check-label" for="mark_completed">Mark appointment as completed</label>
                </div>
            @endif
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('clinic.consultations.show', $consultation) }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
