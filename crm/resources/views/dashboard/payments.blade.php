{{-- "Payments to make": the most urgent jobs with something still to pay (vendor bills, LR advances and balances). Needs $paymentsByJob. --}}
@include('partials.responsive-sections')
<div class="card">
    <div class="card-header">
        <h2>Most urgent first</h2>
        <a href="{{ route('payables.by-job') }}" class="btn btn-sm btn-outline-secondary">See all</a>
    </div>
    @if ($paymentsByJob->isEmpty())
        <div class="card-body text-muted-2 d-flex gap-2 align-items-center"><i class="bi bi-check-circle text-success" aria-hidden="true"></i> Nothing to pay.</div>
    @else
        @include('payables._by-job', ['groups' => $paymentsByJob, 'payables' => app(\App\Services\Payables\VendorPayables::class), 'back' => route('dashboard')])
    @endif
</div>
