<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes every job except the ones named, with everything that belongs to them: units, milestones, LRs, costs and
 * their bill scans, cost sheets, invoices and notes, advances, vendor bills, documents and files, notes, approvals,
 * portal queries, booking requests, compliance and agent-ledger entries. Masters (customers, vendors, …) are kept and
 * number series are left as they are, so no number is ever used twice.
 *
 * Optional: --quotations (quotations no kept job uses), --money (receipts, vendor bills and vendor payments tied to no
 * kept job), --history (activity and email log entries of everything deleted).
 *
 * Without --force it only lists what would go. With --force it takes a backup (siam:backup) first, asks you to type
 * DELETE, and deletes in one transaction: all or nothing. Files are removed after the database change is saved.
 */
class PurgeJobs extends Command
{
    protected $signature = 'siam:purge-jobs
        {--keep=* : Job number to keep (repeat the option for each)}
        {--all : Delete every job and quotation (keep none)}
        {--quotations : Also delete quotations not used by a kept job}
        {--money : Also delete receipts, vendor bills and vendor payments not tied to a kept job}
        {--history : Also delete the activity and email log entries of what is deleted}
        {--force : Really delete (otherwise only show what would be deleted)}
        {--skip-backup : Do not take a backup first (not recommended)}';

    protected $description = 'Delete all jobs except the ones kept, with all their related data';

    /** @var array<string, Collection<int, int>> model class => ids being deleted (for documents and history) */
    private array $gone = [];

    /** @var list<array{0: string, 1: string}> [disk path, kind] of files to remove after the commit */
    private array $files = [];

    public function handle(): int
    {
        $keepNos = array_values(array_filter(array_map('trim', (array) $this->option('keep'))));
        if (! $keepNos && ! $this->option('all')) {
            $this->error('Name the jobs to keep, e.g. --keep=SLRD2627/0003 --keep=SLSI2627/0001, or use --all to delete every job.');

            return self::FAILURE;
        }

        $keep = DB::table('jobs')->whereIn('job_no', $keepNos)->pluck('id', 'job_no');
        if ($missing = array_diff($keepNos, $keep->keys()->all())) {
            $this->error('Not found, nothing done: ' . implode(', ', $missing));

            return self::FAILURE;
        }
        $keepIds = $keep->values();

        $this->plan($keepIds);
        if (! $this->option('force')) {
            $this->newLine();
            $this->warn('Nothing deleted. Run again with --force to delete the above (a backup is taken first).');

            return self::SUCCESS;
        }

        if (! $this->option('skip-backup')) {
            $this->info('Taking a backup first (siam:backup) …');
            if ($this->call('siam:backup') !== self::SUCCESS) {
                $this->error('The backup failed, so nothing was deleted.');

                return self::FAILURE;
            }
        }

        if ($this->ask('Type DELETE to delete all of the above for good') !== 'DELETE') {
            $this->warn('Not confirmed: nothing deleted.');

            return self::FAILURE;
        }

        DB::transaction(fn () => $this->delete($keepIds));

        $removed = 0;
        foreach (array_unique(array_map(fn ($f) => $f[0], $this->files)) as $path) {
            // A file still used by a record that stays (e.g. a customer's company document that was also a portal upload) is kept.
            if ($this->stillUsed($path)) {
                continue;
            }
            foreach (['local', 'public'] as $disk) {
                if ($path && Storage::disk($disk)->exists($path)) {
                    Storage::disk($disk)->delete($path);
                    $removed++;
                    break;
                }
            }
        }

        $this->info('Done. Kept: ' . ($keep->isEmpty() ? 'no job' : $keep->keys()->implode(', ')) . ". Files removed: {$removed}.");

        return self::SUCCESS;
    }

