<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\LrRegister;
use App\Models\Quotation;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Support\JobScope;
use App\Support\Search;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The header search: one term looked up across jobs, LRs, invoices, quotations, customers and vendor bills, each only
 * for someone allowed to see that kind of record, and inside the jobs an operation user may see. Numbers match from
 * their first characters (an index answers that on a large database); customer names match anywhere (a small table).
 * A term that finds exactly one record opens it straight away.
 */
class GlobalSearchController extends Controller
{
    /** How many of each kind are listed; the "see all" link opens the full list filtered by the same term. */
    private const PER_GROUP = 10;

    public function index(Request $request): View|RedirectResponse
    {
        $term = trim((string) $request->input('q'));
        $user = $request->user();
        $groups = [];

        if (mb_strlen($term) >= 2) {
            $like = Search::prefix($term);

            if ($user->can('jobs.view')) {
                $groups['jobs'] = [
                    'label' => 'Jobs', 'icon' => 'briefcase', 'all' => route('jobs.index', ['q' => $term]),
                    // By number (job, SB, BE, truck) or by the customer's name, as the jobs list searches.
                    'items' => Job::query()->visibleTo($user)
                        ->where(fn ($q) => $q->whereIn('id', Search::jobIds($term))->orWhereIn('customer_id', Search::customerIds($term)))
                        ->with('customer:id,name')
                        ->latest('id')->limit(self::PER_GROUP)->get()
                        ->map(fn (Job $j) => ['title' => $j->job_no, 'sub' => trim(($j->customer?->name ?? '') . ' · ' . strtoupper($j->operation_type) . ' ' . ucfirst($j->shipment_type), ' ·'),
                            'url' => route('jobs.show', $j), 'meta' => \App\Models\Job::STATUSES[$j->status] ?? $j->status]),
                ];
            }

            if ($user->can('lr.view')) {
                $groups['lrs'] = [
                    'label' => 'LRs', 'icon' => 'receipt', 'all' => route('lr.index', ['q' => $term]),
                    'items' => LrRegister::query()->tap(fn ($q) => JobScope::apply($q, $user, 'job_id'))
                        ->where(fn ($q) => $q->where('lr_no', 'like', $like)->orWhere('vehicle_no', 'like', Search::prefix(strtoupper(preg_replace('/\s+/', '', $term))))
                            ->orWhere('eway_bill_no', 'like', $like))
                        ->with('job:id,job_no')->latest('id')->limit(self::PER_GROUP)->get()
                        ->map(fn (LrRegister $lr) => ['title' => 'LR ' . $lr->lr_no, 'sub' => trim(($lr->vehicle_no ?? '') . ($lr->job ? ' · ' . $lr->job->job_no : '') . ($lr->eway_bill_no ? ' · e-way ' . $lr->eway_bill_no : ''), ' ·'),
                            'url' => route('lr.show', $lr), 'meta' => $lr->lr_date?->format('d M Y')]),
                ];
            }

            if ($user->can('invoices.view')) {
                $groups['invoices'] = [
                    'label' => 'Invoices', 'icon' => 'file-earmark-text', 'all' => route('invoices.index', ['q' => $term]),
                    'items' => Invoice::query()->tap(fn ($q) => JobScope::apply($q, $user, 'job_id'))->where('invoice_no', 'like', $like)
                        ->with('customer:id,name')->latest('id')->limit(self::PER_GROUP)->get()
                        ->map(fn (Invoice $i) => ['title' => $i->invoice_no, 'sub' => trim(($i->customer?->name ?? '') . ' · ₹ ' . number_format((float) $i->grand_total_inr, 2), ' ·'),
                            'url' => route('invoices.show', $i), 'meta' => $i->invoice_date?->format('d M Y')]),
                ];
            }

            if ($user->can('quotations.view')) {
                $groups['quotations'] = [
                    'label' => 'Quotations', 'icon' => 'file-earmark-ruled', 'all' => route('quotations.index', ['q' => $term]),
                    'items' => Quotation::query()->where('quotation_no', 'like', $like)
                        ->when($user->isOperationScoped(), fn ($q) => $q->whereIn('operation_type', $user->allowedOperationTypes()))
                        ->with(['customer:id,name', 'vendor:id,name'])->latest('id')->limit(self::PER_GROUP)->get()
                        ->map(fn (Quotation $q) => ['title' => $q->quotation_no, 'sub' => $q->customer?->name ?? $q->vendor?->name ?? '',
                            'url' => route('quotations.show', $q), 'meta' => $q->statusLabel()]),
                ];
            }

            if ($user->can('masters_parties.view')) {
                $groups['customers'] = [
                    'label' => 'Customers', 'icon' => 'building', 'all' => route('masters.list', ['customers', 'q' => $term]),
                    'items' => Customer::query()->where(fn ($q) => $q->where('name', 'like', Search::contains($term))
                        ->orWhere('gstin', 'like', Search::prefix(strtoupper($term)))->orWhere('code', 'like', $like))
                        ->orderBy('name')->limit(self::PER_GROUP)->get(['id', 'name', 'code', 'gstin', 'city'])
                        ->map(fn (Customer $c) => ['title' => $c->name, 'sub' => trim(($c->code ?? '') . ($c->gstin ? ' · ' . $c->gstin : '') . ($c->city ? ' · ' . $c->city : ''), ' ·'),
                            'url' => route('masters.edit', ['customers', $c->id]), 'meta' => null]),
                ];
            }

            if ($user->can('vendor_bills.view')) {
                $vendorIds = Vendor::query()->where('name', 'like', Search::contains($term))->limit(Search::CAP)->pluck('id');
                $groups['vendor-bills'] = [
                    'label' => 'Vendor bills', 'icon' => 'receipt-cutoff', 'all' => route('vendor-bills.index', ['q' => $term]),
                    'items' => VendorBill::query()->tap(fn ($q) => JobScope::apply($q, $user, 'job_id'))
                        ->where(fn ($q) => $q->where('bill_no', 'like', $like)->orWhereIn('vendor_id', $vendorIds))
                        ->with('vendor:id,name')->latest('id')->limit(self::PER_GROUP)->get()
                        ->map(fn (VendorBill $b) => ['title' => $b->bill_no, 'sub' => $b->vendor?->name ?? '',
                            'url' => route('vendor-bills.show', $b), 'meta' => $b->bill_date?->format('d M Y')]),
                ];
            }

            $groups = array_filter($groups, fn ($g) => $g['items']->isNotEmpty());

            // Exactly one record found anywhere: open it.
            $found = collect($groups)->flatMap(fn ($g) => $g['items']);
            if ($found->count() === 1 && ! $request->boolean('list')) {
                return redirect()->to($found->first()['url']);
            }
        }

        return view('search.index', ['term' => $term, 'groups' => $groups]);
    }
}
