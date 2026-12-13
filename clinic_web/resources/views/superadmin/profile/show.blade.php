@extends('layouts.superadmin')

@section('title', 'Profile')

@section('content')
    <form method="POST" action="{{ route('superadmin.profile.update') }}" class="card border-0 shadow-sm" style="max-width: 720px;">
        @csrf
        @method('PUT')
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name" class="form-label">Name</label>
                    <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}"
                           class="form-control @error('name') is-invalid @enderror" required>
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}"
                           class="form-control @error('email') is-invalid @enderror" required>
                    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <hr class="my-4">
            <h2 class="h6">Change password <span class="text-secondary small fw-normal">(leave blank to keep current)</span></h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="current_password" class="form-label">Current password</label>
                    <input type="password" id="current_password" name="current_password" autocomplete="current-password"
                           class="form-control @error('current_password') is-invalid @enderror">
                    @error('current_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label for="password" class="form-label">New password</label>
                    <input type="password" id="password" name="password" autocomplete="new-password"
                           class="form-control @error('password') is-invalid @enderror">
                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label for="password_confirmation" class="form-label">Confirm password</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" class="form-control">
                </div>
            </div>
        </div>
        <div class="card-footer bg-white">
            <button class="btn btn-teal">Save profile</button>
        </div>
    </form>
@endsection
