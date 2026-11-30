{{-- The Excel copy of the list as filtered (every page). Shown only to roles with Export on the module. --}}
@can($permission)
    <a data-download data-share href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-outline-secondary">
        <i class="bi bi-file-earmark-excel me-1"></i> Excel
    </a>
@endcan
