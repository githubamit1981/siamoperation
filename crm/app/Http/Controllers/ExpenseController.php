<?php

namespace App\Http\Controllers;

use App\Models\ChargeHead;
use App\Models\Currency;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\Narration;
use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('expenses.view');

        $base = \App\Support\JobScope::apply(ExpenseEntry::query(), $request->user());

        $filtered = (clone $base)
            ->with(['job.customer', 'chargeHead', 'vendor', 'jobVehicle', 'approver', 'lrRegister:id,lr_no'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('vendor_id'), fn ($q) => $q->where('vendor_id', $request->input('vendor_id')))
            ->when($request->filled('q'), fn ($q) => $q->whereIn('job_id', \App\Support\Search::jobNoIds($request->input('q'))))
            ->latest('id');

        // The whole filtered list, not just this page (written row by row, so a long list is fine).
        if (\App\Support\Spreadsheet::wanted($request)) {
            $this->authorize('expenses.export');

            return \App\Support\Spreadsheet::download('expenses-' . now()->format('Y-m-d'), [
                'Booked on', 'Job', 'Customer', 'Charge', 'Details', 'Vendor', 'Vehicle', 'LR', 'Qty', 'Rate',
                'Before GST', 'CGST', 'SGST', 'IGST', 'Total', 'Total (INR)', 'Provisional', 'Status', 'Approved by', 'Approved on',
            ], $filtered->lazy(500), fn (ExpenseEntry $e) => [
                $e->created_at, $e->job?->job_no, $e->job?->customer?->name, $e->chargeHead?->name, $e->narration_text, $e->vendor?->name,
                $e->jobVehicle?->vehicle_no, $e->lrRegister?->lr_no, (float) $e->quantity, (float) $e->rate, (float) $e->basic_amount,
                (float) $e->cgst_amount, (float) $e->sgst_amount, (float) $e->igst_amount, (float) $e->total_amount, (float) $e->total_amount_inr,
                (bool) $e->is_provisional, \Illuminate\Support\Str::headline($e->status), $e->approver?->name, $e->approved_at,
            ]);
        }

        // Previous / next only: counting every expense for "page 1 of N" reads millions of rows.
        $expenses = $filtered->simplePaginate(\App\Support\Pager::size(25))->withQueryString();

        return view('expenses.index', [
            'expenses' => $expenses,
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'pending' => (clone $base)->where('status', 'submitted')->count(),
                // This month: summing every approved expense ever would read millions of rows on each visit.
                'approvedValue' => (clone $base)->where('status', 'approved')->where('approved_at', '>=', now()->startOfMonth())->sum('total_amount_inr'),
                'draftValue' => (clone $base)->whereIn('status', ['draft', 'submitted'])->sum('total_amount_inr'),
            ],
        ]);
    }

    public function create(Request $request, Job $job): View
    {
        $this->authorize('expenses.create');

        $job->load('vehicles');

        return view('expenses.form', $this->formData() + [
            'job' => $job,
            'expense' => new ExpenseEntry([
                'quantity' => 1,
                'exchange_rate' => 1,
                'status' => 'draft',
                'basis' => 'per_vehicle',
            ]),
        ]);
    }

    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('expenses.create');

        $data = $this->validated($request);
        $data['job_id'] = $job->id;
        $data['created_by'] = $request->user()->id;

        $expense = new ExpenseEntry($data);
        $expense->recalculate();
        app(\App\Services\Billing\ReverseCharge::class)->apply($expense);
        $expense->save();
        JobCostController::store($expense, $request->file('attachments', []), $request->user()->id);

        return redirect()->route('jobs.show', $job)
            ->with('success', 'Expense booked. It needs Finance approval before it reaches the cost sheet.');
    }

    public function edit(Request $request, ExpenseEntry $expense): View|RedirectResponse
    {
        $this->authorize('expenses.edit');

        // A truck's trip freight is changed on its Cost and Sell page, and its LR charges on the LR; either keeps this expense in step.
        if ($expense->lr_register_id && $expense->status !== 'approved') {
            return $expense->lr_charge === 'trip_freight' || $expense->lr_charge === null
                ? redirect()->route('jobs.lr-payment', [$expense->job_id, $expense->lr_register_id])
                    ->with('info', 'This expense is the truck\'s trip freight: change it here, and the expense follows.')
                : redirect()->route('lr.edit', $expense->lr_register_id)
                    ->with('info', 'This expense is one of the LR\'s charges paid to the transporter: change it on the LR, and the expense follows.');
        }

        abort_if($expense->status === 'approved', 403, 'An approved expense cannot be edited.');

        $expense->load('job.vehicles');

        return view('expenses.form', $this->formData() + [
            'job' => $expense->job,
            'expense' => $expense,
        ]);
    }

    public function update(Request $request, ExpenseEntry $expense): RedirectResponse
    {
        $this->authorize('expenses.edit');

        abort_if($expense->status === 'approved', 403);
        abort_if($expense->lr_register_id !== null, 403, 'A truck\'s trip freight is changed on its Cost and Sell page, and its LR charges on the LR.');

        $expense->fill($this->validated($request));
        $expense->recalculate();
        app(\App\Services\Billing\ReverseCharge::class)->apply($expense);
        $expense->save();
        JobCostController::store($expense, $request->file('attachments', []), $request->user()->id);
        // A cost on a vendor bill from the cost plan: the bill follows the new amount.
        app(\App\Services\Jobs\CostPlan::class)->sync($expense->vendorBill);

        return redirect()->route('jobs.show', $expense->job_id)->with('success', 'Expense updated.');
    }

    /** Operation submits; Finance approves. Only approved cost reaches the sheet. */
    public function submit(Request $request, ExpenseEntry $expense): RedirectResponse
    {
        $this->authorize('expenses.edit');

        // A cost on a vendor bill goes for approval with the bill's scan; a planned cost (no bill yet) does not need one.
        if ($expense->vendor_bill_id && $expense->attachments()->doesntExist() && blank($expense->vendorBill?->attachment_path)) {
            return back()->with('error', 'Attach the scan of bill ' . $expense->vendorBill?->bill_no . ' before submitting this cost for approval.');
        }

        $expense->update(['status' => 'submitted']);

        return back()->with('success', 'Expense submitted for approval.');
    }

    public function approve(Request $request, ExpenseEntry $expense): RedirectResponse
    {
        $this->authorize('expenses.approve');

        $expense->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        return back()->with('success', 'Expense approved and available to the cost sheet.');
    }

    public function reject(Request $request, ExpenseEntry $expense): RedirectResponse
    {
        $this->authorize('expenses.approve');

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $expense->update([
            'status' => 'rejected',
            'rejection_reason' => $data['reason'],
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Expense rejected.');
    }

    public function destroy(ExpenseEntry $expense): RedirectResponse
    {
        $this->authorize('expenses.delete');

        $jobId = $expense->job_id;
        $bill = $expense->vendorBill;
        $expense->delete();
        // Its vendor bill no longer counts it (and goes if it was the bill's only cost and nothing is paid).
        app(\App\Services\Jobs\CostPlan::class)->sync($bill);

        return redirect()->route('jobs.show', $jobId)->with('success', 'Expense removed.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'job_vehicle_id' => ['nullable', 'exists:job_vehicles,id'],
            'charge_head_id' => ['required', 'exists:charge_heads,id'],
            'vendor_id' => ['nullable', 'exists:vendors,id'],
            'narration_id' => ['nullable', 'exists:narrations,id'],
            'narration_text' => ['nullable', 'string', 'max:191'],
            'basis' => ['required', 'string', 'max:30'],
            'quantity' => ['required', 'numeric', 'min:0'],
            'rate' => ['required', 'numeric', 'min:0'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'exchange_rate' => ['required', 'numeric', 'min:0.000001'],
            'cgst_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sgst_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'igst_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_rcm' => ['nullable', 'boolean'],
            'rcm_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_provisional' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:' . \App\Models\ExpenseAttachment::MIMES, 'max:' . \App\Models\ExpenseAttachment::MAX_KB],
        ], [], ['attachments.*' => 'bill scan']) + [
            'is_rcm' => $request->boolean('is_rcm'),
            'is_provisional' => $request->boolean('is_provisional'),
        ];
    }

    private function formData(): array
    {
        return [
            'chargeHeads' => ChargeHead::where('is_active', true)->orderBy('sort_order')->get(),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'narrations' => Narration::where('is_active', true)->orderBy('text')->get(),
            'currencies' => Currency::where('is_active', true)->orderBy('code')->get(),
        ];
    }
}
