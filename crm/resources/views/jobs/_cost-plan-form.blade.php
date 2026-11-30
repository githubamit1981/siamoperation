{{-- One cost plan row's form, to add a row ($row null) or change one. Needs $job, $planHeads, $planVendors, $plan (CostPlan).
     A bill number makes it an actual cost on that vendor's bill (created on first use); without one it is a planned cost.
     Rows with the same vendor and bill number go on one bill. Basic, GST and the total (rounded to the rupee) are worked out.
     Laid out in two rows (the bill, then the amount) and a bar with the worked-out figures and the button. --}}
@php
    $formKey = $row ? (string) $row->id : 'new';
    $mine = old('_cost_plan_row') === $formKey;
    $pick = fn (string $field, $default = null) => $mine ? old($field, $default) : $default;
    $bill = $row?->vendorBill;
    $id = fn (string $field) => "cp-{$formKey}-{$field}";
    $planErrors = $errors->getBag(\App\Http\Controllers\CostPlanController::BAG);
    $err = fn (string $field) => $mine && $planErrors->has($field);
    $gstNow = $row ? \App\Services\Jobs\CostPlan::gstPercent($row) : 18;
@endphp
<form method="POST" action="{{ $row ? route('cost-plan.update', $row) : route('cost-plan.store', $job) }}" enctype="multipart/form-data"
      data-cost-plan-form novalidate>
    @csrf
    @if ($row) @method('PUT') @endif
    <input type="hidden" name="_cost_plan_row" value="{{ $formKey }}">

    @if ($mine && $planErrors->any())
        <div class="alert alert-danger py-2 mb-2" role="alert" style="font-size: .86rem;">
            <ul class="mb-0 ps-3">@foreach ($planErrors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- The bill: what, from whom, which bill, when. Labels line up at the top, so the vendor list's "type to find" box
         adds height under its label instead of pushing the label up. --}}
    <div class="row g-2 align-items-start mb-1">
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="{{ $id('charge_head_id') }}">Charge head <span class="text-danger">*</span></label>
            <select id="{{ $id('charge_head_id') }}" name="charge_head_id" class="form-select form-select-sm {{ $err('charge_head_id') ? 'is-invalid' : '' }}" required>
                <option value="">Select</option>
                @foreach ($planHeads as $head)
                    <option value="{{ $head->id }}" @selected((string) $pick('charge_head_id', $row?->charge_head_id) === (string) $head->id)>{{ $head->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-3">
            <label class="form-label" for="{{ $id('vendor_id') }}">Vendor</label>
            <select id="{{ $id('vendor_id') }}" name="vendor_id" class="form-select form-select-sm {{ $err('vendor_id') ? 'is-invalid' : '' }}" data-cp-vendor>
                <option value="">Select</option>
                @foreach ($planVendors as $vendor)
                    <option value="{{ $vendor->id }}" data-days="{{ $plan->creditDays($vendor) }}" @selected((string) $pick('vendor_id', $row?->vendor_id) === (string) $vendor->id)>{{ $vendor->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-4 col-xl-2">
            <label class="form-label" for="{{ $id('bill_no') }}">Bill no.</label>
            <input id="{{ $id('bill_no') }}" type="text" name="bill_no" maxlength="60" value="{{ $pick('bill_no', $bill?->bill_no) }}"
                   class="form-control form-control-sm {{ $err('bill_no') ? 'is-invalid' : '' }}" placeholder="Empty = planned cost" data-cp-bill-no>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <label class="form-label" for="{{ $id('bill_date') }}">Bill date</label>
            <input id="{{ $id('bill_date') }}" type="date" name="bill_date" max="{{ now()->toDateString() }}" value="{{ $pick('bill_date', $bill?->bill_date?->toDateString()) }}"
                   class="form-control form-control-sm {{ $err('bill_date') ? 'is-invalid' : '' }}" data-cp-bill-date>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <label class="form-label" for="{{ $id('due_date') }}">Payable by</label>
            <input id="{{ $id('due_date') }}" type="date" name="due_date" value="{{ $pick('due_date', $bill?->due_date?->toDateString()) }}"
                   class="form-control form-control-sm {{ $err('due_date') ? 'is-invalid' : '' }}" data-cp-due
                   title="Filled in from the bill date and the vendor's credit days. Change it if the bill says otherwise.">
        </div>
    </div>

    {{-- The amount, the bill scan and a note. --}}
    <div class="row g-2 align-items-start">
        <div class="col-6 col-md-4 col-xl-2">
            <label class="form-label" for="{{ $id('rate') }}">Rate <span class="text-danger">*</span></label>
            <div class="input-group input-group-sm">
                <span class="input-group-text">₹</span>
                <input id="{{ $id('rate') }}" type="number" step="0.01" min="0" name="rate" inputmode="decimal" value="{{ $pick('rate', $row ? (float) $row->rate : null) }}"
                       class="form-control text-end {{ $err('rate') ? 'is-invalid' : '' }}" placeholder="0.00" required data-cp-rate>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-1">
            <label class="form-label" for="{{ $id('quantity') }}">Qty <span class="text-danger">*</span></label>
            <input id="{{ $id('quantity') }}" type="number" step="0.01" min="0.01" name="quantity" inputmode="decimal" value="{{ $pick('quantity', $row ? (float) $row->quantity : 1) }}"
                   class="form-control form-control-sm text-end {{ $err('quantity') ? 'is-invalid' : '' }}" required data-cp-qty>
        </div>
        <div class="col-6 col-md-4 col-xl-1">
            <label class="form-label" for="{{ $id('gst_percent') }}">GST % <span class="text-danger">*</span></label>
            <select id="{{ $id('gst_percent') }}" name="gst_percent" class="form-select form-select-sm {{ $err('gst_percent') ? 'is-invalid' : '' }}" required data-cp-gst
                    title="The GST % as printed on the bill">
                @foreach (\App\Services\Jobs\CostPlan::GST_RATES as $rate)
                    <option value="{{ $rate }}" @selected((float) $pick('gst_percent', $gstNow) == $rate)>{{ $rate }}%</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-6 col-xl-3">
            <label class="form-label" for="{{ $id('attachments') }}">Bill scan</label>
            <input id="{{ $id('attachments') }}" type="file" name="attachments[]" multiple accept=".pdf,.jpg,.jpeg,.png"
                   class="form-control form-control-sm {{ $err('attachments.0') ? 'is-invalid' : '' }}">
        </div>
        <div class="col-12 col-md-6 col-xl-5">
            <label class="form-label" for="{{ $id('narration_text') }}">Details</label>
            <input id="{{ $id('narration_text') }}" type="text" name="narration_text" maxlength="191" value="{{ $pick('narration_text', $row?->narration_text) }}"
                   class="form-control form-control-sm" placeholder="Optional note">
        </div>
    </div>

    {{-- The worked-out figures and the button, on a bar of their own so nothing overlaps. --}}
    <div class="d-flex flex-wrap align-items-center gap-3 mt-3 pt-2 border-top">
        <div class="d-flex flex-wrap align-items-end gap-4 num" aria-live="polite" data-cp-preview>
            <div><span class="text-muted-2 small d-block">Basic</span>₹ <span data-cp-basic>0.00</span></div>
            <div><span class="text-muted-2 small d-block">GST</span>₹ <span data-cp-tax>0.00</span></div>
            <div><span class="text-muted-2 small d-block">Total (rounded)</span><strong class="fs-6">₹ <span data-cp-total>0</span></strong></div>
        </div>
        <span class="small text-muted-2 fst-italic" data-cp-hint>{{ $bill ? '' : 'No bill number: saved as a planned cost' }}</span>
        <button type="submit" class="btn btn-sm btn-primary ms-auto px-4"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> {{ $row ? 'Save changes' : 'Add cost' }}</button>
    </div>
</form>
