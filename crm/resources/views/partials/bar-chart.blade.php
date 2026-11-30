{{-- rows: [{label, value, text, tone?}]. Drawn on the server, so it needs no script and follows the theme. --}}
@php $max = max(1, collect($rows)->max('value')); @endphp
<div class="bar-chart {{ ! empty($wide) ? 'bar-chart--wide' : '' }}" role="img" aria-label="{{ collect($rows)->map(fn ($r) => $r['label'] . ': ' . $r['text'])->implode(', ') }}">
    @foreach ($rows as $row)
        <div class="bar-chart__row">
            <span class="bar-chart__label">{{ $row['label'] }}</span>
            <span class="bar-chart__track"><span class="bar-chart__bar {{ ! empty($row['tone']) ? 'bar-chart__bar--' . $row['tone'] : '' }}" style="width: {{ $row['value'] > 0 ? max(2, round($row['value'] / $max * 100)) : 0 }}%"></span></span>
            <span class="bar-chart__value">{{ $row['text'] }}</span>
        </div>
    @endforeach
</div>
