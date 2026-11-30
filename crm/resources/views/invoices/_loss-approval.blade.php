{{-- Billing a loss-making job: where it stands and what can be done. Shown wherever a tax invoice is raised or issued.
     Expects $job; $loss may be passed in, otherwise it is worked out here. --}}
@php
    $loss ??= app(\App\Services\Billing\LossApproval::class)->state($job);
    $isAdmin = auth()->user()?->isAdmin();
@endphp
@if ($loss['needed'])
    @if (! $loss['blocked'])
        <div class="alert alert-success d-flex gap-2 align-items-start py-2" style="font-size: .88rem;">
            <i class="bi bi-shield-check mt-1"></i>
            <div>
                <strong>Billing at a loss approved</strong> by {{ $loss['approved']->decider?->name ?? 'Admin' }} on @shortdate($loss['approved']->decided_at)
                (margin ₹ @money($loss['approved']->margin_inr)): “{{ $loss['approved']->decision_note }}”.
                If the loss grows beyond this, Admin must approve again.
            </div>
        </div>
    @else
        <div class="alert alert-danger" id="loss-approval">
            <div class="d-flex gap-2 align-items-start">
                <i class="bi bi-exclamation-octagon mt-1"></i>
                <div class="flex-grow-1">
                    <strong>Negative margin: Admin approval needed to bill.</strong>
                    Revenue ₹ @money($loss['revenue']) − cost ₹ @money($loss['cost']) = <strong>₹ @money($loss['margin'])</strong>
                    @if ($loss['percent'] !== null) ({{ $loss['percent'] }}%) @endif.
                    A tax invoice cannot be raised or issued until Admin approves. A proforma can still be made.

                    @if ($loss['lapsed'])
                        <div class="mt-1">Approved earlier by {{ $loss['lapsed']->decider?->name ?? 'Admin' }} at a margin of ₹ @money($loss['lapsed']->margin_inr), but the loss has grown since.</div>
                    @endif
                    @if ($loss['rejected'])
                        <div class="mt-1"><strong>Rejected</strong> by {{ $loss['rejected']->decider?->name ?? 'Admin' }} on @shortdate($loss['rejected']->decided_at): “{{ $loss['rejected']->decision_note }}”</div>
                    @endif
                    @if ($loss['pending'])
                        <div class="mt-1"><i class="bi bi-hourglass-split me-1"></i><strong>Waiting for Admin.</strong>
                            Asked by {{ $loss['pending']->requester?->name ?? '—' }} on @shortdate($loss['pending']->created_at): “{{ $loss['pending']->request_note }}”</div>
                    @endif
                </div>
            </div>

            @if ($isAdmin)
                <form method="POST" action="{{ route('billing-approvals.decide', $job) }}" class="row g-2 align-items-end mt-2 no-print">
                    @csrf
                    <div class="col-12 col-md-8">
                        <label class="form-label" for="loss-note">Your note (why it is billed at a loss, or why not)</label>
                        <input id="loss-note" type="text" name="note" maxlength="500" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-6 col-md-2 d-grid">
                        <button type="submit" name="decision" value="approve" class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i> Approve</button>
                    </div>
                    <div class="col-6 col-md-2 d-grid">
                        <button type="submit" name="decision" value="reject" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1"></i> Reject</button>
                    </div>
                </form>
            @elseif (! $loss['pending'])
                @can('invoices.create')
                    <form method="POST" action="{{ route('billing-approvals.request', $job) }}" class="row g-2 align-items-end mt-2 no-print">
                        @csrf
                        <div class="col-12 col-md-9">
                            <label class="form-label" for="loss-reason">Reason to bill at a loss</label>
                            <input id="loss-reason" type="text" name="note" maxlength="500" class="form-control form-control-sm" required
                                   placeholder="e.g. Extra detention not recoverable from the customer; rate agreed by management">
                        </div>
                        <div class="col-12 col-md-3 d-grid">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-send me-1"></i> Ask Admin to approve</button>
                        </div>
                    </form>
                @endcan
            @endif
        </div>
    @endif
@endif
