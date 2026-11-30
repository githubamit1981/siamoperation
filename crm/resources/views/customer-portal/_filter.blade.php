{{-- Status buttons for a portal list. $route, $options (value => label), $status. --}}
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach ($options as $value => $label)
        <a href="{{ route($route, ['status' => $value]) }}" class="btn btn-sm {{ $status === $value ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</a>
    @endforeach
</div>
