<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\ScopesToCustomer;
use App\Models\Quotation;
use App\Services\Quotations\QuotationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The customer's quotations: every one we have sent them, its PDF, and the answer. Accepting here is the same as
 * accepting from the emailed link: the quotation becomes Approved, staff are told, and a job can then be booked on it.
 * A draft is never shown: it is not the customer's business until it is sent.
 */
class CustomerQuotationController extends Controller
{
    use ScopesToCustomer;

    public function __construct(private QuotationService $service)
    {
    }

    /** Sent and decided quotations for this customer. */
    public static function forCustomer(int $customerId)
    {
        return Quotation::query()->where('customer_id', $customerId)->where('direction', 'sale')
            ->whereIn('status', ['sent', 'approved', 'rejected', 'expired', 'converted']);
    }

    /** True when the customer can still answer it here. */
    public static function answerable(Quotation $quotation): bool
    {
        return $quotation->status === 'sent' && ! ($quotation->valid_until !== null && $quotation->valid_until->lt(today()));
    }

    public function index(Request $request): View
    {
        $show = $request->input('show', 'all');
        $quotations = self::forCustomer($this->customerId($request))
            ->with(['currency', 'tradeLane', 'jobs:id,quotation_id,job_no'])
            ->when($show === 'waiting', fn ($q) => $q->where('status', 'sent')->where(fn ($w) => $w->whereNull('valid_until')->orWhere('valid_until', '>=', today())))
            ->when($show === 'decided', fn ($q) => $q->whereIn('status', ['approved', 'rejected', 'converted']))
            ->latest('quotation_date')->latest('id')
            ->paginate(20)->withQueryString();

        return view('portal.customer.quotations', ['quotations' => $quotations, 'show' => $show]);
    }

    public function pdf(Request $request, int $quotation)
    {
        $found = self::forCustomer($this->customerId($request))->findOrFail($quotation);

        if ($found->viewed_at === null) {
            $found->forceFill(['viewed_at' => now()])->saveQuietly();
        }

        $found->load(['customer', 'vendor', 'billingEntity.bank', 'currency', 'lines.chargeHead', 'tradeLane']);

        return Pdf::loadView('quotations.print', ['quotation' => $found, 'pdf' => true])->setPaper('a4')
            ->download('Quotation ' . str_replace(['/', '\\'], '-', $found->quotation_no) . '.pdf');
    }

    /** Accept, or decline with a reason. Only a sent quotation that has not lapsed, and only once. */
    public function respond(Request $request, int $quotation): RedirectResponse
    {
        $found = self::forCustomer($this->customerId($request))->findOrFail($quotation);

        $data = $request->validate([
            'decision' => ['required', 'in:accept,decline'],
            'reason' => ['nullable', 'string', 'max:500', 'required_if:decision,decline'],
        ]);

        if (! self::answerable($found)) {
            return back()->with('error', 'This quotation can no longer be answered here. Please contact us.');
        }

        $who = 'by ' . $request->user()->name . ' in the customer portal';

        if ($data['decision'] === 'accept') {
            $this->service->transition($found, 'approved', 'Accepted ' . $who, $request->user()->id);
        } else {
            $this->service->transition($found, 'rejected', 'Declined ' . $who . ': ' . strip_tags((string) $data['reason']), $request->user()->id);
        }

        return back()->with('success', $data['decision'] === 'accept'
            ? "Thank you. Quotation {$found->quotation_no} is accepted and our team has been told; we will confirm the booking."
            : "Thank you for letting us know. Quotation {$found->quotation_no} is marked as declined.");
    }
}
