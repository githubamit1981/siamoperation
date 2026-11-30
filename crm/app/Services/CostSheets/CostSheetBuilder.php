<?php

namespace App\Services\CostSheets;

use App\Models\ChargeHead;
use App\Models\CostSheet;
use App\Models\Job;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Builds a job's cost sheet in the shape of `Cost Sheet.xls`: one line per
 * charge head carrying the sale side and the cost side together, so the Grand
 * Total is Revenue minus Cost.
 *
 * Revenue comes from the agreed quotation rates. Cost comes from approved
 * expense entries. Detention lands on both sides at once, because the client
 * recovers it from the customer and pays it to the transporter at different
 * rates, and the gap is real margin.
 *
 * Lines a user added by hand are preserved across a rebuild; only the derived
 * ones are replaced. A charge head that has a hand-typed line is not derived
 * again, so it is never counted twice.
 */
class CostSheetBuilder
{
    public function buildFor(Job $job, ?int $userId = null): CostSheet
    {
        $job->loadMissing([
            'quotation.lines.chargeHead', 'quotation.lines.vehicleType', 'expenses.chargeHead', 'expenses.jobVehicle', 'detentionEntries',
            'customer', 'consignee', 'loadingPoint', 'deliveryPoint', 'vehicles',
        ]);

        return DB::transaction(function () use ($job) {
            $sheet = $job->costSheet()->first();

            if ($sheet && $sheet->isLocked()) {
                throw new RuntimeException('This cost sheet is locked. Create a revision to change it.');
            }

            $sheet ??= new CostSheet(['job_id' => $job->id, 'revision' => 1]);

            $sheet->fill([
                'job_id' => $job->id,
                'ref_no' => $job->job_no,
                'origin' => $job->loadingPoint?->name ?? 'KOLKATA',
                'destination' => $job->deliveryPoint?->name,
                'shipper' => $job->customer?->name,
                'consignee' => $job->consignee?->name,
                'exchange_rate' => $job->exchange_rate ?: 1,
                'gross_weight_mt' => $job->weight_type === 'MTS'
                    ? $job->gross_weight
                    : ($job->gross_weight ? $job->gross_weight / 1000 : null),
                'volume' => $job->volume,
                'no_of_packages' => $job->no_of_packages,
                'status' => $sheet->status ?? 'draft',
            ]);

            $sheet->save();

            // Only derived lines are cleared; manual ones survive a rebuild.
            $sheet->lines()->where('is_manual', false)->delete();

            $order = 0;
            // A head typed on the sheet by hand replaces the quoted one; an extra sell charge Admin added (on the Cost and
            // Sell tab or on a proforma) comes on top of it, so it does not hide the quoted charge with the same head.
            $extras = \App\Models\JobSellChange::where('job_id', $job->id)->where('kind', 'extra')->whereNotNull('cost_sheet_line_id')->pluck('cost_sheet_line_id');
            $lines = $this->withoutHandTyped($this->deriveLines($job, $sheet),
                $sheet->lines()->where('is_manual', true)->whereNotIn('id', $extras)->pluck('charge_head_id'));

            foreach ($lines as $line) {
                $sheet->lines()->create($line + ['sort_order' => $order++, 'is_manual' => false]);
            }

            $sheet->recalculateTotals();
            $sheet->save();

            return $sheet->fresh('lines');
        });
    }

    /**
     * Merges quotation revenue and booked cost into one row per charge head, so
     * a head quoted at 60,000 and bought at 45,000 reads as a single line.
     *
     * @return array<int, array<string, mixed>>
     */
    /**
     * The lines a cost sheet built now would have, without saving anything: for a job whose cost sheet is not built yet
     * (the job financial statement shows these, marked as a preview).
     *
     * @return array<int, array<string, mixed>>
     */
    public function previewLines(Job $job): array
    {
        $job->loadMissing([
            'quotation.lines.chargeHead', 'quotation.lines.vehicleType', 'expenses.chargeHead', 'expenses.jobVehicle', 'detentionEntries', 'vehicles',
        ]);
        $sheet = new CostSheet(['exchange_rate' => $job->exchange_rate ?: 1]);
        $sheet->setRelation('job', $job);

        return $this->deriveLines($job, $sheet);
    }

