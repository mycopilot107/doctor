@extends('layouts.clinic')

@section('title', 'New consultation')

@section('content')
    <h2 class="h4 mb-3">New consultation</h2>

    <form method="POST" action="{{ route('clinic.consultations.store') }}" class="card border-0 shadow-sm">
        @csrf
        <input type="hidden" name="appointment_id" value="{{ $appointment->id }}">

        <div class="card-body">
            @include('clinic.consultations._form')

            <hr class="my-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 mb-0">Prescription</h2>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="add-medicine">Add medicine</button>
            </div>
            <div id="medicine-rows">
                @foreach (old('prescriptions', [[]]) as $i => $line)
                    @include('clinic.consultations._prescription_row', ['i' => $i, 'line' => $line])
                @endforeach
            </div>

            <div class="form-check mt-4">
                <input type="checkbox" class="form-check-input" id="mark_completed" name="mark_completed" value="1"
                       @checked(old('mark_completed'))>
                <label class="form-check-label" for="mark_completed">Mark appointment as completed</label>
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save consultation</button>
            <a href="{{ route('clinic.appointments.show', $appointment) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>

    <template id="medicine-template">
        @include('clinic.consultations._prescription_row', ['i' => '__INDEX__', 'line' => []])
    </template>
@endsection

@push('scripts')
    <script>
        (function () {
            const rows = document.getElementById('medicine-rows');
            const template = document.getElementById('medicine-template').innerHTML;
            let index = rows.querySelectorAll('.medicine-row').length;

            document.getElementById('add-medicine').addEventListener('click', function () {
                rows.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', index++));
            });

            rows.addEventListener('click', function (event) {
                if (event.target.matches('.remove-medicine')) {
                    event.target.closest('.medicine-row').remove();
                }
            });
        })();
    </script>
@endpush
