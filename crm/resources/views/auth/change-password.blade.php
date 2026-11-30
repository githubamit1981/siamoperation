@extends('layouts.guest')

@section('title', 'Change password')

@section('content')
    <div class="d-lg-none text-center mb-4">
        <img src="{{ asset('images/logo.png') }}" alt="Example Logistics" style="height: 44px;">
    </div>

    {{-- Landing here straight after sign-in reads as a rejection unless it
         says plainly that the sign-in worked. --}}
    @if (auth()->user()?->must_change_password)
        <div class="alert alert-success d-flex gap-2 align-items-start">
            <i class="bi bi-check-circle-fill mt-1"></i>
            <div>
                <strong>You are signed in.</strong>
                Before you go on, set a password of your own to replace the one you were issued.
            </div>
        </div>
    @endif

    <h1 class="h4 fw-bold mb-1">Set a new password</h1>
    <p class="text-muted-2 mb-4">
        At least 10 characters, including a letter, a number and a symbol
        &mdash; for example <span class="num">Benapole#2026</span>.
    </p>

    @include('partials.flash')

    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label for="current_password" class="form-label">Current password</label>
            <input id="current_password" type="password" name="current_password"
                   class="form-control @error('current_password') is-invalid @enderror"
                   required autocomplete="current-password" autofocus>
            @error('current_password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">New password</label>
            <input id="password" type="password" name="password"
                   class="form-control @error('password') is-invalid @enderror"
                   required autocomplete="new-password">
            @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Confirm new password</label>
            <input id="password_confirmation" type="password" name="password_confirmation"
                   class="form-control" required autocomplete="new-password">
        </div>

        <button type="submit" class="btn btn-primary w-100 py-2">
            <i class="bi bi-key me-1"></i> Update password
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-3 text-center">
        @csrf
        <button type="submit" class="btn btn-link text-muted-2" style="font-size: .84rem;">Sign out instead</button>
    </form>
@endsection
