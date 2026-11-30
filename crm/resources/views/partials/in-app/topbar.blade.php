{{--
    Top bar inside the phone app (only rendered when $inApp). Home pages show the logo mark; every other page shows a
    back arrow and the page's own title.

    Parameters: home (url of the user's home), isHome (bool), actions ('staff' | 'customer' | 'none'),
                unread (customer only: unread notifications).
--}}
<header class="inapp-top" data-app-topbar>
    @if ($isHome)
        <a href="{{ $home }}" class="inapp-top__brand">
            <img src="{{ asset('images/siam-mark.svg') }}" alt="" width="32" height="32">
            <span>Example Logistics</span>
        </a>
    @else
        <button type="button" class="inapp-top__back" data-app-back data-home="{{ $home }}" aria-label="Back">
            <i class="bi bi-arrow-left"></i>
        </button>
        <h1 class="inapp-top__title">@yield('title')</h1>
    @endif

    <div class="inapp-top__actions">
        @if ($actions === 'staff')
            <a href="{{ route('search') }}" class="inapp-top__icon" aria-label="Search"><i class="bi bi-search"></i></a>
            @include('partials.attention-bell', ['user' => auth()->user()])
        @elseif ($actions === 'customer')
            <a href="{{ route('portal.notifications') }}" class="inapp-top__icon position-relative"
               aria-label="Notifications{{ ! empty($unread) ? ', ' . $unread . ' unread' : '' }}">
                <i class="bi bi-bell{{ ! empty($unread) ? '-fill' : '' }}"></i>
                @if (! empty($unread))<span class="inapp-top__badge">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
            </a>
        @endif
    </div>
</header>
