<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\Pager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * System-wide switches. Each setting is declared once here (label, type, default,
 * limits), and the screen and its validation are built from that list.
 */
class SettingsController extends Controller
{
    public const DEFINITIONS = [
        'Jobs' => [
            'jobs.auto_status' => [
                'label' => 'Move a job to "In transit" and "Delivered" automatically',
                'help' => 'When vehicles reach their milestones the job status follows, instead of someone changing it by hand.',
                'type' => 'bool', 'default' => true,
            ],
            'lr.drop_points' => [
                'label' => 'LR drop points',
                'help' => 'The drop points offered on the LR, one per line. The "+" beside the drop point on the LR adds to this list.',
                'type' => 'list', 'max' => 2000, 'default' => "1st point\n2nd point\n3rd point",
            ],
            'milestones.remark_options' => [
                'label' => 'Standard milestone remarks',
                'help' => 'Offered in a drop-down on each milestone update, one per line. Staff can still type their own remark; remarks already used on the same milestone are offered too.',
                'type' => 'list', 'max' => 3000, 'default' => \App\Support\MilestoneRemarks::DEFAULTS,
            ],
        ],
        'Tax treatment' => [
            'tax.rcm_ocean_freight_import' => [
                'label' => 'Treat ocean freight on an import from an unregistered (foreign) shipping line as reverse charge at 5%',
                'help' => 'When on, an ocean-freight expense on an import job whose supplier has no GSTIN is marked reverse charge at 5% and appears under reverse charge in the GSTR-3B summary. Whether this applies to a job depends on who the importer is and how the freight is billed: leave it off until your CA confirms.',
                'type' => 'bool', 'default' => false,
            ],
            'gst.filed_upto' => [
                'label' => 'GST return (GSTR-1) filed up to',
                'help' => 'The last month whose GSTR-1 is filed. Invoices dated in or before this month can no longer be edited after issue; correct them with a credit or debit note. Update it each month after filing.',
                'type' => 'month', 'default' => '', 'max' => 7,
            ],
            'einvoice.enabled' => [
                'label' => 'Track e-invoice (IRN) references and warn about invoices without one',
                'help' => 'Switch on if your turnover requires e-invoicing. The system does not connect to the invoice portal: generate the e-invoice there and record the IRN on the invoice. Invoices to registered customers, and exports, without an IRN then appear in the bell.',
                'type' => 'bool', 'default' => false,
            ],
        ],
        'Shipping documents' => [
            'bl.hold_until_paid' => [
                'label' => 'Hold the release of a bill of lading / airway bill until the job\'s invoices are paid',
                'help' => 'When on, a bill cannot be released while the job has an unpaid issued invoice. Someone who can finalise billing (Finance, Admin) may release it anyway with a written reason, which is kept on the job. Only invoices already issued are counted.',
                'type' => 'bool', 'default' => false,
            ],
        ],
        'Compliance' => [
            'compliance.signoff_before_filing' => [
                'label' => 'Require compliance sign-off before customs filing',
                'help' => 'A Shipping Bill or Bill of Entry number can only be entered on a job once compliance has signed it off.',
                'type' => 'bool', 'default' => true,
            ],
        ],
        'Credit control' => [
            'credit.enforce' => [
                'label' => 'Hold a job for approval when the customer is over their credit limit or has overdue invoices',
                'help' => 'Off: Operation is only warned. On: confirming such a job needs someone who can finalise billing (Finance or Admin), with a reason of at least 10 characters that is kept on the job.',
                'type' => 'bool', 'default' => false,
            ],
            'credit.require_kyc' => [
                'label' => 'Also hold a job when the customer has not been KYC-verified',
                'help' => 'Only applies when the setting above is on. A customer counts as verified once a KYC verified date is entered on their record (after PAN, GST and IEC have been checked).',
                'type' => 'bool', 'default' => false,
            ],
        ],
        'Vendor payments' => [
            'payables.default_credit_days' => [
                'label' => 'Credit days for a vendor bill when the vendor has none set',
                'help' => 'On the job\'s cost plan, a bill is payable by its bill date plus the vendor\'s credit days (on the vendor\'s record). This many days are used for a vendor with none.',
                'type' => 'int', 'default' => \App\Services\Jobs\CostPlan::DEFAULT_CREDIT_DAYS, 'min' => 0, 'max' => 365,
            ],
            'payables.auto_tds' => [
                'label' => 'Fill in TDS on vendor bills from the vendor\'s TDS %',
                'help' => 'A bill made from the job\'s cost plan starts with the TDS % on the vendor\'s record, worked out on the basic amount and rounded to the rupee. It can be changed on each bill before it is paid (0 for no TDS). When off, bills start with no TDS.',
                'type' => 'bool', 'default' => true,
            ],
        ],
        'Exports' => [
            'export.realisation_days' => [
                'label' => 'Days allowed to bring export proceeds home',
                'help' => 'The time limit, counted from the shipping bill date, by which the money for an export must be received (270 days is the usual RBI limit). Used to set the due date when realisation tracking starts on a job.',
                'type' => 'int', 'default' => 270, 'min' => 30, 'max' => 730,
            ],
        ],
        'Email' => [
            'mail.automatic' => [
                'label' => 'Send automatic emails',
                'help' => 'The master switch for every email the system sends on its own (job events, reminders, the daily digest). Switch it off to stop them all at once; emails a person sends by hand still go. Each email is also switched on or off in Master data > Email templates, and emails to customers and suppliers start switched off.',
                'type' => 'bool', 'default' => true,
            ],
            'mail.admin_copy' => [
                'label' => 'Admin email: a copy of every email',
                'help' => 'Up to 5 addresses, separated by commas. Each one gets its own copy of every email the system sends, to customers, vendors, staff or portal users, automatic or sent by hand, with who it went to, when, which record and who sent it. They are also told when an email fails or is skipped. Customers never see these addresses. Leave empty to send no copies.',
                'type' => 'emails', 'default' => '', 'max' => 500,
            ],
            'mail.reminder_days' => [
                'label' => 'Remind customers this many days before an invoice or quotation is due to lapse',
                'help' => 'Used by the morning reminder run. 0 turns the advance reminders off.',
                'type' => 'int', 'default' => 3, 'min' => 0, 'max' => 30,
            ],
            'mail.overdue_repeat_days' => [
                'label' => 'Repeat an overdue-payment email after this many days',
                'help' => 'An overdue invoice is chased at most 4 times, this far apart.',
                'type' => 'int', 'default' => 7, 'min' => 1, 'max' => 60,
            ],
        ],
        'Security' => [
            'security.single_session' => [
                'label' => 'Allow only one signed-in session per person',
                'help' => 'Signing in on a new device or browser signs the person out everywhere else. Takes effect only when sessions are stored in the database.',
                'type' => 'bool', 'default' => false,
            ],
            'security.require_2fa' => [
                'label' => 'Require two-step sign-in for Admin and Finance',
                'help' => 'People in these roles are taken to their profile to set up an authenticator app before they can do anything else.',
                'type' => 'bool', 'default' => false,
            ],
            'security.idle_timeout_minutes' => [
                'label' => 'Sign out after this many idle minutes',
                'help' => 'A signed-in screen left unattended is closed after this time. 0 turns it off.',
                'type' => 'int', 'default' => 30, 'min' => 0, 'max' => 1440,
            ],
        ],
        'Customer portal' => [
            'portal.max_logins' => [
                'label' => 'Most portal logins one customer can have',
                'help' => 'Each person at a customer gets their own login, and all of them see the same shipments, invoices and documents. Only active logins count: deactivating one frees its place. Lowering this keeps the logins that already exist.',
                'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 20,
            ],
        ],
    ];

