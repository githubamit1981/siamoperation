{{--
    Bottom bar for phones. Field and border staff mostly need one thing -
    to record a milestone - so that gets its own tab.
--}}
<nav class="mobile-quickbar">
    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
        <i class="bi bi-speedometer2"></i> Home
    </a>
    <a href="{{ route('jobs.index') }}" class="{{ request()->routeIs('jobs.*') ? 'active' : '' }}">
        <i class="bi bi-briefcase"></i> Jobs
    </a>
    {{-- Recording milestones: the movement page as cards, longest without an update first. --}}
    <a href="{{ route('vehicles.board', ['view' => 'cards', 'sort' => 'stale']) }}" class="{{ request()->routeIs('milestones.*') || (request()->routeIs('vehicles.board') && request('view') === 'cards') ? 'active' : '' }}">
        <i class="bi bi-geo-alt"></i> Update
    </a>
    <a href="{{ route('vehicles.board') }}" class="{{ request()->routeIs('vehicles.*') && request('view') !== 'cards' ? 'active' : '' }}">
        <i class="bi bi-truck"></i> Vehicles
    </a>
</nav>
