<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\Licence;
use RuntimeException;

/** Tracking what a duty-exemption licence has been used for: jobs linked to it, imports against its limit, exports against its obligation. */
class Licences
{
    /** closed | expired | expiring | active */
    public function status(Licence $licence, int $warnDays = 60): string
    {
        if ($licence->is_closed) {
            return 'closed';
        }

        if ($licence->valid_to && $licence->valid_to->lt(today())) {
            return 'expired';
        }

        return $licence->valid_to && today()->diffInDays($licence->valid_to, false) <= $warnDays ? 'expiring' : 'active';
    }

    /** @return array{imports_inr: float, exports_inr: float, import_remaining: ?float, export_remaining: ?float, export_percent: ?float} */
    public function utilisation(Licence $licence): array
    {
        $value = fn (string $type) => round((float) $licence->jobs()->where('shipment_type', $type)->whereNotIn('status', ['cancelled'])->get()
            ->sum(fn (Job $j) => (float) $j->invoice_value * (float) ($j->exchange_rate ?: 1)), 2);

        $imports = $value('import');
        $exports = $value('export');

        return [
            'imports_inr' => $imports,
            'exports_inr' => $exports,
            'import_remaining' => $licence->import_limit_inr !== null ? round((float) $licence->import_limit_inr - $imports, 2) : null,
            'export_remaining' => $licence->export_obligation_inr !== null ? round((float) $licence->export_obligation_inr - $exports, 2) : null,
            'export_percent' => (float) $licence->export_obligation_inr > 0 ? round($exports / (float) $licence->export_obligation_inr * 100, 1) : null,
        ];
    }

    public function attach(Licence $licence, Job $job): void
    {
        if ($job->isLeg()) {
            throw new RuntimeException('Link the licence to the main job, not to one of its legs.');
        }

        if (! in_array($job->shipment_type, ['import', 'export'], true)) {
            throw new RuntimeException('A licence is used by import and export jobs only.');
        }

        if ($licence->is_closed) {
            throw new RuntimeException("Licence {$licence->licence_no} is closed.");
        }

        if ($job->customer_id !== $licence->customer_id) {
            throw new RuntimeException("Licence {$licence->licence_no} belongs to {$licence->customer?->name}; this job is for {$job->customer?->name}.");
        }

        $job->update(['licence_id' => $licence->id]);
    }

    /** @return array{expired: int, expiring: int, over_limit: int} open licences past or near their date, or with more imported than the limit allows */
    public function alerts(int $warnDays = 60): array
    {
        $counts = ['expired' => 0, 'expiring' => 0, 'over_limit' => 0];

        foreach (Licence::where('is_closed', false)->get() as $licence) {
            $status = $this->status($licence, $warnDays);

            if (isset($counts[$status])) {
                $counts[$status]++;
            }

            if (($this->utilisation($licence)['import_remaining'] ?? 0) < 0) {
                $counts['over_limit']++;
            }
        }

        return $counts;
    }
}