    /** The fixed settings plus the accounts-export ledger names, which come from the export itself so the two never drift apart. */
    public static function definitions(): array
    {
        $definitions = self::DEFINITIONS;

        $definitions['Accounts export'] = collect(\App\Services\Accounts\AccountsExport::LEDGERS)->map(fn ($ledger) => [
            'label' => $ledger[0],
            'help' => $ledger[1] === '' ? 'Optional.' : 'Used in the export to Tally. Must match the ledger name in the accounts package exactly. Default: ' . $ledger[1],
            'type' => 'text', 'default' => $ledger[1], 'max' => 120,
        ])->all();

        return $definitions;
    }

    public function index(): View
    {
        $this->authorize('settings.view');

        $values = [];
        foreach (self::definitions() as $items) {
            foreach ($items as $key => $meta) {
                $values[$key] = Setting::get($key, $meta['default']);
            }
        }

        return view('settings.index', ['definitions' => self::definitions(), 'values' => $values]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('settings.edit');

        $rules = [];
        foreach (self::definitions() as $items) {
            foreach ($items as $key => $meta) {
                $field = str_replace('.', '_', $key);
                // A number left out of the request keeps its value; an unticked box is simply absent, which means off.
                $rules[$field] = match ($meta['type']) {
                    'int' => "sometimes|required|integer|min:{$meta['min']}|max:{$meta['max']}",
                    'text', 'list' => "sometimes|nullable|string|max:{$meta['max']}",
                    'month' => 'sometimes|nullable|date_format:Y-m',
                    'emails' => ['sometimes', 'nullable', 'string', "max:{$meta['max']}", function (string $attribute, mixed $value, \Closure $fail) {
                        $emails = \App\Services\Mail\AdminCopy::parse((string) $value);

                        foreach (preg_split('/[,;\s]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $email) {
                            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                $fail("\"{$email}\" is not a valid email address.");

                                return;
                            }
                        }

                        if (count($emails) > 5) {
                            $fail('Enter at most 5 addresses.');
                        }
                    }],
                    default => 'nullable|boolean',
                };
            }
        }

        $data = $request->validate($rules);

        foreach (self::definitions() as $group => $items) {
            foreach ($items as $key => $meta) {
                $field = str_replace('.', '_', $key);

                if ($meta['type'] !== 'bool' && ! array_key_exists($field, $data)) {
                    continue;
                }

                $value = match ($meta['type']) {
                    'bool' => $request->boolean($field),
                    'text', 'month' => trim(strip_tags((string) $data[$field])),
                    // Stored tidy: lower case, no repeats, ", " between.
                    'emails' => implode(', ', \App\Services\Mail\AdminCopy::parse((string) $data[$field])),
                    // One entry per line: blank lines and repeats dropped.
                    'list' => collect(preg_split('/\R/', strip_tags((string) $data[$field])))->map(fn ($l) => trim($l))->filter()->unique()->implode("\n"),
                    default => (int) $data[$field],
                };

                if (Setting::get($key, $meta['default']) !== $value) {
                    Setting::put($key, $value, strtolower($group));
                }
            }
        }

        return back()->with('success', 'Settings saved.');
    }
}
