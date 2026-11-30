<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f2342">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Sign in') &middot; {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite('resources/js/app.js')
    @if(!empty($inApp)) @vite('resources/js/app-bridge.js') @endif
    @if(session('app_register_pending') && ! request()->routeIs('password.change', 'password.update'))<meta name="siam-app-register" content="1">@endif
</head>
<body class="@if(!empty($inApp)) in-app @endif">
<div class="auth-wrap">
    <aside class="auth-brandside" aria-label="About Operations & CRM">
        <div class="auth-brand__top">
            <span class="auth-logo">
                <img src="{{ asset('images/logo.png') }}" alt="Example Logistics Pvt. Ltd.">
            </span>
        </div>

        <div class="auth-brand__body">
            <span class="auth-eyebrow">Operations &amp; CRM</span>
            <h2>Every shipment, from quotation to invoice.</h2>
            <p>Plan, track and bill your import and export movements in one place.</p>

            <ul class="auth-features">
                <li>
                    <span class="auth-features__icon"><i class="bi bi-file-earmark-text"></i></span>
                    <span><strong>Quotations &amp; bookings</strong>Approved quotations convert straight into jobs.</span>
                </li>
                <li>
                    <span class="auth-features__icon"><i class="bi bi-truck"></i></span>
                    <span><strong>Vehicle &amp; milestone tracking</strong>Follow each vehicle from placement to unloading, including border steps.</span>
                </li>
                <li>
                    <span class="auth-features__icon"><i class="bi bi-hourglass-split"></i></span>
                    <span><strong>Detention &amp; costing</strong>Detention, expenses and per-job margin, calculated for you.</span>
                </li>
                <li>
                    <span class="auth-features__icon"><i class="bi bi-receipt"></i></span>
                    <span><strong>GST invoicing &amp; receipts</strong>Tax invoices, credit notes, payments and ageing.</span>
                </li>
                <li>
                    <span class="auth-features__icon"><i class="bi bi-shield-check"></i></span>
                    <span><strong>Documents &amp; compliance</strong>Document checklists, expiry alerts and restricted-party screening.</span>
                </li>
                <li>
                    <span class="auth-features__icon"><i class="bi bi-bar-chart-line"></i></span>
                    <span><strong>Reports &amp; dashboards</strong>Daily status report, transport record and live dashboards.</span>
                </li>
            </ul>
        </div>

        <div class="auth-brand__foot">
            &copy; {{ now()->year }} Example Logistics Private Limited &middot; Kolkata, India
        </div>
    </aside>

    <main class="auth-formside">
        <div class="auth-card">
            @yield('content')
            @include('partials.in-app.switch-sign-in')
        </div>
    </main>
</div>
@stack('scripts')
</body>
</html>
