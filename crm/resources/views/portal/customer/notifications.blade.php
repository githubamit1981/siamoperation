@extends('layouts.portal')

@section('title', 'Notifications')

@section('content')
    <div class="page-head">
        <div>
            <h1>Notifications</h1>
            <p>Everything we have told you about: bookings, deliveries, invoices, documents we need and our replies. Open one to see it.</p>
        </div>
        @if ($notifications->contains(fn ($n) => ! $n->read_at))
            <form method="POST" action="{{ route('portal.notifications.read-all') }}">
                @csrf
                <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-check2-all me-1"></i> Mark all as read</button>
            </form>
        @endif
    </div>

    <div class="card">
        <div class="list-group list-group-flush">
            @forelse ($notifications as $notice)
                <a href="{{ route('portal.notifications.open', $notice->id) }}" class="list-group-item list-group-item-action d-flex gap-3 align-items-start {{ $notice->read_at ? '' : 'fw-650' }}">
                    <i class="bi bi-{{ $notice->icon() }} mt-1" style="font-size: 1.1rem;"></i>
                    <div class="flex-grow-1" style="min-width: 0;">
                        <div>{{ $notice->title }}</div>
                        <div class="text-muted-2 fw-normal" style="font-size: .78rem;">{{ $notice->created_at->diffForHumans() }} &middot; @shortdate($notice->created_at)</div>
                    </div>
                    @unless ($notice->read_at)<span class="badge-soft badge-blue">New</span>@endunless
                </a>
            @empty
                <div class="list-group-item text-center text-muted-2 py-5">
                    <i class="bi bi-bell" style="font-size: 1.6rem;"></i>
                    <div class="mt-2">No notifications yet. You will see bookings, deliveries, invoices and our replies here.</div>
                </div>
            @endforelse
        </div>
    </div>
    <div class="mt-3">{{ $notifications->links() }}</div>
@endsection
