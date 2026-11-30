<?php

namespace App\Services\Jobs;

use App\Models\BillingEntity;
use App\Models\FinancialYear;
use App\Models\NumberSequence;

/**
 * The one place a job number is issued: a gapless series per booking entity, financial
 * year, mode and direction, e.g. `SLRE2627/0001` (road export), `SLSI2627/0001` (sea import),
 * `SLRAILE2627/0001` (rail export), `SLAI2627/0001` (air import).
 */
class JobNumbering
{
    /** The letters each mode prints in the job number. */
    public const MODE_CODES = ['road' => 'R', 'sea' => 'S', 'rail' => 'RAIL', 'air' => 'A'];

    /** The letter each direction prints after the mode. */
    public const DIRECTION_CODES = ['export' => 'E', 'import' => 'I', 'domestic' => 'D'];

    public const FORMAT = '{PREFIX}{SEGMENT}{FYC}/{SEQ}';

    public const PADDING = 4;

    public static function next(?BillingEntity $entity, ?FinancialYear $fy, string $shipmentType, string $operationType): string
    {
        return NumberSequence::nextFor(
            'job',
            $entity?->id,
            $fy?->id,
            null,
            [
                'prefix' => self::prefix($entity),
                'segment' => self::segment($operationType, $shipmentType),
                'padding' => self::PADDING,
                'format' => self::FORMAT,
            ]
        );
    }

    public static function prefix(?BillingEntity $entity): string
    {
        return $entity?->short_code === 'SI' ? 'SI' : 'SL';
    }

    /** `RE` for road export, `RAILI` for rail import, and so on. */
    public static function segment(string $operationType, string $shipmentType): string
    {
        return (self::MODE_CODES[$operationType] ?? strtoupper($operationType))
            . (self::DIRECTION_CODES[$shipmentType] ?? strtoupper(substr($shipmentType, 0, 1)));
    }
}
