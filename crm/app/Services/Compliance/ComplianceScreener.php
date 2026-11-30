<?php

namespace App\Services\Compliance;

use App\Models\ComplianceException;
use App\Models\ItcHsCode;
use App\Models\Job;
use Illuminate\Support\Collection;

/**
 * Screens a job against the staff-maintained compliance flags (scope F-CMP-02
 * and F-CMP-04, decision D-3 — no external denied-party feed).
 *
 * Every party on the movement plus both countries is resolved, and the cargo
 * is checked against its ITC-HS policy. A `restricted` hit is a warning the
 * user may override with a reason and Admin approval; a `blocked` hit stops
 * the booking outright. Both are written to the exception register.
 */
class ComplianceScreener
{
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_BLOCK = 'block';

    /**
     * @return Collection<int, array{rule_code:string, severity:string, message:string, subject_type:?string, subject_id:?int}>
     */
    public function screen(Job $job): Collection
    {
        $job->loadMissing([
            'customer', 'consignee', 'billingToCustomer', 'transporter', 'agent', 'coloader',
            'cargo.hsnSacCode', 'tradeLane.originCountry', 'tradeLane.destinationCountry',
        ]);

        $findings = collect();

        // Parties: customer, consignee, billing party, transporter, agents.
        $parties = [
            'Customer' => $job->customer,
            'Consignee' => $job->consignee,
            'Billing party' => $job->billingToCustomer,
            'Transporter' => $job->transporter,
            'Destination agent' => $job->agent,
            'Co-loader' => $job->coloader,
        ];

        foreach ($parties as $label => $party) {
            if (! $party || ($party->sanction_status ?? 'clear') === 'clear') {
                continue;
            }

            $findings->push($this->finding(
                'party.' . strtolower(str_replace(' ', '_', $label)),
                $party->sanction_status,
                "{$label} \"{$party->name}\" is flagged as {$party->sanction_status}."
                    . ($party->sanction_note ? " {$party->sanction_note}" : ''),
                $party
            ));
        }

        // Origin and destination countries on the lane.
        $countries = [
            'Origin country' => $job->tradeLane?->originCountry,
            'Destination country' => $job->tradeLane?->destinationCountry,
        ];

        foreach ($countries as $label => $country) {
            if (! $country || $country->sanction_status === 'clear') {
                continue;
            }

            $findings->push($this->finding(
                'country.' . strtolower(str_replace(' ', '_', $label)),
                $country->sanction_status,
                "{$label} {$country->name} is flagged as {$country->sanction_status}."
                    . ($country->sanction_note ? " {$country->sanction_note}" : ''),
                $country
            ));
        }

        // Cargo policy from the ITC-HS classification.
        if ($cargo = $job->cargo) {
            // The cargo's own policy and the ITC-HS list entry covering its HS code both apply; the stricter wins.
            $itc = ItcHsCode::coveringCode($cargo->hsnSacCode?->code, $job->job_date);

            if ($itc && (ItcHsCode::SEVERITY[$itc->policy] ?? 0) > (ItcHsCode::SEVERITY[$cargo->policy] ?? 0)) {
                $cargo->policy = $itc->policy;
                $cargo->policy_note = trim("ITC-HS {$itc->hs_code}: {$itc->description}." . ($itc->policy_note ? " {$itc->policy_note}" : ''));
            }

            if ($cargo->policy === 'prohibited') {
                $findings->push($this->finding(
                    'cargo.prohibited',
                    'blocked',
                    "Cargo \"{$cargo->name}\" is classified prohibited under ITC-HS."
                        . ($cargo->policy_note ? " {$cargo->policy_note}" : ''),
                    $cargo
                ));
            } elseif (in_array($cargo->policy, ['restricted', 'stc'], true)) {
                $findings->push($this->finding(
                    'cargo.' . $cargo->policy,
                    'restricted',
                    "Cargo \"{$cargo->name}\" is {$cargo->policy} under ITC-HS and needs a licence or authorisation."
                        . ($cargo->policy_note ? " {$cargo->policy_note}" : ''),
                    $cargo
                ));
            }

            if ($cargo->is_hazardous) {
                // Naming the standard matters: the same digit means different
                // things under IMDG (sea) and IATA DGR (air).
                $classes = array_filter([
                    $cargo->imdg_class ? "IMDG class {$cargo->imdg_class}" : null,
                    $cargo->iata_dgr_class ? "IATA DGR class {$cargo->iata_dgr_class}" : null,
                ]);

                $findings->push($this->finding(
                    'cargo.hazardous',
                    'restricted',
                    "Cargo \"{$cargo->name}\" is hazardous"
                        . ($classes ? ' (' . implode(', ', $classes) . ')' : '')
                        . ' and needs dangerous-goods documentation.',
                    $cargo
                ));
            }

            if ($cargo->is_dual_use) {
                $findings->push($this->finding(
                    'cargo.dual_use',
                    'restricted',
                    "Cargo \"{$cargo->name}\" is flagged dual-use and may need an export authorisation.",
                    $cargo
                ));
            }
        }

        return $findings;
    }

    public function hasBlocker(Job $job): bool
    {
        return $this->screen($job)->contains(fn ($f) => $f['severity'] === self::SEVERITY_BLOCK);
    }

    /**
     * Writes the findings to the exception register. Overrides carry the reason
     * and the approver, which is what makes the gate auditable.
     */
    public function record(Job $job, Collection $findings, ?string $overrideReason = null, ?int $approvedBy = null): void
    {
        foreach ($findings as $finding) {
            $exception = ComplianceException::firstOrNew([
                'job_id' => $job->id,
                'rule_code' => $finding['rule_code'],
            ]);

            $exception->fill([
                'subject_type' => $finding['subject_type'],
                'subject_id' => $finding['subject_id'],
                'severity' => $finding['severity'],
                'message' => $finding['message'],
            ]);

            // Screening again only refreshes the finding. An override already on record stays until someone changes it.
            if ($overrideReason !== null) {
                $exception->fill([
                    'was_overridden' => true,
                    'override_reason' => $overrideReason,
                    'approved_by' => $approvedBy,
                    'approved_at' => now(),
                ]);
            } elseif (! $exception->exists) {
                $exception->fill(['was_overridden' => false]);
            }

            $exception->save();
        }
    }

    private function finding(string $ruleCode, string $status, string $message, $subject = null): array
    {
        return [
            'rule_code' => $ruleCode,
            'severity' => $status === 'blocked' ? self::SEVERITY_BLOCK : self::SEVERITY_WARNING,
            'message' => $message,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
        ];
    }
}
