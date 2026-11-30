<?php

namespace App\Services\Mail;

use App\Models\Customer;
use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobVehicle;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\Jobs\JobChecklist;
use App\Support\Format;
use Illuminate\Support\Facades\URL;

/**
 * Turns a record into the `{placeholder}` values its email templates use. Every value is plain text except the tables,
 * which are built here with each cell escaped; anything a person typed (notes, names, remarks) is stripped of markup so
 * it can never be taken for the table markup the mail view lets through.
 */
class MailValues
{
    public function company(?\App\Models\BillingEntity $entity = null): string
    {
        return $entity?->name ?? config('app.name');
    }

    public function text(?string $value, string $fallback = '-'): string
    {
        $clean = trim(strip_tags((string) $value));

        return $clean === '' ? $fallback : $clean;
    }

    private function money(float|string|null $amount, ?string $currency = 'INR'): string
    {
        return ($currency ?: 'INR') . ' ' . Format::money($amount ?? 0);
    }

    private function date($date): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->format('d M Y') : '-';
    }

    /** @param array<int, string> $headers @param array<int, array<int, string>> $rows */
    public function table(array $headers, array $rows): string
    {
        $cell = 'style="border:1px solid #cbd5e1;padding:6px 8px;text-align:left;font-size:13px;"';
        $head = collect($headers)->map(fn ($h) => "<th {$cell}>" . e($h) . '</th>')->implode('');
        $body = collect($rows)->map(fn ($row) => '<tr>' . collect($row)->map(fn ($c) => "<td {$cell}>" . e((string) $c) . '</td>')->implode('') . '</tr>')->implode('');

        return '<table style="border-collapse:collapse;width:100%;"><tr>' . $head . '</tr>' . $body . '</table>';
    }

    // ------------------------------------------------------------------------------------------------ jobs

    /** @return array<string, string> */
    public function forJob(Job $job, string $note = ''): array
    {
        $job->loadMissing(['customer', 'billingEntity', 'loadingPoint', 'deliveryPoint', 'cargo', 'vehicles']);

        return [
            'customer' => $job->customer?->name ?? 'Sir/Madam',
            'job_no' => $job->job_no,
            'job_date' => $this->date($job->job_date),
            'route' => $this->text(($job->loadingPoint?->name ?? '-') . ' to ' . ($job->deliveryPoint?->name ?? '-')),
            'cargo' => $this->text($job->cargo?->name ?? $job->item_details),
            'vehicle_count' => (string) $job->vehicles->where('status', '!=', 'cancelled')->count(),
            'customer_ref' => $this->text($job->customer_order_no ?: $job->work_order_no),
            'status' => $job->statusLabel(),
            'company' => $this->company($job->billingEntity),
            'link' => route('jobs.show', $job),
            'note' => $this->text($note, ''),
            'loading_point' => $this->text($job->loadingPoint?->name),
            'weight' => $job->gross_weight ? rtrim(rtrim(number_format((float) $job->gross_weight, 3), '0'), '.') . ' ' . ($job->weight_type ?: '') : '-',
            'consignee' => $job->consignee?->name ?? 'Sir/Madam',
            'eta' => $job->eta ? $this->date($job->eta) : 'to be confirmed',
            'days_late' => (string) ($job->eta ? max(0, (int) $job->eta->copy()->startOfDay()->diffInDays(now()->startOfDay(), false)) : 0),
        ];
    }

    /** Where every vehicle on the job stands, one row each. */
    public function vehicleTable(Job $job): string
    {
        $job->loadMissing(['vehicles.milestones']);

        return $this->table(['Vehicle', 'LR', 'Latest milestone', 'Date', 'Status'], $job->vehicles->where('status', '!=', 'cancelled')->map(function (JobVehicle $v) {
            $milestone = $v->currentMilestone();

            return [$v->displayVehicleNo(), $v->lr_no ?: '-', $milestone?->name ?? 'Not started', $milestone?->actual_date ? $milestone->actual_date->format('d M') : '-', ucfirst(str_replace('_', ' ', $v->status))];
        })->values()->all());
    }

    /** @return array<string, string> */
    public function forVehicle(JobVehicle $vehicle, ?JobMilestone $milestone = null, string $note = ''): array
    {
        $job = $vehicle->job ?? $vehicle->job()->firstOrFail();
        $milestone ??= $vehicle->currentMilestone();

        return $this->forJob($job, $note) + [
            'vehicle_no' => $vehicle->displayVehicleNo(),
            'lr_no' => $vehicle->lr_no ?: '-',
            'milestone' => $milestone?->name ?? 'Not started',
            'milestone_date' => $this->date($milestone?->actual_date),
            'table' => $this->vehicleTable($job),
        ];
    }

    /** The job's values plus the delivery table, for the delivered notice. */
    public function forJobWithTable(Job $job, string $note = ''): array
    {
        return $this->forJob($job, $note) + ['table' => $this->vehicleTable($job)];
    }

    /** The papers still needed from the customer, as a list, taken from the job's checklist. */
    public function missingDocuments(Job $job): string
    {
        $missing = app(JobChecklist::class)->forJob($job)['items']->where('done', false)->pluck('type.name');

        return $missing->isEmpty() ? '-' : $missing->map(fn ($n) => '- ' . $n)->implode("\n");
    }

    /** What has been sent on, and how, as a list. */
    public function dispatchedDocuments(Job $job): string
    {
        $sent = $job->documentSubmissions()->with('documentType')->whereIn('state', ['sent', 'acknowledged'])->get();

        return $sent->isEmpty() ? '-' : $sent->map(fn ($s) => '- ' . ($s->documentType?->name ?? 'Document')
            . ($s->sent_on ? ', sent ' . $s->sent_on->format('d M Y') : '') . ($s->sent_mode ? ' by ' . $s->sent_mode : '') . ($s->reference_no ? ' (ref ' . $s->reference_no . ')' : ''))->implode("\n");
    }

    /** @return array{table: string, total: string} */
    public function detention(Job $job): array
    {
        $entries = $job->detentionEntries()->with('jobVehicle')->get();

        return [
            'table' => $this->table(['Vehicle', 'From', 'To', 'Days held', 'Chargeable days', 'Charge'], $entries->map(fn ($d) => [
                $d->jobVehicle?->displayVehicleNo() ?? '-', $this->date($d->clock_start_date), $this->date($d->clock_end_date), (string) $d->total_days,
                (string) $d->billable_chargeable_days, Format::money($d->billable_total),
            ])->all()),
            'total' => $this->money($entries->sum('billable_total')),
        ];
    }

    // ------------------------------------------------------------------------------------------------ money

    /** @return array<string, string> */
    public function forInvoice(Invoice $invoice, string $note = ''): array
    {
        $invoice->loadMissing(['customer', 'billingEntity', 'currency', 'job', 'againstInvoice']);
        $code = $invoice->currency?->code ?? 'INR';
        $days = $invoice->due_date ? max(0, (int) $invoice->due_date->copy()->startOfDay()->diffInDays(now()->startOfDay(), false)) : 0;

        return [
            'customer' => $invoice->customer?->name ?? 'Sir/Madam',
            'number' => $invoice->invoice_no,
            'total' => $this->money($invoice->grand_total, $code),
            'balance' => $this->money($invoice->balanceDue(), $code),
            'due_date' => $invoice->due_date?->format('d M Y') ?? 'receipt',
            'days_overdue' => (string) $days,
            'job_no' => $invoice->job?->job_no ?? '-',
            'against' => $invoice->againstInvoice?->invoice_no ?? '-',
            'company' => $this->company($invoice->billingEntity),
            'note' => $this->text($note, ''),
        ];
    }

    /** @return array<string, string> */
    public function forReceipt(Receipt $receipt, string $note = ''): array
    {
        $receipt->loadMissing(['customer', 'billingEntity', 'currency', 'allocations.invoice']);

        return [
            'customer' => $receipt->customer?->name ?? 'Sir/Madam',
            'receipt_no' => $receipt->receipt_no,
            'amount' => $this->money($receipt->amount, $receipt->currency?->code),
            'receipt_date' => $this->date($receipt->receipt_date),
            'mode' => $this->text($receipt->mode, 'transfer'),
            'reference' => $this->text($receipt->reference_no),
            'invoices' => $receipt->allocations->isEmpty() ? 'on account (not yet applied to an invoice)' : $receipt->allocations->map(fn ($a) => ($a->invoice?->invoice_no ?? 'invoice') . ' (' . Format::money($a->amount) . ')')->implode(', '),
            'balance' => $this->money($receipt->customer?->outstandingAmount() ?? 0),
            'company' => $this->company($receipt->billingEntity),
            'note' => $this->text($note, ''),
        ];
    }

    /** @return array<string, string> */
    public function forQuotation(Quotation $quotation, string $note = ''): array
    {
        $quotation->loadMissing(['customer', 'vendor', 'billingEntity', 'currency']);

        return [
            'customer' => $quotation->customer?->name ?? 'Sir/Madam',
            'vendor' => $quotation->vendor?->name ?? 'Sir/Madam',
            'number' => $quotation->quotation_no,
            'total' => $this->money($quotation->grand_total, $quotation->currency?->code),
            'valid_until' => $quotation->valid_until?->format('d M Y') ?? 'further notice',
            'company' => $this->company($quotation->billingEntity),
            'link' => $quotation->direction === 'sale' ? URL::temporarySignedRoute('quotations.public', now()->addDays(30), $quotation) : route('quotations.show', $quotation),
            'note' => $this->text($note, ''),
        ];
    }

    /** @return array<string, string> */
    public function forVendorPayment(VendorPayment $payment, string $note = ''): array
    {
        $payment->loadMissing(['vendor', 'currency', 'allocations.vendorBill', 'lrRegister.job:id,job_no']);

        // A truck's trip advance or balance paid on its LR: name the truck, so a transporter with many trips can match it.
        $lr = $payment->lrRegister;
        if ($lr && $payment->allocations->isEmpty()) {
            $paidFor = 'LR ' . $lr->lr_no . ($lr->vehicle_no ? " ({$lr->vehicle_no})" : '') . ($lr->job ? ', job ' . $lr->job->job_no : '')
                . ': ' . ($payment->lr_part === 'balance' ? 'Trip balance' : 'Trip advance');
        }

        return [
            'vendor' => $payment->vendor?->name ?? 'Sir/Madam',
            'payment_no' => $payment->payment_no,
            'amount' => $this->money($payment->amount, $payment->currency?->code),
            'payment_date' => $this->date($payment->payment_date),
            'mode' => $this->text($payment->mode, 'transfer'),
            'reference' => $this->text($payment->reference_no),
            'table' => $payment->allocations->isEmpty()
                ? $this->table(['Applied to', 'Amount'], [[$paidFor ?? ($payment->is_advance ? 'Advance' : 'On account'), Format::money($payment->amount)]])
                : $this->table(['Bill', 'Bill date', 'Amount paid'], $payment->allocations->map(fn ($a) => [$a->vendorBill?->bill_no ?? '-', $this->date($a->vendorBill?->bill_date), Format::money($a->amount)])->all()),
            'company' => $this->company(),
            'note' => $this->text($note, ''),
        ];
    }

    /** @return array<string, string> */
    public function forStatement(Customer $customer, string $note = ''): array
    {
        $open = Invoice::query()->where('customer_id', $customer->id)->receivable()->orderBy('invoice_date')->get();

        return [
            'customer' => $customer->name,
            'date' => now()->format('d M Y'),
            'outstanding' => $this->money($customer->outstandingAmount()),
            'table' => $this->table(['Document', 'Date', 'Due', 'Total', 'Balance'], $open->map(fn (Invoice $i) => [
                ($i->type === 'credit_note' ? 'Credit note ' : 'Invoice ') . $i->invoice_no, $this->date($i->invoice_date), $this->date($i->due_date),
                Format::money($i->signed('grand_total_inr')), Format::money($i->signedBalance()),
            ])->all()),
            'company' => $this->company(),
            'note' => $this->text($note, ''),
        ];
    }

    // ------------------------------------------------------------------------------------------------ internal

    /** @return array<string, string> */
    public function forExpense(ExpenseEntry $expense, ?User $actor = null, string $decision = '', string $reason = ''): array
    {
        $expense->loadMissing(['job', 'vendor', 'creator']);

        return [
            'user' => $actor?->name ?? $expense->creator?->name ?? 'A colleague',
            'decision' => $decision,
            'job_no' => $expense->job?->job_no ?? '-',
            'description' => $this->text($expense->narration_text ?? $expense->chargeHead?->name),
            'amount' => $this->money($expense->total_amount_inr),
            'vendor' => $expense->vendor?->name ?? '-',
            'reason' => $reason === '' ? '' : 'Reason: ' . $this->text($reason),
            'link' => $expense->job ? route('jobs.show', $expense->job) : route('expenses.index'),
            'company' => $this->company(),
        ];
    }

    /** @return array<string, string> */
    public function forVendorBill(VendorBill $bill, ?User $actor = null): array
    {
        $bill->loadMissing(['vendor', 'job']);

        return [
            'user' => $actor?->name ?? 'A colleague',
            'vendor' => $bill->vendor?->name ?? '-',
            'bill_no' => $bill->bill_no,
            'amount' => $this->money($bill->payable_amount),
            'due_date' => $this->date($bill->due_date),
            'job_no' => $bill->job?->job_no ?? '-',
            'link' => route('vendor-bills.show', $bill),
            'company' => $this->company(),
        ];
    }

    /** @return array<string, string> */
    public function forUser(User $user): array
    {
        return ['name' => $user->name, 'email' => $user->email, 'role' => $user->role?->name ?? 'a user', 'link' => route('login'), 'company' => $this->company()];
    }

    /**
     * @param  array<int, array{label: string, count: int, href: string}>  $items
     * @return array<string, string>
     */
    public function forDigest(User $user, array $items): array
    {
        return [
            'name' => explode(' ', $user->name)[0],
            'date' => now()->format('d M Y'),
            'count' => (string) array_sum(array_column($items, 'count')),
            'table' => $this->table(['What needs attention', 'Open'], collect($items)->map(fn ($i) => [$i['label'], $i['href']])->all()),
            'link' => route('dashboard'),
            'company' => $this->company(),
        ];
    }
}
