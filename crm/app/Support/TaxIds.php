<?php

namespace App\Support;

/**
 * Checks Indian tax identifiers by their published structure, so a typo is caught when it is typed rather than when a
 * return is rejected. This proves a number is well formed, not that the taxpayer exists or is active: that still
 * needs the GST portal.
 */
class TaxIds
{
    private const CODE_POINTS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** State codes in use: 01-38 plus 97 (other territory) and 99 (centre jurisdiction). */
    private const STATE_CODES = [97, 99];

    public static function isGstin(?string $value): bool
    {
        $gstin = strtoupper(trim((string) $value));

        if (! preg_match('/^(\d{2})([A-Z]{5}\d{4}[A-Z])([1-9A-Z])Z([0-9A-Z])$/', $gstin, $m)) {
            return false;
        }

        $state = (int) $m[1];

        if (($state < 1 || $state > 38) && ! in_array($state, self::STATE_CODES, true)) {
            return false;
        }

        return self::checkDigit(substr($gstin, 0, 14)) === $m[4];
    }

    /** The MSME category written on a Udyam certificate. */
    public const MSME_CATEGORIES = ['micro' => 'Micro', 'small' => 'Small', 'medium' => 'Medium'];

    /** A Udyam registration number: UDYAM, the state letters, the district number and seven digits, e.g. UDYAM-WB-10-0039729. */
    public static function isUdyam(?string $value): bool
    {
        return (bool) preg_match('/^UDYAM-[A-Z]{2}-\d{2}-\d{7}$/', self::normaliseUdyam($value));
    }

    /** Upper case, spaces taken out, and the dashes put back where they were typed as spaces or left out. */
    public static function normaliseUdyam(?string $value): string
    {
        $plain = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $value));

        return preg_match('/^UDYAM([A-Z]{2})(\d{2})(\d{7})$/', $plain, $m) ? "UDYAM-{$m[1]}-{$m[2]}-{$m[3]}" : strtoupper(trim((string) $value));
    }

    public static function isPan(?string $value): bool
    {
        return (bool) preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', strtoupper(trim((string) $value)));
    }

    /** The GSTIN's last character: a base-36 weighted checksum of the first fourteen. */
    public static function checkDigit(string $first14): string
    {
        $sum = 0;

        foreach (str_split($first14) as $i => $char) {
            $value = strpos(self::CODE_POINTS, $char) * ($i % 2 === 0 ? 1 : 2);
            $sum += intdiv($value, 36) + $value % 36;
        }

        return self::CODE_POINTS[(36 - $sum % 36) % 36];
    }
}