    /**
     * Derived lines less those for a charge head already typed on the sheet by hand.
     *
     * @param  iterable<int|null>  $handTypedHeads
     */
    public function withoutHandTyped(array $lines, iterable $handTypedHeads): array
    {
        $heads = collect($handTypedHeads)->filter()->map(fn ($id) => (int) $id)->all();

        return array_values(array_filter($lines, fn ($line) => ! in_array((int) ($line['charge_head_id'] ?? 0), $heads, true)));
    }

    protected function deriveLines(Job $job, CostSheet $sheet): array
    {
        $rate = (float) ($sheet->exchange_rate ?: 1);

        /** @var array<string, array<string, mixed>> keyed by charge head */
        $rows = [];

        $key = fn (?ChargeHead $head, string $fallback) => $head ? "head:{$head->id}" : "text:{$fallback}";

        $touch = function (string $k, ?ChargeHead $head, string $description, string $basis) use (&$rows, $sheet) {
            $rows[$k] ??= [
                'line_key' => $k,
                'charge_head_id' => $head?->id,
                'description' => $description,
                'basis' => $basis,
                'quantity' => 1,
                'currency_id' => $sheet->job?->currency_id,
                'exchange_rate' => $sheet->exchange_rate,
                'payment_terms' => 'prepaid',
                'sale_rate' => 0, 'sale_amount' => 0, 'sale_amount_inr' => 0,
                'cost_rate' => 0, 'cost_amount' => 0, 'cost_amount_inr' => 0,
            ];

            return $k;
        };

        // Revenue from the agreed quotation: its rate, applied to what the job actually moved. A line quoted for one kind of
        // truck (3 x 32 ft at one rate, 2 x 20 ft at another) is its own row, charged on the trucks of that kind only.
        foreach ($job->quotation?->lines ?? [] as $line) {
            $type = $line->vehicleType;
            $k = $key($line->chargeHead, $line->description) . ($type ? "|vt:{$type->id}" : '');
            $description = $type && ! str_contains(mb_strtolower($line->description), mb_strtolower($type->name))
                ? "{$line->description} ({$type->name})"
                : $line->description;
            $touch($k, $line->chargeHead, $description, $line->basis);

            $quantity = $this->billedQuantity($job, $line->basis, (float) $line->quantity ?: 1, $type?->id);
            $amount = round($quantity * (float) $line->rate, 4);
            $lineRate = (float) ($line->exchange_rate ?: $rate);

            $rows[$k]['quantity'] = $quantity;
            $rows[$k]['sale_rate'] = (float) $line->rate;
            $rows[$k]['sale_amount'] += $amount;
            $rows[$k]['sale_amount_inr'] += round($amount * $lineRate, 4);
        }

        // Cost from approved expense entries.
        // A truck's cost (its trip freight) sits beside the revenue quoted for that kind of truck, when there is such a row.
        foreach ($job->expenses->where('status', 'approved') as $expense) {
            $description = $expense->chargeHead?->name ?? $expense->narration_text ?? 'Expense';
            $k = $key($expense->chargeHead, $description);
            $typed = $expense->jobVehicle?->vehicle_type_id ? "{$k}|vt:{$expense->jobVehicle->vehicle_type_id}" : null;
            if ($typed && isset($rows[$typed])) {
                $k = $typed;
            }
            $touch($k, $expense->chargeHead, $description, $expense->basis);

            $rows[$k]['cost_rate'] = (float) $expense->rate;
            $rows[$k]['cost_amount'] += (float) $expense->basic_amount;
            $rows[$k]['cost_amount_inr'] += (float) ($expense->basic_amount * ($expense->exchange_rate ?: 1));
        }

        // A pass-through charge (duty, delivery order, CFS) was paid on the customer's behalf, so unless a price was quoted for it
        // it is billed to them at what it cost.
        foreach ($rows as $k => $row) {
            $head = ! empty($row['charge_head_id']) ? $job->expenses->firstWhere('charge_head_id', $row['charge_head_id'])?->chargeHead : null;

            if ($head?->is_pass_through && (float) $row['sale_amount'] === 0.0 && (float) $row['cost_amount'] > 0) {
                $rows[$k]['sale_rate'] = $row['cost_rate'];
                $rows[$k]['sale_amount'] = $row['cost_amount'];
                $rows[$k]['sale_amount_inr'] = $row['cost_amount_inr'];
            }
        }

        // Detention: billable on the sale side, payable on the cost side.
        $billable = (float) $job->detentionEntries->sum('billable_total');
        $payable = (float) $job->detentionEntries->sum('payable_total');

        if ($billable > 0 || $payable > 0) {
            $head = ChargeHead::where('is_detention', true)->first();
            $k = $key($head, 'Detention Charges');
            $touch($k, $head, $head?->name ?? 'Detention Charges', 'per_vehicle');

            $rows[$k]['quantity'] = max(1, $job->detentionEntries->count());
            $rows[$k]['sale_amount'] += $billable;
            $rows[$k]['sale_amount_inr'] += $billable;
            $rows[$k]['cost_amount'] += $payable;
            $rows[$k]['cost_amount_inr'] += $payable;
        }

        // Parking recorded against vehicles, on the cost side.
        $parking = 0.0;

        foreach ($job->vehicles as $vehicle) {
            $parking += (float) $vehicle->parkingEntries()->sum('amount');
        }

        if ($parking > 0) {
            $head = ChargeHead::where('is_parking', true)->orderBy('sort_order')->first();
            $k = $key($head, 'Parking Charges');
            $touch($k, $head, $head?->name ?? 'Parking Charges', 'per_vehicle');
            $rows[$k]['cost_amount'] += $parking;
            $rows[$k]['cost_amount_inr'] += $parking;
        }

        // A sell rate Admin changed on a row (JobSell) replaces the quoted one, on every build: the latest change per row.
        $changed = \App\Models\JobSellChange::where('job_id', $job->id)->where('kind', 'rate')->orderBy('id')->get()->keyBy('line_key');
        foreach ($changed as $k => $change) {
            if (isset($rows[$k])) {
                $rows[$k]['sale_rate'] = (float) $change->new_rate;
                $rows[$k]['sale_amount'] = round((float) $rows[$k]['quantity'] * (float) $change->new_rate, 4);
                $rows[$k]['sale_amount_inr'] = round($rows[$k]['sale_amount'] * $rate, 4);
            }
        }

        foreach ($rows as &$row) {
            $row['sale_amount'] = round($row['sale_amount'], 4);
            $row['sale_amount_inr'] = round($row['sale_amount_inr'], 4);
            $row['cost_amount'] = round($row['cost_amount'], 4);
            $row['cost_amount_inr'] = round($row['cost_amount_inr'], 4);
        }

        return array_values($rows);
    }

