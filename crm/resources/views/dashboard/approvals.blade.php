{{-- Only the approvals with something waiting are listed. --}}
@php $pending = array_values(array_filter($approvals, fn ($row) => $row['count'] > 0)); @endphp
<div class="card h-100">
    <div class="card-header">
        <h2><i class="bi bi-patch-check me-1"></i> Waiting for approval</h2>
        <span class="text-muted-2" style="font-size: .76rem;">Select a line to approve</span>
    </div>
    @if ($pending)
        <div class="dash-items">
            @foreach ($pending as $row)
                @php $oldest = $row['oldest'] ? \Illuminate\Support\Carbon::parse($row['oldest']) : null; @endphp
                <a href="{{ $row['href'] }}" class="dash-item dash-item--primary">
                    <span class="dash-item__count num">{{ $row['count'] }}</span>
                    <i class="bi bi-{{ $row['icon'] }} dash-item__icon"></i>
                    <span class="dash-item__text">
                        {{ $row['label'] }}
                        <small title="{{ $oldest?->format('d M Y') }}">Approved by {{ $row['approver'] }}@if ($oldest) &middot; oldest waiting {{ $oldest->diffForHumans(null, true) }}@endif</small>
                    </span>
                    <i class="bi bi-chevron-right dash-item__go"></i>
                </a>
            @endforeach
        </div>
    @else
        <div class="dash-empty"><i class="bi bi-check-circle"></i><span>Nothing is waiting for approval.</span></div>
    @endif
</div>
