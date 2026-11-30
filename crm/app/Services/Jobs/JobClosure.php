<?php

namespace App\Services\Jobs;

use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\VendorBill;
use App\Services\Billing\BillingGate;

/**
 * The checklist a job must clear before it can be closed (F-JOB-05): the originals are in
 * hand, every truck has arrived, the job has been billed, and no cost is left waiting for
 * approval. Closing is final, so an unfinished job is stopped rather than trusted.
 */
class JobClosure
{
    public function __construct(private BillingGate $gate)
    {
    }

    /**
     * @return array{ok:bool,checks:array<int,array{key:string,label:string,ok:bool,detail:string}>,open:array<int,string>}
     */
    public function check(Job $job): array
    {
        $checks = [];

        $gate = $this->gate->check($job);
        $checks[] = [
            'key' => 'documents',
            'label' => 'Original documents received',
            'ok' => $gate['passed'],
            'detail' => $gate['passed']
                ? 'All required originals are in.'
                : 'Still missing: ' . collect($gate['missing'])->pluck('name')->join(', ', ' and ') . '.',
        ];

        $missingCertificates = app(\App\Services\Compliance\CountryCertificates::class)->missing($job);
        $checks[] = [
            'key' => 'certificates',
            'label' => 'Destination-country certificates in hand',
            'ok' => $missingCertificates === [],
            'detail' => $missingCertificates === [] ? 'None outstanding.' : 'Still missing: ' . implode(', ', $missingCertificates) . '.',
        ];

        $vehicles = $job->vehicles()->get();
        $undelivered = $vehicles->reject(fn ($v) => in_array($v->status, ['delivered', 'cancelled'], true));
        $checks[] = [
            'key' => 'vehicles',
            'label' => 'Every vehicle delivered',
            'ok' => $undelivered->isEmpty(),
            'detail' => $undelivered->isEmpty()
                ? ($vehicles->isEmpty() ? 'No vehicles on this job.' : 'All vehicles have arrived.')
                : $undelivered->count() . ' not delivered yet: ' . $undelivered->pluck('vehicle_no')->take(4)->join(', ') . ($undelivered->count() > 4 ? '…' : '') . '.',
        ];

        $issued = Invoice::where('job_id', $job->id)->where('type', 'tax')->whereIn('status', ['issued', 'part_paid', 'paid'])->count();
        $checks[] = [
            'key' => 'billed',
            'label' => 'Tax invoice issued',
            'ok' => $issued > 0,
            'detail' => $issued > 0 ? "{$issued} tax invoice(s) issued." : 'No tax invoice has been issued for this job.',
        ];

        $drafts = Invoice::where('job_id', $job->id)->where('status', 'draft')->count();
        $checks[] = [
            'key' => 'draft_invoices',
            'label' => 'No draft invoices left',
            'ok' => $drafts === 0,
            'detail' => $drafts === 0 ? 'No drafts.' : "{$drafts} draft invoice(s) still to be issued or deleted.",
        ];

        $pendingCosts = ExpenseEntry::where('job_id', $job->id)->whereIn('status', ['draft', 'submitted'])->count();
        $checks[] = [
            'key' => 'expenses',
            'label' => 'All expenses approved or rejected',
            'ok' => $pendingCosts === 0,
            'detail' => $pendingCosts === 0 ? 'Nothing waiting for approval.' : "{$pendingCosts} expense(s) are still draft or awaiting approval.",
        ];

        $pendingBills = VendorBill::where('job_id', $job->id)->whereIn('status', ['draft', 'submitted'])->count();
        $checks[] = [
            'key' => 'vendor_bills',
            'label' => 'Vendor bills approved',
            'ok' => $pendingBills === 0,
            'detail' => $pendingBills === 0 ? 'No vendor bill is waiting.' : "{$pendingBills} vendor bill(s) are still draft or awaiting approval.",
        ];

        if ($job->legs()->exists()) {
            $openLegs = $job->legs()->whereNotIn('status', ['closed', 'cancelled'])->get();
            $checks[] = [
                'key' => 'legs',
                'label' => 'Every leg closed',
                'ok' => $openLegs->isEmpty(),
                'detail' => $openLegs->isEmpty() ? 'All legs are closed.' : $openLegs->count() . ' leg(s) still open: ' . $openLegs->pluck('job_no')->take(4)->join(', ') . '.',
            ];
        }

        $open = collect($checks)->where('ok', false)->pluck('label')->values()->all();

        return ['ok' => $open === [], 'checks' => $checks, 'open' => $open];
    }
}
