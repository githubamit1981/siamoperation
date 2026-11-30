<!DOCTYPE html>
{{--
    The customer and transporter portals. A shipping-company look in the same navy, teal and container orange as the
    customer sign-in pages, so the portal reads as one product; the styles live here so nothing has to be rebuilt.
--}}
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b2a4a">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Portal') &middot; {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        try { document.documentElement.setAttribute('data-theme', 'light'); } catch (e) {}
    </script>
    @vite('resources/js/app.js')
    @if(!empty($inApp)) @vite('resources/js/app-bridge.js') @endif
    @if(session('app_register_pending') && ! request()->routeIs('password.change', 'password.update'))<meta name="siam-app-register" content="1">@endif
    <style>
        :root { --pp-navy: #0b2a4a; --pp-navy-2: #12406b; --pp-teal: #0e7c86; --pp-teal-dark: #0a5f67; --pp-teal-soft: #e4f3f5; --pp-orange: #f28c28; --pp-red: #d14b3d;
                --pp-green: #1f9d63; --pp-ink: #10283a; --pp-muted: #5b7280; --pp-line: #dfe8ed; --pp-bg: #f2f6f8; }
        body.pp { background: var(--pp-bg); color: var(--pp-ink); font-family: Inter, system-ui, sans-serif; min-height: 100vh; display: flex; flex-direction: column; }

        /* header */
        .pp-head { background: linear-gradient(100deg, var(--pp-navy) 0%, var(--pp-navy-2) 55%, var(--pp-teal-dark) 100%); color: #fff; position: sticky; top: 0; z-index: 40; box-shadow: 0 2px 12px rgba(11, 42, 74, .25); }
        .pp-head__bar { max-width: 1240px; margin: 0 auto; padding: 10px 20px; display: flex; align-items: center; gap: 18px; }
        .pp-brand { display: flex; align-items: center; gap: 12px; text-decoration: none; color: #fff; flex-shrink: 0; }
        .pp-brand__logo { background: #fff; border-radius: 10px; padding: 5px 8px; display: flex; }
        .pp-brand__logo img { height: 30px; width: auto; }
        .pp-brand__text { line-height: 1.15; }
        .pp-brand__text strong { display: block; font-size: .95rem; font-weight: 700; }
        .pp-brand__text small { font-size: .7rem; letter-spacing: .1em; text-transform: uppercase; color: #9fd7dc; font-weight: 600; }
        .pp-search { flex: 1; max-width: 420px; margin-left: auto; position: relative; }
        .pp-search input { width: 100%; border: 0; border-radius: 999px; padding: 9px 16px 9px 40px; font-size: .86rem; background: rgba(255, 255, 255, .14); color: #fff; outline: none; }
        .pp-search input::placeholder { color: #c7dbe5; }
        .pp-search input:focus { background: #fff; color: var(--pp-ink); }
        .pp-search input:focus::placeholder { color: #8aa0aa; }
        .pp-search i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #c7dbe5; }
        .pp-search input:focus + i { color: var(--pp-teal); }
        .pp-user { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
        .pp-user__name { text-align: right; line-height: 1.15; font-size: .8rem; }
        .pp-user__name small { display: block; color: #9fd7dc; font-size: .7rem; }
        .pp-icon { width: 36px; height: 36px; border-radius: 10px; display: grid; place-items: center; color: #fff; background: rgba(255, 255, 255, .1); border: 0; text-decoration: none; }
        .pp-icon:hover { background: rgba(255, 255, 255, .22); color: #fff; }
        .pp-nav { max-width: 1240px; margin: 0 auto; padding: 0 12px; display: flex; gap: 2px; overflow-x: auto; scrollbar-width: none; }
        .pp-nav::-webkit-scrollbar { display: none; }
        .pp-nav a { display: inline-flex; align-items: center; gap: 7px; padding: 10px 14px; color: #c7dbe5; text-decoration: none; font-size: .86rem; font-weight: 500; border-bottom: 3px solid transparent; white-space: nowrap; }
        .pp-nav a:hover { color: #fff; }
        .pp-nav a.active { color: #fff; border-bottom-color: var(--pp-orange); font-weight: 600; }

        /* page */
        .pp-content { flex: 1; width: 100%; max-width: 1240px; margin: 0 auto; padding: 24px 20px 40px; }
        .pp .page-head h1 { font-weight: 800; letter-spacing: -.02em; color: var(--pp-navy); }
        .pp .card { border: 1px solid var(--pp-line); border-radius: 14px; box-shadow: 0 1px 2px rgba(11, 42, 74, .04); overflow: hidden; }
        .pp .card-header { background: #fff; border-bottom: 1px solid var(--pp-line); }
        .pp .card-header h2 { font-size: .98rem; font-weight: 700; color: var(--pp-navy); }
        .pp .btn-primary { background: var(--pp-navy); border-color: var(--pp-navy); }
        .pp .btn-primary:hover { background: var(--pp-teal); border-color: var(--pp-teal); }
        .pp .btn-accent { background: var(--pp-orange); border-color: var(--pp-orange); color: #fff; font-weight: 600; }
        .pp .btn-accent:hover { background: #d97a1d; border-color: #d97a1d; color: #fff; }
        .pp a.table-link, .pp .list-group-item-action:hover { color: var(--pp-teal); }

        /* shared portal pieces */
        .pp-progress { height: 8px; border-radius: 999px; background: #e5edf1; overflow: hidden; }
        .pp-progress > span { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, var(--pp-teal), #19a3ad); }
        .pp-progress.is-late > span { background: linear-gradient(90deg, var(--pp-orange), var(--pp-red)); }
        .pp-progress.is-done > span { background: var(--pp-green); }
        .pp-chip { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px; font-size: .72rem; font-weight: 600; }
        .pp-chip--teal { background: var(--pp-teal-soft); color: var(--pp-teal-dark); }
        .pp-chip--orange { background: #fdeedd; color: #a65810; }
        .pp-chip--red { background: #fbe4e1; color: #a5352a; }
        .pp-chip--green { background: #e1f4ea; color: #16774a; }
        .pp-chip--grey { background: #edf1f4; color: #5b7280; }

        .pp-foot { background: var(--pp-navy); color: #a9c0cc; font-size: .78rem; }
        .pp-foot__in { max-width: 1240px; margin: 0 auto; padding: 14px 20px; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
        .pp-foot a { color: #fff; text-decoration: none; }

        @media (max-width: 991px) { .pp-user__name, .pp-brand__text small { display: none; } }
        @media (max-width: 767px) { .pp-search { display: none; } }
    </style>
</head>
<body class="pp portal-shell @if(!empty($inApp)) in-app @endif">
@php
    $user = auth()->user();
    $isCustomer = $user->role?->slug === \App\Models\Role::CUSTOMER;
    $nav = $isCustomer
        ? [['portal.home', 'Dashboard', 'grid-1x2'], ['portal.track', 'Track', 'geo-alt'], ['portal.jobs', 'Shipments', 'truck'], ['portal.quotations', 'Quotations', 'file-earmark-text'], ['portal.queries', 'Queries', 'chat-dots'],
           ['portal.invoices', 'Invoices', 'receipt'], ['portal.statement', 'Statement', 'journal-text'], ['portal.reports', 'Reports', 'bar-chart-line'], ['portal.requests', 'Book a shipment', 'plus-circle']]
        : [['portal.home', 'Home', 'house'], ['portal.trips', 'My trips', 'truck'], ['portal.bills', 'Bills & payments', 'receipt']];
    $party = $isCustomer ? $user->customer?->name : $user->vendor?->name;
    $company = \App\Models\BillingEntity::where('is_active', true)->orderBy('id')->first();
@endphp

@if (! empty($inApp))
    @include('partials.in-app.topbar', [
        'home' => route('portal.home'), 'isHome' => request()->routeIs('portal.home'),
        'actions' => $isCustomer ? 'customer' : 'none',
        'unread' => $isCustomer ? \App\Models\PortalNotification::where('user_id', $user->id)->whereNull('read_at')->count() : 0,
    ])
@else
<header class="pp-head">
    <div class="pp-head__bar">
        <a href="{{ route('portal.home') }}" class="pp-brand">
            <span class="pp-brand__logo"><img src="{{ asset('images/logo.png') }}" alt="Example Logistics"></span>
            <span class="pp-brand__text"><strong>{{ $isCustomer ? 'Customer Portal' : 'Transporter Portal' }}</strong><small>{{ \Illuminate\Support\Str::limit($party, 34) }}</small></span>
        </a>
        @if ($isCustomer)
            <form class="pp-search" method="GET" action="{{ route('portal.track') }}" role="search">
                <input type="search" name="q" value="{{ request()->routeIs('portal.track') ? request('q') : '' }}" placeholder="Track: job, LR, truck / container, order, SB or BE no" aria-label="Track a shipment">
                <i class="bi bi-search"></i>
            </form>
        @endif
        <div class="pp-user">
            <span class="pp-user__name d-none d-lg-inline">{{ $user->name }}<small>{{ $user->email }}</small></span>
            @if ($isCustomer)
                {{-- The notification bell: unread notices for this login. --}}
                @php $unread = \App\Models\PortalNotification::where('user_id', $user->id)->whereNull('read_at')->count(); @endphp
                <a href="{{ route('portal.notifications') }}" class="pp-icon position-relative" aria-label="Notifications{{ $unread ? ', ' . $unread . ' unread' : '' }}" title="Notifications">
                    <i class="bi bi-bell{{ $unread ? '-fill' : '' }}"></i>
                    @if ($unread)<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: .62rem;">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
                </a>
            @endif
            <a href="{{ route('profile.edit') }}" class="pp-icon" aria-label="My profile" title="My profile"><i class="bi bi-person"></i></a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="pp-icon" type="submit" aria-label="Sign out" title="Sign out"><i class="bi bi-box-arrow-right"></i></button></form>
        </div>
    </div>
    <nav class="pp-nav" aria-label="Portal">
        @foreach ($nav as [$route, $label, $icon])
            <a href="{{ route($route) }}" class="{{ request()->routeIs($route) || ($route !== 'portal.home' && request()->routeIs($route . '.*')) || ($route === 'portal.jobs' && request()->routeIs('portal.job')) ? 'active' : '' }}"><i class="bi bi-{{ $icon }}"></i> {{ $label }}</a>
        @endforeach
    </nav>
</header>
@endif

<main class="pp-content portal-content">
    @include('partials.flash')
    @yield('content')
</main>

@if (! empty($inApp))
    @include('partials.in-app.tabbar-portal', ['isCustomer' => $isCustomer])
@else
<footer class="pp-foot">
    <div class="pp-foot__in">
        <span>&copy; {{ now()->year }} {{ $company?->legal_name ?: ($company?->name ?? 'Example Logistics Private Limited') }}@if ($company?->city) &middot; {{ $company->city }}@endif</span>
        <span>
            @if ($company?->phone)<i class="bi bi-telephone me-1"></i>{{ trim(explode(',', $company->phone)[0]) }} &nbsp;&middot;&nbsp; @endif
            @if ($company?->email)<a href="mailto:{{ $company->email }}"><i class="bi bi-envelope me-1"></i>{{ $company->email }}</a> &nbsp;&middot;&nbsp; @endif
            <a href="{{ route('customer.terms') }}">Terms &amp; privacy</a>
        </span>
    </div>
</footer>
@endif

@stack('scripts')
</body>
</html>
