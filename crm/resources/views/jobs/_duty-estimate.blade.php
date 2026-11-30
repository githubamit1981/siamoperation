{{-- Customs duty estimate for an import: HS-code rates applied to the invoice value. --}}
@php $est = session('duty_estimate'); @endphp
<div class="card mb-3">
    <div class="card-header"><h2><i class="bi bi-calculator me-1"></i> Duty estimate</h2></div>
    <div class="card-body">
        <form method="POST" action="{{ route('duty-estimate.store', $job) }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-6 col-md-3"><label class="form-label" for="de-freight">Freight (₹)</label><input id="de-freight" type="number" step="0.01" min="0" name="freight_inr" class="form-control" value="{{ old('freight_inr') }}"></div>
            <div class="col-6 col-md-3"><label class="form-label" for="de-ins">Insurance (₹)</label><input id="de-ins" type="number" step="0.01" min="0" name="insurance_inr" class="form-control" value="{{ old('insurance_inr') }}"></div>
            <div class="col-6 col-md-3">
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="landing" value="1" id="de-landing" @checked(old('landing', true))><label class="form-check-label" for="de-landing">Add 1% landing charges</label></div>
            </div>
            <div class="col-6 col-md-3 text-md-end"><button class="btn btn-outline-secondary" type="submit">Estimate duty</button></div>
        </form>

        @if ($est)
            <div class="table-wrap mt-3">
                <table class="table mb-2">
                    <tbody>
                        <tr><td>Invoice value</td><td class="text-end num">@money($est['invoice_inr'])</td></tr>
                        @if ($est['freight_inr'] > 0)<tr><td>Freight</td><td class="text-end num">@money($est['freight_inr'])</td></tr>@endif
                        @if ($est['insurance_inr'] > 0)<tr><td>Insurance</td><td class="text-end num">@money($est['insurance_inr'])</td></tr>@endif
                        @if ($est['landing'] > 0)<tr><td>Landing charges (1%)</td><td class="text-end num">@money($est['landing'])</td></tr>@endif
                        <tr class="fw-650"><td>Assessable value</td><td class="text-end num">@money($est['assessable'])</td></tr>
                        <tr><td>Basic customs duty ({{ rtrim(rtrim($est['rate']['bcd_percent'], '0'), '.') ?: '0' }}%)</td><td class="text-end num">@money($est['bcd'])</td></tr>
                        <tr><td>Social welfare surcharge ({{ rtrim(rtrim($est['rate']['sws_percent'], '0'), '.') ?: '0' }}% of BCD)</td><td class="text-end num">@money($est['sws'])</td></tr>
                        @if ($est['other'] > 0)<tr><td>Other duty / cess ({{ rtrim(rtrim($est['rate']['cess_percent'], '0'), '.') }}%)</td><td class="text-end num">@money($est['other'])</td></tr>@endif
                        <tr><td>IGST ({{ rtrim(rtrim($est['rate']['igst_percent'], '0'), '.') ?: '0' }}%)</td><td class="text-end num">@money($est['igst'])</td></tr>
                        <tr class="fw-650"><td>Estimated duty</td><td class="text-end num">@money($est['total'])</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="text-muted-2" style="font-size: .78rem;">An estimate for planning cash. The bill of entry as assessed by customs governs.</span>
                @can('jobs.edit')
                    @unless ($job->duty_paid_on)
                        <form method="POST" action="{{ route('duty-estimate.apply', $job) }}">@csrf
                            <input type="hidden" name="freight_inr" value="{{ old('freight_inr') }}"><input type="hidden" name="insurance_inr" value="{{ old('insurance_inr') }}">@if (old('landing', true))<input type="hidden" name="landing" value="1">@endif
                            <button class="btn btn-sm btn-primary" type="submit">Use as the duty amount</button>
                        </form>
                    @endunless
                @endcan
            </div>
        @else
            <div class="text-muted-2 mt-2" style="font-size: .8rem;">Uses the job's HS code and invoice value with the rates under Master data &rsaquo; Duty rates.</div>
        @endif
    </div>
</div>
