@extends('layouts.customer-auth')

@section('title', 'Set up your account')

@section('top-link')
    <a href="{{ route('customer.login') }}"><i class="bi bi-arrow-left"></i> Sign in</a>
@endsection

@section('content')
    <div class="cp-eyebrow"><i class="bi bi-envelope-open"></i> Invitation</div>
    <h1 class="cp-title">Welcome, {{ explode(' ', $user->name)[0] }}</h1>
    <p class="cp-subtitle">Your customer portal account for <strong>{{ $user->customer?->name }}</strong> is ready. Choose a password to finish.</p>

    @php $problem = $errors->first('password') ?: $errors->first('terms'); @endphp
    @if ($problem)
        <div class="alert alert-danger d-flex gap-2" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span>{{ $problem }}</span></div>
    @endif

    <form method="POST" action="{{ request()->fullUrl() }}" novalidate>
        @csrf
        <div class="mb-3">
            <label class="form-label">Your sign-in</label>
            <div class="cp-field"><i class="bi bi-envelope"></i>
                <input type="email" value="{{ $user->email }}" class="form-control" disabled autocomplete="username"></div>
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <div class="cp-field"><i class="bi bi-lock"></i>
                <input id="password" type="password" name="password" class="form-control pe-5" required autofocus autocomplete="new-password">
                <button type="button" class="cp-eye" data-cp-eye="password" aria-label="Show password"><i class="bi bi-eye"></i></button></div>
            <div class="form-text">At least 10 characters, with letters, numbers and a symbol.</div>
        </div>
        <div class="mb-3">
            <label for="password_confirmation" class="form-label">Repeat the password</label>
            <div class="cp-field"><i class="bi bi-lock-fill"></i>
                <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password"></div>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" name="terms" value="1" id="terms" required>
            <label class="form-check-label" for="terms" style="font-size:.86rem;">I accept the <a href="{{ route('customer.terms') }}" target="_blank">terms of use and privacy notice</a></label>
        </div>
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-circle me-1"></i> Set password and continue</button>
    </form>
@endsection

@push('scripts')
    @include('portal.auth._eye')
@endpush
