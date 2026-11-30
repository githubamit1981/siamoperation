{{-- The headline figures: operations for everyone who may see them, then the money figures (Admin only) --}}
@foreach (['operations' => ['Operations', 'truck'], 'finance' => ['Finance', 'currency-rupee']] as $group => [$heading, $icon])
    @if (! empty($tiles[$group]))
        @if (! empty($tiles['operations']) && ! empty($tiles['finance']))
            <div class="dash-subhead"><i class="bi bi-{{ $icon }}"></i> {{ $heading }}</div>
        @endif
        <div class="row g-3 {{ $loop->last ? '' : 'mb-3' }}">
            @foreach ($tiles[$group] as $tile)
                <div class="col-6 col-md-4 col-xl-3">
                    <a href="{{ $tile['href'] }}" class="stat-card tone-{{ $tile['tone'] }} d-block text-reset h-100">
                        <i class="bi bi-{{ $tile['icon'] }} stat-icon"></i>
                        <div class="stat-label">{{ $tile['label'] }}</div>
                        <div class="stat-value num">{{ $tile['value'] }}</div>
                        <div class="stat-meta">{{ $tile['meta'] }}</div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
@endforeach
