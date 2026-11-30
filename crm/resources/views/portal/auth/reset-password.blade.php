@extends('layouts.customer-auth')

@section('title', 'Choose a new password')

@section('top-link')
    <a href="{{ route('customer.login') }}"><i class="bi bi-arrow-left"></i> Sign in</a>
@endsection

@section('content')
    <div class="cp-eyebrow"><i class="bi bi-shield-lock"></i> Password help</div>
    <h1 class="cp-title">Choose a new password</h1>
    <p class="cp-subtitle">At least 10 characters, with letters, numbers and a symbol.</p>

    @php $problem = $errors->first('email') ?: $errors->first('password'); @endphp
    @if ($problem)
        <div class="alert alert-danger d-flex gap-2" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span>{{ $problem }}</span></div>
    @endif

    <form method="POST" action="{{ route('customer.password.store') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="mb-3">
            <label for="email" class="form-label">Business email</label>
            <div class="cp-field"><i class="bi bi-envelope"></i>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="form-control" required autocomplete="username" inputmode="email"></div>
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">New password</label>
            <div class="cp-field"><i class="bi bi-lock"></i>
                <input id="password" type="password" name="password" class="form-control pe-5" required autofocus autocomplete="new-password">
                <button type="button" class="cp-eye" data-cp-eye="password" aria-label="Show password"><i class="bi bi-eye"></i></button></div>
        </div>
        <div class="mb-4">
            <label for="password_confirmation" class="form-label">Repeat the new password</label>
            <div class="cp-field"><i class="bi bi-lock-fill"></i>
                <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password"></div>
        </div>
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-circle me-1"></i> Save new password</button>
    </form>
@endsection

@push('scripts')
    @include('portal.auth._eye')
@endpush
