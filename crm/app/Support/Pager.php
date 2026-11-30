<?php

namespace App\Support;

/**
 * Page size for every list. The size comes from `?per_page=` but only from a
 * fixed set, so a URL cannot ask a list to load ten thousand rows.
 */
class Pager
{
    /** The sizes a user may choose between. */
    public const SIZES = [10, 25, 50, 100];

    public static function size(int $default = 25): int
    {
        $asked = request()->integer('per_page');

        return in_array($asked, self::SIZES, true) ? $asked : $default;
    }
}
