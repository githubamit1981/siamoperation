{{-- The e-invoice reference (IRN) returned by the invoice portal. Shown on issued tax invoices, debit notes and credit notes. --}}
<div class="card mb-3">
    <div class="card-header"><h2>e-Invoice (IRN)</h2></div>
    <div class="card-body">
        @if ($invoice->irn)
            <dl class="mb-0" style="font-size: .86rem;">
                <dt>IRN</dt><dd class="num" style="word-break: break-all;">{{ $invoice->irn }}</dd>
                <dt>Acknowledgement</dt><dd class="num">{{ $invoice->irn_ack_no ?: '-' }}@if ($invoice->irn_ack_on) &middot; @shortdate($invoice->irn_ack_on)@endif</dd>
            </dl>
        @else
            <div class="text-muted-2 mb-2" style="font-size: .84rem;">No IRN recorded. Generate the e-invoice on the government invoice portal, then record what it returned. This system does not connect to the portal.</div>
        @endif
        @can('invoices.finalise')
            <form method="POST" action="{{ route('invoices.irn', $invoice) }}" class="row g-2 mt-1">
                @csrf
                <div class="col-12"><label class="form-label" for="irn">{{ $invoice->irn ? 'Replace the IRN' : 'IRN' }}</label><input id="irn" name="irn" class="form-control num" maxlength="64" minlength="64" required value="{{ old('irn') }}" placeholder="64 characters"></div>
                <div class="col-6"><label class="form-label" for="irn-ack">Acknowledgement no</label><input id="irn-ack" name="irn_ack_no" class="form-control" maxlength="30" value="{{ old('irn_ack_no') }}"></div>
                <div class="col-6"><label class="form-label" for="irn-on">Acknowledged on</label><input id="irn-on" type="date" name="irn_ack_on" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('irn_ack_on') }}"></div>
                <div class="col-12"><label class="form-label" for="irn-qr">Signed QR code text <span class="text-muted-2 fw-normal">(from the e-invoice portal; printed as the QR on the bill)</span></label><textarea id="irn-qr" name="signed_qr" rows="2" class="form-control num" maxlength="8000">{{ old('signed_qr') }}</textarea></div>
                <div class="col-12 text-end"><button class="btn btn-outline-secondary btn-sm" type="submit">Save reference</button></div>
            </form>
        @endcan
    </div>
</div>
