<?php

namespace App\Support;

use App\Models\Job;

/**
 * Air freight is charged on the greater of the actual (gross) weight and the volumetric weight, so a light, bulky consignment
 * pays for the space it takes. IATA volumetric weight: 6,000 cubic centimetres per kilogram, that is 166.67 kg per cubic metre.
 * The result is rounded up to the next half kilogram.
 */
class ChargeableWeight
{
    public const KG_PER_CBM = 166.67;

    /** @return array{gross_kg: float, volumetric_kg: float, chargeable_kg: float, basis: string}|null null when the job has neither a weight nor a volume */
    public static function for(Job $job): ?array
    {
        $gross = (float) $job->gross_weight * ($job->weight_type === 'MTS' ? 1000 : 1);
        $volumetric = round((float) $job->volume * self::KG_PER_CBM, 2);

        if ($gross <= 0 && $volumetric <= 0) {
            return null;
        }

        return [
            'gross_kg' => round($gross, 2),
            'volumetric_kg' => $volumetric,
            'chargeable_kg' => self::roundUpToHalf(max($gross, $volumetric)),
            'basis' => $volumetric > $gross ? 'volumetric' : 'gross',
        ];
    }

    public static function roundUpToHalf(float $kg): float
    {
        return ceil(round($kg, 4) * 2) / 2;
    }
}
