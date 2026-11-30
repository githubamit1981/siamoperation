<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\ComplianceException;
use App\Models\Consignee;
use App\Models\Customer;
use App\Models\CustomerSignup;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\JobBillingApproval;
use App\Models\PaymentAdvice;
use App\Models\Project;
use App\Models\Vendor;
use App\Models\VendorBill;
use Illuminate\Support\Facades\Cache;

/**
 * Every approval the system waits on, for the dashboard's "Approvals" list: one line per kind, with how many are
 * waiting and since when. A line is shown only to a user who may decide it (Admin sees them all), and a kind with
 * nothing waiting still shows, at nought, so the list reads as the full set of approval steps.
 */
class ApprovalQueue
{
    /** Seconds a user's list counts as fresh. */
    private const TTL = 120;

    /**
     * @return array<int, array{key:string, label:string, approver:string, count:int, oldest:?string, icon:string, href:string}>
     */
    public static function for($user): array
    {
        if (! $user) {
            return [];
        }

        return Cache::remember('approval-queue.v1.' . $user->id, self::TTL, fn () => self::build($user));
    }

    public static function forget($user): void
    {
        Cache::forget('approval-queue.v1.' . $user->id);
    }

    private static function build($user): array
    {
        $rows = [];
        $add = function (string $key, string $label, string $approver, $query, string $icon, string $href) use (&$rows) {
            $rows[] = [
                'key' => $key,
                'label' => $label,
                'approver' => $approver,
                'count' => (clone $query)->count(),
                'oldest' => (clone $query)->min($query->getModel()->qualifyColumn('created_at')),
                'icon' => $icon,
                'href' => $href,
            ];
        };

        if ($user->isAdmin()) {
            $add('loss-billing', 'Billing a job at a loss', 'Admin',
                JobBillingApproval::where('status', 'requested'), 'graph-down-arrow', route('billing-approvals.index'));
        }

        if ($user->hasPermission('masters_parties.approve')) {
            foreach ([
                'customers' => [Customer::class, 'New customers', 'person-check'],
                'consignees' => [Consignee::class, 'New consignees', 'person-check'],
                'vendors' => [Vendor::class, 'New vendors / transporters', 'shop'],
                'agents' => [Agent::class, 'New agents', 'globe'],
                'projects' => [Project::class, 'New projects', 'kanban'],
            ] as $master => [$model, $label, $icon]) {
                $add('party-' . $master, $label, 'Admin', $model::where('approval_status', 'pending'), $icon,
                    route('masters.list', ['master' => $master, 'status' => 'pending']));
            }
        }

        if ($user->hasPermission('customer_portal.approve')) {
            $add('portal-signups', 'Customer portal sign-ups', 'Admin',
                CustomerSignup::where('status', 'pending'), 'person-plus', route('customer-portal.signups'));
        }

        if ($user->hasPermission('expenses.approve')) {
            $add('expenses', 'Expenses', 'Admin / Finance',
                ExpenseEntry::where('status', 'submitted'), 'cash-stack', route('expenses.index', ['status' => 'submitted']));
        }

        if ($user->hasPermission('vendor_bills.approve')) {
            $add('vendor-bills', 'Vendor bills', 'Admin',
                VendorBill::where('status', 'submitted'), 'receipt-cutoff', route('vendor-bills.index', ['status' => 'submitted']));
        }

        if ($user->hasPermission('customer_portal.view') && $user->hasPermission('receipts.create')) {
            $add('payment-advices', 'Payments reported by customers', 'Admin / Finance',
                PaymentAdvice::where('status', 'submitted'), 'bank', route('customer-portal.payments'));
        }

        if ($user->hasPermission('compliance.approve')) {
            $add('compliance', 'Compliance findings to sign off', 'Admin',
                ComplianceException::where('was_overridden', false)->whereHas('job', fn ($j) => $j->open()),
                'shield-exclamation', route('compliance.index'));
        }

        if ($user->hasPermission('jobs.close')) {
            $add('jobs-close', 'Billed jobs to close', 'Admin / Operation',
                Job::query()->visibleTo($user)->where('status', 'billed'), 'check2-square', route('jobs.index', ['status' => 'billed']));
        }

        return $rows;
    }
}
