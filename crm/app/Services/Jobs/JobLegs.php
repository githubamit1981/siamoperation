<?php

namespace App\Services\Jobs;

use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Adding a leg to a job: a linked job in its own mode that carries the same customer, parties and cargo. */
class JobLegs
{
    /** What a leg takes from the job it belongs to. Ports, dates, references and units are that leg's own. */
    private const COPIED = [
        'billing_entity_id', 'shipment_type', 'customer_id', 'consignee_id', 'billing_to_customer_id', 'project_id', 'supplier_name',
        'incoterm_id', 'cargo_id', 'item_details', 'hsn_sac_code_id', 'gross_weight', 'net_weight', 'weight_type', 'no_of_packages', 'packing_type',
        'volume', 'currency_id', 'exchange_rate', 'delivery_point_id', 'fumigation_required', 'phyto_required', 'coo_required',
    ];

    public function add(Job $parent, string $mode, ?string $label, User $by): Job
    {
        if ($parent->parent_job_id) {
            throw new RuntimeException('This job is already a leg of ' . $parent->parentJob?->job_no . '. Add the next leg to that job.');
        }

        if ($parent->isClosed()) {
            throw new RuntimeException('A closed or cancelled job cannot take another leg.');
        }

        if (! in_array($mode, ['road', 'sea', 'air', 'rail'], true)) {
            throw new RuntimeException('Choose the mode of the new leg.');
        }

        return DB::transaction(function () use ($parent, $mode, $label, $by) {
            $fy = FinancialYear::where('is_current', true)->first() ?? $parent->financialYear;

            $leg = Job::create($parent->only(self::COPIED) + [
                'job_no' => JobNumbering::next($parent->billingEntity, $fy, $parent->shipment_type, $mode),
                'job_date' => now()->toDateString(),
                'financial_year_id' => $fy?->id,
                'operation_type' => $mode,
                'parent_job_id' => $parent->id,
                'leg_label' => filled($label) ? strip_tags(trim($label)) : null,
                'status' => 'draft',
                'remarks' => "Leg of {$parent->job_no}.",
                'created_by' => $by->id,
            ]);

            JobStatusHistory::create(['job_id' => $leg->id, 'to_status' => 'draft', 'reason' => "Leg of {$parent->job_no}", 'changed_by' => $by->id]);

            return $leg;
        });
    }
}
