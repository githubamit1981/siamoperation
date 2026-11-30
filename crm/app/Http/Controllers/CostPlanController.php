<?php

namespace App\Http\Controllers;

use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Services\Jobs\CostPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The cost plan on the job's Costs tab: rows booked and changed in one step, with their vendor bills, and its export. */
class CostPlanController extends Controller
{
    public const BAG = 'costPlan';

    public function __construct(private CostPlan $plan)
    {
    }

    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('expenses.create');
        $this->visible($request, $job);

        $expense = $this->save($request, $job, null);

        return $this->back($job, $expense->is_provisional
            ? 'Planned cost added. Add the bill number and date when the bill comes.'
            : "Cost added on bill {$expense->vendorBill?->bill_no}. Submit it for approval once the bill scan is attached.");
    }

    public function update(Request $request, ExpenseEntry $expense): RedirectResponse
    {
        $this->authorize('expenses.edit');
        $job = $expense->job;
        $this->visible($request, $job);

        abort_unless($this->plan->editable($expense), 403, 'This cost is approved, a truck\'s freight, or on a bill already approved for payment: it cannot be changed here.');

        $this->save($request, $job, $expense);

        return $this->back($job, 'Cost updated.');
    }

    /** The cost plan as a spreadsheet, in the same columns as on the tab. */
    public function export(Request $request, Job $job): StreamedResponse
    {
        $this->authorize('expenses.export');
        $this->visible($request, $job);

        $rows = $job->expenses()->with(['chargeHead', 'vendor', 'vendorBill', 'attachments'])->orderBy('id')->get();

        return \App\Support\Spreadsheet::download('cost-plan-' . str_replace('/', '-', $job->job_no), [
            'Charge Head', 'Vendor Name', 'Vendor Bill Number', 'Bill Date', 'Rate', 'QTY', 'Basic Total', 'GST %', 'GST',
            'Round Off', 'Total Value', 'Attached Bill', 'Payable Within', 'Credit Days', 'Status',
        ], $rows, fn (ExpenseEntry $e) => [
            $e->chargeHead?->name, $e->vendor?->name, $e->vendorBill?->bill_no, $e->vendorBill?->bill_date, (float) $e->rate, (float) $e->quantity,
            (float) $e->basic_amount, CostPlan::gstPercent($e),
            round((float) $e->cgst_amount + (float) $e->sgst_amount + (float) $e->igst_amount, 2),
            (float) $e->round_off, (float) $e->total_amount, $e->attachments->isNotEmpty() || $e->vendorBill?->attachment_path ? 'Yes' : 'No',
            $e->vendorBill?->due_date, $e->vendorBill ? $this->plan->creditDays($e->vendor) : null,
            $e->is_provisional ? 'Planned' : \Illuminate\Support\Str::headline($e->status),
        ]);
    }

    private function save(Request $request, Job $job, ?ExpenseEntry $expense): ExpenseEntry
    {
        $data = $request->validateWithBag(self::BAG, [
            'charge_head_id' => ['required', 'exists:charge_heads,id'],
            'vendor_id' => ['nullable', 'required_with:bill_no', 'exists:vendors,id'],
            'bill_no' => ['nullable', 'string', 'max:60'],
            'bill_date' => ['nullable', 'required_with:bill_no', 'date', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date', 'after_or_equal:bill_date'],
            'rate' => ['required', 'numeric', 'min:0'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'gst_percent' => ['required', 'numeric', Rule::in(CostPlan::GST_RATES)],
            'narration_text' => ['nullable', 'string', 'max:191'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:' . \App\Models\ExpenseAttachment::MIMES, 'max:' . \App\Models\ExpenseAttachment::MAX_KB],
        ], [
            'gst_percent.in' => 'GST % must be one of ' . implode(', ', CostPlan::GST_RATES) . '.',
            'bill_date.before_or_equal' => 'The bill date cannot be in the future.',
            'due_date.after_or_equal' => 'Payable by cannot be before the bill date.',
            'vendor_id.required_with' => 'Choose the vendor whose bill this is.',
            'bill_date.required_with' => 'Enter the date on the bill.',
        ], ['charge_head_id' => 'charge head', 'vendor_id' => 'vendor', 'bill_no' => 'bill number', 'gst_percent' => 'GST %', 'attachments.*' => 'bill scan']);

        try {
            return $this->plan->save($job, $data, $expense, $request->user()->id, $request->file('attachments', []));
        } catch (ValidationException $e) {
            throw $e->errorBag(self::BAG);
        }
    }

    private function back(Job $job, string $message): RedirectResponse
    {
        return redirect()->route('jobs.show', $job)->withFragment('tab-costs')->with('success', $message);
    }

    private function visible(Request $request, ?Job $job): void
    {
        abort_unless($job && Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);
    }
}
