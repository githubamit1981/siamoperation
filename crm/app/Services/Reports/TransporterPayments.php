<?php

namespace App\Services\Reports;

use App\Models\LrRegister;
use App\Models\User;
use App\Services\Jobs\QuotedSell;
use App\Support\JobScope;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * What is owed to transporters, truck by truck: each used LR on a job with its trip freight, advance, TDS, debit and
 * balance (from the job's Cost and Sell tab), the customer's sell for the truck (as entered there, or as quoted) and the
 * margin. Shared by the screen and the Excel / CSV download so both always show the same figures.
 */
class TransporterPayments
{
    /** @return Collection<int, array<string, mixed>> one row per truck, oldest first */
    public function rows(Request $request, User $user): Collection
    {
        [$from, $to] = $this->period($request);

        $query = LrRegister::query()
            ->where('status', 'used')
            ->whereNotNull('job_id')
            ->tap(fn ($q) => JobScope::apply($q, $user, 'job_id'))
            ->whereBetween('lr_date', [$from, $to])
            ->when($request->filled('transporter_id'), fn ($q) => $q->where('transporter_id', $request->integer('transporter_id')))
            ->when($request->filled('customer_id'), fn ($q) => $q->whereHas('job', fn ($j) => $j->where('customer_id', $request->integer('customer_id'))))
            ->when($request->filled('job'), fn ($q) => $q->whereHas('job', fn ($j) => $j->where('job_no', 'like', trim((string) $request->input('job')) . '%')))
            ->when($request->boolean('unpaid'), fn ($q) => $q->whereNotNull('trip_freight')->whereNull('balance_paid_on')->where('balance_payable', '>', 0))
            ->with([
                'transporter:id,name,pan',
                'job:id,job_no,customer_id,quotation_id,operation_type',
                'job.customer:id,name',
                'job.quotation.lines.chargeHead',
                'job.quotation.lines.vehicleType',
                'jobVehicle:id,vehicle_type_id,status',
                'freightExpense',
            ])
            ->orderBy('lr_date')->orderBy('serial_no')->orderBy('id');

        $rows = $query->get()->map(fn (LrRegister $lr) => $this->row($lr));

        return $request->boolean('negative') ? $rows->filter(fn ($r) => $r['margin'] !== null && $r['margin'] < 0)->values() : $rows;
    }

    /** @return array{0: string, 1: string} the period asked for; this month by default */
    public function period(Request $request): array
    {
        return [
            $request->input('from', now()->startOfMonth()->toDateString()),
            $request->input('to', now()->endOfMonth()->toDateString()),
        ];
    }

    /** @return array<string, mixed> one truck's figures (also used by the job financial statement, so both agree) */
    public function row(LrRegister $lr): array
    {
        $freight = $lr->trip_freight !== null ? (float) $lr->trip_freight : null;
        // The LR's charges paid to the transporter (hamali, surcharge, risk, statistical), on top of the freight.
        $charges = $lr->transporterCharges();
        $cost = $freight !== null || $charges > 0 ? (float) $freight + $charges : null;
        $sell = QuotedSell::sellOf($lr);

        return [
            'lr' => $lr,
            'job' => $lr->job,
            'customer' => $lr->job?->customer?->name,
            'transporter_id' => $lr->transporter_id,
            'transporter' => $lr->transporter?->name ?? 'No transporter',
            'weight_mt' => $lr->quantityMt(),
            'freight' => $freight,
            'charges' => $charges,
            'advance' => (float) $lr->advance_paid,
            'tds' => (float) $lr->tds_amount,
            'debit' => (float) $lr->debit_amount,
            'balance' => $lr->balance_payable !== null ? (float) $lr->balance_payable : null,
            'balance_paid_on' => $lr->balance_paid_on,
            'vendor_bill_no' => $lr->vendor_bill_no,
            'sell' => $sell,
            'sell_source' => $sell === null ? null : ($lr->bid_rate_per_mt !== null ? 'entered' : 'quoted'),
            'margin' => $sell !== null && $cost !== null ? round($sell - $cost, 2) : null,
            'expense' => match ($lr->freightExpense?->status) {
                'approved' => 'Approved',
                'submitted' => 'Waiting approval',
                'draft' => 'Draft',
                'rejected' => 'Sent back',
                default => $freight !== null ? 'Not booked' : 'No freight yet',
            },
        ];
    }

    /**
     * What is owed to each transporter: freight, paid so far (advance), TDS, debit, balance still unpaid, and the margin
     * their trucks earned. Largest unpaid balance first.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function byTransporter(Collection $rows): Collection
    {
        return $rows->groupBy('transporter')->map(fn (Collection $group, string $name) => [
            'name' => $name,
            'trucks' => $group->count(),
            'freight' => $group->sum(fn ($r) => (float) $r['freight']),
            'charges' => $group->sum('charges'),
            'advance' => $group->sum('advance'),
            'tds' => $group->sum('tds'),
            'debit' => $group->sum('debit'),
            'unpaid' => $group->filter(fn ($r) => ! $r['balance_paid_on'])->sum(fn ($r) => max(0, (float) $r['balance'])),
            'margin' => $group->sum(fn ($r) => (float) $r['margin']),
        ])->sortByDesc('unpaid')->values();
    }
}
