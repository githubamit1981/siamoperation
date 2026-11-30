{{--
    Bottom tabs for staff inside the phone app. A tab shows only when the user may open its page; "More" opens the
    full side menu (every module, same permission checks) with the account links at its foot.
--}}
@php
    $u = auth()->user();
    $cardsView = request()->routeIs('vehicles.board') && request('view') === 'cards';
    $tabs = array_filter([
        $u?->hasPermission('dashboard.view') ? [route('dashboard'), 'Home', 'house', request()->routeIs('dashboard')] : null,
        $u?->hasPermission('jobs.view') ? [route('jobs.index'), 'Jobs', 'briefcase', request()->routeIs('jobs.*')] : null,
        $u?->hasPermission('milestones.view') ? [route('vehicles.board', ['view' => 'cards', 'sort' => 'stale']), 'Update', 'geo-alt', request()->routeIs('milestones.*') || $cardsView] : null,
        $u?->hasPermission('vehicles.view') ? [route('vehicles.board'), 'Vehicles', 'truck', request()->routeIs('vehicles.*') && ! $cardsView] : null,
    ]);
@endphp
<nav class="inapp-tabs" data-app-tabbar="staff" aria-label="Main">
    @foreach ($tabs as [$href, $label, $icon, $active])
        <a href="{{ $href }}" class="inapp-tab {{ $active ? 'active' : '' }}" @if ($active) aria-current="page" @endif>
            <i class="bi bi-{{ $icon }}"></i><span>{{ $label }}</span>
        </a>
    @endforeach
    <button type="button" class="inapp-tab" data-app-more data-sidebar-toggle aria-label="More">
        <i class="bi bi-grid"></i><span>More</span>
    </button>
</nav>
