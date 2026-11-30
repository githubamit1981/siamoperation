<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Small SQL fragments that differ between MySQL / MariaDB (the site) and SQLite (the tests). */
class Sql
{
    /** Whole days from $from to $to (negative when $to is earlier). Both are column names or placeholders. */
    public static function daysBetween(string $from, string $to): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "CAST(julianday({$to}) - julianday({$from}) AS INTEGER)"
            : "DATEDIFF({$to}, {$from})";
    }

    /** The year and month of a date column, as YYYY-MM. */
    public static function yearMonth(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$column})" : "DATE_FORMAT({$column}, '%Y-%m')";
    }
}
