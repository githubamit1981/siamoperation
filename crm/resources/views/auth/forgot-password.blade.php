@extends('layouts.guest')

@section('title', 'Reset your password')

@section('content')
    <div class="auth-mobile-brand d-lg-none">
        <img src="{{ asset('images/logo.png') }}" alt="Example Logistics">
        <span>Operations &amp; CRM</span>
    </div>

    <h1 class="auth-title">Forgot your password?</h1>
    <p class="auth-subtitle">Enter the email address on your account and we will send you a link to choose a new one.</p>

    @include('partials.flash')

    @error('email')
        <div class="alert alert-danger auth-alert" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span>{{ $message }}</span></div>
    @enderror

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        <div class="mb-4">
            <label for="email" class="form-label">Email address</label>
            <div class="auth-field">
                <i class="bi bi-envelope"></i>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" required autofocus autocomplete="username" inputmode="email" placeholder="name@siamglobal.in">
            </div>
        </div>
        <button type="submit" class="btn btn-primary w-100 auth-submit"><i class="bi bi-send me-1"></i> Email me a reset link</button>
    </form>

    <div class="auth-help">
        <i class="bi bi-arrow-left"></i>
        <span><a href="{{ route('login') }}">Back to sign in</a></span>
    </div>
@endsection
