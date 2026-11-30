<?php

namespace App\Support;

use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\LrRegister;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a customer may see, decided in one place. Every portal page, download and report reads through here, so
 * nothing internal (transporter freight, advances, TDS, debits, bid rates, costs, margins, vendor bills, internal
 * notes, staff-only documents) can reach a customer by being added to a page by accident: only the fields listed
 * below are ever handed over.
 */
class CustomerView
{
    /** Customer-friendly stages, in order. */
    public const STAGES = [
        'booked' => 'Booked',
        'loading' => 'Loading',
        'in_transit' => 'In transit',
        'at_customs' => 'At customs',
        'delivered' => 'Delivered',
        'invoiced' => 'Invoiced',
        'paid' => 'Paid',
        'cancelled' => 'Cancelled',
    ];

    public const STAGE_TONES = [
        'booked' => 'grey', 'loading' => 'blue', 'in_transit' => 'blue', 'at_customs' => 'amber',
        'delivered' => 'green', 'invoiced' => 'amber', 'paid' => 'green', 'cancelled' => 'red',
    ];

    /** The LR fields a customer may see: the consignment and their own references. Never the transporter money. */
    public const LR_FIELDS = [
        'lr_no', 'lr_date', 'lr_type', 'vehicle_no', 'from_place', 'to_place', 'transhipment_place', 'consignor_name', 'consignee_name',
        'goods_description', 'packages_count', 'actual_weight', 'charged_weight', 'weight_unit', 'eway_bill_no', 'eway_bill_date', 'eway_bill_valid_until',
        'order_no', 'order_date', 'trip_no', 'so_sto_no', 'billing_document_no', 'delivery_number', 'shipment_no',
        'customer_invoice_no', 'customer_invoice_date', 'sb_no', 'sb_date', 'be_no', 'be_date', 'leo_date', 'export_date',
    ];

    /** The stage of a shipment as the customer understands it. */
    public static function stage(Job $job): string
    {
        if ($job->status === 'cancelled') {
            return 'cancelled';
        }

        $invoices = $job->relationLoaded('invoices') ? $job->invoices : $job->invoices()->get();
        $billed = $invoices->whereIn('type', ['tax', 'proforma'])->whereIn('status', ['issued', 'part_paid', 'paid']);

        if ($billed->isNotEmpty()) {
            return $billed->every(fn ($i) => $i->status === 'paid') ? 'paid' : 'invoiced';
        }

        $units = ($job->relationLoaded('vehicles') ? $job->vehicles : $job->vehicles()->get())->where('status', '!=', 'cancelled');

        return match (true) {
            in_array($job->status, ['delivered', 'docs_pending', 'billing_pending', 'billed', 'closed'], true)
                || ($units->isNotEmpty() && $units->every(fn ($u) => $u->status === 'delivered')) => 'delivered',
            $job->status === 'under_clearance' => 'at_customs',
            $job->status === 'in_transit' || $units->contains(fn ($u) => in_array($u->status, ['in_transit', 'at_border', 'delivered'], true)) => 'in_transit',
            $units->contains(fn ($u) => in_array($u->status, ['placed', 'loaded'], true)) => 'loading',
            default => 'booked',
        };
    }

    public static function stageLabel(Job $job): string
    {
        return self::STAGES[self::stage($job)];
    }

    public static function stageTone(Job $job): string
    {
        return self::STAGE_TONES[self::stage($job)];
    }

    /**
     * The steps on a unit's chain whose planned date has passed without being done. A delivered or cancelled unit is
     * never late, and nor is a step with no planned date.
     *
     * @return Collection<int, \App\Models\JobMilestone>
     */
    public static function overdueSteps(JobVehicle $unit, ?Carbon $today = null): Collection
    {
        if (in_array($unit->status, ['delivered', 'cancelled'], true)) {
            return collect();
        }

        $today ??= Carbon::today();
        $milestones = $unit->relationLoaded('milestones') ? $unit->milestones : $unit->milestones()->get();

        return $milestones->filter(fn ($m) => $m->planned_date && ! $m->actual_date && $m->planned_date->lt($today))->sortBy('sequence')->values();
    }

