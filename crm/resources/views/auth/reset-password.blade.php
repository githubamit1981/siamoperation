@extends('layouts.guest')

@section('title', 'Choose a new password')

@section('content')
    <div class="auth-mobile-brand d-lg-none">
        <img src="{{ asset('images/logo.png') }}" alt="Example Logistics">
        <span>Operations &amp; CRM</span>
    </div>

    <h1 class="auth-title">Choose a new password</h1>
    <p class="auth-subtitle">At least 10 characters, with letters, numbers and a symbol.</p>

    @php $problem = $errors->first('email') ?: $errors->first('password'); @endphp
    @if ($problem)
        <div class="alert alert-danger auth-alert" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span>{{ $problem }}</span></div>
    @endif

    <form method="POST" action="{{ route('password.store') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <div class="auth-field">
                <i class="bi bi-envelope"></i>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="form-control" required autocomplete="username" inputmode="email">
            </div>
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">New password</label>
            <div class="auth-field">
                <i class="bi bi-lock"></i>
                <input id="password" type="password" name="password" class="form-control" required autofocus autocomplete="new-password">
            </div>
        </div>
        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Repeat the new password</label>
            <div class="auth-field">
                <i class="bi bi-lock-fill"></i>
                <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password">
            </div>
        </div>
        <button type="submit" class="btn btn-primary w-100 auth-submit"><i class="bi bi-check2-circle me-1"></i> Reset password</button>
    </form>

    <div class="auth-help">
        <i class="bi bi-arrow-left"></i>
        <span><a href="{{ route('login') }}">Back to sign in</a></span>
    </div>
@endsection
