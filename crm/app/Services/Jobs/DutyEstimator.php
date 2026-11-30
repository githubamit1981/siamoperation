<?php

namespace App\Services\Jobs;

use App\Models\DutyRate;
use App\Models\Job;
use RuntimeException;

/**
 * An estimate of the customs duty on an import, worked the way the bill of entry is assessed:
 *
 *   assessable value = (invoice value + freight + insurance) x 1.01      (landing charges are 1% of CIF)
 *   BCD              = assessable value x BCD %
 *   SWS              = BCD x SWS %                                       (social welfare surcharge, a share of the BCD)
 *   other duty       = assessable value x cess %
 *   IGST             = (assessable value + BCD + SWS + other) x IGST %
 *
 * It is an estimate to plan cash and to check the assessed figure against; the bill of entry as assessed by customs governs.
 */
class DutyEstimator
{
    /** The rate row for the job's HS code that is valid on the date, the most recently effective first. */
    public function rateFor(Job $job): ?DutyRate
    {
        if (! $job->hsn_sac_code_id) {
            return null;
        }

        $on = ($job->be_date ?? now())->toDateString();

        return DutyRate::query()->where('hsn_sac_code_id', $job->hsn_sac_code_id)->where('is_active', true)
            ->whereDate('effective_from', '<=', $on)->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on))
            ->orderByDesc('effective_from')->first();
    }

    /**
     * @return array{invoice_inr: float, freight_inr: float, insurance_inr: float, landing: float, assessable: float, bcd: float, sws: float, other: float, igst: float, total: float, rate: DutyRate}
     */
    public function estimate(Job $job, float $freightInr = 0.0, float $insuranceInr = 0.0, bool $landing = true): array
    {
        if ($job->shipment_type !== 'import' || $job->isLeg()) {
            throw new RuntimeException('Duty is estimated on the main import job only.');
        }

        $rate = $this->rateFor($job) ?? throw new RuntimeException($job->hsn_sac_code_id
            ? 'No customs duty rate is on file for this job\'s HS code. Add one under Master data > Duty rates.'
            : 'Choose the HS code on the job first: the duty rate depends on it.');

        $invoice = round((float) $job->invoice_value * (float) ($job->exchange_rate ?: 1), 2);

        if ($invoice <= 0) {
            throw new RuntimeException('Enter the invoice value (and its exchange rate) on the job first.');
        }

        $cif = $invoice + $freightInr + $insuranceInr;
        $landingCharge = $landing ? round($cif * 0.01, 2) : 0.0;
        $assessable = round($cif + $landingCharge, 2);
        $bcd = round($assessable * (float) $rate->bcd_percent / 100, 2);
        $sws = round($bcd * (float) $rate->sws_percent / 100, 2);
        $other = round($assessable * (float) $rate->cess_percent / 100, 2);
        $igst = round(($assessable + $bcd + $sws + $other) * (float) $rate->igst_percent / 100, 2);

        return [
            'invoice_inr' => $invoice, 'freight_inr' => round($freightInr, 2), 'insurance_inr' => round($insuranceInr, 2), 'landing' => $landingCharge,
            'assessable' => $assessable, 'bcd' => $bcd, 'sws' => $sws, 'other' => $other, 'igst' => $igst,
            'total' => round($bcd + $sws + $other + $igst, 2), 'rate' => $rate,
        ];
    }
}
