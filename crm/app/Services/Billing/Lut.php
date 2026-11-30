<?php

namespace App\Services\Billing;

use App\Models\BillingEntity;
use Illuminate\Support\Carbon;

/** The Letter of Undertaking that lets an exporter invoice without IGST. It has to be renewed every financial year. */
class Lut
{
    /** none | not_started | valid | expiring | expired */
    public function status(BillingEntity $entity, ?Carbon $on = null, int $warnDays = 30): string
    {
        $on = ($on ?? today())->copy()->startOfDay();

        if (blank($entity->lut_no)) {
            return 'none';
        }

        if ($entity->lut_valid_from && $on->lt($entity->lut_valid_from)) {
            return 'not_started';
        }

        if ($entity->lut_valid_to && $on->gt($entity->lut_valid_to)) {
            return 'expired';
        }

        return $entity->lut_valid_to && $on->diffInDays($entity->lut_valid_to, false) <= $warnDays ? 'expiring' : 'valid';
    }

    /** True when the entity holds a LUT that covers the date. */
    public function covers(BillingEntity $entity, ?Carbon $on = null): bool
    {
        return in_array($this->status($entity, $on), ['valid', 'expiring'], true);
    }

    /** Why an invoice under LUT should not be raised on this date, or null. An entity with no LUT recorded is not blocked (the company-wide setting still applies). */
    public function problem(BillingEntity $entity, ?Carbon $on = null): ?string
    {
        return match ($this->status($entity, $on)) {
            'expired' => "The Letter of Undertaking {$entity->lut_no} of {$entity->name} expired on " . $entity->lut_valid_to->format('d-m-Y') . '. Renew it under Master data > Company entities, or raise the invoice with IGST.',
            'not_started' => "The Letter of Undertaking {$entity->lut_no} of {$entity->name} is valid only from " . $entity->lut_valid_from->format('d-m-Y') . '.',
            default => null,
        };
    }

    /** @return array{expired: int, expiring: int} company entities whose LUT has run out, or will within the warning days */
    public function alerts(int $warnDays = 30): array
    {
        $counts = ['expired' => 0, 'expiring' => 0];

        foreach (BillingEntity::where('is_active', true)->whereNotNull('lut_no')->get() as $entity) {
            $status = $this->status($entity, null, $warnDays);

            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        return $counts;
    }
}
