<?php

namespace App\Services\Push;

use App\Models\Invoice;
use App\Models\Job;
use App\Models\Quotation;
use App\Services\Mail\PortalMailer;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * The text of a phone push. It is a fixed line per event, never the email subject, so no amount, GSTIN or party
 * name can reach a lock screen. A job / shipment / document reference may follow the line.
 */
class PushLines
{
    public const FALLBACK = 'New update in Example Logistics';

    public const LINES = [
        'portal.shipment_booked' => 'Shipment booked',
        'portal.unit_delivered' => 'Delivered, proof of delivery ready',
        'portal.delay_alert' => 'A shipment is running late',
        'portal.document_requested' => 'A document is needed from you',
        'portal.quotation_waiting' => 'A quotation is waiting for your answer',
        'portal.invoice_issued' => 'New invoice',
        'portal.query_answered' => 'Reply to your query',
        'portal.upload_reviewed' => 'Your document was reviewed',
        'portal.dispute_resolved' => 'Your invoice dispute was answered',
        'portal.payment_reviewed' => 'Your payment was reviewed',
        'portal.payment_advised' => 'Customer payment to check',
        'portal.signup_waiting' => 'New customer sign-up to review',
        'portal.query_raised' => 'New customer query',
        'portal.upload_received' => 'Customer document to review',
        'portal.dispute_raised' => 'Invoice disputed by a customer',
        'expense.submitted' => 'Expense waiting for your approval',
        'expense.decided' => 'Your expense was decided',
        'vendor_bill.submitted' => 'Vendor bill waiting for your approval',
        'compliance.hold' => 'Compliance hold on a job',
        'compliance.signed_off' => 'Compliance signed off',
        'booking.requested' => 'New booking request',
        'job.ready_to_bill' => 'Job ready to bill',
        'quotation.decided' => 'Quotation decided',
    ];

    public static function for(string $key, ?string $reference = null): string
    {
        $line = self::LINES[$key] ?? self::FALLBACK;

        return $reference !== null && $reference !== '' ? $line . ' · ' . $reference : $line;
    }

    /**
     * The reference that may follow the line: a job number, invoice number or quotation number, from the record the
     * event is about (or its job). Never a name or an amount. Null when there is none.
     */
    public static function referenceOf(mixed $related): ?string
    {
        try {
            $value = match (true) {
                $related instanceof Job => $related->job_no,
                $related instanceof Invoice => $related->invoice_no,
                $related instanceof Quotation => $related->quotation_no,
                $related instanceof Model && method_exists($related, 'job') => $related->job?->job_no,
                default => null,
            };
        } catch (Throwable) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** The customer preference group that can switch this push off, if any. */
    public static function group(string $key): ?string
    {
        return PortalMailer::preferenceFor($key);
    }
}
