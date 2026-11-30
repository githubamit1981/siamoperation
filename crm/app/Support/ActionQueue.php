<?php

namespace App\Support;

use App\Http\Controllers\AlertController;
use App\Models\ComplianceException;
use App\Models\Document;
use App\Models\Driver;
use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\Vehicle;
use App\Models\VendorBill;
use App\Services\Detention\DetentionCalculator;
use Illuminate\Support\Facades\Cache;

/**
 * What needs a person's attention right now, for the bell and the dashboard. Each line is counted only for
 * a user who may act on it (and, for operation-scoped users, only across the modes they may see), so nobody is
 * shown a queue they cannot open. Counts are cached briefly per user: they are prompts, not ledgers.
 */
class ActionQueue
{
    /** Seconds a user's queue counts as fresh. */
    private const TTL = 120;

    /** Seconds an older queue may still be shown while the scheduler counts a new one. */
    private const KEEP = 3600;

    /**
     * The user's queue. On millions of rows the counting takes seconds, so when the scheduler is running
     * (siam:refresh-action-queues every minute) a page shows the latest counts it left and never waits for them.
     * Without the scheduler, a queue older than TTL is counted again here, as before.
     *
     * @return array<int, array{key:string, label:string, count:int, icon:string, tone:string, href:string}>
     */
    public static function for($user): array
    {
        if (! $user) {
            return [];
        }

        $cached = Cache::get(self::key($user));

        if (is_array($cached) && isset($cached['at'], $cached['items'])) {
            $age = now()->timestamp - $cached['at'];

            if ($age < self::TTL || ($age < self::KEEP && self::schedulerRunning())) {
                return $cached['items'];
            }
        }

        return self::refresh($user);
    }

    /** Counts the queue now and keeps it. */
    public static function refresh($user): array
    {
        $items = self::build($user);
        Cache::put(self::key($user), ['at' => now()->timestamp, 'items' => $items], self::KEEP);

        return $items;
    }

    public static function total($user): int
    {
        return array_sum(array_column(self::for($user), 'count'));
    }

    public static function forget($user): void
    {
        Cache::forget(self::key($user));
    }

    private static function key($user): string
    {
        return 'action-queue.v2.' . $user->id;
    }

    /** The scheduler leaves a heartbeat every minute (routes/console.php). */
    public static function schedulerRunning(): bool
    {
        $last = Cache::get('scheduler.last_run');

        return $last !== null && now()->diffInMinutes(\Illuminate\Support\Carbon::parse($last), true) <= 3;
    }

