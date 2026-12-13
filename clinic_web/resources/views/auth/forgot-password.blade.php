@extends('layouts.guest')

@section('title', 'Forgot password')

@section('content')
    <h2 class="h5 mb-2">Forgot your password?</h2>
    <p class="text-secondary small mb-3">
        Enter the email address on your account and we will send you a link to reset your password.
    </p>

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf

        <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}"
                   class="form-control @error('email') is-invalid @enderror"
                   autocomplete="email" autofocus required>
            @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100">Send reset link</button>
    </form>

    <div class="text-center mt-3">
        <a href="{{ route('login') }}" class="small">Back to sign in</a>
    </div>
@endsection
