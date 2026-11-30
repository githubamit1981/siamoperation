<?php

namespace App\Services\Quotations;

use App\Models\BillingEntity;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\Quotation;
use App\Models\QuotationStatusHistory;
use App\Models\TradeLane;
use App\Services\Jobs\JobNumbering;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class QuotationService
{
    /**
     * Revising a quotation never edits the sent version. A new row is created
     * carrying the next version number, and the old one is kept so the history
     * of what the customer was actually shown survives.
     */
    public function revise(Quotation $quotation, ?int $userId = null): Quotation
    {
        return DB::transaction(function () use ($quotation, $userId) {
            $root = $quotation->parent_quotation_id ?? $quotation->id;

            $nextVersion = Quotation::where('id', $root)
                ->orWhere('parent_quotation_id', $root)
                ->max('version') + 1;

            $revision = $quotation->replicate([
                'sent_at', 'viewed_at', 'decided_at', 'rejection_reason',
            ])->unsetRelations();

            // The revision keeps the original number with a revision suffix, so
            // the lineage stays readable and the unique index still holds.
            $baseNumber = preg_replace('#/R\d+$#', '', $quotation->quotation_no);

            $revision->fill([
                'quotation_no' => "{$baseNumber}/R{$nextVersion}",
                'parent_quotation_id' => $root,
                'version' => $nextVersion,
                'status' => 'draft',
                'created_by' => $userId,
            ]);

            $revision->save();

            foreach ($quotation->lines as $line) {
                $copy = $line->replicate();
                $copy->quotation_id = $revision->id;
                $copy->save();
            }

            $this->recordStatus($revision, null, 'draft', "Revision {$nextVersion} of {$quotation->quotation_no}", $userId);

            // The version being replaced is retired so it cannot also be acted on.
            if (in_array($quotation->status, ['draft', 'sent'], true)) {
                $this->transition($quotation, 'expired', 'Superseded by a later revision', $userId);
            }

            return $revision;
        });
    }

    /** Moves a quotation through its lifecycle, keeping the reason on record. */
    public function transition(Quotation $quotation, string $to, ?string $reason = null, ?int $userId = null): Quotation
    {
        $allowed = [
            'draft' => ['sent', 'expired'],
            'sent' => ['approved', 'rejected', 'expired'],
            'approved' => ['converted', 'expired'],
            'rejected' => ['sent'],
            'expired' => ['draft'],
            'converted' => [],
        ];

        $from = $quotation->status;

        if (! in_array($to, $allowed[$from] ?? [], true)) {
            throw new RuntimeException("A quotation cannot move from {$from} to {$to}.");
        }

        return DB::transaction(function () use ($quotation, $from, $to, $reason, $userId) {
            $quotation->update([
                'status' => $to,
                'sent_at' => $to === 'sent' ? now() : $quotation->sent_at,
                'decided_at' => in_array($to, ['approved', 'rejected'], true) ? now() : $quotation->decided_at,
                'rejection_reason' => $to === 'rejected' ? $reason : $quotation->rejection_reason,
            ]);

            $this->recordStatus($quotation, $from, $to, $reason, $userId);

            return $quotation;
        });
    }

    /**
     * Turns an approved quotation into a job, carrying the agreed rates across
     * so nothing is re-keyed (F-QT-05). The quotation's charge lines are held
     * on the job through the link, and picked up again when the cost sheet is
     * built, which is where they become revenue.
     */
    public function convertToJob(Quotation $quotation, array $overrides, int $userId): Job
    {
        if (! $quotation->canConvertToJob()) {
            throw new RuntimeException('Only an approved customer quotation can be converted into a job.');
        }

        return DB::transaction(function () use ($quotation, $overrides, $userId) {
            $entity = $quotation->billing_entity_id;
            $lane = $quotation->tradeLane ?? TradeLane::find($quotation->trade_lane_id);

            $jobNo = JobNumbering::next(
                BillingEntity::find($entity),
                FinancialYear::find($overrides['financial_year_id'] ?? $quotation->financial_year_id),
                $quotation->shipment_type,
                $quotation->operation_type
            );

            $job = Job::create(array_merge([
                'job_no' => $jobNo,
                'job_date' => now()->toDateString(),
                'financial_year_id' => $quotation->financial_year_id,
                'billing_entity_id' => $entity,
                'quotation_id' => $quotation->id,
                'shipment_type' => $quotation->shipment_type,
                'operation_type' => $quotation->operation_type,
                'customer_id' => $quotation->customer_id,
                'billing_to_customer_id' => $quotation->customer_id,
                'trade_lane_id' => $quotation->trade_lane_id,
                'milestone_template_id' => $lane?->milestone_template_id,
                'incoterm_id' => $lane?->default_incoterm_id,
                'cargo_id' => $quotation->cargo_id,
                'transporter_id' => $quotation->direction === 'purchase' ? $quotation->vendor_id : null,
                'currency_id' => $quotation->currency_id,
                'exchange_rate' => $quotation->exchange_rate,
                'weight_type' => 'MTS',
                'status' => 'confirmed',
                'created_by' => $userId,
            ], array_filter($overrides, fn ($v) => $v !== null && $v !== '')));

            JobStatusHistory::create([
                'job_id' => $job->id,
                'to_status' => 'confirmed',
                'reason' => "Converted from quotation {$quotation->quotation_no}",
                'changed_by' => $userId,
            ]);

            $this->transition($quotation, 'converted', "Converted to job {$job->job_no}", $userId);

            return $job;
        });
    }

    /** Totals are derived from the lines, never typed. */
    public function recalculate(Quotation $quotation): Quotation
    {
        $quotation->loadMissing('lines');

        $subtotal = (float) $quotation->lines->sum('amount');

        $quotation->update([
            'subtotal' => round($subtotal, 4),
            'tax_total' => 0,
            'grand_total' => round($subtotal, 4),
        ]);

        return $quotation;
    }

    /** Marks quotations past their validity date so stale prices cannot be accepted. */
    public function expireOverdue(): int
    {
        $overdue = Quotation::whereIn('status', ['draft', 'sent'])
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', now()->toDateString())
            ->get();

        foreach ($overdue as $quotation) {
            $this->transition($quotation, 'expired', 'Validity date passed');
        }

        return $overdue->count();
    }

    private function recordStatus(Quotation $quotation, ?string $from, string $to, ?string $reason, ?int $userId): void
    {
        QuotationStatusHistory::create([
            'quotation_id' => $quotation->id,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'changed_by' => $userId,
        ]);
    }
}