    /** Works out every row that goes, and prints the count per table. */
    private function plan(Collection $keepIds): void
    {
        $ids = fn (string $table, callable $where) => DB::table($table)->where($where)->pluck('id');

        $jobs = DB::table('jobs')->whereNotIn('id', $keepIds)->pluck('id');
        $vehicles = $ids('job_vehicles', fn ($q) => $q->whereIn('job_id', $jobs));
        // With --all, LRs not attached to any job go too.
        $lrs = $this->option('all') ? DB::table('lr_register')->pluck('id') : $ids('lr_register', fn ($q) => $q->whereIn('job_id', $jobs));
        $invoices = $ids('invoices', fn ($q) => $q->whereIn('job_id', $jobs));
        $invoices = $invoices->merge($ids('invoices', fn ($q) => $q->whereIn('against_invoice_id', $invoices)))->unique()->values();
        $expenses = $ids('expense_entries', fn ($q) => $q->whereIn('job_id', $jobs));
        $costSheets = $ids('cost_sheets', fn ($q) => $q->whereIn('job_id', $jobs));
        $receipts = $ids('receipts', fn ($q) => $q->whereIn('job_id', $jobs));
        $bills = $ids('vendor_bills', fn ($q) => $q->whereIn('job_id', $jobs));
        $milestones = $ids('job_milestones', fn ($q) => $q->whereIn('job_id', $jobs));
        $quotations = collect();
        if ($this->option('quotations')) {
            $used = DB::table('jobs')->whereIn('id', $keepIds)->whereNotNull('quotation_id')->pluck('quotation_id');
            $quotations = DB::table('quotations')->whereNotIn('id', $used)->pluck('id');
        }
        // With --all, every booking / quotation request from the portal goes too (converted or not).
        $bookings = $this->option('all') ? DB::table('booking_requests')->pluck('id')
            : $ids('booking_requests', fn ($q) => $q->whereIn('job_id', $jobs)->orWhereIn('quotation_id', $quotations));
        $queries = $ids('portal_queries', fn ($q) => $q->whereIn('job_id', $jobs)->orWhereIn('invoice_id', $invoices)->orWhereIn('job_vehicle_id', $vehicles));
        $uploads = $ids('customer_uploads', fn ($q) => $q->whereIn('job_id', $jobs));

        if ($this->option('money')) {
            $keptInvoices = DB::table('invoices')->whereIn('job_id', $keepIds)->pluck('id');
            $keptReceipts = DB::table('receipts')->whereIn('job_id', $keepIds)->pluck('id')
                ->merge(DB::table('receipt_allocations')->whereIn('invoice_id', $keptInvoices)->pluck('receipt_id'));
            $receipts = $receipts->merge(DB::table('receipts')->whereNotIn('id', $keptReceipts)->pluck('id'))->unique()->values();
            $keptBills = DB::table('vendor_bills')->whereIn('job_id', $keepIds)->pluck('id')
                ->merge(DB::table('expense_entries')->whereIn('job_id', $keepIds)->whereNotNull('vendor_bill_id')->pluck('vendor_bill_id'));
            $bills = $bills->merge(DB::table('vendor_bills')->whereNotIn('id', $keptBills)->pluck('id'))->unique()->values();
        }
        // A vendor payment goes when every bill it paid goes (or it paid none and --money is on).
        $payments = DB::table('vendor_payments')->pluck('id')->filter(function ($id) use ($bills) {
            $paid = DB::table('vendor_payment_allocations')->where('vendor_payment_id', $id)->pluck('vendor_bill_id');

            return $paid->isEmpty() ? (bool) $this->option('money') : $paid->diff($bills)->isEmpty();
        })->values();

        $this->gone = [
            'App\Models\Job' => $jobs, 'App\Models\JobVehicle' => $vehicles, 'App\Models\LrRegister' => $lrs, 'App\Models\Invoice' => $invoices,
            'App\Models\ExpenseEntry' => $expenses, 'App\Models\CostSheet' => $costSheets, 'App\Models\Receipt' => $receipts,
            'App\Models\VendorBill' => $bills, 'App\Models\VendorPayment' => $payments, 'App\Models\JobMilestone' => $milestones,
            'App\Models\BookingRequest' => $bookings, 'App\Models\PortalQuery' => $queries, 'App\Models\CustomerUpload' => $uploads,
            'App\Models\Quotation' => $quotations,
            'App\Models\PaymentAdvice' => DB::table('payment_advices')->whereIn('invoice_id', $invoices)->orWhereIn('receipt_id', $receipts)->pluck('id'),
            'App\Models\DetentionEntry' => DB::table('detention_entries')->whereIn('job_id', $jobs)->pluck('id'),
            'App\Models\ParkingEntry' => DB::table('parking_entries')->whereIn('job_vehicle_id', $vehicles)->pluck('id'),
            'App\Models\JobCostEstimate' => DB::table('job_cost_estimates')->whereIn('job_id', $jobs)->pluck('id'),
            'App\Models\JobSellChange' => DB::table('job_sell_changes')->whereIn('job_id', $jobs)->pluck('id'),
            'App\Models\ExportRealisation' => DB::table('export_realisations')->whereIn('job_id', $jobs)->pluck('id'),
            'App\Models\CargoInsurance' => DB::table('cargo_insurances')->whereIn('job_id', $jobs)->pluck('id'),
            'App\Models\AgentLedgerEntry' => DB::table('agent_ledger_entries')->whereIn('job_id', $jobs)->pluck('id'),
        ];

        $rows = [];
        foreach ([
            'Jobs' => $jobs, 'Units / trucks' => $vehicles, 'LRs' => $lrs, 'Milestones' => $milestones, 'Expenses (costs)' => $expenses,
            'Cost sheets' => $costSheets, 'Invoices and notes' => $invoices, 'Receipts / advances' => $receipts, 'Vendor bills' => $bills,
            'Vendor payments' => $payments, 'Booking requests' => $bookings, 'Portal queries' => $queries, 'Customer uploads (job)' => $uploads,
            'Quotations' => $quotations,
        ] as $label => $set) {
            $rows[] = [$label, $set->count()];
        }
        foreach (['App\Models\DetentionEntry' => 'Detention entries', 'App\Models\ParkingEntry' => 'Parking entries', 'App\Models\PaymentAdvice' => 'Payment advices',
            'App\Models\ExportRealisation' => 'Export realisations', 'App\Models\AgentLedgerEntry' => 'Agent ledger entries'] as $class => $label) {
            $rows[] = [$label, $this->gone[$class]->count()];
        }
        if ($this->option('all')) {
            $rows[] = ['Master shipments', DB::table('master_shipments')->count()];
        }
        $rows[] = ['Documents on these records', $this->morphQuery('documents', 'documentable')->count()];
        if ($this->option('history')) {
            $rows[] = ['Activity log entries', $this->morphQuery('activity_logs', 'auditable')->count()];
            $rows[] = ['Email log entries', $this->morphQuery('notification_logs', 'related')->count()];
        }

        $this->info('Keeping: ' . ($keepIds->isEmpty() ? 'no job (all are deleted)' : DB::table('jobs')->whereIn('id', $keepIds)->pluck('job_no')->implode(', ')));
        $this->info('Deleting (with everything inside them: lines, allocations, history, attachments …):');
        $this->table(['What', 'How many'], $rows);
        $this->line('  Deleted jobs: ' . DB::table('jobs')->whereIn('id', $jobs)->orderBy('id')->pluck('job_no')->implode(', '));
    }

