<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Only someone with the module's own `.approve` permission may finalise this record (Customer, Vendor,
 * Consignee or Agent) - anyone else with edit rights can still add or change one, but it is "pending" and
 * kept out of `is_active`, which every picker across the app (job, quotation, invoice, LR, ...) already
 * filters on - approving (MasterDataController / PartyApprovalController) is what switches it on.
 *
 * Deliberately just relations and read helpers here, not a model event: the same four models are also
 * created directly by seeders, imports and tests that know nothing about this and expect `is_active` to be
 * exactly what they passed. Only the Master Data web form enforces the rule, in MasterDataController.
 *
 * @property string $approval_status
 */
trait HasPartyApproval
{
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isApprovalPending(): bool
    {
        return $this->approval_status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->approval_status === 'rejected';
    }
}
