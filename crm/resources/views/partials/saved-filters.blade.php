{{--
    Saved filters for a list or report.

    Expects: $area (key in SavedFilterController::AREAS) and $routeName. $savedFilters (this user's) is looked up when not given.
    Shows each saved filter as a chip that re-applies it, and a small "save this filter" form
    whenever any filter is active.
--}}
@php
    $savedFilters ??= \App\Models\SavedFilter::where('user_id', auth()->id())->where('area', $area)->orderBy('name')->get();
    $active = collect(request()->query())->except(['page', 'per_page'])->filter(fn ($v) => is_scalar($v) && $v !== '');
@endphp

@if ($savedFilters->isNotEmpty() || $active->isNotEmpty())
    <div class="saved-filters">
        @if ($savedFilters->isNotEmpty())
            <span class="saved-filters__label"><i class="bi bi-bookmark-star"></i> Saved</span>
            @foreach ($savedFilters as $saved)
                <span class="saved-chip">
                    <a href="{{ route($routeName, $saved->query) }}" title="Apply this filter">{{ $saved->name }}</a>
                    <form method="POST" action="{{ route('saved-filters.destroy', $saved) }}" data-confirm="Remove the saved filter &quot;{{ $saved->name }}&quot;?">
                        @csrf @method('DELETE')
                        <button type="submit" aria-label="Remove {{ $saved->name }}"><i class="bi bi-x"></i></button>
                    </form>
                </span>
            @endforeach
        @endif

        @if ($active->isNotEmpty())
            <form method="POST" action="{{ route('saved-filters.store') }}" class="saved-filters__save">
                @csrf
                <input type="hidden" name="area" value="{{ $area }}">
                @foreach ($active as $key => $value)
                    <input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">
                @endforeach
                <input type="text" name="name" class="form-control form-control-sm" placeholder="Name this filter" maxlength="80" required aria-label="Name for this filter">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bookmark-plus me-1"></i> Save</button>
            </form>
        @endif
    </div>
@endif