    private static function build($user): array
    {
        $items = [];
        $add = function (string $key, string $label, int $count, string $icon, string $tone, string $href) use (&$items) {
            if ($count > 0) {
                $items[] = compact('key', 'label', 'count', 'icon', 'tone', 'href');
            }
        };

        $visibleJobIds = $user->isOperationScoped() ? Job::query()->visibleTo($user)->select('id') : null;
        $plural = fn (int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);

        if ($user->hasPermission('detention.view')) {
            $calculator = app(DetentionCalculator::class);
            $over = $due = 0;

            // Only vehicles whose clock is actually running are loaded, never the whole fleet.
            JobVehicle::query()->when($visibleJobIds, fn ($q) => $q->whereIn('job_id', $visibleJobIds))->detentionRunning()
                ->with(['job', 'milestones.templateItem', 'vehicleType'])->get()
                ->each(function ($vehicle) use ($calculator, &$over, &$due) {
                    $status = $calculator->runningStatus($vehicle);

                    if ($status && $status['has_rule']) {
                        $status['days_left'] < 0 ? $over++ : ($status['days_left'] <= 1 ? $due++ : null);
                    }
                });

            $add('detention-over', $plural($over, 'vehicle', 'vehicles') . ' in detention', $over, 'hourglass-split', 'danger', route('detention.alerts'));
            $add('detention-due', $plural($due, 'vehicle', 'vehicles') . ' about to leave free time', $due, 'hourglass-top', 'warning', route('detention.alerts'));
        }

        if ($user->hasPermission('vehicles.view')) {
            $stuck = JobVehicle::query()->when($visibleJobIds, fn ($q) => $q->whereIn('job_id', $visibleJobIds))->stuckFor(3)->count();
            $add('stuck', $plural($stuck, 'vehicle', 'vehicles') . ' stuck 3+ days at a milestone', $stuck, 'truck', 'warning', route('vehicles.board'));

            // An e-way bill that has run out (or runs out today) on a vehicle that is loaded and on the road: a penalty at any checkpoint.
            $eway = JobVehicle::query()->when($visibleJobIds, fn ($q) => $q->whereIn('job_id', $visibleJobIds))
                ->whereIn('job_vehicles.status', ['placed', 'loaded', 'in_transit', 'at_border'])
                ->whereNotNull('way_bill_valid_until')->where('way_bill_valid_until', '<=', now()->toDateString())->count();
            $add('eway-bills', $plural($eway, 'vehicle', 'vehicles') . ' on the road with an e-way bill expired or expiring today', $eway, 'file-earmark-excel', 'danger', route('vehicles.board'));

            $cutoff = now()->addDays(15)->toDateString();
            $paperwork = 0;
            foreach (array_keys(AlertController::VEHICLE_DOCUMENTS) as $column) {
                $paperwork += Vehicle::where('is_active', true)->whereNotNull($column)->whereDate($column, '<=', $cutoff)->count();
            }
            $paperwork += Driver::where('is_active', true)->whereNotNull('licence_expiry')->whereDate('licence_expiry', '<=', $cutoff)->count();
            $add('fleet-paperwork', $plural($paperwork, 'vehicle/driver document', 'vehicle/driver documents') . ' expired or due within 15 days', $paperwork, 'truck-front', 'danger', route('fleet.expiry', ['days' => 15]));
        }

        if ($user->hasPermission('documents.view')) {
            $expiring = Document::whereNotNull('expires_on')->where('expires_on', '<=', now()->addDays(30)->toDateString())->count();
            $add('documents', $plural($expiring, 'stored document', 'stored documents') . ' expired or expiring within 30 days', $expiring, 'file-earmark-x', 'warning', route('documents.expiring'));
        }

        if ($user->hasPermission('jobs.view')) {
            $late = Job::query()->visibleTo($user)->whereIn('status', ['confirmed', 'in_transit', 'under_clearance'])->whereNotNull('eta')->where('eta', '<', now()->toDateString())->count();
            $add('late-jobs', $plural($late, 'job', 'jobs') . ' past the expected arrival date', $late, 'calendar-x', 'danger', route('jobs.index', ['late' => 1]));

            $demurrage = app(\App\Services\Jobs\ImportClearance::class)->alerts($user);
            $add('demurrage-running', $plural($demurrage['running'], 'import job', 'import jobs') . ' with demurrage running at the port', $demurrage['running'], 'exclamation-octagon', 'danger', route('jobs.index', ['shipment_type' => 'import']));
            $add('free-time-ending', $plural($demurrage['ending'], 'import job', 'import jobs') . ' with port free time ending within 2 days', $demurrage['ending'], 'hourglass-top', 'warning', route('jobs.index', ['shipment_type' => 'import']));

            $equipment = app(\App\Services\Jobs\ContainerDetention::class)->alerts($user);
            $add('container-detention-running', $plural($equipment['running'], 'container', 'containers') . ' out past free days, with the shipping line\'s detention charge running', $equipment['running'], 'box-seam', 'danger', route('jobs.index', ['mode' => 'sea']));
            $add('container-detention-ending', $plural($equipment['ending'], 'container', 'containers') . ' to be returned within 2 days to stay inside free days', $equipment['ending'], 'box-seam', 'warning', route('jobs.index', ['mode' => 'sea']));

            $cutoffs = app(\App\Services\Jobs\ExportStages::class)->alerts($user);
            $add('cutoff-missed', $plural($cutoffs['missed'], 'export', 'exports') . ' past the cut-off without the cargo gated in or shipped', $cutoffs['missed'], 'alarm', 'danger', route('jobs.index', ['shipment_type' => 'export']));
            $add('cutoff-near', $plural($cutoffs['near'], 'export', 'exports') . ' with the cut-off within 2 days and the cargo not yet gated in', $cutoffs['near'], 'alarm', 'warning', route('jobs.index', ['shipment_type' => 'export']));

            // The carrier's earlier sea cut-offs: the shipping instruction and the VGM.
            $sea = app(\App\Services\Jobs\SeaBooking::class)->alerts($user);
            $seaLink = route('jobs.index', ['shipment_type' => 'export', 'mode' => 'sea']);
            $add('si-cutoff-missed', $plural($sea['si_missed'], 'sea export', 'sea exports') . ' past the SI cut-off without the shipping instruction sent', $sea['si_missed'], 'file-earmark-text', 'danger', $seaLink);
            $add('si-cutoff-near', $plural($sea['si_near'], 'sea export', 'sea exports') . ' with the SI cut-off within 2 days and the shipping instruction not sent', $sea['si_near'], 'file-earmark-text', 'warning', $seaLink);
            $add('vgm-cutoff-missed', $plural($sea['vgm_missed'], 'sea export', 'sea exports') . ' past the VGM cut-off without the VGM filed', $sea['vgm_missed'], 'speedometer2', 'danger', $seaLink);
            $add('vgm-cutoff-near', $plural($sea['vgm_near'], 'sea export', 'sea exports') . ' with the VGM cut-off within 2 days and the VGM not filed', $sea['vgm_near'], 'speedometer2', 'warning', $seaLink);

            $bills = app(\App\Services\Jobs\BlRelease::class)->alerts($user);
            $add('bl-surrender', $plural($bills['unsurrendered'], 'import job', 'import jobs') . ' landed with the bill of lading not yet surrendered', $bills['unsurrendered'], 'file-earmark-lock', 'danger', route('jobs.index', ['shipment_type' => 'import']));
            $add('bl-unreleased', $plural($bills['unreleased'], 'bill', 'bills') . ' issued 3+ days ago and not yet released', $bills['unreleased'], 'file-earmark-arrow-up', 'warning', route('jobs.index'));

            $requests = \App\Models\BookingRequest::query()->visibleTo($user)->where('status', 'new')->count();
            $add('booking-requests', $plural($requests, 'customer booking request', 'customer booking requests') . ' waiting', $requests, 'inbox', 'primary', route('booking-requests.index'));

            $pending = Job::query()->visibleTo($user)->where('status', 'billing_pending')->count();
            $add('billing-pending', $plural($pending, 'job', 'jobs') . ' waiting to be billed', $pending, 'file-earmark-ruled', 'primary', route('jobs.index', ['status' => 'billing_pending']));
        }

        if ($user->hasPermission('invoices.view')) {
            $lut = app(\App\Services\Billing\Lut::class)->alerts();
            $add('lut-expired', $plural($lut['expired'], 'company entity', 'company entities') . ' with an expired Letter of Undertaking: exports cannot be invoiced without IGST', $lut['expired'], 'file-earmark-x', 'danger', route('masters.list', 'billing-entities'));
            $add('lut-expiring', $plural($lut['expiring'], 'company entity', 'company entities') . ' with a Letter of Undertaking expiring within 30 days', $lut['expiring'], 'file-earmark-x', 'warning', route('masters.list', 'billing-entities'));

            $noIrn = app(\App\Services\Billing\EInvoice::class)->missing($user);
            $add('einvoice-missing', $plural($noIrn, 'invoice', 'invoices') . ' without an e-invoice reference (IRN)', $noIrn, 'qr-code', 'warning', route('invoices.index'));

            $overdue = Invoice::receivable()->where('type', '!=', 'credit_note')
                ->whereNotNull('due_date')->where('due_date', '<', now()->toDateString())
                ->whereColumn('paid_amount', '<', 'grand_total_inr')->count();
            $add('overdue-invoices', $plural($overdue, 'invoice', 'invoices') . ' overdue for payment', $overdue, 'cash-coin', 'danger', route('invoices.ageing'));
        }

        if ($user->hasPermission('export_realisation.view')) {
            $realisations = app(\App\Services\Accounts\ExportRealisations::class)->alerts($user);
            $add('realisation-overdue', $plural($realisations['overdue'], 'export', 'exports') . ' with sale proceeds not received by the due date', $realisations['overdue'], 'currency-exchange', 'danger', route('export-realisation.index', ['status' => 'overdue']));
            $add('realisation-soon', $plural($realisations['soon'], 'export', 'exports') . ' with proceeds due within 30 days', $realisations['soon'], 'currency-exchange', 'warning', route('export-realisation.index', ['status' => 'due_soon']));
        }

        if ($user->hasPermission('expenses.approve')) {
            $submitted = ExpenseEntry::where('status', 'submitted')->count();
            $add('expenses', $plural($submitted, 'expense', 'expenses') . ' waiting for approval', $submitted, 'cash-stack', 'primary', route('expenses.index', ['status' => 'submitted']));
        }

        // MSME vendors must be paid within 45 days of their bill (MSMED Act, section 15).
        if ($user->hasPermission('vendor_bills.view')) {
            $msme = app(\App\Services\Payables\MsmePayments::class)->alerts();
            $add('msme-late', $plural($msme['late'], 'MSME vendor bill', 'MSME vendor bills') . ' unpaid after 45 days: interest is due by law', $msme['late'], 'building-exclamation', 'danger', route('vendor-bills.index', ['msme' => 'late']));
            $add('msme-soon', $plural($msme['soon'], 'MSME vendor bill', 'MSME vendor bills') . ' to pay within 7 days to stay inside 45 days', $msme['soon'], 'building-exclamation', 'warning', route('vendor-bills.index', ['msme' => 'soon']));
        }

        if ($user->hasPermission('vendor_bills.approve')) {
            $bills = VendorBill::where('status', 'submitted')->count();
            $add('vendor-bills', $plural($bills, 'vendor bill', 'vendor bills') . ' waiting for approval', $bills, 'receipt-cutoff', 'primary', route('vendor-bills.index', ['status' => 'submitted']));
        }

        if ($user->hasPermission('licences.view')) {
            $lic = app(\App\Services\Jobs\Licences::class)->alerts();
            $add('licence-expired', $plural($lic['expired'], 'licence', 'licences') . ' expired without the obligation being closed', $lic['expired'], 'patch-exclamation', 'danger', route('licences.index'));
            $add('licence-over-limit', $plural($lic['over_limit'], 'licence', 'licences') . ' with more imported than the duty-free limit', $lic['over_limit'], 'patch-exclamation', 'danger', route('licences.index'));
            $add('licence-expiring', $plural($lic['expiring'], 'licence', 'licences') . ' expiring within 60 days', $lic['expiring'], 'patch-exclamation', 'warning', route('licences.index'));
        }

        if ($user->hasPermission('compliance.view')) {
            $open = ComplianceException::query()->when($visibleJobIds, fn ($q) => $q->whereIn('job_id', $visibleJobIds))->where('was_overridden', false)
                ->whereHas('job', fn ($j) => $j->open())->count();
            $add('compliance', $plural($open, 'compliance finding', 'compliance findings') . ' not yet cleared', $open, 'shield-exclamation', 'danger', route('compliance.index'));
        }

        // From customers on the portal: account requests, queries and claims, documents to review, invoice disputes.
        if ($user->hasPermission('customer_portal.approve')) {
            $signups = \App\Models\CustomerSignup::where('status', 'pending')->count();
            $add('portal-signups', $plural($signups, 'customer sign-up', 'customer sign-ups') . ' waiting for approval', $signups, 'person-plus', 'warning', route('customer-portal.signups'));
        }

        if ($user->hasPermission('customer_portal.view')) {
            $queries = \App\Models\PortalQuery::where('status', 'open')->count();
            $add('portal-queries', $plural($queries, 'customer query', 'customer queries') . ' waiting for a reply', $queries, 'chat-dots', 'warning', route('customer-portal.queries'));

            $uploads = \App\Models\CustomerUpload::where('status', 'submitted')->count();
            $add('portal-uploads', $plural($uploads, 'customer document', 'customer documents') . ' to review', $uploads, 'file-earmark-arrow-up', 'info', route('customer-portal.uploads'));

            $disputes = \App\Models\Invoice::where('dispute_status', 'open')->count();
            $add('portal-disputes', $plural($disputes, 'disputed invoice', 'disputed invoices') . ' to resolve', $disputes, 'exclamation-diamond', 'danger', route('customer-portal.disputes'));
        }

        if ($user->hasPermission('masters_parties.approve')) {
            $pending = \App\Models\Customer::where('approval_status', 'pending')->count()
                + \App\Models\Vendor::where('approval_status', 'pending')->count()
                + \App\Models\Consignee::where('approval_status', 'pending')->count()
                + \App\Models\Agent::where('approval_status', 'pending')->count();
            $add('party-approvals', $plural($pending, 'party', 'parties') . ' waiting for approval', $pending, 'person-check', 'warning', route('masters.index'));
        }

        return $items;
    }
}
