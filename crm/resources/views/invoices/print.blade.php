{{-- Every printed, downloaded, emailed and portal copy of an invoice comes through here: a bill with a bill type uses the
     client's own layout (invoices.bill); an invoice made before bill types keeps the layout it was issued in. --}}
@include($invoice->invoice_category_id ? 'invoices.bill' : 'invoices.print-classic')
