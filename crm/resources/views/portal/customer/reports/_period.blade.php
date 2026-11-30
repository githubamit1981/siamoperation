{{-- Date range and Excel download for a report. $route, $from, $to. --}}
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-6 col-md-3"><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from }}" class="form-control"></div>
            <div class="col-6 col-md-3"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to }}" class="form-control"></div>
            <div class="col-6 col-md-2 d-grid"><button class="btn btn-primary">Show</button></div>
            <div class="col-6 col-md-2 d-grid"><a data-download data-share href="{{ route($route, ['from' => $from, 'to' => $to, 'export' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Excel</a></div>
        </form>
    </div>
</div>
