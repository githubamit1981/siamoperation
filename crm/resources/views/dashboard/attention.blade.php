{{-- What needs a person now: urgent (a penalty or charge already running) first, then what falls due in the next days --}}
@php
    $urgent = array_values(array_filter($attention, fn ($item) => $item['tone'] === 'danger'));
    $soon = array_values(array_filter($attention, fn ($item) => $item['tone'] !== 'danger'));
    // The labels start with their own count ("6 vehicles in detention"); the count is shown on its own, big, on the left.
    $text = fn (array $item) => \Illuminate\Support\Str::ucfirst(preg_replace('/^' . preg_quote((string) $item['count'], '/') . '\s+/', '', $item['label']));
@endphp
<div class="card h-100">
    <div class="card-header">
        <h2><i class="bi bi-bell me-1"></i> Needs attention</h2>
        <span class="text-muted-2" style="font-size: .76rem;">Select a line to see the items</span>
    </div>
    @if (! $attention)
        <div class="dash-empty"><i class="bi bi-check-circle"></i><span>Nothing needs attention right now.</span></div>
    @else
        <div class="dash-items">
            @foreach ([['Urgent', 'Charges or penalties already running', 'danger', $urgent], ['Coming up', 'Due in the next few days', 'warning', $soon]] as [$heading, $hint, $tone, $items])
                @if ($items)
                    <div class="dash-items__group dash-items__group--{{ $tone }}">
                        <span>{{ $heading }}</span><small>{{ $hint }}</small>
                    </div>
                    @foreach ($items as $item)
                        <a href="{{ $item['href'] }}" class="dash-item dash-item--{{ $item['tone'] === 'danger' ? 'danger' : 'warning' }}">
                            <span class="dash-item__count num">{{ $item['count'] }}</span>
                            <i class="bi bi-{{ $item['icon'] }} dash-item__icon"></i>
                            <span class="dash-item__text">{{ $text($item) }}</span>
                            <i class="bi bi-chevron-right dash-item__go"></i>
                        </a>
                    @endforeach
                @endif
            @endforeach
        </div>
    @endif
</div>
