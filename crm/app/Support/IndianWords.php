<?php

namespace App\Support;

/**
 * An amount in words the Indian way, as printed on a bill: "INR Two Lakh Thirty Seven Thousand Four Hundred Sixteen Only".
 * Grouped in crore, lakh, thousand and hundred; paise are added when there are any.
 */
class IndianWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
        'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function rupees(float $amount, string $currency = 'INR'): string
    {
        $amount = round(abs($amount), 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);

        $words = $rupees > 0 ? self::number($rupees) : 'Zero';
        $words .= $paise > 0 ? ' and ' . self::number($paise) . ' Paise' : '';

        return trim($currency . ' ' . $words . ' Only');
    }

    public static function number(int $n): string
    {
        $parts = [];

        foreach ([10000000 => 'Crore', 100000 => 'Lakh', 1000 => 'Thousand', 100 => 'Hundred'] as $size => $name) {
            if ($n >= $size) {
                // Above a thousand crore the crore count itself is spelt out in groups ("One Thousand Crore").
                $parts[] = ($size === 10000000 ? self::number(intdiv($n, $size)) : self::belowHundred(intdiv($n, $size))) . ' ' . $name;
                $n %= $size;
            }
        }

        if ($n > 0) {
            $parts[] = self::belowHundred($n);
        }

        return implode(' ', $parts);
    }

    private static function belowHundred(int $n): string
    {
        return $n < 20 ? self::ONES[$n] : trim(self::TENS[intdiv($n, 10)] . ' ' . self::ONES[$n % 10]);
    }
}
