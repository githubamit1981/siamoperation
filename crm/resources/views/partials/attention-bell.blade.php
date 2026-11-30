{{-- The "Needs attention" bell: the staff action queue. Shared by the browser top bar and the in-app top bar. --}}

@php
    $queue = \App\Support\ActionQueue::for($user);
    $queueTotal = array_sum(array_column($queue, 'count'));
@endphp
<div class="dropdown">
    <button class="icon-btn position-relative" type="button" data-bs-toggle="dropdown" data-bs-display="static"
            aria-expanded="false" aria-label="Alerts{{ $queueTotal ? ', ' . $queueTotal . ' need attention' : '' }}">
        <i class="bi bi-bell"></i>
        @if ($queueTotal > 0)
            <span class="bell-badge">{{ $queueTotal > 99 ? '99+' : $queueTotal }}</span>
        @endif
    </button>
    <div class="dropdown-menu dropdown-menu-end" style="width: 330px;">
        <h6 class="dropdown-header px-2">Needs attention</h6>
        @forelse ($queue as $item)
            <a class="dropdown-item d-flex gap-2 align-items-start" href="{{ $item['href'] }}">
                <i class="bi bi-{{ $item['icon'] }} text-{{ $item['tone'] }} mt-1"></i>
                <span style="white-space: normal;">{{ $item['label'] }}</span>
            </a>
        @empty
            <div class="dropdown-item-text text-muted-2 d-flex gap-2 align-items-center py-2">
                <i class="bi bi-check-circle text-success"></i> Nothing needs attention right now.
            </div>
        @endforelse
    </div>
</div>
