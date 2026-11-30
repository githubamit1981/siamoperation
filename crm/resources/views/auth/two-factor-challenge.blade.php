@extends('layouts.guest')

@section('title', 'Two-step sign-in')

@section('content')
    <div class="auth-mobile-brand d-lg-none">
        <img src="{{ asset('images/logo.png') }}" alt="Example Logistics">
        <span>Operations &amp; CRM</span>
    </div>

    <h1 class="auth-title">Enter your code</h1>
    <p class="auth-subtitle">Open your authenticator app and type the six-digit code for this account. Lost your phone? Use one of your recovery codes instead.</p>

    @error('code')
        <div class="alert alert-danger auth-alert" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span>{{ $message }}</span></div>
    @enderror

    <form method="POST" action="{{ route('two-factor.verify') }}" novalidate>
        @csrf
        <div class="mb-4">
            <label for="code" class="form-label">Code</label>
            <div class="auth-field">
                <i class="bi bi-shield-lock"></i>
                <input id="code" type="text" name="code" class="form-control" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="32" placeholder="123456">
            </div>
        </div>
        <button type="submit" class="btn btn-primary w-100 auth-submit"><i class="bi bi-check2-circle me-1"></i> Verify and sign in</button>
    </form>

    <div class="auth-help">
        <i class="bi bi-arrow-left"></i>
        <span><a href="{{ route('login') }}">Start again</a></span>
    </div>
@endsection
