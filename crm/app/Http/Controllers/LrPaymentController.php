<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\LrRegister;
use App\Models\Vendor;
use App\Services\Jobs\QuotedSell;
use App\Services\Jobs\TransportCost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A road truck's cost and sell, entered from the job's Cost and Sell tab: what the transporter is paid for the trip
 * (freight, advance, TDS, debit, their bill) and the customer's rate per MT. The LR itself carries only the consignment.
 * Saving the trip freight books it as the job's transport expense for the truck (see TransportCost).
 */
class LrPaymentController extends Controller
{
    public function edit(Request $request, Job $job, LrRegister $lr): View
    {
        $this->authorize('lr.edit');
        $this->ensureBelongs($request, $job, $lr);

        // A transporter's advance % and TDS declaration carry over from their last trip until set here.
        if ($lr->advance_percent === null && $lr->transporter_id) {
            $last = LrRegister::where('transporter_id', $lr->transporter_id)->whereKeyNot($lr->id)->whereNotNull('advance_percent')->latest('id')->first();
            $lr->advance_percent = $last?->advance_percent;
            $lr->tds_declaration_received = $lr->tds_declaration_received || (bool) $last?->tds_declaration_received;
        }

        // The customer's rate starts from what the quotation priced this kind of truck at, until one is entered here.
        $quoted = QuotedSell::for($lr);

        return view('jobs.lr-payment', [
            'job' => $job,
            'lr' => $lr,
            'quoted' => $quoted,
            'expense' => $lr->freightExpense()->with('approver')->first(),
            'transporters' => Vendor::transporters()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'pan', 'tds_percent']),
        ]);
    }

    public function update(Request $request, Job $job, LrRegister $lr, TransportCost $cost): RedirectResponse
    {
        $this->authorize('lr.edit');
        $this->ensureBelongs($request, $job, $lr);

        $data = $request->validate([
            'transporter_id' => ['nullable', 'exists:vendors,id'],
            'trip_freight' => ['nullable', 'numeric', 'min:0'],
            'advance_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'advance_paid' => ['nullable', 'numeric', 'min:0'],
            'advance_paid_on' => ['nullable', 'date'],
            'debit_amount' => ['nullable', 'numeric', 'min:0'],
            'debit_remarks' => ['nullable', 'string', 'max:191'],
            'balance_paid_on' => ['nullable', 'date'],
            'vendor_bill_no' => ['nullable', 'string', 'max:60'],
            'vendor_bill_date' => ['nullable', 'date'],
            'bid_rate_per_mt' => ['nullable', 'numeric', 'min:0'],
        ]);
        $data['tds_declaration_received'] = $request->boolean('tds_declaration_received');

        $lr->fill($data);
        $lr->recalculateTripMoney();

        // A rate that only restates the quotation (a per-vehicle rate spread over the weight) keeps the quotation's exact
        // sell, so the margin matches the cost sheet to the paisa.
        $quoted = QuotedSell::for($lr);
        if ($lr->trip_freight !== null && $quoted && $quoted['rate_per_mt'] !== null && $lr->bid_rate_per_mt !== null
            && abs((float) $lr->bid_rate_per_mt - $quoted['rate_per_mt']) < 0.005) {
            $lr->bid_gain_loss = round($quoted['sell'] - (float) $lr->trip_freight, 2);
        }
        $lr->save();

        // The truck on the job carries the same transporter.
        if ($lr->jobVehicle && (int) $lr->jobVehicle->transporter_id !== (int) $lr->transporter_id) {
            $lr->jobVehicle->update(['transporter_id' => $lr->transporter_id]);
        }

        $note = $cost->sync($lr, $request->user());

        $back = redirect()->to(route('jobs.show', $job) . '#tab-money')->with('success', "Cost and sell saved for LR {$lr->lr_no}.");

        if ($note) {
            return $back->with('warning', $note);
        }

        return $lr->trip_freight > 0 && $lr->freightExpense?->status !== 'approved'
            ? $back->with('info', 'The trip freight is on the job as a transport expense waiting for approval.')
            : $back;
    }

    /** The LR belongs to this road job, and the job is one the user may see. */
    private function ensureBelongs(Request $request, Job $job, LrRegister $lr): void
    {
        abort_unless((int) $lr->job_id === (int) $job->id && Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);
    }
}
