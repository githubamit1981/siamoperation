<?php

namespace App\Services\Billing;

use App\Models\DocumentType;
use App\Models\Job;
use App\Services\Jobs\JobChecklist;

/**
 * SOP Part 3: the five originals that must be in hand before a job can be
 * billed — Receiving Challan, Cargo Manifest, Kalitala parking slip, CWC
 * parking slip and the transporter's bill.
 *
 * Which documents gate billing is data, not code: any document type flagged
 * `required_for_billing` is checked, so the list can change without a release.
 */
class BillingGate
{
    /** @return array{passed: bool, received: array, missing: array} */
    public function check(Job $job): array
    {
        // A Kalitala slip means nothing on a domestic move, so each document says which shipment types it applies to.
        $applies = match ($job->shipment_type) {
            'domestic' => 'applies_domestic',
            'import' => 'applies_import',
            default => 'applies_export',
        };

        $flagged = DocumentType::where('required_for_billing', true)
            ->where($applies, true)
            ->where('is_active', true)
            ->get();

        // Documents the job's own checklist marks as blocking billing count too.
        $required = $flagged->merge(app(JobChecklist::class)->blockingTypes($job))->unique('id')->sortBy('name')->values();

        $job->loadMissing(['documentSubmissions', 'documents']);

        $received = [];
        $missing = [];

        foreach ($required as $type) {
            $hasSubmission = $job->documentSubmissions
                ->where('document_type_id', $type->id)
                ->whereIn('state', ['received', 'sent', 'acknowledged'])
                ->isNotEmpty();

            $hasUpload = $job->documents
                ->where('document_type_id', $type->id)
                ->where('is_original_received', true)
                ->isNotEmpty();

            ($hasSubmission || $hasUpload)
                ? $received[] = $type
                : $missing[] = $type;
        }

        return [
            'passed' => $missing === [],
            'received' => $received,
            'missing' => $missing,
        ];
    }

    public function passes(Job $job): bool
    {
        return $this->check($job)['passed'];
    }

    /** One-line reason a job cannot be billed, for flash messages. */
    public function blockReason(Job $job): ?string
    {
        $result = $this->check($job);

        if ($result['passed']) {
            return null;
        }

        $names = collect($result['missing'])->pluck('name')->join(', ', ' and ');

        return "Billing is blocked until these originals are marked received: {$names}.";
    }
}
