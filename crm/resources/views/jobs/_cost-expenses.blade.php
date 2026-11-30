{{-- The COST side's working sections on the Costs tab (variables from jobs._cost-and-sell), in working order:
     Cost plan — every cost as the vendor's bill shows it; a row with no bill number is planned until the bill comes, and
     entering the number makes the vendor bill (jobs._cost-plan);
     Estimated vs actual — the budget beside what was booked (jobs._cost-estimate);
     Vendor payments — each bill's status, Admin's approval, TDS and payment.
     Totals (cost, approved, waiting, owed) are in the boxes at the top of the tab, not repeated in each section. --}}
@include('jobs._cost-plan')

@include('jobs._cost-estimate')

{{-- Vendor payments: each vendor bill on this job with what stops it, what Admin approves and what is paid — the place to
     decide whom to pay. Rows are shared with the Pay vendors list (vendor-payments._rows). --}}
@if ($canSeeBills)
    @php
        $payables = app(\App\Services\Payables\VendorPayables::class);
        $payTotals = $payables->totals($vendorBills);
        $vendorBillsSorted = $vendorBills->sortBy(fn ($b) => [in_array($b->status, ['paid', 'rejected'], true) ? 1 : 0, $payables->overdue($b) ? 0 : 1, $b->due_date?->timestamp ?? PHP_INT_MAX, $b->id])->values();
    @endphp
    <details class="card sec mb-3" id="vendor-bills" data-remember="cs-vendor-bills" {{ $vendorBills->isNotEmpty() ? 'open' : '' }}>
        <summary>
            <h2>Vendor payments</h2>
            <span class="sec-meta">
                {{ $vendorBills->count() }} {{ \Illuminate\Support\Str::plural('bill', $vendorBills->count()) }}
                @if ($payTotals['overdue_count']) · <strong class="text-danger">{{ $payTotals['overdue_count'] }} overdue</strong> @endif
                @if ($payTotals['waiting']) · {{ $payTotals['waiting'] }} to approve @endif
            </span>
        </summary>
        <div class="card-body py-2 text-muted-2" style="font-size: .8rem;">
            Whom to pay and when. Admin approves a bill once its scan is attached and every cost on it is approved; only then can it be paid.
            @can('vendor_payments.view') All bills across jobs: <a href="{{ route('vendor-payments.index') }}">Pay vendors</a>. @endcan
        </div>

        @if ($vendorBills->isNotEmpty())
            <div class="card-body py-2 border-top border-bottom d-flex flex-wrap gap-4 num" style="font-size: .86rem;">
                <div><span class="text-muted-2 small d-block">Overdue</span><strong class="{{ $payTotals['overdue_count'] ? 'text-danger' : '' }}">₹ @money($payTotals['overdue'])</strong></div>
                <div><span class="text-muted-2 small d-block">Due in {{ \App\Services\Payables\VendorPayables::DUE_SOON_DAYS }} days</span><strong class="{{ $payTotals['soon_count'] ? 'text-wait' : '' }}">₹ @money($payTotals['soon'])</strong></div>
                <div><span class="text-muted-2 small d-block">Approved, to pay</span><strong>₹ @money($payTotals['ready'])</strong></div>
                @if ($canBilling)
                    <div class="ms-md-auto"><span class="text-muted-2 small d-block">Customer has paid</span>
                        <strong>₹ @money($snap['received'] ?? 0)</strong> <span class="text-muted-2">of ₹ @money($billed) invoiced</span></div>
                @endif
            </div>
            <div class="table-wrap">
                @include('vendor-payments._rows', ['bills' => $vendorBillsSorted, 'payables' => $payables, 'backToJob' => $job->id])
            </div>
        @else
            <div class="card-body border-top text-muted-2" style="font-size: .86rem;">
                No vendor bills on this job yet. A bill is made when its number and date are entered on a cost plan row.
            </div>
        @endif
    </details>
@endif