    public static function isDelayed(JobVehicle $unit): bool
    {
        return self::overdueSteps($unit)->isNotEmpty();
    }

    /** The last step a unit completed, with its date. */
    public static function lastStep(JobVehicle $unit): ?\App\Models\JobMilestone
    {
        $milestones = $unit->relationLoaded('milestones') ? $unit->milestones : $unit->milestones()->get();

        return $milestones->filter(fn ($m) => $m->actual_date)->sortBy('sequence')->last();
    }

    /** How far along its chain a unit is: steps done, steps in all, and the percentage. */
    public static function progress(JobVehicle $unit): array
    {
        $milestones = $unit->relationLoaded('milestones') ? $unit->milestones : $unit->milestones()->get();
        $total = $milestones->count();
        $done = $milestones->filter(fn ($m) => $m->actual_date)->count();
        $pct = $unit->status === 'delivered' ? 100 : ($total ? (int) round($done / $total * 100) : 0);

        return ['done' => $done, 'total' => $total, 'pct' => $pct];
    }

    /** A shipment's overall progress: the average of its live units. */
    public static function jobProgress(Job $job): int
    {
        $units = ($job->relationLoaded('vehicles') ? $job->vehicles : $job->vehicles()->get())->where('status', '!=', 'cancelled');

        if ($units->isEmpty()) {
            return in_array(self::stage($job), ['delivered', 'invoiced', 'paid'], true) ? 100 : 0;
        }

        return (int) round($units->avg(fn (JobVehicle $u) => self::progress($u)['pct']));
    }

    /** The next step a unit is waiting for. */
    public static function nextStep(JobVehicle $unit): ?\App\Models\JobMilestone
    {
        $milestones = $unit->relationLoaded('milestones') ? $unit->milestones : $unit->milestones()->get();

        return $milestones->filter(fn ($m) => ! $m->actual_date)->sortBy('sequence')->first();
    }

    /** When the shipment is expected to be delivered: the latest planned delivery among its units, else the job's ETA. */
    public static function expectedDelivery(Job $job): ?Carbon
    {
        $units = ($job->relationLoaded('vehicles') ? $job->vehicles : $job->vehicles()->get())->where('status', '!=', 'cancelled');
        $planned = $units->map(fn ($u) => ($u->relationLoaded('milestones') ? $u->milestones : $u->milestones()->get())->firstWhere('code', 'unloading')?->planned_date)->filter()->max();

        return $planned ? Carbon::parse($planned) : ($job->eta ? Carbon::parse($job->eta) : null);
    }

    /** When anything last moved on the shipment. */
    public static function lastUpdate(Job $job): ?\App\Models\JobMilestone
    {
        $units = ($job->relationLoaded('vehicles') ? $job->vehicles : $job->vehicles()->get())->where('status', '!=', 'cancelled');

        return $units->map(fn ($u) => self::lastStep($u))->filter()->sortBy(fn ($m) => $m->actual_date->format('Ymd') . ($m->actual_time ?? '00:00'))->last();
    }

    /** The stages a shipment passes through, in order, for the progress tracker (customs only when it has customs). */
    public static function trackerStages(Job $job): array
    {
        $stages = ['booked' => 'Booked', 'loading' => 'Loading', 'in_transit' => 'In transit'];

        if (in_array($job->shipment_type, ['export', 'import'], true)) {
            $stages['at_customs'] = 'At customs';
        }

        return $stages + ['delivered' => 'Delivered'];
    }

    /** An LR as the customer may see it: only the listed fields. */
    public static function lr(LrRegister $lr): array
    {
        return collect(self::LR_FIELDS)->mapWithKeys(fn ($field) => [$field => $lr->{$field}])->all()
            + ['incoterm' => $lr->incoterm?->code];
    }
}
