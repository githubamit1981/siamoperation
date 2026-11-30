{{-- What customers send through the portal, and their logins, each with what is waiting on staff. --}}
<div class="page-head">
    <div>
        <h1>Customer Portal</h1>
        <p>Customer logins and invitations, account requests, queries and claims, documents, payments and invoice disputes.</p>
    </div>
</div>

<ul class="nav nav-tabs mb-3">
    @foreach ([
        'logins' => ['Logins', 'people'],
        'signups' => ['Sign-ups to approve', 'person-plus'],
        'queries' => ['Queries & claims', 'chat-dots'],
        'uploads' => ['Documents to review', 'file-earmark-arrow-up'],
        'payments' => ['Payments reported', 'cash-coin'],
        'disputes' => ['Invoice disputes', 'exclamation-diamond'],
    ] as $tab => [$label, $icon])
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('customer-portal.' . $tab . '*') ? 'active' : '' }}" href="{{ route('customer-portal.' . $tab) }}">
                <i class="bi bi-{{ $icon }} me-1"></i> {{ $label }}
                @if (($counts[$tab] ?? 0) > 0)<span class="badge rounded-pill text-bg-danger ms-1">{{ $counts[$tab] }}</span>@endif
            </a>
        </li>
    @endforeach
</ul>
