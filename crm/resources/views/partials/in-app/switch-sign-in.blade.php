{{-- Inside the app, on the two sign-in pages: back to the first screen to pick staff or customer sign-in again. --}}
@if (! empty($inApp) && request()->routeIs('login', 'customer.login'))
    <p class="inapp-switch"><a href="{{ route('app.start', ['change' => 1]) }}"><i class="bi bi-arrow-left-right me-1"></i>Change sign-in type</a></p>
@endif
