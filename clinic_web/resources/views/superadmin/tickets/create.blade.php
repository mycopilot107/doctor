@extends('layouts.superadmin')

@section('title', 'New ticket')

@section('content')
    <form method="POST" action="{{ route('superadmin.tickets.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="clinic_id" class="form-label">Clinic <span class="text-secondary small">(optional)</span></label>
                    <select id="clinic_id" name="clinic_id" class="form-select @error('clinic_id') is-invalid @enderror">
                        <option value="">No clinic</option>
                        @foreach ($clinics as $clinic)
                            <option value="{{ $clinic->id }}" @selected(old('clinic_id') == $clinic->id)>{{ $clinic->name }}</option>
                        @endforeach
                    </select>
                    @error('clinic_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label for="priority" class="form-label">Priority</label>
                    <select id="priority" name="priority" class="form-select @error('priority') is-invalid @enderror">
                        @foreach (\App\Models\SupportTicket::PRIORITIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('priority', 'medium') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('priority') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label for="category" class="form-label">Category</label>
                    <input type="text" id="category" name="category" value="{{ old('category') }}"
                           class="form-control @error('category') is-invalid @enderror" placeholder="billing, technical…">
                    @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label for="subject" class="form-label">Subject</label>
                    <input type="text" id="subject" name="subject" value="{{ old('subject') }}"
                           class="form-control @error('subject') is-invalid @enderror" required>
                    @error('subject') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label for="body" class="form-label">Description</label>
                    <textarea id="body" name="body" rows="6" class="form-control @error('body') is-invalid @enderror" required>{{ old('body') }}</textarea>
                    @error('body') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-teal">Create ticket</button>
            <a href="{{ route('superadmin.tickets.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
