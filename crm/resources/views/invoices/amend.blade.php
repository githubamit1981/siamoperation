@extends('layouts.app')

@section('title', 'Edit invoice ' . $invoice->invoice_no)

@section('content')
    <div class="page-head">
        <div>
            <h1 class="num">Edit invoice {{ $invoice->invoice_no }}</h1>
            <p>{{ $invoice->customer?->name }} @if ($invoice->job) &middot; {{ $invoice->job->job_no }} @endif &middot; issued @shortdate($invoice->invoice_date)</p>
        </div>
        <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Back to the invoice</a>
    </div>

    <div class="alert alert-warning d-flex gap-2 align-items-start">
        <i class="bi bi-exclamation-triangle mt-1" aria-hidden="true"></i>
        <div style="font-size: .9rem;">
            <strong>This invoice is already issued.</strong> The number stays {{ $invoice->invoice_no }}. You can change quantities, rates and
            descriptions, and move the date within {{ $invoice->invoice_date->format('M Y') }}. Tax is worked out again at the rates it was issued with.
            The invoice as it is now is kept under <strong>Edit history</strong>.
            @if ($invoice->emailed_at) <br>It was emailed to the customer on @shortdate($invoice->emailed_at): send them the corrected one. @endif
        </div>
    </div>

    <form method="POST" action="{{ route('invoices.amend.update', $invoice) }}" novalidate>
        @csrf @method('PUT')

        <div class="form-section">
            <h6><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Invoice</h6>
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="invoice_date">Invoice date <span class="text-danger">*</span></label>
                    <input id="invoice_date" type="date" name="invoice_date" value="{{ old('invoice_date', $invoice->invoice_date->toDateString()) }}"
                           min="{{ $invoice->invoice_date->copy()->startOfMonth()->toDateString() }}" max="{{ $invoice->invoice_date->copy()->endOfMonth()->toDateString() }}"
                           class="form-control @error('invoice_date') is-invalid @enderror" required>
                    <div class="form-text">Within {{ $invoice->invoice_date->format('M Y') }} only.</div>
                </div>
                <div class="col-12 col-md-9">
                    <label class="form-label" for="remarks">Remarks</label>
                    <input id="remarks" type="text" name="remarks" value="{{ old('remarks', $invoice->remarks) }}" maxlength="1000" class="form-control">
                </div>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-list-ul" aria-hidden="true"></i> Lines</h6>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Description</th><th class="text-end" style="width: 9rem;">Quantity</th><th class="text-end" style="width: 11rem;">Rate ₹</th><th class="text-end">Before GST now</th><th class="text-end">GST %</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($invoice->lines as $line)
                            <tr>
                                <td>
                                    <label class="visually-hidden" for="ln-desc-{{ $line->id }}">Description</label>
                                    <input id="ln-desc-{{ $line->id }}" type="text" name="lines[{{ $line->id }}][narration_text]" value="{{ old("lines.{$line->id}.narration_text", $line->narration_text) }}" maxlength="255" class="form-control form-control-sm">
                                    <span class="text-muted-2" style="font-size: .74rem;">{{ $line->chargeHead?->name }}{{ $line->hsn_sac_code ? ' · SAC ' . $line->hsn_sac_code : '' }}</span>
                                </td>
                                <td>
                                    <label class="visually-hidden" for="ln-qty-{{ $line->id }}">Quantity</label>
                                    <input id="ln-qty-{{ $line->id }}" type="number" step="0.0001" min="0.0001" name="lines[{{ $line->id }}][quantity]" value="{{ old("lines.{$line->id}.quantity", rtrim(rtrim(number_format((float) $line->quantity, 4, '.', ''), '0'), '.')) }}" class="form-control form-control-sm text-end" required>
                                </td>
                                <td>
                                    <label class="visually-hidden" for="ln-rate-{{ $line->id }}">Rate</label>
                                    <input id="ln-rate-{{ $line->id }}" type="number" step="0.01" min="0" name="lines[{{ $line->id }}][rate]" value="{{ old("lines.{$line->id}.rate", round((float) $line->rate, 2)) }}" class="form-control form-control-sm text-end" required>
                                </td>
                                <td class="text-end num">₹ @money($line->basic_amount)</td>
                                <td class="text-end num">{{ rtrim(rtrim(number_format((float) $line->cgst_percent + (float) $line->sgst_percent + (float) $line->igst_percent, 2), '0'), '.') }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><th colspan="3">Total now (with GST)</th><th class="text-end num">₹ @money($invoice->grand_total)</th><th></th></tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-chat-left-text" aria-hidden="true"></i> Why is it changed?</h6>
            <label class="form-label" for="reason">Reason <span class="text-danger">*</span></label>
            <input id="reason" type="text" name="reason" value="{{ old('reason') }}" maxlength="500" class="form-control @error('reason') is-invalid @enderror" required
                   placeholder="e.g. Wrong rate for the 32 ft truck; customer confirmed ₹ 3,700 by email">
            @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-check mt-3">
                <input class="form-check-input @error('confirm') is-invalid @enderror" type="checkbox" name="confirm" value="1" id="confirm" @checked(old('confirm'))>
                <label class="form-check-label" for="confirm">I will send the corrected invoice to the customer.</label>
                @error('confirm') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end">
            <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Save the corrected invoice</button>
        </div>
    </form>
@endsection
