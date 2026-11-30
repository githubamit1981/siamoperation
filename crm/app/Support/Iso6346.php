<?php

namespace App\Support;

/**
 * The container number standard (ISO 6346): four letters (owner code plus category), six digits and a check digit. The
 * check digit catches most mistyped numbers, which matters because a wrong container number on a bill of lading is a
 * costly amendment.
 */
class Iso6346
{
    public static function normalise(string $number): string
    {
        return strtoupper(preg_replace('/[\s\-]+/', '', $number));
    }

    public static function valid(string $number): bool
    {
        $number = self::normalise($number);

        if (! preg_match('/^[A-Z]{3}[UJZ]\d{7}$/', $number)) {
            return false;
        }

        return self::checkDigit(substr($number, 0, 10)) === (int) $number[10];
    }

    /** The check digit for the first ten characters. */
    public static function checkDigit(string $first10): int
    {
        // Letter values run 10 to 38 skipping the multiples of 11.
        $values = [];
        $value = 10;

        foreach (range('A', 'Z') as $letter) {
            if ($value % 11 === 0) {
                $value++;
            }

            $values[$letter] = $value++;
        }

        $sum = 0;

        for ($i = 0; $i < 10; $i++) {
            $char = $first10[$i];
            $sum += (ctype_alpha($char) ? $values[$char] : (int) $char) * (2 ** $i);
        }

        return ($sum % 11) % 10;
    }
}
