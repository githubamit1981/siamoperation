<?php

namespace App\Services\Mail;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\NotificationTemplate;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\VendorPayment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Prepares an email a person sends by hand from a screen: which templates apply to the record in front of them, who it
 * should go to, and exactly what it will say. The same draft is used for the preview and for the send, so what is
 * previewed is what goes.
 */
class MailComposer
{
    /** The job statuses at which each job email is offered on the job page; an email not listed is always offered. */
    private const JOB_STAGES = [
        'job.confirmed' => ['draft', 'confirmed'],
        'transporter.vehicle_request' => ['draft', 'confirmed', 'in_transit'],
        'shipment.delayed' => ['confirmed', 'in_transit', 'under_clearance'],
        'consignee.pre_alert' => ['confirmed', 'in_transit', 'under_clearance'],
        'documents.request' => ['in_transit', 'under_clearance', 'delivered', 'docs_pending', 'billing_pending'],
        'detention.notice' => ['in_transit', 'under_clearance', 'delivered', 'docs_pending', 'billing_pending', 'billed'],
        'shipment.delivered' => ['delivered', 'docs_pending', 'billing_pending', 'billed'],
        'documents.dispatched' => ['delivered', 'docs_pending', 'billing_pending', 'billed', 'closed'],
        'job.cancelled' => ['cancelled'],
    ];

    /** What a person needs to be allowed to send, by kind of record. */
    private const PERMISSION = [
        'job' => 'jobs.edit', 'vehicle' => 'jobs.edit', 'invoice' => 'invoices.create', 'receipt' => 'receipts.create',
        'quotation' => 'quotations.edit', 'vendor_payment' => 'vendor_payments.create', 'customer' => 'invoices.create',
    ];

    private const MODELS = [
        'job' => Job::class, 'vehicle' => JobVehicle::class, 'invoice' => Invoice::class, 'receipt' => Receipt::class,
        'quotation' => Quotation::class, 'vendor_payment' => VendorPayment::class, 'customer' => Customer::class,
    ];

    public function __construct(private readonly MailValues $values, private readonly JobMailer $mailer)
    {
    }

    public static function permission(string $context): string
    {
        return self::PERMISSION[$context] ?? throw new InvalidArgumentException("Unknown mail context {$context}.");
    }

    public function find(string $context, int $id): Model
    {
        $class = self::MODELS[$context] ?? throw new InvalidArgumentException("Unknown mail context {$context}.");

        return $class::query()->findOrFail($id);
    }

    /** The job an email is about, for checking that the sender may see it. */
    public function jobOf(Model $model): ?Job
    {
        return match (true) {
            $model instanceof Job => $model,
            $model instanceof JobVehicle => $model->job,
            $model instanceof Invoice => $model->job,
            default => null,
        };
    }

