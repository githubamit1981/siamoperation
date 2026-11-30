<?php

namespace App\Services\Mail;

/**
 * Every email the system can send, in one place: who it is for, which record it is about, what makes it go out, the
 * placeholders it may use and its default wording. The seeder writes these into Master data > Email templates (an edit made
 * there is never overwritten), the sender checks against them, and `siam:mail-check` reports on them.
 *
 * `audience`: customer, consignee, vendor (transporters and other suppliers) or internal (staff).
 * `manual`:   a person can send it from the screen named by `context`.
 * `auto`:     the system may send it on its own (an event or the scheduler) once the template's "send automatically" is on.
 *             Emails to outside parties start switched off, so nothing reaches a customer or supplier until Admin decides.
 * `essential`: the one exception: an account email the customer portal cannot work without (confirming the email on a
 *             sign-up, approval or refusal). It answers the customer's own request, so it starts switched on.
 */
class MailCatalog
{
    /** Placeholders shared by every email that is about a job. */
    private const JOB = ['customer', 'job_no', 'job_date', 'route', 'cargo', 'vehicle_count', 'customer_ref', 'status', 'company', 'link', 'note'];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $job = self::JOB;

        return [
            // ---------------------------------------------------------------- customer: the job
            'job.confirmed' => [
                'name' => 'Booking confirmed', 'audience' => 'customer', 'context' => 'job', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When a job is confirmed, or from the job page.',
                'placeholders' => $job,
                'subject' => 'Booking confirmed: {job_no}',
                'body' => "Dear {customer},\n\nWe confirm your booking {job_no}, dated {job_date}.\n\nRoute: {route}\nCargo: {cargo}\nVehicles: {vehicle_count}\nYour reference: {customer_ref}\n\n{note}\n\nWe will keep you informed as the vehicles move. If anything in this booking is not as you expected, please tell us straight away.\n\nRegards,\n{company}",
            ],
            'shipment.update' => [
                'name' => 'Shipment update (vehicle milestone)', 'audience' => 'customer', 'context' => 'vehicle', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When a vehicle is released from the factory, clears customs or crosses the border, or from the job page.',
                'placeholders' => array_merge($job, ['vehicle_no', 'lr_no', 'milestone', 'milestone_date', 'table']),
                'subject' => '{job_no}: vehicle {vehicle_no} - {milestone}',
                'body' => "Dear {customer},\n\nVehicle {vehicle_no} (LR {lr_no}) on job {job_no} has reached: {milestone}, on {milestone_date}.\n\nRoute: {route}\n\nWhere every vehicle on this job stands:\n\n{table}\n\n{note}\n\nRegards,\n{company}",
            ],
            'shipment.delivered' => [
                'name' => 'Shipment delivered', 'audience' => 'customer', 'context' => 'job', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When every vehicle on a job has been unloaded, or from the job page.',
                'placeholders' => array_merge($job, ['table']),
                'subject' => 'Delivered: {job_no}',
                'body' => "Dear {customer},\n\nAll {vehicle_count} vehicle(s) on job {job_no} have been delivered.\n\n{table}\n\n{note}\n\nOur invoice will follow once the delivery paperwork is complete. Thank you for your business.\n\nRegards,\n{company}",
            ],
            'job.cancelled' => [
                'name' => 'Booking cancelled', 'audience' => 'customer', 'context' => 'job', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When a job is cancelled, or from the job page.',
                'placeholders' => $job,
                'subject' => 'Booking cancelled: {job_no}',
                'body' => "Dear {customer},\n\nBooking {job_no} ({route}) has been cancelled.\n\n{note}\n\nIf this is not what you expected, please contact us so that we can put it right.\n\nRegards,\n{company}",
            ],
            'shipment.delayed' => [
                'name' => 'Shipment running late', 'audience' => 'customer', 'context' => 'job', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'Each morning, once per expected-arrival date, for a job still on its way past that date. Or from the job page.',
                'placeholders' => array_merge($job, ['eta', 'days_late']),
                'subject' => 'Update on {job_no}: running behind the expected {eta}',
                'body' => "Dear {customer},\n\nYour shipment {job_no} ({route}) was expected to arrive on {eta} and is now {days_late} day(s) behind that date.\n\n{note}\n\nWe are following it up and will tell you as soon as we have a new arrival time. If you need anything in the meantime, please contact us.\n\nRegards,\n{company}",
            ],
            'documents.request' => [
                'name' => 'Request for documents', 'audience' => 'customer', 'context' => 'job', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the job page, when papers are still missing.',
                'placeholders' => array_merge($job, ['missing_documents']),
                'subject' => 'Documents needed for {job_no}',
                'body' => "Dear {customer},\n\nTo move job {job_no} ({route}) forward we still need these documents from you:\n\n{missing_documents}\n\n{note}\n\nPlease send clear scanned copies by reply, or hand the originals to our driver. Delays in paperwork can lead to detention charges at the border.\n\nRegards,\n{company}",
            ],
            'documents.dispatched' => [
                'name' => 'Original documents dispatched', 'audience' => 'customer', 'context' => 'job', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the job page, when originals go out by courier or hand.',
                'placeholders' => array_merge($job, ['documents']),
                'subject' => 'Documents dispatched for {job_no}',
                'body' => "Dear {customer},\n\nWe have dispatched the following documents for job {job_no}:\n\n{documents}\n\n{note}\n\nPlease confirm when you receive them.\n\nRegards,\n{company}",
            ],
            'detention.notice' => [
                'name' => 'Detention notice', 'audience' => 'customer', 'context' => 'job', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the job page, when vehicles have run past their free time.',
                'placeholders' => array_merge($job, ['table', 'detention_total']),
                'subject' => 'Detention on {job_no}: {detention_total}',
                'body' => "Dear {customer},\n\nThe following vehicles on job {job_no} have been held beyond the free time agreed, and detention applies:\n\n{table}\n\nTotal detention charge: {detention_total}.\n\n{note}\n\nThe charge will appear on your invoice. If you believe any of the delay was not on your side, please write to us with the details.\n\nRegards,\n{company}",
            ],
            'consignee.pre_alert' => [
                'name' => 'Pre-arrival notice to consignee', 'audience' => 'consignee', 'context' => 'job', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the job page, to tell the receiver what is on its way.',
                'placeholders' => array_merge($job, ['consignee', 'table']),
                'subject' => 'Shipment on its way: {job_no}',
                'body' => "Dear {consignee},\n\nA shipment for you is on its way, sent by {customer} (job {job_no}).\n\nRoute: {route}\nCargo: {cargo}\n\n{table}\n\n{note}\n\nPlease keep your receiving team and documents ready, and tell us at once if the delivery address or contact has changed.\n\nRegards,\n{company}",
            ],

            // ---------------------------------------------------------------- customer: quotation and money
            'quotation.sent' => [
                'name' => 'Quotation sent to customer', 'audience' => 'customer', 'context' => 'quotation', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the quotation page (the PDF is attached).',
                'placeholders' => ['customer', 'number', 'total', 'valid_until', 'company', 'link', 'note'],
                'subject' => 'Quotation {number} from {company}',
                'body' => "Dear {customer},\n\nPlease find our quotation {number} attached. The total is {total}, valid until {valid_until}.\n\n{note}\n\nYou can also view it online here:\n{link}\n\nRegards,\n{company}",
            ],
            'quotation.reminder' => [
                'name' => 'Quotation about to lapse', 'audience' => 'customer', 'context' => 'quotation', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'Each morning, for a sent quotation that lapses within 3 days (once per quotation).',
                'placeholders' => ['customer', 'number', 'total', 'valid_until', 'company', 'link', 'note'],
                'subject' => 'Quotation {number} is valid until {valid_until}',
                'body' => "Dear {customer},\n\nA reminder that our quotation {number} for {total} is valid until {valid_until}.\n\n{note}\n\nYou can review it and accept it online:\n{link}\n\nIf the rates or the requirement have changed, tell us and we will send a revised quotation.\n\nRegards,\n{company}",
            ],
            'quotation.accepted' => [
                'name' => 'Quotation accepted - thank you', 'audience' => 'customer', 'context' => 'quotation', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When a quotation is marked approved.',
                'placeholders' => ['customer', 'number', 'total', 'valid_until', 'company', 'link', 'note'],
                'subject' => 'Thank you: quotation {number} accepted',
                'body' => "Dear {customer},\n\nThank you for accepting quotation {number} ({total}).\n\n{note}\n\nWe will now set up your booking and confirm it separately, with the vehicle details as they are arranged.\n\nRegards,\n{company}",
            ],
            'invoice.sent' => [
                'name' => 'Invoice sent to customer', 'audience' => 'customer', 'context' => 'invoice', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the invoice page (the PDF is attached).',
                'placeholders' => ['customer', 'number', 'total', 'due_date', 'company', 'note'],
                'subject' => 'Invoice {number} from {company}',
                'body' => "Dear {customer},\n\nPlease find attached invoice {number} for {total}, due on {due_date}.\n\n{note}\n\nRegards,\n{company}",
            ],
            'invoice.draft' => [
                'name' => 'Draft invoice for checking', 'audience' => 'customer', 'context' => 'invoice', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From a draft invoice page, before it is issued (the PDF, marked DRAFT, is attached).',
                'placeholders' => ['customer', 'total', 'job_no', 'company', 'note'],
                'subject' => 'Draft invoice for job {job_no}: for your confirmation',
                'body' => "Dear {customer},\n\nPlease find attached the draft invoice for job {job_no}, for {total}.\n\nKindly check it and confirm, or tell us what should change, so that we can issue the final invoice.\n\n{note}\n\nRegards,\n{company}",
            ],
            'invoice.reminder' => [
                'name' => 'Payment reminder (before the due date)', 'audience' => 'customer', 'context' => 'invoice', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'Each morning, for an invoice due within 3 days (once per invoice), or from the invoice page.',
                'placeholders' => ['customer', 'number', 'total', 'balance', 'due_date', 'job_no', 'company', 'note'],
                'subject' => 'Reminder: invoice {number} falls due on {due_date}',
                'body' => "Dear {customer},\n\nThis is a friendly reminder that invoice {number} (job {job_no}) for {total} falls due on {due_date}. The amount still to be paid is {balance}.\n\n{note}\n\nIf you have already arranged payment, please ignore this message and send us the payment reference.\n\nRegards,\n{company}",
            ],
            'invoice.overdue' => [
                'name' => 'Payment overdue', 'audience' => 'customer', 'context' => 'invoice', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'Each morning, for an invoice past its due date; repeated at most once a week, up to 4 times. Or from the invoice page.',
                'placeholders' => ['customer', 'number', 'total', 'balance', 'due_date', 'days_overdue', 'job_no', 'company', 'note'],
                'subject' => 'Overdue: invoice {number} ({balance})',
                'body' => "Dear {customer},\n\nOur invoice {number} (job {job_no}) was due on {due_date} and is now {days_overdue} day(s) overdue. The outstanding amount is {balance}.\n\n{note}\n\nPlease arrange payment at your earliest, or write to us if there is a query on the invoice. If payment has already been made, kindly send the reference so we can match it.\n\nRegards,\n{company}",
            ],
            'credit_note.sent' => [
                'name' => 'Credit note sent to customer', 'audience' => 'customer', 'context' => 'invoice', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the credit note page (the PDF is attached).',
                'placeholders' => ['customer', 'number', 'total', 'job_no', 'against', 'company', 'note'],
                'subject' => 'Credit note {number} from {company}',
                'body' => "Dear {customer},\n\nPlease find attached credit note {number} for {total}, raised against invoice {against} (job {job_no}).\n\n{note}\n\nThe amount will be set off against what you owe us.\n\nRegards,\n{company}",
            ],
            'debit_note.sent' => [
                'name' => 'Debit note sent to customer', 'audience' => 'customer', 'context' => 'invoice', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the debit note page (the PDF is attached).',
                'placeholders' => ['customer', 'number', 'total', 'due_date', 'job_no', 'against', 'company', 'note'],
                'subject' => 'Debit note {number} from {company}',
                'body' => "Dear {customer},\n\nPlease find attached debit note {number} for {total}, raised against invoice {against} (job {job_no}), due on {due_date}.\n\n{note}\n\nRegards,\n{company}",
            ],
            'receipt.acknowledgement' => [
                'name' => 'Payment received - thank you', 'audience' => 'customer', 'context' => 'receipt', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When a receipt is recorded, or from the receipt page.',
                'placeholders' => ['customer', 'receipt_no', 'amount', 'receipt_date', 'mode', 'reference', 'invoices', 'balance', 'company', 'note'],
                'subject' => 'Payment received: {amount} (receipt {receipt_no})',
                'body' => "Dear {customer},\n\nWe have received your payment of {amount} on {receipt_date} by {mode} (reference {reference}). Thank you.\n\nApplied to: {invoices}\n\nYour outstanding balance with us is now {balance}.\n\n{note}\n\nRegards,\n{company}",
            ],
            'customer.statement' => [
                'name' => 'Statement of account', 'audience' => 'customer', 'context' => 'customer', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the customer ledger page.',
                'placeholders' => ['customer', 'date', 'outstanding', 'table', 'company', 'note'],
                'subject' => 'Statement of account as on {date}',
                'body' => "Dear {customer},\n\nHere is what stands open on your account with us as on {date}. The total outstanding is {outstanding}.\n\n{table}\n\n{note}\n\nPlease tell us if anything here does not match your records.\n\nRegards,\n{company}",
            ],
            'dsr.daily' => [
                'name' => 'Daily status report (DSR)', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'Each morning, to customers who subscribed on their master record.',
                'placeholders' => ['customer', 'date', 'count', 'table', 'company'],
                'subject' => 'Daily status report for {date}: {count} vehicle(s) in progress',
                'body' => "Dear {customer},\n\nHere is where your vehicles stand on {date}.\n\n{table}\n\nRegards,\n{company}",
            ],

            // ---------------------------------------------------------------- vendors and agents
            'transporter.vehicle_request' => [
                'name' => 'Vehicle requirement to transporter', 'audience' => 'vendor', 'context' => 'job', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From the job page, to ask a transporter for vehicles.',
                'placeholders' => ['vendor', 'job_no', 'job_date', 'route', 'loading_point', 'cargo', 'weight', 'vehicle_count', 'company', 'link', 'note'],
                'subject' => 'Vehicle requirement: {job_no}, {route}',
                'body' => "Dear {vendor},\n\nWe need {vehicle_count} vehicle(s) for job {job_no}.\n\nRoute: {route}\nLoading at: {loading_point}\nDate: {job_date}\nCargo: {cargo}\nWeight: {weight}\n\n{note}\n\nPlease reply with the vehicle numbers and driver details, and the time each can report for loading.\n\nRegards,\n{company}",
            ],
            'vendor.rate_enquiry' => [
                'name' => 'Rate enquiry to vendor', 'audience' => 'vendor', 'context' => 'quotation', 'manual' => true, 'auto' => false, 'auto_default' => false,
                'trigger' => 'From a purchase quotation (the PDF is attached).',
                'placeholders' => ['vendor', 'number', 'total', 'valid_until', 'company', 'note'],
                'subject' => 'Rate enquiry {number} from {company}',
                'body' => "Dear {vendor},\n\nPlease see the attached rate enquiry {number}. We would like your best rates, and your confirmation of them by {valid_until}.\n\n{note}\n\nRegards,\n{company}",
            ],
            'vendor.payment_advice' => [
                'name' => 'Payment advice to vendor', 'audience' => 'vendor', 'context' => 'vendor_payment', 'manual' => true, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When a payment to a vendor is recorded, or from the vendor bill page.',
                'placeholders' => ['vendor', 'payment_no', 'amount', 'payment_date', 'mode', 'reference', 'table', 'company', 'note'],
                'subject' => 'Payment advice: {amount} on {payment_date}',
                'body' => "Dear {vendor},\n\nWe have paid {amount} on {payment_date} by {mode} (reference {reference}), against:\n\n{table}\n\n{note}\n\nPlease let us know if the amount does not reach you within two working days.\n\nRegards,\n{company}",
            ],

            // ---------------------------------------------------------------- internal
            'booking.requested' => [
                'name' => 'Customer booking request received', 'audience' => 'internal', 'context' => 'booking', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a customer sends a booking request from the portal. Goes to staff who can create jobs (for the modes they work in).',
                'placeholders' => ['customer', 'route', 'cargo', 'mode', 'vehicles', 'ready_on', 'contact', 'note', 'link', 'company'],
                'subject' => 'Booking request from {customer}: {route}',
                'body' => "Hello,\n\n{customer} has asked for a booking from their portal.\n\nRoute: {route}\nMode: {mode}\nCargo: {cargo}\nVehicles: {vehicles}\nReady on: {ready_on}\nContact: {contact}\n\n{note}\n\nCreate the job, or decline it with a reason:\n{link}",
            ],
            'job.ready_to_bill' => [
                'name' => 'Job ready to bill (to Finance)', 'audience' => 'internal', 'context' => 'job', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a job moves to Billing Pending. Goes to everyone who can raise invoices.',
                'placeholders' => $job,
                'subject' => 'Ready to bill: {job_no} ({customer})',
                'body' => "Hello,\n\nJob {job_no} for {customer} has all its originals and is ready to be invoiced.\n\nRoute: {route}\nVehicles: {vehicle_count}\n\nOpen the job:\n{link}",
            ],
            'expense.submitted' => [
                'name' => 'Expense waiting for approval', 'audience' => 'internal', 'context' => 'expense', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When an expense is submitted. Goes to everyone who can approve expenses.',
                'placeholders' => ['user', 'job_no', 'description', 'amount', 'vendor', 'reason', 'link', 'company'],
                'subject' => 'Expense to approve: {amount} on {job_no}',
                'body' => "Hello,\n\n{user} has submitted an expense of {amount} on job {job_no}: {description} (vendor: {vendor}).\n\nReview it here:\n{link}",
            ],
            'expense.decided' => [
                'name' => 'Expense approved or rejected', 'audience' => 'internal', 'context' => 'expense', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When an expense is approved or rejected. Goes to the person who entered it.',
                'placeholders' => ['user', 'decision', 'job_no', 'description', 'amount', 'vendor', 'reason', 'link', 'company'],
                'subject' => 'Your expense on {job_no} was {decision}',
                'body' => "Hello,\n\nYour expense of {amount} on job {job_no} ({description}) was {decision} by {user}.\n\n{reason}\n\nOpen the job:\n{link}",
            ],
            'vendor_bill.submitted' => [
                'name' => 'Vendor bill waiting for approval', 'audience' => 'internal', 'context' => 'vendor_bill', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a vendor bill is submitted. Goes to everyone who can approve bills.',
                'placeholders' => ['user', 'vendor', 'bill_no', 'amount', 'due_date', 'job_no', 'link', 'company'],
                'subject' => 'Vendor bill to approve: {vendor}, {amount}',
                'body' => "Hello,\n\nBill {bill_no} from {vendor} for {amount} (job {job_no}) is waiting for approval. It falls due on {due_date}.\n\nReview it here:\n{link}",
            ],
            'compliance.hold' => [
                'name' => 'Compliance finding raised', 'audience' => 'internal', 'context' => 'job', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When screening raises a finding on a job. Goes to everyone who can clear findings.',
                'placeholders' => ['job_no', 'customer', 'rule', 'message', 'severity', 'link', 'company'],
                'subject' => 'Compliance {severity} on {job_no}',
                'body' => "Hello,\n\nScreening raised a {severity} finding on job {job_no} ({customer}):\n\n{message}\n\nThe job cannot be signed off until it is cleared. Review it here:\n{link}",
            ],
            'compliance.signed_off' => [
                'name' => 'Compliance signed off', 'audience' => 'internal', 'context' => 'job', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a job is signed off by Compliance. Goes to the person who created the job.',
                'placeholders' => ['job_no', 'customer', 'user', 'note', 'link', 'company'],
                'subject' => 'Compliance signed off: {job_no}',
                'body' => "Hello,\n\nJob {job_no} ({customer}) was signed off by {user}. The customs filing details can now be entered.\n\n{note}\n\nOpen the job:\n{link}",
            ],
            'quotation.decided' => [
                'name' => 'Customer decision on a quotation', 'audience' => 'internal', 'context' => 'quotation', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a quotation is approved or rejected. Goes to the person who created it.',
                'placeholders' => ['customer', 'number', 'total', 'decision', 'note', 'link', 'company'],
                'subject' => 'Quotation {number} {decision} by {customer}',
                'body' => "Hello,\n\nQuotation {number} ({total}) for {customer} was {decision}.\n\n{note}\n\nOpen it here:\n{link}",
            ],
            'digest.attention' => [
                'name' => 'Daily attention digest', 'audience' => 'internal', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'Each morning, to each staff member with something needing attention (only what their role may see).',
                'placeholders' => ['name', 'date', 'count', 'table', 'link', 'company'],
                'subject' => '{count} item(s) need your attention - {date}',
                'body' => "Good morning {name},\n\nHere is what needs attention today:\n\n{table}\n\nOpen your dashboard:\n{link}",
            ],
            'user.welcome' => [
                'name' => 'Welcome to a new user', 'audience' => 'internal', 'context' => 'user', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When an account is created. The temporary password is never emailed; Admin hands it over separately.',
                'placeholders' => ['name', 'email', 'role', 'link', 'company'],
                'subject' => 'Your {company} account is ready',
                'body' => "Hello {name},\n\nAn account has been created for you as {role}. Sign in with {email} at:\n{link}\n\nYour administrator will give you your temporary password separately. You will be asked to choose your own the first time you sign in.",
            ],
            // ---------------------------------------------------------------- customer portal accounts
            // Account emails are on from the start: without them nobody can confirm an address or learn they were approved.
            'portal.verify_email' => [
                'name' => 'Customer sign-up: confirm your email', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true, 'essential' => true,
                'trigger' => 'When someone signs up for a customer account on the portal.',
                'placeholders' => ['name', 'customer', 'link', 'hours', 'company'],
                'subject' => 'Confirm your email for your {company} customer account',
                'body' => "Hello {name},\n\nThank you for signing up for a customer account for {customer}. Please confirm your email address by opening this link:\n{link}\n\nThe link is valid for {hours} hours. Once confirmed, our team will review your request and email you when your account is approved.",
            ],
            'portal.signup_waiting' => [
                'name' => 'Customer sign-up waiting for approval', 'audience' => 'internal', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a customer confirms the email on a sign-up, so it is ready for approval.',
                'placeholders' => ['customer', 'contact', 'email', 'gstin', 'existing', 'link', 'company'],
                'subject' => 'Customer sign-up to approve: {customer}',
                'body' => "A customer account request is waiting for approval.\n\nCompany: {customer}\nGSTIN: {gstin}\nContact: {contact} <{email}>\nOn file: {existing}\n\nReview it here:\n{link}",
            ],
            'portal.approved' => [
                'name' => 'Customer account approved', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true, 'essential' => true,
                'trigger' => 'When Admin approves a customer sign-up.',
                'placeholders' => ['name', 'customer', 'email', 'link', 'company'],
                'subject' => 'Your {company} customer account is approved',
                'body' => "Hello {name},\n\nYour customer account for {customer} has been approved. You can now sign in with {email} and the password you chose:\n{link}\n\nFrom your dashboard you can follow every shipment, download LRs, proofs of delivery and invoices, send us documents and raise queries.",
            ],
            'portal.rejected' => [
                'name' => 'Customer account not approved', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true, 'essential' => true,
                'trigger' => 'When Admin rejects a customer sign-up.',
                'placeholders' => ['name', 'customer', 'reason', 'company'],
                'subject' => 'Your {company} customer account request',
                'body' => "Hello {name},\n\nWe could not approve the customer account request for {customer}.\n\nReason: {reason}\n\nIf you think this is a mistake, please contact us.",
            ],
            'portal.query_raised' => [
                'name' => 'Customer query or claim received', 'audience' => 'internal', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a customer raises a query or claim, or replies to one, on the portal.',
                'placeholders' => ['customer', 'reference', 'type', 'subject', 'job_no', 'message', 'link', 'company'],
                'subject' => '{type} from {customer}: {subject} ({reference})',
                'body' => "{customer} wrote about {job_no}:\n\n{message}\n\nAnswer it here:\n{link}",
            ],
            'portal.query_answered' => [
                'name' => 'Reply to a customer query', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When staff reply to a customer query on the portal.',
                'placeholders' => ['name', 'reference', 'subject', 'job_no', 'message', 'link', 'company'],
                'subject' => 'Reply to your query {reference}: {subject}',
                'body' => "Hello {name},\n\nWe have replied to your query {reference} about {job_no}:\n\n{message}\n\nSee the full conversation on your dashboard:\n{link}",
            ],
            'portal.upload_received' => [
                'name' => 'Customer sent a document', 'audience' => 'internal', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a customer uploads a document on a shipment for review.',
                'placeholders' => ['customer', 'job_no', 'document', 'link', 'company'],
                'subject' => '{customer} sent {document} for {job_no}',
                'body' => "{customer} has sent a document for {job_no}: {document}.\n\nAccept or reject it here:\n{link}",
            ],
            'portal.upload_reviewed' => [
                'name' => 'Customer document accepted or rejected', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When staff accept or reject a document a customer sent.',
                'placeholders' => ['name', 'document', 'job_no', 'decision', 'reason', 'link', 'company'],
                'subject' => 'Your document for {job_no} was {decision}',
                'body' => "Hello {name},\n\nThe document you sent for {job_no} ({document}) was {decision}. {reason}\n\nSee your shipment:\n{link}",
            ],
            'portal.dispute_raised' => [
                'name' => 'Customer disputed an invoice', 'audience' => 'internal', 'context' => 'invoice', 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a customer marks an invoice as disputed on the portal.',
                'placeholders' => ['customer', 'number', 'total', 'reason', 'link', 'company'],
                'subject' => '{customer} disputes invoice {number}',
                'body' => "{customer} has disputed invoice {number} ({total}).\n\nReason: {reason}\n\nPayment reminders for it are paused until it is resolved. Review it here:\n{link}",
            ],
            'portal.dispute_resolved' => [
                'name' => 'Invoice dispute resolved', 'audience' => 'customer', 'context' => 'invoice', 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When Finance resolves a customer\'s invoice dispute.',
                'placeholders' => ['name', 'number', 'decision', 'note', 'link', 'company'],
                'subject' => 'Your dispute on invoice {number}: {decision}',
                'body' => "Hello {name},\n\nYour dispute on invoice {number} has been {decision}.\n\n{note}\n\nSee your invoices:\n{link}",
            ],
            // A customer email that goes out unasked, so like every other one it starts switched off until Admin turns it on.
            'portal.delay_alert' => [
                'name' => 'Delayed shipments alert', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'Each morning, to a customer with a portal login, when any of their trucks or containers is behind its planned dates.',
                'placeholders' => ['name', 'customer', 'count', 'table', 'link', 'company'],
                'subject' => '{count} of your shipments are running late',
                'body' => "Hello {name},\n\nThese are behind their planned dates. Our team is on it; you can follow each one on your dashboard.\n\n{table}\n\n{link}",
            ],
            // Customer portal, second round. Shipment, quotation and invoice emails go to the customer's portal logins (each
            // login can switch a kind off on its profile) and, like every customer email, start off until Admin turns them on.
            'portal.shipment_booked' => [
                'name' => 'Portal: shipment booked', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When a job is created for a customer with a portal login.',
                'placeholders' => ['name', 'customer', 'job_no', 'job_date', 'route', 'cargo', 'vehicle_count', 'customer_ref', 'link', 'company'],
                'subject' => 'Shipment booked: {job_no}',
                'body' => "Hello {name},\n\nYour shipment {job_no} is booked, dated {job_date}.\n\nRoute: {route}\nCargo: {cargo}\nYour reference: {customer_ref}\n\nFollow it live here:\n{link}",
            ],
            'portal.unit_delivered' => [
                'name' => 'Portal: delivered, proof of delivery available', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When the proof of delivery is recorded for a truck, container or wagon.',
                'placeholders' => ['name', 'job_no', 'vehicle_no', 'route', 'received_by', 'delivered_at', 'condition', 'link', 'company'],
                'subject' => 'Delivered: {vehicle_no} on {job_no}',
                'body' => "Hello {name},\n\n{vehicle_no} on shipment {job_no} ({route}) was delivered on {delivered_at}, received by {received_by} {condition}.\n\nThe proof of delivery is on your shipment page:\n{link}",
            ],
            'portal.quotation_waiting' => [
                'name' => 'Portal: quotation waiting for an answer', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When a quotation to a customer with a portal login is marked as sent.',
                'placeholders' => ['name', 'number', 'total', 'valid_until', 'link', 'company'],
                'subject' => 'Quotation {number} is waiting for your answer',
                'body' => "Hello {name},\n\nOur quotation {number} for {total} is ready, valid until {valid_until}.\n\nDownload it, accept it or tell us why not on your dashboard:\n{link}",
            ],
            'portal.invoice_issued' => [
                'name' => 'Portal: new invoice', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When an invoice to a customer with a portal login is issued (the PDF is attached).',
                'placeholders' => ['name', 'number', 'total', 'due_date', 'job_no', 'link', 'company'],
                'subject' => 'Invoice {number} from {company}',
                'body' => "Hello {name},\n\nPlease find attached invoice {number} for {total} on shipment {job_no}, due on {due_date}.\n\nAll your invoices and your statement are here, and you can tell us once you have paid:\n{link}",
            ],
            'portal.document_requested' => [
                'name' => 'Portal: document needed from the customer', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When staff ask a customer for a document on a shipment.',
                'placeholders' => ['name', 'document', 'job_no', 'due', 'note', 'link', 'company'],
                'subject' => 'Document needed for {job_no}: {document}',
                'body' => "Hello {name},\n\nTo keep shipment {job_no} moving we need {document} from you, {due}.\n\n{note}\n\nSend it from your shipment page:\n{link}",
            ],
            'portal.payment_advised' => [
                'name' => 'Customer reported a payment', 'audience' => 'internal', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When a customer sends a payment advice (UTR / transfer proof) on the portal.',
                'placeholders' => ['customer', 'amount', 'reference', 'paid_on', 'invoice', 'link', 'company'],
                'subject' => '{customer} reports a payment of {amount} ({reference})',
                'body' => "{customer} says they paid {amount} on {paid_on}, reference {reference}, against {invoice}.\n\nCheck it against the bank and record the receipt here:\n{link}",
            ],
            'portal.payment_reviewed' => [
                'name' => 'Portal: payment advice checked', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => false,
                'trigger' => 'When Finance records the receipt for a payment advice, or cannot match it.',
                'placeholders' => ['name', 'amount', 'reference', 'decision', 'reason', 'link', 'company'],
                'subject' => 'Your payment {reference}: {decision}',
                'body' => "Hello {name},\n\nYour payment of {amount} (reference {reference}) has been {decision}. {reason}\n\nSee your invoices and statement:\n{link}",
            ],
            // Account emails: the customer cannot use (or protect) the account without them, so they start on.
            'portal.invitation' => [
                'name' => 'Portal invitation for an existing customer', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true, 'essential' => true,
                'trigger' => 'When staff invite an existing customer to the portal.',
                'placeholders' => ['name', 'customer', 'email', 'link', 'days', 'invited_by', 'company'],
                'subject' => 'Your {company} customer portal account',
                'body' => "Hello {name},\n\n{invited_by} has opened a customer portal account for {customer}. Your sign-in is {email}.\n\nChoose your password here (the link works for {days} days):\n{link}\n\nFrom your dashboard you can track every shipment, download LRs, proofs of delivery and invoices, answer quotations and send us documents.",
            ],
            'account.password_changed' => [
                'name' => 'Customer password changed', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true, 'essential' => true,
                'trigger' => 'When the password of a customer portal login is changed or reset.',
                'placeholders' => ['name', 'when', 'link', 'company'],
                'subject' => 'Your {company} password was changed',
                'body' => "Hello {name},\n\nThe password of your customer portal account was changed on {when}. Every other device has been signed out.\n\nIf this was not you, reset your password straight away and tell us:\n{link}",
            ],
            'account.new_sign_in' => [
                'name' => 'Customer sign-in from a new device', 'audience' => 'customer', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true, 'essential' => true,
                'trigger' => 'When a customer portal login signs in from a browser or device it has not used before.',
                'placeholders' => ['name', 'when', 'device', 'ip', 'link', 'company'],
                'subject' => 'New sign-in to your {company} account',
                'body' => "Hello {name},\n\nYour customer portal account was signed in on {when} from a new device: {device} (IP {ip}).\n\nIf this was you, there is nothing to do. If not, reset your password straight away:\n{link}",
            ],
            'password.reset' => [
                'name' => 'Password reset link', 'audience' => 'internal', 'context' => null, 'manual' => false, 'auto' => true, 'auto_default' => true,
                'trigger' => 'When someone asks for a password reset.',
                'placeholders' => ['name', 'link', 'minutes'],
                'subject' => 'Reset your password',
                'body' => "Hello {name},\n\nWe received a request to reset your password. Open this link to choose a new one:\n{link}\n\nThe link works once and expires in {minutes} minutes. If you did not ask for this, you can ignore this email; your password stays as it is.",
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * The emails a person may send by hand from a given kind of screen, for a given kind of record.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function manualFor(string $context): array
    {
        return array_filter(self::all(), fn ($t) => $t['manual'] && $t['context'] === $context);
    }

    /** The `{tokens}` used in a piece of text. @return array<int, string> */
    public static function tokensIn(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $matches);

        return array_values(array_unique($matches[1]));
    }
}
