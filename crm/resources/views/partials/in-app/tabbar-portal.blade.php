{{--
    Bottom tabs for customers and transporters inside the phone app, and the "More" / "Account" sheet that slides up
    with everything else the portal menu offers. Every portal menu item stays within two taps.

    Parameters: isCustomer (bool).
--}}
@php
    $is = fn (string $route) => request()->routeIs($route) || ($route !== 'portal.home' && request()->routeIs($route . '.*'));
    $tabs = $isCustomer
        ? [
            ['portal.home', 'Home', 'house', $is('portal.home')],
            ['portal.jobs', 'Shipments', 'truck', $is('portal.jobs') || request()->routeIs('portal.job')],
            ['portal.requests', 'Book', 'plus-lg', $is('portal.requests'), true],
            ['portal.invoices', 'Invoices', 'receipt', $is('portal.invoices')],
        ]
        : [
            ['portal.home', 'Home', 'house', $is('portal.home')],
            ['portal.trips', 'My trips', 'truck', $is('portal.trips')],
            ['portal.bills', 'Bills', 'receipt', $is('portal.bills')],
        ];
    $sheet = $isCustomer
        ? [['portal.track', 'Track a shipment', 'geo-alt'], ['portal.quotations', 'Quotations', 'file-earmark-text'],
           ['portal.queries', 'Queries', 'chat-dots'], ['portal.statement', 'Statement', 'journal-text'],
           ['portal.reports', 'Reports', 'bar-chart-line'], ['portal.notifications', 'Notifications', 'bell'],
           ['profile.edit', 'My profile', 'person']]
        : [['profile.edit', 'My profile', 'person']];
@endphp
<nav class="inapp-tabs" data-app-tabbar="{{ $isCustomer ? 'customer' : 'transporter' }}" aria-label="Main">
    @foreach ($tabs as $tab)
        @php [$route, $label, $icon, $active] = $tab; $raised = $tab[4] ?? false; @endphp
        <a href="{{ route($route) }}" class="inapp-tab {{ $active ? 'active' : '' }} {{ $raised ? 'inapp-tab--raised' : '' }}" @if ($active) aria-current="page" @endif>
            <i class="bi bi-{{ $icon }}"></i><span>{{ $label }}</span>
        </a>
    @endforeach
    <button type="button" class="inapp-tab" data-app-more data-bs-toggle="offcanvas" data-bs-target="#inappMore" aria-controls="inappMore">
        <i class="bi bi-{{ $isCustomer ? 'grid' : 'person-circle' }}"></i><span>{{ $isCustomer ? 'More' : 'Account' }}</span>
    </button>
</nav>

<div class="offcanvas offcanvas-bottom inapp-sheet" tabindex="-1" id="inappMore" aria-labelledby="inappMoreTitle">
    <div class="inapp-sheet__grab" aria-hidden="true"></div>
    <div class="inapp-sheet__head">
        <h2 id="inappMoreTitle">{{ $isCustomer ? 'More' : 'Account' }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="inapp-sheet__body">
        @foreach ($sheet as [$route, $label, $icon])
            <a href="{{ route($route) }}" class="inapp-sheet__row {{ $is($route) ? 'active' : '' }}">
                <i class="bi bi-{{ $icon }}"></i><span>{{ $label }}</span><i class="bi bi-chevron-right ms-auto"></i>
            </a>
        @endforeach
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="inapp-sheet__row inapp-sheet__row--danger"><i class="bi bi-box-arrow-right"></i><span>Sign out</span></button>
        </form>
    </div>
</div>
