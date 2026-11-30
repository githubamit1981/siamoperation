<?php

namespace App\Services\Jobs;

use App\Models\LrRegister;
use App\Models\QuotationLine;
use Illuminate\Support\Collection;

/**
 * What the customer was quoted for one road truck: the job's quotation freight lines (charge head TRANS, the head the
 * truck's trip freight is booked under) for that kind of truck, per vehicle or per MT. This is the sell the job's Cost
 * and Sell tab starts from, and the same figure the cost sheet bills, so a truck's margin reads the same in both places.
 */
class QuotedSell
{
    /**
     * @return array{quotation_no: string, label: string, sell: ?float, rate_per_mt: ?float, needs_weight: bool}|null
     *                                                                                                                null when the job has no quotation freight line that fits this truck
     */
    public static function for(LrRegister $lr): ?array
    {
        $lr->loadMissing(['job.quotation.lines.chargeHead', 'job.quotation.lines.vehicleType', 'jobVehicle']);
        $quotation = $lr->job?->quotation;

        if (! $quotation) {
            return null;
        }

        $lines = self::linesFor($quotation->lines, $lr->jobVehicle?->vehicle_type_id);

        if ($lines->isEmpty()) {
            return null;
        }

        $perVehicle = (float) $lines->where('basis', 'per_vehicle')->sum('rate');
        $perMt = (float) $lines->where('basis', 'per_mt')->sum('rate');
        $qty = $lr->quantityMt();
        $needsWeight = $perMt > 0 && ! $qty;

        $sell = $needsWeight ? null : round($perVehicle + $perMt * (float) $qty, 2);

        return [
            'quotation_no' => $quotation->quotation_no,
            'label' => $lines->map(fn (QuotationLine $line) => '₹ ' . number_format((float) $line->rate, 2)
                . ($line->basis === 'per_mt' ? ' per MT' : ' per vehicle')
                . ($line->vehicleType ? " ({$line->vehicleType->name})" : ''))->implode(' + '),
            'sell' => $sell,
            // The Cost and Sell tab keeps the customer's rate per MT, so a per-vehicle rate is spread over the truck's weight.
            'rate_per_mt' => $sell !== null && $qty ? round($sell / $qty, 2) : null,
            'needs_weight' => $needsWeight,
        ];
    }

    /**
     * The sell to show for a truck: the rate entered on its Cost and Sell page, or else the quoted one. A rate per MT that
     * only restates the quotation (a per-vehicle rate spread over the weight) gives back the quotation's exact figure.
     */
    public static function sellOf(LrRegister $lr): ?float
    {
        $quoted = self::for($lr);
        $qty = $lr->quantityMt();

        if ($lr->bid_rate_per_mt !== null && $qty) {
            return $quoted && $quoted['rate_per_mt'] !== null && abs((float) $lr->bid_rate_per_mt - $quoted['rate_per_mt']) < 0.005
                ? $quoted['sell']
                : round((float) $lr->bid_rate_per_mt * $qty, 2);
        }

        return $quoted['sell'] ?? null;
    }

    /**
     * The freight lines that price this truck: those quoted for its kind; else those quoted for no kind in particular;
     * else, for a truck of no recorded kind, the lines of the quotation's only kind.
     *
     * @param  Collection<int, QuotationLine>  $lines
     * @return Collection<int, QuotationLine>
     */
    private static function linesFor(Collection $lines, ?int $vehicleTypeId): Collection
    {
        $freight = $lines->filter(fn (QuotationLine $line) => $line->chargeHead?->code === 'TRANS' && in_array($line->basis, ['per_vehicle', 'per_mt'], true));

        if ($vehicleTypeId && ($own = $freight->where('vehicle_type_id', $vehicleTypeId))->isNotEmpty()) {
            return $own;
        }

        if (($general = $freight->whereNull('vehicle_type_id'))->isNotEmpty()) {
            return $general;
        }

        $kinds = $freight->pluck('vehicle_type_id')->unique();

        return ! $vehicleTypeId && $kinds->count() === 1 ? $freight : collect();
    }
}