    /**
     * The templates that make sense for this record right now. An invoice offers reminders while it is unpaid, a credit
     * note offers the credit-note email; a purchase quotation offers the vendor enquiry rather than the customer ones.
     *
     * @return array<string, array<string, mixed>>
     */
    public function options(string $context, Model $model): array
    {
        $templates = MailCatalog::manualFor($context);

        return array_filter($templates, function (array $def, string $key) use ($model) {
            return match (true) {
                $model instanceof Invoice => match ($model->type) {
                    'credit_note' => $key === 'credit_note.sent',
                    'debit_note' => $key === 'debit_note.sent',
                    'proforma' => false,
                    default => in_array($key, ['invoice.reminder', 'invoice.overdue'], true) && $model->isIssued() && $model->balanceDue() > 0,
                },
                $model instanceof Quotation => $model->direction === 'purchase' ? $key === 'vendor.rate_enquiry' : $key !== 'vendor.rate_enquiry' && $key !== 'quotation.sent',
                // A job offers only the emails that fit where it is: no "running late" once delivered, no "cancelled" while live.
                $model instanceof Job => in_array($model->status, self::JOB_STAGES[$key] ?? [$model->status], true),
                default => true,
            };
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @return array{key: string, to: ?string, name: ?string, subject: string, body: string, preview: string, attachment: ?array{name: string, mime: string, data: string}, values: array<string, string>, related: Model, template: NotificationTemplate, audience: string}
     */
    public function draft(string $key, Model $model, string $note = ''): array
    {
        $def = MailCatalog::get($key) ?? throw new InvalidArgumentException("Unknown email {$key}.");
        $template = NotificationTemplate::where('key', $key)->first();

        if (! $template || ! $template->is_active) {
            throw new \RuntimeException('This email is switched off or has no template. Check Master data > Email templates.');
        }

        [$values, $party, $attachment] = $this->resolve($key, $model, $note);
        $message = $template->render($values);

        return [
            'key' => $key,
            'to' => $party ? $this->mailer->address($party) : null,
            'name' => $party->name ?? null,
            'subject' => $message['subject'],
            'body' => $message['body'],
            'preview' => trim(preg_replace('#<table.*?</table>#s', '[a table appears here in the email]', $message['body'])),
            'attachment' => $attachment,
            'values' => $values,
            'related' => $model,
            'template' => $template,
        ] + ['audience' => $def['audience']];
    }

    /** @return array{0: array<string, string>, 1: ?Model, 2: ?array} values, the party it goes to, an attachment */
    private function resolve(string $key, Model $model, string $note): array
    {
        if ($model instanceof Job) {
            $values = $this->values->forJob($model, $note);

            return match ($key) {
                'shipment.delivered' => [$values + ['table' => $this->values->vehicleTable($model)], $model->customer, null],
                'documents.request' => [$values + ['missing_documents' => $this->values->missingDocuments($model)], $model->customer, null],
                'documents.dispatched' => [$values + ['documents' => $this->values->dispatchedDocuments($model)], $model->customer, null],
                'detention.notice' => [$values + ['table' => $this->values->detention($model)['table'], 'detention_total' => $this->values->detention($model)['total']], $model->customer, null],
                'consignee.pre_alert' => [$values + ['table' => $this->values->vehicleTable($model)], $model->consignee, null],
                'transporter.vehicle_request' => [$values + ['vendor' => $this->mailer->vendorFor($model)?->name ?? 'Sir/Madam'], $this->mailer->vendorFor($model), null],
                default => [$values, $model->customer, null],
            };
        }

        if ($model instanceof JobVehicle) {
            return [$this->values->forVehicle($model, null, $note), $model->job->customer, null];
        }

        if ($model instanceof Invoice) {
            $model->loadMissing(['customer', 'billingEntity', 'job', 'lines']);

            return [$this->values->forInvoice($model, $note), $model->customer, $this->invoicePdf($model)];
        }

        if ($model instanceof Receipt) {
            return [$this->values->forReceipt($model, $note), $model->customer, null];
        }

        if ($model instanceof Quotation) {
            return [$this->values->forQuotation($model, $note), $model->direction === 'purchase' ? $model->vendor : $model->customer, null];
        }

        if ($model instanceof VendorPayment) {
            return [$this->values->forVendorPayment($model, $note), $model->vendor, null];
        }

        if ($model instanceof Customer) {
            return [$this->values->forStatement($model, $note), $model, null];
        }

        throw new InvalidArgumentException('No email can be drawn up for this record.');
    }

    /** @return array{name: string, mime: string, data: string} */
    public function invoicePdf(Invoice $invoice): array
    {
        $invoice->load(['customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.bank', 'billingEntity.country', 'job', 'currency', 'lines']);

        return [
            'name' => ($invoice->type === 'credit_note' ? 'Credit note ' : ($invoice->type === 'debit_note' ? 'Debit note ' : 'Invoice ')) . str_replace(['/', '\\'], '-', $invoice->invoice_no) . '.pdf',
            'mime' => 'application/pdf',
            'data' => Pdf::loadView('invoices.print', ['invoice' => $invoice, 'pdf' => true])->setPaper('a4')->output(),
        ];
    }
}
