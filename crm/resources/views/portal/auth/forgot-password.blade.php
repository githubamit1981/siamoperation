@extends('layouts.customer-auth')

@section('title', 'Forgot password')

@section('top-link')
    <a href="{{ route('customer.login') }}"><i class="bi bi-arrow-left"></i> Sign in</a>
@endsection

@section('content')
    <div class="cp-eyebrow"><i class="bi bi-key"></i> Password help</div>
    <h1 class="cp-title">Reset your password</h1>
    <p class="cp-subtitle">Enter the business email you signed up with. We will email you a secure link to choose a new password.</p>

    @error('email')
        <div class="alert alert-danger d-flex gap-2" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span>{{ $message }}</span></div>
    @enderror

    <form method="POST" action="{{ route('customer.password.email') }}" novalidate>
        @csrf
        <div class="mb-4">
            <label for="email" class="form-label">Business email</label>
            <div class="cp-field">
                <i class="bi bi-envelope"></i>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" required autofocus autocomplete="username" inputmode="email" placeholder="you@yourcompany.com">
            </div>
        </div>
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-send me-1"></i> Send reset link</button>
    </form>

    <div class="cp-alt">The link is valid for one hour. Remembered it? <a href="{{ route('customer.login') }}">Sign in</a></div>
@endsection
