{{--
    The one pager every list uses (set as the default in AppServiceProvider).
    Bootstrap markup so it picks up the theme; shows what is on screen, lets the
    user pick a page size, and keeps every active filter in the links.
--}}
@php
    $per = $paginator->perPage();
    $sizes = collect(\App\Support\Pager::SIZES)->push($per)->unique()->sort()->values();
    // Filters ride along as hidden fields so changing the page size keeps them.
    $keep = collect(request()->query())->except(['page', 'per_page'])->filter(fn ($v) => is_scalar($v));
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();
@endphp

@if ($paginator->total() > 0)
    <nav class="siam-pager" aria-label="Pagination">
        <div class="siam-pager__info">
            Showing
            <strong>{{ number_format($paginator->firstItem()) }}&ndash;{{ number_format($paginator->lastItem()) }}</strong>
            of <strong>{{ number_format($paginator->total()) }}</strong>
        </div>

        <div class="siam-pager__controls">
            @if ($paginator->total() > $sizes->first())
                <form method="GET" class="siam-pager__size no-print">
                    @foreach ($keep as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <label class="visually-hidden" for="per-page-{{ $paginator->getPageName() }}">Rows per page</label>
                    <select id="per-page-{{ $paginator->getPageName() }}" name="per_page" class="form-select form-select-sm"
                            onchange="this.form.submit()">
                        @foreach ($sizes as $size)
                            <option value="{{ $size }}" @selected($size === $per)>{{ $size }} per page</option>
                        @endforeach
                    </select>
                </form>
            @endif

            @if ($paginator->hasPages())
                <ul class="pagination pagination-sm mb-0">
                    {{-- Previous --}}
                    @if ($paginator->onFirstPage())
                        <li class="page-item disabled" aria-disabled="true"><span class="page-link" aria-label="Previous"><i class="bi bi-chevron-left"></i></span></li>
                    @else
                        <li class="page-item"><a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous"><i class="bi bi-chevron-left"></i></a></li>
                    @endif

                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <li class="page-item disabled d-none d-md-block" aria-disabled="true"><span class="page-link">&hellip;</span></li>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                {{-- On a phone keep only the ends and the page either side of this one. --}}
                                @php $near = $page === 1 || $page === $last || abs($page - $current) <= 1; @endphp
                                @if ($page === $current)
                                    <li class="page-item active" aria-current="page"><span class="page-link">{{ $page }}</span></li>
                                @else
                                    <li class="page-item {{ $near ? '' : 'd-none d-md-block' }}"><a class="page-link" href="{{ $url }}">{{ $page }}</a></li>
                                @endif
                            @endforeach
                        @endif
                    @endforeach

                    {{-- Next --}}
                    @if ($paginator->hasMorePages())
                        <li class="page-item"><a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next"><i class="bi bi-chevron-right"></i></a></li>
                    @else
                        <li class="page-item disabled" aria-disabled="true"><span class="page-link" aria-label="Next"><i class="bi bi-chevron-right"></i></span></li>
                    @endif
                </ul>
            @endif
        </div>
    </nav>
@endif
