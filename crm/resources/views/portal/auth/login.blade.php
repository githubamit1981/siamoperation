@extends('layouts.customer-auth')

@section('title', 'Customer sign in')

@section('top-link')
    <a href="{{ route('customer.signup') }}">Create account</a>
@endsection

@section('content')
    <div class="cp-eyebrow"><i class="bi bi-box-seam"></i> Customer Portal</div>
    <h1 class="cp-title">Sign in to your account</h1>
    <p class="cp-subtitle">Track your shipments, download LRs, PODs and invoices, and reach our team in one place.</p>

    @php $problem = $errors->first('email') ?: $errors->first('password'); @endphp
    @if ($problem)
        <div class="alert alert-danger d-flex gap-2" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><span>{{ $problem }}</span></div>
    @endif

    <form method="POST" action="{{ route('customer.login.store') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label">Business email</label>
            <div class="cp-field">
                <i class="bi bi-envelope"></i>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror"
                       required autofocus autocomplete="username" inputmode="email" placeholder="you@yourcompany.com">
            </div>
        </div>
        <div class="mb-3">
            <div class="d-flex justify-content-between align-items-baseline">
                <label for="password" class="form-label">Password</label>
                <a href="{{ route('customer.password.request') }}" style="font-size:.8rem;">Forgot password?</a>
            </div>
            <div class="cp-field">
                <i class="bi bi-lock"></i>
                <input id="password" type="password" name="password" class="form-control pe-5 @error('password') is-invalid @enderror"
                       required autocomplete="current-password" placeholder="Enter your password">
                <button type="button" class="cp-eye" data-cp-eye="password" aria-label="Show password"><i class="bi bi-eye"></i></button>
            </div>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" name="remember" id="remember">
            <label class="form-check-label" for="remember" style="font-size:.85rem;">Keep me signed in on this device</label>
        </div>
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-box-arrow-in-right me-1"></i> Sign in</button>
    </form>

    <div class="cp-divider">New to the portal?</div>
    <a href="{{ route('customer.signup') }}" class="btn btn-cp-outline w-100"><i class="bi bi-person-plus me-1"></i> Create a customer account</a>
    <div class="cp-alt" style="font-size:.78rem;">New accounts are reviewed and approved by our team before first use.</div>
@endsection

@push('scripts')
    @include('portal.auth._eye')
@endpush
