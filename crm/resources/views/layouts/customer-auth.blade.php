<!DOCTYPE html>
{{--
    The customer portal's sign-in, sign-up and password pages: a shipping-company front door, separate from the staff
    sign-in. A port scene (ship, cranes, containers, truck, plane) is drawn inline, so there is no photo to load or license.
    Pages set @section('width') for a wider card (sign-up, terms) and may fill @section('top-link').
--}}
@php
    // The company's own details for the footer, from Master data, so nothing is invented here.
    $company = \App\Models\BillingEntity::where('is_active', true)->orderBy('id')->first();
    $phone = $company?->phone ? trim(explode(',', $company->phone)[0]) : null;
@endphp
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b2a4a">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Customer sign in') &middot; {{ $company?->name ?? 'Example Logistics' }} Customer Portal</title>
    <link rel="icon" href="{{ asset('images/logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite('resources/js/app.js')
    @if(!empty($inApp)) @vite('resources/js/app-bridge.js') @endif
    @if(session('app_register_pending') && ! request()->routeIs('password.change', 'password.update'))<meta name="siam-app-register" content="1">@endif
    <style>
        :root {
            --cp-navy: #0b2a4a; --cp-navy-2: #12406b; --cp-teal: #0e7c86; --cp-teal-dark: #0a5f67; --cp-teal-soft: #e4f3f5;
            --cp-orange: #f28c28; --cp-ink: #10283a; --cp-muted: #5b7280; --cp-line: #d5e2e8;
        }
        * { box-sizing: border-box; }
        body.cp { margin: 0; min-height: 100vh; font-family: Inter, system-ui, sans-serif; color: var(--cp-ink); background: #eef6f8; display: flex; flex-direction: column; position: relative; overflow-x: hidden; }

        /* ---- the port scene behind everything ---- */
        .cp-scene { position: fixed; inset: 0; z-index: 0; pointer-events: none; }
        .cp-scene svg { width: 100%; height: 100%; display: block; }

        /* ---- top bar ---- */
        .cp-top { position: relative; z-index: 2; display: flex; align-items: center; justify-content: space-between; gap: 16px;
            padding: 14px clamp(16px, 4vw, 48px); background: rgba(255, 255, 255, .82); backdrop-filter: blur(8px); border-bottom: 1px solid rgba(11, 42, 74, .08); }
        .cp-brand { display: flex; align-items: center; gap: 14px; text-decoration: none; color: var(--cp-navy); }
        .cp-brand img { height: 40px; width: auto; }
        .cp-brand__text { display: flex; flex-direction: column; line-height: 1.1; padding-left: 14px; border-left: 1px solid var(--cp-line); }
        .cp-brand__text strong { font-size: .95rem; font-weight: 700; color: var(--cp-navy); }
        .cp-brand__text small { font-size: .72rem; letter-spacing: .12em; text-transform: uppercase; color: var(--cp-teal); font-weight: 600; }
        .cp-top__right { display: flex; align-items: center; gap: 18px; font-size: .84rem; }
        .cp-top__right a { color: var(--cp-navy); text-decoration: none; font-weight: 500; }
        .cp-top__right a:hover { color: var(--cp-teal); }
        .cp-top__contact { color: var(--cp-muted); }
        .cp-top__contact i { color: var(--cp-teal); margin-right: 4px; }

        /* ---- the card ---- */
        .cp-main { position: relative; z-index: 1; flex: 1; display: flex; align-items: flex-start; justify-content: center; padding: clamp(24px, 6vh, 64px) 16px 24px; }
        .cp-card { width: 100%; max-width: @yield('width', '460px'); background: #fff; border-radius: 16px; overflow: hidden;
            box-shadow: 0 2px 4px rgba(11, 42, 74, .06), 0 24px 60px rgba(11, 42, 74, .18); }
        .cp-card__band { height: 6px; background: linear-gradient(90deg, var(--cp-navy) 0 40%, var(--cp-teal) 40% 80%, var(--cp-orange) 80% 100%); }
        .cp-card__body { padding: clamp(24px, 4vw, 40px); }
        .cp-eyebrow { display: inline-flex; align-items: center; gap: 8px; font-size: .72rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--cp-teal); margin-bottom: 10px; }
        .cp-eyebrow i { font-size: .9rem; }
        .cp-title { font-size: 1.6rem; font-weight: 800; letter-spacing: -.02em; margin: 0 0 6px; color: var(--cp-navy); }
        .cp-subtitle { color: var(--cp-muted); font-size: .92rem; margin-bottom: 24px; line-height: 1.5; }
        .cp-card__icon { display: none; }

        /* ---- form controls ---- */
        .cp .form-label { font-weight: 600; font-size: .82rem; color: var(--cp-ink); margin-bottom: 6px; }
        .cp .form-control, .cp .form-select { border-radius: 10px; border: 1px solid var(--cp-line); padding: .68rem .85rem; font-size: .93rem; background-color: #fbfdfe; }
        .cp .form-control:focus, .cp .form-select:focus { border-color: var(--cp-teal); background-color: #fff; box-shadow: 0 0 0 .22rem rgba(14, 124, 134, .14); }
        .cp-field { position: relative; }
        .cp-field > i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #8aa3ae; font-size: 1rem; pointer-events: none; }
        .cp-field > .form-control { padding-left: 2.6rem; }
        .cp-field > .cp-eye { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); border: 0; background: none; color: #8aa3ae; padding: 6px 10px; }
        .cp .form-check-input:checked { background-color: var(--cp-teal); border-color: var(--cp-teal); }
        .cp .btn-primary { background: linear-gradient(180deg, var(--cp-navy-2), var(--cp-navy)); border: 0; border-radius: 10px; padding: .78rem 1rem; font-weight: 700; letter-spacing: .01em; box-shadow: 0 6px 16px rgba(11, 42, 74, .22); }
        .cp .btn-primary:hover, .cp .btn-primary:focus { background: linear-gradient(180deg, var(--cp-teal), var(--cp-teal-dark)); }
        .cp .btn-cp-outline { border: 1px solid var(--cp-line); border-radius: 10px; padding: .7rem 1rem; font-weight: 600; color: var(--cp-navy); background: #fff; }
        .cp .btn-cp-outline:hover { border-color: var(--cp-teal); color: var(--cp-teal); }
        .cp a { color: var(--cp-teal); text-decoration: none; }
        .cp a:hover { color: var(--cp-teal-dark); text-decoration: underline; }
        .cp .alert { border-radius: 10px; font-size: .87rem; }
        .cp-section { font-size: .72rem; letter-spacing: .1em; text-transform: uppercase; color: var(--cp-navy); font-weight: 700; margin: 22px 0 10px; padding-bottom: 6px; border-bottom: 1px solid var(--cp-line); }
        .cp-divider { display: flex; align-items: center; gap: 12px; color: #9ab0b9; font-size: .78rem; margin: 22px 0 16px; }
        .cp-divider::before, .cp-divider::after { content: ""; flex: 1; height: 1px; background: var(--cp-line); }
        .cp-alt { text-align: center; font-size: .86rem; color: var(--cp-muted); margin-top: 18px; }
        .cp-trust { display: flex; justify-content: center; flex-wrap: wrap; gap: 6px 18px; padding: 14px clamp(24px, 4vw, 40px); background: #f6fafb; border-top: 1px solid var(--cp-line); font-size: .74rem; color: var(--cp-muted); }
        .cp-trust span { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
        .cp-trust i { color: var(--cp-teal); }

        /* ---- services strip and footer ---- */
        .cp-modes { position: relative; z-index: 1; display: flex; justify-content: center; gap: 10px; flex-wrap: wrap; padding: 4px 16px 18px; }
        .cp-mode { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 999px; background: rgba(255, 255, 255, .88); backdrop-filter: blur(6px);
            color: var(--cp-navy); font-size: .82rem; font-weight: 600; box-shadow: 0 2px 8px rgba(11, 42, 74, .08); }
        .cp-mode i { color: var(--cp-orange); }
        .cp-foot { position: relative; z-index: 1; background: var(--cp-navy); color: #b9cbd6; font-size: .78rem; padding: 16px clamp(16px, 4vw, 48px);
            display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .cp-foot a { color: #fff; }
        .cp-foot strong { color: #fff; }

        @media (max-width: 767px) {
            .cp-top__contact, .cp-brand__text small { display: none; }
            .cp-trust { flex-wrap: wrap; justify-content: center; }
            .cp-title { font-size: 1.35rem; }
        }
        /* A link styled as the main button ("Company staff" on the app's first screen) keeps white text: `.cp a` would
           otherwise turn it teal on navy. */
        .cp a.btn-primary, .cp a.btn-primary:hover, .cp a.btn-primary:focus { color: #fff; text-decoration: none; }

        /* ---- inside the phone app: a plain app sign-in screen (no port scene, header links, strip or footer) ---- */
        body.cp.in-app { background: #fff; }
        body.cp.in-app .cp-scene, body.cp.in-app .cp-modes, body.cp.in-app .cp-foot, body.cp.in-app .cp-trust,
        body.cp.in-app .cp-top__right, body.cp.in-app .cp-card__band, body.cp.in-app .cp-brand__text { display: none !important; }
        body.cp.in-app .cp-top { justify-content: center; background: #fff; backdrop-filter: none; border: 0; padding: 28px 20px 4px; }
        body.cp.in-app .cp-brand img { height: 64px; }
        body.cp.in-app .cp-main { padding: 0; align-items: stretch; }
        body.cp.in-app .cp-card { max-width: none; border-radius: 0; box-shadow: none; overflow: visible; }
        body.cp.in-app .cp-card__body { padding: 16px 22px 32px; }
        body.cp.in-app .cp-title { font-size: 1.55rem; }
        body.cp.in-app .form-control, body.cp.in-app .form-select { min-height: 52px; font-size: 1rem; }
        body.cp.in-app .btn { min-height: 52px; font-size: 1rem; display: inline-flex; align-items: center; justify-content: center; }
        body.cp.in-app .inapp-switch { text-align: center; margin: 22px 0 0; font-size: .88rem; }
    </style>
</head>
<body class="cp @if(!empty($inApp)) in-app @endif">
    {{-- Port at the water's edge: sky, plane, cranes over stacked containers, a laden container ship and a truck on the quay road. --}}
    <div class="cp-scene" aria-hidden="true">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="xMidYMax slice">
            <defs>
                <linearGradient id="cpSky" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#cfe9f0"/><stop offset=".55" stop-color="#eef7f9"/><stop offset="1" stop-color="#f8fbfc"/>
                </linearGradient>
                <linearGradient id="cpSea" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#1b6f86"/><stop offset="1" stop-color="#0b2a4a"/>
                </linearGradient>
            </defs>
            <rect width="1440" height="900" fill="url(#cpSky)"/>
            <circle cx="1210" cy="150" r="90" fill="#ffffff" opacity=".55"/>
            {{-- clouds --}}
            <g fill="#ffffff" opacity=".8">
                <ellipse cx="240" cy="150" rx="90" ry="22"/><ellipse cx="300" cy="138" rx="60" ry="22"/>
                <ellipse cx="1000" cy="220" rx="110" ry="20"/><ellipse cx="1060" cy="208" rx="60" ry="18"/>
            </g>
            {{-- plane with its trail --}}
            <path d="M60 262 C 160 248, 250 225, 330 190" stroke="#9cc4d0" stroke-width="2" stroke-dasharray="6 8" fill="none"/>
            <g transform="translate(330 182) rotate(-14)" fill="#3c6a82">
                <path d="M0 8 L46 4 L56 8 L46 12 Z"/><path d="M20 8 L8 -8 L16 -8 L32 7 Z"/><path d="M20 8 L8 24 L16 24 L32 9 Z"/><path d="M2 8 L-4 0 L2 0 L8 7 Z"/>
            </g>
            {{-- distant city line --}}
            <path d="M0 610 V590 h40 v-20 h30 v28 h26 v-44 h34 v40 h40 v-18 h30 v26 h60 v-36 h24 v34 h50 v-22 h40 v30 h70 v-14 h40 v16 H1440 V610 Z" fill="#cfe1e7"/>
            {{-- quay --}}
            <rect x="0" y="608" width="1440" height="20" fill="#9fb3bd"/>
            {{-- container stacks on the quay (right) --}}
            <g>
                @php
                    $stack = [
                        [1010, 540, '#0e7c86'], [1062, 540, '#f28c28'], [1114, 540, '#12406b'], [1166, 540, '#0e7c86'], [1218, 540, '#c9473a'], [1270, 540, '#12406b'],
                        [1036, 506, '#12406b'], [1088, 506, '#0e7c86'], [1140, 506, '#f28c28'], [1192, 506, '#12406b'], [1244, 506, '#0e7c86'],
                        [1062, 472, '#f28c28'], [1114, 472, '#12406b'], [1166, 472, '#0e7c86'], [1218, 472, '#f28c28'],
                        [1010, 574, '#12406b'], [1062, 574, '#0e7c86'], [1114, 574, '#f28c28'], [1166, 574, '#12406b'], [1218, 574, '#0e7c86'], [1270, 574, '#f28c28'], [1322, 574, '#12406b'],
                    ];
                @endphp
                @foreach ($stack as [$x, $y, $c])
                    <rect x="{{ $x }}" y="{{ $y }}" width="50" height="32" fill="{{ $c }}"/>
                    <path d="M{{ $x + 8 }} {{ $y + 4 }} v24 M{{ $x + 17 }} {{ $y + 4 }} v24 M{{ $x + 26 }} {{ $y + 4 }} v24 M{{ $x + 35 }} {{ $y + 4 }} v24 M{{ $x + 44 }} {{ $y + 4 }} v24" stroke="#000" stroke-opacity=".12" stroke-width="2"/>
                @endforeach
            </g>
            {{-- two gantry cranes --}}
            <g fill="none" stroke="#0b2a4a" stroke-width="7" stroke-linejoin="round">
                <path d="M930 608 V330 M990 608 V330 M930 330 H990 M930 470 L990 400 M930 400 L990 470"/>
                <path d="M880 330 H1120" stroke-width="9"/><path d="M960 330 L960 280 L1080 330" stroke-width="5"/>
                <path d="M1330 608 V360 M1385 608 V360 M1330 360 H1385 M1330 480 L1385 420"/>
                <path d="M1290 360 H1440" stroke-width="9"/><path d="M1357 360 L1357 318 L1440 352" stroke-width="5"/>
            </g>
            <path d="M1090 330 V400" stroke="#0b2a4a" stroke-width="2"/><rect x="1072" y="400" width="36" height="12" fill="#f28c28"/>
            {{-- sea --}}
            <rect x="0" y="628" width="1440" height="272" fill="url(#cpSea)"/>
            <g stroke="#ffffff" stroke-opacity=".18" stroke-width="2" fill="none">
                <path d="M40 690 q30 -10 60 0 t60 0 t60 0"/><path d="M620 720 q30 -10 60 0 t60 0 t60 0"/><path d="M1080 760 q30 -10 60 0 t60 0"/>
                <path d="M260 800 q30 -10 60 0 t60 0 t60 0 t60 0"/><path d="M900 840 q30 -10 60 0 t60 0 t60 0"/>
            </g>
            {{-- container ship --}}
            <g>
                <path d="M120 640 H780 L740 700 H170 Z" fill="#0b2a4a"/>
                <path d="M170 690 H742" stroke="#c9473a" stroke-width="8"/>
                <rect x="660" y="560" width="70" height="80" fill="#dfe8ec"/><rect x="672" y="540" width="46" height="22" fill="#dfe8ec"/>
                <g fill="#0b2a4a"><rect x="672" y="575" width="10" height="8"/><rect x="688" y="575" width="10" height="8"/><rect x="704" y="575" width="10" height="8"/><rect x="720" y="575" width="6" height="8"/></g>
                <rect x="690" y="522" width="10" height="20" fill="#c9473a"/>
                @php
                    $deck = ['#0e7c86', '#f28c28', '#12406b', '#c9473a', '#0e7c86', '#12406b', '#f28c28', '#0e7c86', '#12406b', '#f28c28'];
                @endphp
                @foreach ($deck as $i => $c)
                    <rect x="{{ 170 + $i * 48 }}" y="608" width="46" height="30" fill="{{ $c }}"/>
                    @if ($i % 3 !== 2)<rect x="{{ 170 + $i * 48 }}" y="578" width="46" height="30" fill="{{ $deck[($i + 3) % 10] }}"/>@endif
                    @if ($i % 2 === 0)<rect x="{{ 170 + $i * 48 }}" y="548" width="46" height="30" fill="{{ $deck[($i + 5) % 10] }}"/>@endif
                @endforeach
            </g>
            {{-- quay road with a container truck (left foreground) --}}
            <rect x="0" y="806" width="1440" height="94" fill="#0a2238"/>
            <path d="M0 830 H1440" stroke="#ffffff" stroke-opacity=".35" stroke-width="3" stroke-dasharray="26 22"/>
            <g transform="translate(70 742)">
                <rect x="0" y="0" width="150" height="46" fill="#f28c28"/><path d="M12 6 v34 M30 6 v34 M48 6 v34 M66 6 v34 M84 6 v34 M102 6 v34 M120 6 v34 M138 6 v34" stroke="#000" stroke-opacity=".14" stroke-width="2"/>
                <rect x="0" y="46" width="200" height="8" fill="#0b2a4a"/>
                <path d="M156 54 V14 h28 l14 18 v22 Z" fill="#12406b"/><rect x="166" y="20" width="14" height="12" fill="#cfe9f0"/>
                <g fill="#0b2a4a"><circle cx="30" cy="58" r="10"/><circle cx="56" cy="58" r="10"/><circle cx="176" cy="58" r="10"/></g>
                <g fill="#9fb3bd"><circle cx="30" cy="58" r="4"/><circle cx="56" cy="58" r="4"/><circle cx="176" cy="58" r="4"/></g>
            </g>
        </svg>
    </div>

    <header class="cp-top">
        <a href="{{ route('customer.login') }}" class="cp-brand">
            <img src="{{ asset('images/logo.png') }}" alt="{{ $company?->name ?? 'Example Logistics' }}">
            <span class="cp-brand__text"><strong>Customer Portal</strong><small>Road · Sea · Air · Rail</small></span>
        </a>
        <div class="cp-top__right">
            @if ($phone)<span class="cp-top__contact"><i class="bi bi-telephone"></i>{{ $phone }}</span>@endif
            @if ($company?->email)<span class="cp-top__contact"><i class="bi bi-envelope"></i>{{ $company->email }}</span>@endif
            @yield('top-link')
        </div>
    </header>

    <main class="cp-main">
        <div class="cp-card">
            <div class="cp-card__band"></div>
            <div class="cp-card__body">
                @include('partials.flash')
                @yield('content')
                @include('partials.in-app.switch-sign-in')
            </div>
            <div class="cp-trust">
                <span><i class="bi bi-shield-lock"></i>Secure sign-in</span>
                <span><i class="bi bi-broadcast"></i>Live shipment tracking</span>
                <span><i class="bi bi-file-earmark-check"></i>Documents on demand</span>
            </div>
        </div>
    </main>

    <div class="cp-modes">
        <span class="cp-mode"><i class="bi bi-truck"></i>Road</span>
        <span class="cp-mode"><i class="bi bi-water"></i>Sea</span>
        <span class="cp-mode"><i class="bi bi-airplane"></i>Air</span>
        <span class="cp-mode"><i class="bi bi-train-front"></i>Rail</span>
    </div>

    <footer class="cp-foot">
        <span>&copy; {{ now()->year }} <strong>{{ $company?->legal_name ?: ($company?->name ?? 'Example Logistics Private Limited') }}</strong>@if ($company?->city) &middot; {{ $company->city }}, India @endif</span>
        <span>
            @if ($company?->email)<a href="mailto:{{ $company->email }}">{{ $company->email }}</a> &middot; @endif
            <a href="{{ route('customer.terms') }}">Terms &amp; privacy</a>
        </span>
    </footer>

    @stack('scripts')
</body>
</html>
