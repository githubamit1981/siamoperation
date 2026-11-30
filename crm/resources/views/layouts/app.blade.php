<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f2342">
    <title>@yield('title', 'Dashboard') &middot; {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    {{-- Set the theme before paint so there is no flash of the wrong palette. --}}
    <script>
        try {
            document.documentElement.setAttribute('data-theme', localStorage.getItem('siam.theme') || 'light');
        } catch (e) {}
    </script>
    @vite('resources/js/app.js')
    @if(!empty($inApp)) @vite('resources/js/app-bridge.js') @endif
    @if(session('app_register_pending') && ! request()->routeIs('password.change', 'password.update'))<meta name="siam-app-register" content="1">@endif
    <style>
        /* A job's type, one colour per mode (partials/mode-tag): road orange, sea blue, air purple, rail green. */
        .mode-tag { display: inline-block; padding: .1rem .45rem; border-radius: .3rem; font-size: .7rem; font-weight: 650; line-height: 1.35; color: #fff; background: #64748b; white-space: nowrap; vertical-align: middle; }
        .mode-tag--road { background: #ea580c; } .mode-tag--sea { background: #0369a1; }
        .mode-tag--air { background: #7c3aed; } .mode-tag--rail { background: #15803d; }
        .mode-tag--lg { padding: .25rem .65rem; font-size: .8rem; border-radius: 999px; }
    </style>
    {{-- A page's own styles go here (@push('styles')), not at the end of the body: there they arrive after the
         page is already painted, so it shows unstyled while loading. --}}
    @stack('styles')
</head>
<body class="app-shell @if(!empty($inApp)) in-app @endif">
{{-- The folded sidebar is set before the first paint; set later (app.js) it visibly slides shut on every page. --}}
<script>
    try {
        if (localStorage.getItem('siam.sidebar') === 'collapsed') document.body.classList.add('sidebar-collapsed');
    } catch (e) {}
</script>
<div class="sidebar-backdrop d-lg-none"></div>

@include('partials.sidebar')

<div class="app-main">
    @if (! empty($inApp))
        @include('partials.in-app.topbar', ['home' => route('dashboard'), 'isHome' => request()->routeIs('dashboard'), 'actions' => 'staff'])
    @else
        @include('partials.topbar')
    @endif

    <main class="app-content">
        @include('partials.flash')
        @yield('content')
    </main>
</div>

@if (! empty($inApp))
    @include('partials.in-app.tabbar-staff')
@else
    @include('partials.mobile-quickbar')
@endif

@include('partials.long-select')
@stack('scripts')
</body>
</html>
