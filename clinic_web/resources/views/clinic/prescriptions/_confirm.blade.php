<div class="form-check">
    <input type="checkbox" class="form-check-input @error('doctor_confirms_content') is-invalid @enderror"
           id="doctor_confirms_content" name="doctor_confirms_content" value="1" @checked(old('doctor_confirms_content'))>
    <label class="form-check-label" for="doctor_confirms_content">
        I confirm this content was entered and approved by me, the treating doctor.
        <span class="text-secondary">{{ $hint ?? '(Required to finalize.)' }}</span>
    </label>
    @error('doctor_confirms_content') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
