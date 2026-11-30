@extends('layouts.guest')

@section('title', 'Sign in')

@section('content')
    {{-- The brand panel is hidden on small screens, so the logo moves here. --}}
    <div class="auth-mobile-brand d-lg-none">
        <img src="{{ asset('images/logo.png') }}" alt="Example Logistics">
        <span>Operations &amp; CRM</span>
    </div>

    <h1 class="auth-title">Welcome back</h1>
    <p class="auth-subtitle">Sign in to your Operations &amp; CRM account.</p>

    @php $problem = $errors->first('email') ?: $errors->first('password'); @endphp

    @if ($problem)
        <div class="alert alert-danger auth-alert" role="alert">
            <i class="bi bi-exclamation-octagon-fill"></i>
            <span>{{ $problem }}</span>
        </div>
    @endif

    @include('partials.flash')

    <form method="POST" action="{{ route('login.store') }}" id="login-form" novalidate>
        @csrf

        <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <div class="auth-field">
                <i class="bi bi-envelope"></i>
                <input id="email" type="email" name="email" value="{{ old('email') }}"
                       class="form-control @error('email') is-invalid @enderror"
                       required autofocus autocomplete="username" inputmode="email"
                       placeholder="name@siamglobal.in">
            </div>
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <div class="auth-field">
                <i class="bi bi-lock"></i>
                <input id="password" type="password" name="password"
                       class="form-control @error('password') is-invalid @enderror"
                       required autocomplete="current-password" placeholder="Enter your password">
                <button type="button" class="auth-field__toggle" id="password-toggle"
                        aria-label="Show password" aria-pressed="false">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
            <div class="auth-caps" id="caps-hint" hidden>
                <i class="bi bi-capslock-fill"></i> Caps Lock is on
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" name="remember" id="remember">
                <label class="form-check-label" for="remember">Keep me signed in on this device</label>
            </div>
            <a href="{{ route('password.request') }}" class="small">Forgot password?</a>
        </div>

        <button type="submit" class="btn btn-primary w-100 auth-submit" id="login-submit">
            <span class="auth-submit__label"><i class="bi bi-box-arrow-in-right me-1"></i> Sign in</span>
            <span class="auth-submit__busy" hidden>
                <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span> Signing in&hellip;
            </span>
        </button>
    </form>

    {{-- Customers who land here by mistake: their own sign-in page. --}}
    <div class="d-flex align-items-center gap-2 my-3 text-muted" style="font-size: .8rem;">
        <hr class="flex-grow-1 m-0"><span>Are you a customer?</span><hr class="flex-grow-1 m-0">
    </div>
    <a href="{{ route('customer.login') }}" class="btn btn-outline-secondary w-100">
        <i class="bi bi-person-circle me-1"></i> Customer Login
    </a>

    {{-- The Android app, for people signing in from a browser (inside the app there is nothing to download). --}}
    @if (empty($inApp))
        <div class="text-center mt-3">
            <a href="{{ asset('images/siam-logistics-0.1.5-test.apk') }}" download title="Download the Android app"
               class="d-inline-flex text-decoration-none" style="color: #3ddc84; font-size: 2.1rem; line-height: 1;">
                <i class="bi bi-android2" aria-hidden="true"></i>
                <span class="visually-hidden">Download the Android app</span>
            </a>
        </div>
    @endif

    <div class="auth-help">
        <i class="bi bi-info-circle"></i>
        <span>
            Access is limited to authorised Example Logistics staff and partners. Need an account?
            Contact your administrator.
        </span>
    </div>

    <div class="auth-mobile-foot d-lg-none">
        &copy; {{ now()->year }} Example Logistics Private Limited
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const form = document.getElementById('login-form');
            const password = document.getElementById('password');
            const toggle = document.getElementById('password-toggle');
            const caps = document.getElementById('caps-hint');
            const submit = document.getElementById('login-submit');

            // Show / hide the password.
            toggle.addEventListener('click', () => {
                const show = password.type === 'password';
                password.type = show ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
                toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                toggle.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                password.focus();
            });

            // Warn when Caps Lock is on while typing the password.
            const checkCaps = (event) => {
                if (typeof event.getModifierState === 'function') {
                    caps.hidden = !event.getModifierState('CapsLock');
                }
            };
            password.addEventListener('keydown', checkCaps);
            password.addEventListener('keyup', checkCaps);
            password.addEventListener('blur', () => { caps.hidden = true; });

            // Show that the request is in progress, and stop a double submit.
            form.addEventListener('submit', () => {
                submit.querySelector('.auth-submit__label').hidden = true;
                submit.querySelector('.auth-submit__busy').hidden = false;
                submit.classList.add('disabled');
                submit.setAttribute('aria-disabled', 'true');
            });

            // Coming back with an error (or the browser's back button) must not leave the button stuck.
            window.addEventListener('pageshow', () => {
                submit.querySelector('.auth-submit__label').hidden = false;
                submit.querySelector('.auth-submit__busy').hidden = true;
                submit.classList.remove('disabled');
                submit.removeAttribute('aria-disabled');
            });
        })();
    </script>
@endpush
