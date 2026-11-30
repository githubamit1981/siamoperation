{{-- On a draft's print, view and PDF: a "DRAFT" watermark on every page and a note that it is not yet a tax invoice. --}}
@if (! $invoice->isIssued() && $invoice->status !== 'cancelled')
    <div style="position: fixed; top: 38%; left: 0; right: 0; text-align: center; z-index: 1000; pointer-events: none;">
        <span style="display: inline-block; transform: rotate(-30deg); font-family: Arial, sans-serif; font-size: 110pt; font-weight: bold; letter-spacing: 8pt; color: rgba(220, 38, 38, 0.13);">DRAFT</span>
    </div>
    <div style="border: 1.5px solid #dc2626; color: #b91c1c; background: #fef2f2; padding: 5px 8px; margin-bottom: 8px; font-family: Arial, sans-serif; font-size: 9pt; text-align: center;">
        <strong>DRAFT &mdash; not a valid tax invoice.</strong> For checking only. The invoice number is given when it is issued, and the amounts can still change.
    </div>
@endif
{{-- Opened with ?print=1 (the "Print draft" button): the print dialog opens straight away. --}}
@if (empty($pdf) && request()->boolean('print'))
    <script>window.addEventListener('load', function () { window.print(); });</script>
@endif
