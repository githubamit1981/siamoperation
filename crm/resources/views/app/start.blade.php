@extends('layouts.customer-auth')

@section('title', 'Welcome')

@section('content')
    <div class="cp-eyebrow"><i class="bi bi-phone"></i> company app</div>
    <h1 class="cp-title">Welcome</h1>
    <p class="cp-subtitle">Choose how you sign in. We will remember your choice on this phone.</p>

    <div class="d-grid gap-3">
        <a href="{{ route('login') }}" class="btn btn-primary" data-start="staff"><i class="bi bi-person-badge me-1"></i> Company staff</a>
        <a href="{{ route('customer.login') }}" class="btn btn-cp-outline" data-start="customer"><i class="bi bi-truck me-1"></i> Customer or transporter</a>
    </div>

    @if ($demoUrl)
        <p class="cp-alt mb-0"><a href="{{ $demoUrl }}"><i class="bi bi-play-circle me-1"></i> Try the demo</a></p>
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            var KEY = 'siam.start';
            var targets = {};
            document.querySelectorAll('[data-start]').forEach(function (a) { targets[a.dataset.start] = a.href; });
            var get = function () { try { return localStorage.getItem(KEY); } catch (e) { return null; } };
            var set = function (v) { try { v ? localStorage.setItem(KEY, v) : localStorage.removeItem(KEY); } catch (e) {} };

            if (/[?&]change=/.test(location.search)) { set(null); }
            var saved = get();
            if (saved && targets[saved]) { location.replace(targets[saved]); return; }

            document.querySelectorAll('[data-start]').forEach(function (a) {
                a.addEventListener('click', function () { set(a.dataset.start); });
            });
        })();
    </script>
@endpush
