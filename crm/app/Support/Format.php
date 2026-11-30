<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class Format
{
    /**
     * A date-and-time in the signed-in user's own timezone (Asia/Kolkata when nobody is signed in).
     * The database keeps UTC; only values that carry a time are converted, never plain dates.
     */
    public static function dt(mixed $value, string $format = 'd M Y, H:i'): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $moment = $value instanceof \Carbon\CarbonInterface ? $value->copy() : \Illuminate\Support\Carbon::parse($value);
        $zone = auth()->user()?->timezone ?: 'Asia/Kolkata';

        try {
            return $moment->setTimezone($zone)->format($format);
        } catch (\Throwable) {
            return $moment->format($format);
        }
    }

    /**
     * Indian digit grouping (lakh / crore): 1234567.5 becomes 12,34,567.50.
     * Finance staff read totals faster in the grouping they already use.
     */
    public static function money(float|int|string|null $value, int $decimals = 2): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        $value = (float) $value;
        $negative = $value < 0;
        $value = abs($value);

        $formatted = number_format($value, $decimals, '.', '');
        [$whole, $fraction] = array_pad(explode('.', $formatted), 2, '');

        if (strlen($whole) > 3) {
            $last3 = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $whole = $rest . ',' . $last3;
        }

        $result = $decimals > 0 ? "{$whole}.{$fraction}" : $whole;

        return $negative ? "({$result})" : $result;
    }

    /** Compact money for KPI tiles: 1.25 Cr, 12.4 L, 8,500. */
    public static function compactMoney(float|int|null $value): string
    {
        $value = (float) ($value ?? 0);
        $negative = $value < 0;
        $abs = abs($value);

        $result = match (true) {
            $abs >= 10000000 => round($abs / 10000000, 2) . ' Cr',
            $abs >= 100000 => round($abs / 100000, 2) . ' L',
            default => self::money($abs, 0),
        };

        return ($negative ? '-' : '') . $result;
    }

    public static function date(Carbon|string|null $value, string $format = 'd M Y'): string
    {
        if (! $value) {
            return '—';
        }

        return ($value instanceof Carbon ? $value : Carbon::parse($value))->format($format);
    }

    /** Bootstrap-ish tone for a job or vehicle status, used by the badge helper. */
    public static function statusTone(?string $status): string
    {
        return match ($status) {
            'draft', 'planned', 'blank' => 'grey',
            'confirmed', 'placed', 'issued', 'sent' => 'blue',
            'in_transit', 'loaded', 'under_clearance', 'submitted' => 'amber',
            'at_border', 'docs_pending', 'billing_pending', 'part_paid' => 'purple',
            'delivered', 'billed', 'approved', 'paid', 'closed', 'used' => 'green',
            'cancelled', 'rejected', 'expired' => 'red',
            default => 'grey',
        };
    }
}