    private function delete(Collection $keepIds): void
    {
        $g = $this->gone;
        $in = fn (string $table, string $column, Collection $ids) => $ids->isEmpty() ? 0 : DB::table($table)->whereIn($column, $ids)->delete();
        $file = function (string $table, string $column, string $key, Collection $ids) {
            if ($ids->isNotEmpty()) {
                foreach (DB::table($table)->whereIn($key, $ids)->whereNotNull($column)->pluck($column) as $path) {
                    $this->files[] = [$path, $table];
                }
            }
        };

        // Files first (their rows are about to go): bill scans, uploads, request files, advice slips, query and email attachments.
        $file('expense_attachments', 'file_path', 'expense_entry_id', $g['App\Models\ExpenseEntry']);
        $file('customer_uploads', 'file_path', 'id', $g['App\Models\CustomerUpload']);
        $file('booking_request_files', 'file_path', 'booking_request_id', $g['App\Models\BookingRequest']);
        $file('payment_advices', 'file_path', 'id', $g['App\Models\PaymentAdvice']);
        $file('portal_query_messages', 'attachment_path', 'portal_query_id', $g['App\Models\PortalQuery']);
        $file('vendor_bills', 'attachment_path', 'id', $g['App\Models\VendorBill']);
        foreach ($this->morphQuery('documents', 'documentable')->pluck('file_path') as $path) {
            $this->files[] = [$path, 'documents'];
        }
        foreach ($this->morphQuery('generated_documents', 'documentable')->pluck('file_path') as $path) {
            $this->files[] = [$path, 'generated_documents'];
        }

        if ($this->option('history')) {
            foreach ($this->morphQuery('notification_logs', 'related')->pluck('attachment_path')->filter() as $path) {
                $this->files[] = [$path, 'notification_logs'];
            }
            $this->morphQuery('activity_logs', 'auditable')->delete();
            $this->morphQuery('notification_logs', 'related')->delete();
        }
        $this->morphQuery('documents', 'documentable')->delete();
        $this->morphQuery('generated_documents', 'documentable')->delete();
        $this->morphQuery('compliance_exceptions', 'subject')->delete();
        DB::table('compliance_exceptions')->whereIn('job_id', $g['App\Models\Job'])->delete();

        // Rows that only point at a job (their link would be emptied, not deleted, by the database): removed here.
        $in('payment_advices', 'id', $g['App\Models\PaymentAdvice']);
        $in('portal_queries', 'id', $g['App\Models\PortalQuery']);
        $in('booking_requests', 'id', $g['App\Models\BookingRequest']);
        $in('agent_ledger_entries', 'id', $g['App\Models\AgentLedgerEntry']);
        $in('invoices', 'id', $g['App\Models\Invoice']);            // lines, allocations and edit history go with them
        $in('receipts', 'id', $g['App\Models\Receipt']);
        $in('vendor_bills', 'id', $g['App\Models\VendorBill']);
        $in('vendor_payments', 'id', $g['App\Models\VendorPayment']);
        $in('lr_register', 'id', $g['App\Models\LrRegister']);

        // The jobs: units, milestones, costs, cost sheets, detention, parking, notes, approvals … go with them.
        $in('jobs', 'id', $g['App\Models\Job']);

        // With --all, the master shipments (consolidations) that only grouped jobs go too.
        if ($this->option('all')) {
            DB::table('master_shipments')->delete();
        }

        if ($this->option('quotations')) {
            $in('quotations', 'id', $g['App\Models\Quotation']);      // lines and status history go with them
        }
    }

    /** Whether any remaining row still points at this stored file. */
    private function stillUsed(string $path): bool
    {
        foreach (['documents' => 'file_path', 'generated_documents' => 'file_path', 'expense_attachments' => 'file_path', 'customer_uploads' => 'file_path',
            'booking_request_files' => 'file_path', 'payment_advices' => 'file_path', 'portal_query_messages' => 'attachment_path',
            'vendor_bills' => 'attachment_path', 'notification_logs' => 'attachment_path'] as $table => $column) {
            if (DB::table($table)->where($column, $path)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Rows of a polymorphic table that belong to anything being deleted. */
    private function morphQuery(string $table, string $morph)
    {
        return DB::table($table)->where(function ($q) use ($morph) {
            $q->whereRaw('1 = 0');
            foreach ($this->gone as $class => $ids) {
                if ($ids->isNotEmpty()) {
                    $q->orWhere(fn ($w) => $w->where("{$morph}_type", $class)->whereIn("{$morph}_id", $ids));
                }
            }
        });
    }
}
