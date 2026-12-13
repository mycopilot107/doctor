<div class="row g-3">
    <div class="col-md-6">
        <label for="doctor_id" class="form-label">Doctor</label>
        <select id="doctor_id" name="doctor_id" class="form-select @error('doctor_id') is-invalid @enderror" required>
            <option value="">Select doctor</option>
            @foreach ($doctors as $doctor)
                <option value="{{ $doctor->id }}" @selected((string) old('doctor_id', $leave->doctor_id) === (string) $doctor->id)>{{ $doctor->displayName() }}</option>
            @endforeach
        </select>
        @error('doctor_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label for="start_date" class="form-label">From</label>
        <input type="date" id="start_date" name="start_date" value="{{ old('start_date', $leave->start_date?->toDateString()) }}"
               class="form-control @error('start_date') is-invalid @enderror" required>
        @error('start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label for="end_date" class="form-label">To</label>
        <input type="date" id="end_date" name="end_date" value="{{ old('end_date', $leave->end_date?->toDateString()) }}"
               class="form-control @error('end_date') is-invalid @enderror" required>
        @error('end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="reason" class="form-label">Reason</label>
        <input type="text" id="reason" name="reason" value="{{ old('reason', $leave->reason) }}"
               class="form-control @error('reason') is-invalid @enderror">
        @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label for="status" class="form-label">Status</label>
        <select id="status" name="status" class="form-select @error('status') is-invalid @enderror">
            @foreach (['approved', 'pending', 'rejected'] as $status)
                <option value="{{ $status }}" @selected(old('status', $leave->status) === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>