    /** Locking freezes the sheet; a later change has to go through a revision. */
    public function approve(CostSheet $sheet, int $userId, bool $lock = false): CostSheet
    {
        $sheet->update([
            'status' => $lock ? 'locked' : 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
        ]);

        return $sheet;
    }

    /** Copies a locked sheet into the next revision so the approved one survives. */
    public function revise(CostSheet $sheet, ?int $userId = null): CostSheet
    {
        return DB::transaction(function () use ($sheet) {
            $revision = $sheet->replicate(['approved_by', 'approved_at'])->unsetRelations();
            $revision->fill([
                'revision' => $sheet->revision + 1,
                'status' => 'draft',
            ]);
            $revision->save();

            foreach ($sheet->lines as $line) {
                $copy = $line->replicate();
                $copy->cost_sheet_id = $revision->id;
                $copy->save();
            }

            return $revision;
        });
    }

    /**
     * How many of a quoted line the job actually used. A job can move several units (trucks, wagons,
     * containers, consignments), so a per-vehicle rate is charged once per unit, a per-MT rate on the
     * tonnes actually loaded and a per-package rate on the packages carried. Cancelled units do not count.
     * Until the job has units carrying that figure, the quotation's own quantity stands. A line quoted for one kind of
     * truck counts only the units of that kind (until a unit of that kind is placed, its quoted quantity stands).
     */
    public function billedQuantity(Job $job, ?string $basis, float $quoted, ?int $vehicleTypeId = null): float
    {
        $units = $job->vehicles->where('status', '!=', 'cancelled');

        if ($vehicleTypeId) {
            $units = $units->where('vehicle_type_id', $vehicleTypeId);
        }

        $actual = match ($basis) {
            'per_vehicle' => (float) $units->count(),
            'per_mt' => round((float) $units->sum(fn ($u) => strtoupper((string) $u->weight_type) === 'KGS' ? (float) $u->weight / 1000 : (float) $u->weight), 3),
            'per_package' => (float) $units->sum(fn ($u) => (int) $u->no_of_packages),
            default => 0.0,
        };

        return $actual > 0 ? $actual : $quoted;
    }
}
