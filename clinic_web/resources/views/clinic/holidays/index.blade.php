@extends('layouts.clinic')

@section('title', 'Holidays')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Clinic holidays</h2>
        <form method="GET" class="d-flex gap-2">
            <input type="number" name="year" value="{{ $year }}" min="2000" max="2100" class="form-control form-control-sm" style="width: 6rem;" aria-label="Year">
            <button class="btn btn-outline-secondary btn-sm">Show</button>
        </form>
    </div>

    <form method="POST" action="{{ route('clinic.holidays.store') }}" class="card border-0 shadow-sm mb-4">
        @csrf
        <div class="card-header bg-white fw-semibold">Add holiday</div>
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label for="holiday_date" class="form-label">Date</label>
                    <input type="date" id="holiday_date" name="holiday_date" value="{{ old('holiday_date') }}"
                           class="form-control @error('holiday_date') is-invalid @enderror" required>
                    @error('holiday_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label for="title" class="form-label">Title</label>
                    <input type="text" id="title" name="title" value="{{ old('title') }}"
                           class="form-control @error('title') is-invalid @enderror" required>
                    @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label for="notes" class="form-label">Notes</label>
                    <input type="text" id="notes" name="notes" value="{{ old('notes') }}" class="form-control">
                </div>
                <div class="col-md-2">
                    <div class="form-check mb-2">
                        <input type="hidden" name="is_recurring_yearly" value="0">
                        <input type="checkbox" class="form-check-input" id="is_recurring_yearly" name="is_recurring_yearly" value="1" @checked(old('is_recurring_yearly'))>
                        <label class="form-check-label" for="is_recurring_yearly">Every year</label>
                    </div>
                    <button class="btn btn-primary w-100">Add</button>
                </div>
            </div>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>Date</th><th>Title</th><th>Repeats</th><th>Notes</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    @forelse ($holidays as $holiday)
                        <tr>
                            <td class="text-nowrap">{{ $holiday->holiday_date->format('D, d M Y') }}</td>
                            <td class="fw-semibold">{{ $holiday->title }}</td>
                            <td>{{ $holiday->is_recurring_yearly ? 'Every year' : 'Once' }}</td>
                            <td class="small">{{ $holiday->notes ?? '-' }}</td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal"
                                        data-bs-target="#editHoliday{{ $holiday->id }}">Edit</button>
                                <form method="POST" action="{{ route('clinic.holidays.destroy', $holiday) }}" class="d-inline"
                                      data-confirm="Remove the holiday &quot;{{ $holiday->title }}&quot;?"
                                      data-confirm-title="Remove holiday" data-confirm-button="Remove">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">No holidays for {{ $year }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $holidays->links() }}</div>

    @foreach ($holidays as $holiday)
        <div class="modal fade" id="editHoliday{{ $holiday->id }}" tabindex="-1" aria-labelledby="editHolidayLabel{{ $holiday->id }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ route('clinic.holidays.update', $holiday) }}" class="modal-content">
                    @csrf @method('PUT')
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="editHolidayLabel{{ $holiday->id }}">Edit holiday</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label" for="holiday_date_{{ $holiday->id }}">Date</label>
                            <input type="date" id="holiday_date_{{ $holiday->id }}" name="holiday_date" class="form-control"
                                   value="{{ $holiday->holiday_date->toDateString() }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="title_{{ $holiday->id }}">Title</label>
                            <input type="text" id="title_{{ $holiday->id }}" name="title" class="form-control" value="{{ $holiday->title }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="notes_{{ $holiday->id }}">Notes</label>
                            <input type="text" id="notes_{{ $holiday->id }}" name="notes" class="form-control" value="{{ $holiday->notes }}">
                        </div>
                        <div class="form-check">
                            <input type="hidden" name="is_recurring_yearly" value="0">
                            <input type="checkbox" class="form-check-input" id="recurring_{{ $holiday->id }}" name="is_recurring_yearly" value="1" @checked($holiday->is_recurring_yearly)>
                            <label class="form-check-label" for="recurring_{{ $holiday->id }}">Repeats every year</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                        <button class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach
@endsection
