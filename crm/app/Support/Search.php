<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\Vendor;
use Illuminate\Support\Collection;

/**
 * Searches that stay fast on millions of rows. Document and vehicle numbers match from the start ("SLRE2627/00"
 * finds SLRE2627/0012), which an index can answer; a bare running number ("12") finds job 0012 of every series.
 * Party names match anywhere, but only in the customer and vendor tables, which stay small, and the matching ids then
 * filter the big table through its index.
 */
class Search
{
    /** How many matching ids one search term may bring back from a big table. */
    public const CAP = 2000;

    /** A LIKE pattern that matches from the start, with the user's own % and _ taken literally. */
    public static function prefix(string $term): string
    {
        return addcslashes(trim($term), '\\%_') . '%';
    }

    /** A LIKE pattern that matches anywhere: only for the small master tables. */
    public static function contains(string $term): string
    {
        return '%' . addcslashes(trim($term), '\\%_') . '%';
    }

    /** Jobs whose number, SB or BE number starts with the term, whose running number is the term, or with a unit numbered so. */
    public static function jobIds(string $term): Collection
    {
        $like = self::prefix($term);
        $ids = Job::query()->where(fn ($q) => $q->where('job_no', 'like', $like)->orWhere('sb_no', 'like', $like)->orWhere('be_no', 'like', $like)
            ->when(ctype_digit(trim($term)) && strlen(trim($term)) <= 6, fn ($w) => $w->orWhere('job_seq', (int) trim($term))))
            ->limit(self::CAP)->pluck('id');

        return $ids->merge(self::vehicleJobIds($term))->unique()->values();
    }

    /** Jobs with a truck, container or wagon whose number starts with the term. */
    public static function vehicleJobIds(string $term): Collection
    {
        return JobVehicle::query()->where('vehicle_no', 'like', self::prefix($term))->limit(self::CAP)->pluck('job_id')->unique()->values();
    }

    /** Jobs whose number starts with the term (for lists of things that belong to a job). */
    public static function jobNoIds(string $term): Collection
    {
        $like = self::prefix($term);

        return Job::query()->where(fn ($q) => $q->where('job_no', 'like', $like)
            ->when(ctype_digit(trim($term)) && strlen(trim($term)) <= 6, fn ($w) => $w->orWhere('job_seq', (int) trim($term))))
            ->limit(self::CAP)->pluck('id');
    }

    public static function customerIds(string $term): Collection
    {
        return Customer::query()->where('name', 'like', self::contains($term))->limit(self::CAP)->pluck('id');
    }

    public static function vendorIds(string $term): Collection
    {
        return Vendor::query()->where('name', 'like', self::contains($term))->limit(self::CAP)->pluck('id');
    }
}
