<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\NumberSequence;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\Payables\VendorPayables;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * The payable side: a transporter's or agent's bill against a job, its GST and
 * TDS breakup, and the payments made against it.
 */
class VendorBillController extends Controller
{
    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('vendor_bills.view');

        $base = VendorBill::query();

        $filtered = (clone $base)
            ->with(['vendor', 'job.customer', 'currency'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = trim($request->input('q'));

                $vendorIds = \App\Support\Search::vendorIds($term);
                $jobIds = \App\Support\Search::jobNoIds($term);
                $query->where(fn ($q) => $q->where('bill_no', 'like', \App\Support\Search::prefix($term))
                    ->orWhereIn('vendor_id', $vendorIds)
                    ->orWhereIn('job_id', $jobIds));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('vendor_id'), fn ($q) => $q->where('vendor_id', $request->input('vendor_id')))
            // From the dashboard: MSME vendor bills past, or close to, the 45 days the law allows.
            ->when(in_array($request->input('msme'), ['late', 'soon'], true), function ($q) use ($request) {
                $limit = today()->subDays(\App\Services\Payables\MsmePayments::DAYS)->toDateString();
                $q->whereIn('id', app(\App\Services\Payables\MsmePayments::class)->unpaid()->select('id'))
                    ->when($request->input('msme') === 'late', fn ($q) => $q->whereDate('bill_date', '<', $limit), fn ($q) => $q->whereDate('bill_date', '>=', $limit)->whereDate('bill_date', '<=', today()->subDays(\App\Services\Payables\MsmePayments::DAYS - 7)->toDateString()));
            })
            ->latest('bill_date')
            ->latest('id');

        // The whole filtered list, not just this page.
        if (\App\Support\Spreadsheet::wanted($request)) {
            $this->authorize('vendor_bills.export');

            return \App\Support\Spreadsheet::download('vendor-bills-' . now()->format('Y-m-d'), [
                'Bill no', 'Bill date', 'Due date', 'Vendor', 'Job', 'Customer', 'Currency', 'Before GST', 'CGST', 'SGST', 'IGST',
                'TDS', 'Debit note', 'Total', 'Payable', 'Paid', 'Balance', 'Status',
            ], $filtered->lazy(500), fn (VendorBill $b) => [
                $b->bill_no, $b->bill_date, $b->due_date, $b->vendor?->name, $b->job?->job_no, $b->job?->customer?->name, $b->currency?->code,
                (float) $b->basic_amount, (float) $b->cgst_amount, (float) $b->sgst_amount, (float) $b->igst_amount, (float) $b->tds_amount,
                (float) $b->debit_note_amount, (float) $b->total_amount, (float) $b->payable_amount, (float) $b->paid_amount,
                round((float) $b->payable_amount - (float) $b->paid_amount, 2), \Illuminate\Support\Str::headline($b->status),
            ]);
        }

        $bills = $filtered->paginate(\App\Support\Pager::size(25))->withQueryString();

        $outstanding = (clone $base)
            ->whereIn('status', ['approved', 'part_paid'])
            ->selectRaw('COALESCE(SUM(payable_amount - paid_amount), 0) AS total')
            ->value('total');

        return view('vendor-bills.index', [
            'bills' => $bills,
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'outstanding' => $outstanding,
                'pending' => (clone $base)->where('status', 'submitted')->count(),
                'overdue' => (clone $base)
                    ->whereIn('status', ['approved', 'part_paid'])
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', now())
                    ->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('vendor_bills.create');

        // Opened from a job's Cost and Sell tab: the vendor, the job and its costs from that vendor not yet on a bill,
        // ticked, with the amounts added up, so the bill only needs its number and date.
        $linkable = collect();
        $prefill = [];
        if ($request->filled(['vendor_id', 'job_id'])) {
            $linkable = ExpenseEntry::where('job_id', $request->integer('job_id'))->where('vendor_id', $request->integer('vendor_id'))
                ->whereNull('vendor_bill_id')->where('status', '!=', 'rejected')->with('chargeHead:id,name')->orderBy('id')->get();
            $chosen = $linkable->whereIn('id', array_map('intval', (array) $request->input('expense_ids', $linkable->pluck('id')->all())));
            $sum = fn (string $f) => round((float) $chosen->sum(fn ($e) => (float) $e->{$f} * ((float) $e->exchange_rate ?: 1)), 2);
            $prefill = ['vendor_id' => $request->integer('vendor_id'), 'job_id' => $request->integer('job_id'),
                'basic_amount' => $sum('basic_amount'), 'cgst_amount' => $sum('cgst_amount'), 'sgst_amount' => $sum('sgst_amount'), 'igst_amount' => $sum('igst_amount')];
        }

        $form = $this->formData();
        // The job it came from is offered even when it is no longer among the open jobs listed.
        if (($prefill['job_id'] ?? null) && ! $form['jobs']->contains('id', $prefill['job_id'])) {
            $form['jobs']->prepend(Job::select(['id', 'job_no'])->find($prefill['job_id']));
        }

        return view('vendor-bills.form', $form + [
            'bill' => new VendorBill([
                'bill_date' => now()->toDateString(),
                'exchange_rate' => 1,
                'status' => 'draft',
            ] + $prefill),
            'linkable' => $linkable,
            'linkedIds' => array_map('intval', (array) $request->input('expense_ids', $linkable->pluck('id')->all())),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('vendor_bills.create');

        $data = $this->validated($request);
        $data = $this->withTotals($data, $request);

        $bill = VendorBill::create($data);

        $this->linkExpenses($bill, $request->input('expense_ids', []));

        // Entered from a job's Cost and Sell tab: back to it.
        if ($request->boolean('back_to_job') && $bill->job_id) {
            return redirect()->route('jobs.show', $bill->job_id)->withFragment('tab-costs')->with('success', "Vendor bill {$bill->bill_no} captured and linked to the job's costs.");
        }

        return redirect()->route('vendor-bills.show', $bill)
            ->with('success', "Bill {$bill->bill_no} captured.");
    }

    public function show(VendorBill $vendorBill): View
    {
        $this->authorize('vendor_bills.view');

        $vendorBill->load(['vendor', 'job.customer', 'currency']);

        return view('vendor-bills.show', [
            'bill' => $vendorBill,
            'expenses' => ExpenseEntry::where('vendor_bill_id', $vendorBill->id)
                ->with(['chargeHead', 'jobVehicle'])
                ->get(),
            'payments' => VendorPayment::whereHas(
                'allocations',
                fn ($q) => $q->where('vendor_bill_id', $vendorBill->id)
            )->with('allocations')->get(),
        ]);
    }

    public function edit(VendorBill $vendorBill): View
    {
        $this->authorize('vendor_bills.edit');

        abort_if(
            in_array($vendorBill->status, ['paid', 'part_paid'], true),
            403,
            'A bill with payments against it cannot be edited.'
        );

        return view('vendor-bills.form', $this->formData() + ['bill' => $vendorBill]);
    }

    public function update(Request $request, VendorBill $vendorBill): RedirectResponse
    {
        $this->authorize('vendor_bills.edit');

        abort_if(in_array($vendorBill->status, ['paid', 'part_paid'], true), 403);

        $data = $this->withTotals($this->validated($request, $vendorBill), $request, $vendorBill);
        $vendorBill->update($data);

        return redirect()->route('vendor-bills.show', $vendorBill)->with('success', 'Bill updated.');
    }

    /** Approves a bill for payment (Admin by default): only once its scan is attached and every cost on it is approved. */
    public function approve(Request $request, VendorBill $vendorBill): RedirectResponse
    {
        $this->authorize('vendor_bills.approve');

        try {
            app(VendorPayables::class)->approve($vendorBill, $request->user()->id);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        return back()->with('success', "Bill {$vendorBill->bill_no} approved for payment.");
    }

    /** Changes a bill's TDS rate (0 for none) before anything is paid on it; the TDS and net to pay follow. */
    public function tds(Request $request, VendorBill $vendorBill): RedirectResponse
    {
        $this->authorize('vendor_bills.edit');

        $data = $request->validate([
            'tds_percent' => ['required', 'numeric', 'min:0', 'max:' . VendorPayables::MAX_TDS_PERCENT],
        ], [], ['tds_percent' => 'TDS %']);

        try {
            app(VendorPayables::class)->setTds($vendorBill, (float) $data['tds_percent']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        return back()->with('success', "TDS on bill {$vendorBill->bill_no} set to " . rtrim(rtrim(number_format((float) $data['tds_percent'], 3), '0'), '.') . '%.');
    }

    /** Pay vendors: every bill still to pay across jobs, most urgent first, to decide what to approve and pay. */
    public function payments(Request $request): View
    {
        $this->authorize('vendor_payments.view');

        $payables = app(VendorPayables::class);
        $show = in_array($request->input('show'), ['approval', 'pay', 'overdue', 'msme'], true) ? $request->input('show') : '';
        $vendorId = $request->integer('vendor_id') ?: null;

        return view('vendor-payments.index', [
            'bills' => $payables->open($show, $vendorId)->paginate(50)->withQueryString(),
            'totals' => $payables->totals($payables->open()->get()),
            'show' => $show,
            'vendors' => Vendor::whereIn('id', VendorBill::whereIn('status', VendorPayables::OPEN)->select('vendor_id'))->orderBy('name')->get(['id', 'name']),
            'payables' => $payables,
        ]);
    }

    /** Payments by job: every open vendor bill and LR advance / balance, grouped under its job, most urgent job first. */
    public function byJob(Request $request): View
    {
        $this->authorize('vendor_payments.view');

        $show = in_array($request->input('show'), \App\Services\Payables\JobPayables::SHOWS, true) ? (string) $request->input('show') : '';
        $vendorId = $request->integer('vendor_id') ?: null;
        $groups = app(\App\Services\Payables\JobPayables::class)->groups($request->user(), $show, $vendorId);
        $page = max(1, $request->integer('page', 1));

        return view('payables.by-job', [
            'groups' => new \Illuminate\Pagination\LengthAwarePaginator($groups->forPage($page, 20)->values(), $groups->count(), 20, $page,
                ['path' => $request->url(), 'query' => $request->query()]),
            'owed' => round($groups->sum('owed'), 2),
            'show' => $show,
            'vendors' => Vendor::where(fn ($q) => $q->whereIn('id', VendorBill::whereIn('status', VendorPayables::OPEN)->select('vendor_id'))
                ->orWhereIn('id', \App\Models\LrRegister::where('status', 'used')->whereNotNull('trip_freight')->whereNull('balance_paid_on')->select('transporter_id')))
                ->orderBy('name')->get(['id', 'name']),
            'payables' => app(VendorPayables::class),
        ]);
    }

    public function destroy(VendorBill $vendorBill): RedirectResponse
    {
        $this->authorize('vendor_bills.delete');

        abort_if($vendorBill->paid_amount > 0, 403, 'A bill with payments against it cannot be deleted.');

        $vendorBill->delete();

        return redirect()->route('vendor-bills.index')->with('success', 'Bill removed.');
    }

    /**
     * Records a payment and applies it across the chosen bills, updating each
     * bill's paid amount and status from its allocations.
     */
    public function pay(Request $request): RedirectResponse
    {
        $this->authorize('vendor_payments.create');

        $data = $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'mode' => ['nullable', 'string', 'max:30'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'is_advance' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'allocations' => ['nullable', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $allocations = collect($data['allocations'] ?? [])->filter(fn ($a) => (float) $a > 0);

        if ((float) $allocations->sum() > (float) $data['amount'] + 0.001) {
            return back()->withInput()->with('error', 'The amounts allocated exceed the payment amount.');
        }

        // Money goes only to bills approved for payment, and only to the vendor's own bills.
        $notReady = VendorBill::whereIn('id', $allocations->keys())
            ->where(fn ($q) => $q->whereNotIn('status', ['approved', 'part_paid'])->orWhere('vendor_id', '!=', $data['vendor_id']))
            ->pluck('bill_no');
        if ($notReady->isNotEmpty()) {
            return back()->withInput()->with('error', 'Not approved for payment yet: bill ' . $notReady->implode(', ') . '. Admin approves a bill before it is paid.');
        }

        $payment = DB::transaction(function () use ($data, $allocations, $request) {
            $payment = VendorPayment::create([
                'payment_no' => NumberSequence::nextFor('vendor_payment', null, null, null, [
                    'prefix' => 'VP', 'padding' => 5, 'format' => '{PREFIX}/{SEQ}',
                ]),
                'vendor_id' => $data['vendor_id'],
                'payment_date' => $data['payment_date'],
                'amount' => $data['amount'],
                'currency_id' => $data['currency_id'] ?? null,
                'mode' => $data['mode'] ?? null,
                'reference_no' => $data['reference_no'] ?? null,
                'is_advance' => $request->boolean('is_advance'),
                'remarks' => $data['remarks'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            foreach ($allocations as $billId => $amount) {
                $bill = VendorBill::lockForUpdate()->find($billId);

                if (! $bill) {
                    continue;
                }

                $due = round((float) $bill->payable_amount - (float) $bill->paid_amount, 4);
                $applied = min((float) $amount, $due);

                if ($applied <= 0) {
                    continue;
                }

                $payment->allocations()->create(['vendor_bill_id' => $bill->id, 'amount' => $applied]);

                $paid = round((float) $bill->paid_amount + $applied, 4);

                $bill->update([
                    'paid_amount' => $paid,
                    'status' => $paid >= (float) $bill->payable_amount - 0.001 ? 'paid' : 'part_paid',
                ]);
            }

            return $payment;
        });

        app(\App\Services\Mail\JobMailer::class)->vendorPaid($payment->fresh());

        // Paid from a job's Cost and Sell tab: back to it.
        if ($request->filled('back_to_job')) {
            return redirect()->route('jobs.show', $request->integer('back_to_job'))->withFragment('tab-costs')
                ->with('success', "Vendor payment {$payment->payment_no} recorded.");
        }

        // Paid from the Pay vendors list: back to it, with its filters.
        if ($request->filled('back_to_payments')) {
            $back = (string) $request->input('back_to_payments');

            // The Pay vendors list, the dashboard's "Payments to make" or the Payments by job page.
            $allowed = collect([route('vendor-payments.index'), route('dashboard'), route('payables.by-job')])->contains(fn ($start) => str_starts_with($back, $start));

            return redirect()->to($allowed ? $back : route('vendor-payments.index'))
                ->with('success', "Vendor payment {$payment->payment_no} recorded.");
        }

        return redirect()->route('vendor-bills.index')->with('success', 'Vendor payment recorded.');
    }

    /** Payable register with ageing, by vendor. */
    public function ageing(Request $request): View
    {
        $this->authorize('vendor_bills.view');

        $bills = VendorBill::whereIn('status', ['approved', 'part_paid'])
            ->with('vendor')
            ->when($request->filled('vendor_id'), fn ($q) => $q->where('vendor_id', $request->input('vendor_id')))
            // From the dashboard: MSME vendor bills past, or close to, the 45 days the law allows.
            ->when(in_array($request->input('msme'), ['late', 'soon'], true), function ($q) use ($request) {
                $limit = today()->subDays(\App\Services\Payables\MsmePayments::DAYS)->toDateString();
                $q->whereIn('id', app(\App\Services\Payables\MsmePayments::class)->unpaid()->select('id'))
                    ->when($request->input('msme') === 'late', fn ($q) => $q->whereDate('bill_date', '<', $limit), fn ($q) => $q->whereDate('bill_date', '>=', $limit)->whereDate('bill_date', '<=', today()->subDays(\App\Services\Payables\MsmePayments::DAYS - 7)->toDateString()));
            })
            ->get();

        $empty = ['Not due' => 0.0, '0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];
        $buckets = $empty;
        $byVendor = [];

        foreach ($bills as $bill) {
            $balance = round((float) $bill->payable_amount - (float) $bill->paid_amount, 4);

            if ($balance <= 0) {
                continue;
            }

            $days = $bill->due_date ? (int) $bill->due_date->diffInDays(now(), false) : null;

            $bucket = match (true) {
                $days === null, $days <= 0 => 'Not due',
                $days <= 30 => '0-30',
                $days <= 60 => '31-60',
                $days <= 90 => '61-90',
                default => '90+',
            };

            $name = $bill->vendor?->name ?? 'Unknown';

            $buckets[$bucket] += $balance;
            $byVendor[$name] ??= $empty + ['Total' => 0.0];
            $byVendor[$name][$bucket] += $balance;
            $byVendor[$name]['Total'] += $balance;
        }

        ksort($byVendor);

        return view('vendor-bills.ageing', [
            'buckets' => $buckets,
            'byVendor' => $byVendor,
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    // ------------------------------------------------------------------ helpers

    private function validated(Request $request, ?VendorBill $bill = null): array
    {
        $unique = 'unique:vendor_bills,bill_no' . ($bill ? ",{$bill->id}" : '');

        return $request->validate([
            'vendor_id' => ['required', 'exists:vendors,id'],
            'job_id' => ['nullable', 'exists:jobs,id'],
            'bill_no' => ['required', 'string', 'max:60'],
            'bill_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:bill_date'],
            'basic_amount' => ['required', 'numeric', 'min:0'],
            'cgst_amount' => ['nullable', 'numeric', 'min:0'],
            'sgst_amount' => ['nullable', 'numeric', 'min:0'],
            'igst_amount' => ['nullable', 'numeric', 'min:0'],
            'tds_amount' => ['nullable', 'numeric', 'min:0'],
            'debit_note_amount' => ['nullable', 'numeric', 'min:0'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'exchange_rate' => ['required', 'numeric', 'min:0.000001'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:200'],
            'expense_ids' => ['nullable', 'array'],
        ]);
    }

    /**
     * Total is basic plus tax; payable is that less TDS withheld and any debit
     * note raised against the vendor.
     */
    private function withTotals(array $data, Request $request, ?VendorBill $bill = null): array
    {
        $basic = (float) $data['basic_amount'];
        $tax = (float) ($data['cgst_amount'] ?? 0) + (float) ($data['sgst_amount'] ?? 0) + (float) ($data['igst_amount'] ?? 0);

        // A TDS amount typed here replaces the bill's TDS rate: the amount stays as typed.
        if ($bill && $bill->tds_percent !== null && abs((float) ($data['tds_amount'] ?? 0) - (float) $bill->tds_amount) > 0.009) {
            $data['tds_percent'] = null;
        }

        // A bill made from the job's cost plan keeps its rows' round-off (rupee rounding); one typed here has none.
        $data['total_amount'] = round($basic + $tax + (float) ($bill?->round_off ?? 0), 4);
        $data['payable_amount'] = round(
            $data['total_amount'] - (float) ($data['tds_amount'] ?? 0) - (float) ($data['debit_note_amount'] ?? 0),
            4
        );

        if (! $bill) {
            $data['status'] = 'submitted';
        }

        if ($request->hasFile('attachment')) {
            // Scanned bills live outside the webroot.
            $data['attachment_path'] = $request->file('attachment')->store('vendor-bills', 'local');
        }

        unset($data['attachment'], $data['expense_ids']);

        return $data;
    }

    /** Ties already-booked expense lines to this bill. */
    private function linkExpenses(VendorBill $bill, array $expenseIds): void
    {
        if ($expenseIds === []) {
            return;
        }

        ExpenseEntry::whereIn('id', $expenseIds)
            ->where('vendor_id', $bill->vendor_id)
            ->update(['vendor_bill_id' => $bill->id]);
    }

    private function formData(): array
    {
        return [
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'jobs' => Job::open()->orderByDesc('job_date')->limit(200)->get(['id', 'job_no']),
            'currencies' => Currency::where('is_active', true)->orderBy('code')->get(),
        ];
    }
}
