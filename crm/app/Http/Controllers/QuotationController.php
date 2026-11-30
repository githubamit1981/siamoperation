<?php

namespace App\Http\Controllers;

use App\Models\BillingEntity;
use App\Models\Cargo;
use App\Models\ChargeHead;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\Location;
use App\Models\NumberSequence;
use App\Models\Quotation;
use App\Models\TradeLane;
use App\Models\VehicleType;
use App\Models\Vendor;
use App\Services\Quotations\QuotationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

class QuotationController extends Controller
{
    public function __construct(private QuotationService $service)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('quotations.view');

        $base = Quotation::query()
            ->when($request->input('direction', 'sale') !== 'all', fn ($q) => $q->where('direction', $request->input('direction', 'sale')));

        $quotations = (clone $base)
            ->with(['customer', 'vendor', 'tradeLane', 'currency', 'lines'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = trim($request->input('q'));

                $customerIds = \App\Support\Search::customerIds($term);
                $query->where(fn ($q) => $q->where('quotation_no', 'like', \App\Support\Search::prefix($term))
                    ->orWhereIn('customer_id', $customerIds));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->input('customer_id')))
            ->latest('quotation_date')
            ->latest('id')
            ->paginate(\App\Support\Pager::size(25))
            ->withQueryString();

        // Win/loss on decided quotations only - drafts have no outcome yet.
        $decided = (clone $base)->whereIn('status', ['approved', 'converted', 'rejected'])->count();
        $won = (clone $base)->whereIn('status', ['approved', 'converted'])->count();

        return view('quotations.index', [
            'quotations' => $quotations,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'open' => (clone $base)->whereIn('status', ['draft', 'sent'])->count(),
                'won' => $won,
                'lost' => (clone $base)->where('status', 'rejected')->count(),
                'winRate' => $decided > 0 ? round($won / $decided * 100, 1) : null,
                'value' => (clone $base)->whereIn('status', ['approved', 'converted'])->sum('grand_total'),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('quotations.create');

        // Started from a customer's quotation request in the portal: what they asked for fills the quotation.
        $asked = $request->filled('booking_request')
            ? \App\Models\BookingRequest::query()->visibleTo($request->user())->where('kind', 'quote')->where('status', 'new')->find($request->integer('booking_request'))
            : null;

        return view('quotations.create', $this->formData() + [
            'quotation' => new Quotation([
                'quotation_date' => now()->toDateString(),
                'valid_until' => now()->addDays(30)->toDateString(),
                'direction' => $asked ? 'sale' : $request->input('direction', 'sale'),
                'shipment_type' => $asked->shipment_type ?? 'export',
                'operation_type' => $asked->operation_type ?? 'road',
                'customer_id' => $asked?->customer_id,
                'loading_point' => $asked?->loading_point,
                'delivery_point' => $asked?->delivery_point,
                'remarks' => $asked ? trim('Customer asked from the portal: ' . $asked->cargo_description
                    . ($asked->weight ? ', ' . rtrim(rtrim(number_format((float) $asked->weight, 3), '0'), '.') . ' ' . $asked->weight_type : '')
                    . ', ' . $asked->vehicles_needed . ' vehicle(s)'
                    . ($asked->expected_volume ? '. Expected volume: ' . $asked->expected_volume : '')
                    . ($asked->notes ? '. ' . $asked->notes : '')) : null,
                'exchange_rate' => 1,
                'status' => 'draft',
                'version' => 1,
            ]),
            'askedRequest' => $asked,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('quotations.create');

        $data = $this->validated($request);

        $quotation = DB::transaction(function () use ($data, $request) {
            $data['quotation_no'] = NumberSequence::nextFor(
                'quotation',
                $data['billing_entity_id'],
                $data['financial_year_id'],
                null,
                ['prefix' => 'QT', 'padding' => 4, 'format' => '{PREFIX}{FYC}/{SEQ}']
            );

            $data['created_by'] = $request->user()->id;
            $data['version'] = 1;
            $data['status'] = 'draft';

            $quotation = Quotation::create($data);

            $this->syncLines($quotation, $request->input('lines', []));
            $this->service->recalculate($quotation);

            // The customer's quotation request this answers: shown to them as quoted, with this quotation.
            if ($request->filled('booking_request_id')) {
                \App\Models\BookingRequest::query()->visibleTo($request->user())->where('kind', 'quote')->where('status', 'new')
                    ->whereKey($request->integer('booking_request_id'))
                    ->update(['status' => 'quoted', 'quotation_id' => $quotation->id, 'handled_by' => $request->user()->id, 'handled_at' => now()]);
            }

            return $quotation;
        });

        return redirect()->route('quotations.show', $quotation)
            ->with('success', "Quotation {$quotation->quotation_no} created.");
    }

    public function show(Quotation $quotation): View
    {
        $this->authorize('quotations.view');

        $quotation->load([
            'customer', 'vendor', 'tradeLane', 'currency', 'vehicleType', 'cargo',
            'billingEntity', 'lines.chargeHead', 'lines.vehicleType', 'statusHistory.changedBy', 'jobs',
        ]);

        // Every version of this quotation, for the revision history panel.
        $root = $quotation->parent_quotation_id ?? $quotation->id;
        $versions = Quotation::where('id', $root)
            ->orWhere('parent_quotation_id', $root)
            ->orderBy('version')
            ->get();

        // Freight rate cards that fit, offered on a draft for a sea, air or rail movement.
        $rateCards = $quotation->status === 'draft' ? app(\App\Services\Quotations\FreightRates::class)->candidates($quotation) : collect();

        // Each charge can be changed or removed here at any stage, unless something below stops it.
        $lineBlocker = app(\App\Services\Quotations\QuotationLineEditor::class)->blocker($quotation);
        $chargeHeads = ChargeHead::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'default_basis']);
        $vehicleTypes = $quotation->operation_type === 'road' ? VehicleType::where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect();

        return view('quotations.show', compact('quotation', 'versions', 'rateCards', 'lineBlocker', 'chargeHeads', 'vehicleTypes'));
    }

    /** Adds the freight and surcharge lines of a rate card to a draft quotation. */
    public function addRateCard(Request $request, Quotation $quotation, \App\Services\Quotations\FreightRates $rates): RedirectResponse
    {
        $this->authorize('quotations.edit');

        $data = $request->validate(['freight_rate_id' => ['required', 'exists:freight_rates,id'], 'quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000']]);

        if ($quotation->status !== 'draft') {
            return back()->with('error', 'Rate cards can only be added to a draft quotation. Create a revision to change a sent one.');
        }

        // Only cards that fit this quotation may be used, so a hand-made request cannot pull in an unrelated rate.
        $card = $rates->candidates($quotation)->firstWhere('id', (int) $data['freight_rate_id']);

        if (! $card) {
            return back()->with('error', 'That rate card does not fit this quotation, or is no longer valid.');
        }

        try {
            $result = $rates->addTo($quotation, $card, (float) $data['quantity']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Added ' . $result['lines'] . ' line(s) from the ' . $card->vendor?->name . ' rate card'
            . ($quotation->direction === 'sale' ? '. Margin on this freight: INR ' . number_format($result['margin_inr'], 2) . '.' : '.'));
    }

    public function edit(Quotation $quotation): View
    {
        $this->authorize('quotations.edit');

        abort_if(
            ! in_array($quotation->status, ['draft', 'rejected'], true),
            403,
            'A quotation that has been sent cannot be edited. Create a revision instead.'
        );

        $quotation->load('lines');

        return view('quotations.edit', $this->formData() + compact('quotation'));
    }

    public function update(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('quotations.edit');

        abort_if(! in_array($quotation->status, ['draft', 'rejected'], true), 403);

        $data = $this->validated($request);

        DB::transaction(function () use ($quotation, $data, $request) {
            $quotation->update($data);
            $this->syncLines($quotation, $request->input('lines', []));
            $this->service->recalculate($quotation);
        });

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation updated.');
    }

    public function destroy(Quotation $quotation): RedirectResponse
    {
        $this->authorize('quotations.delete');

        abort_if($quotation->status === 'converted', 403, 'A converted quotation cannot be deleted.');

        $quotation->delete();

        return redirect()->route('quotations.index')->with('success', 'Quotation deleted.');
    }

    /** Draft to sent, sent to approved or rejected, and so on. */
    public function transition(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:sent,approved,rejected,expired,draft'],
            'reason' => ['nullable', 'required_if:status,rejected', 'string', 'max:500'],
        ], ['reason.required_if' => 'Give the reason the customer rejected this quotation.']);

        // Recording the customer's decision is a finalising act.
        in_array($data['status'], ['approved', 'rejected'], true)
            ? $this->authorize('quotations.finalise')
            : $this->authorize('quotations.edit');

        if ($data['status'] === 'rejected' && blank($data['reason'])) {
            return back()->with('error', 'Give the reason the customer rejected this quotation.');
        }

        try {
            $this->service->transition($quotation, $data['status'], $data['reason'] ?? null, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Quotation status updated.');
    }

    public function revise(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('quotations.create');

        $revision = $this->service->revise($quotation, $request->user()->id);

        return redirect()->route('quotations.edit', $revision)
            ->with('success', "Revision {$revision->version} created. The previous version is kept for the record.");
    }

    /** Pre-fills the conversion form from the quotation. */
    public function convertForm(Quotation $quotation): View
    {
        $this->authorize('jobs.create');

        abort_if(! $quotation->canConvertToJob(), 403, 'Only an approved customer quotation can be converted.');

        $quotation->load(['customer', 'tradeLane', 'lines.chargeHead', 'lines.vehicleType', 'currency']);

        return view('quotations.convert', [
            'quotation' => $quotation,
            'consignees' => $quotation->customer?->consignees()->where('is_active', true)->get() ?? collect(),
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            'vendors' => Vendor::transporters()->where('is_active', true)->orderBy('name')->get(),
            'financialYears' => FinancialYear::orderByDesc('starts_on')->get(),
        ]);
    }

    public function convert(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('jobs.create');

        $overrides = $request->validate([
            'job_date' => ['required', 'date'],
            'financial_year_id' => ['required', 'exists:financial_years,id'],
            'consignee_id' => ['nullable', 'exists:consignees,id'],
            'loading_point_id' => ['nullable', 'exists:locations,id'],
            'delivery_point_id' => ['nullable', 'exists:locations,id'],
            'transporter_id' => ['nullable', 'exists:vendors,id'],
            'no_of_vehicles' => ['nullable', 'integer', 'min:0', 'max:999'],
            'gross_weight' => ['nullable', 'numeric', 'min:0'],
            'no_of_packages' => ['nullable', 'integer', 'min:0'],
            'customer_order_no' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $job = $this->service->convertToJob($quotation, $overrides, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('jobs.show', $job)->with(
            'success',
            "Job {$job->job_no} created from {$quotation->quotation_no}. The agreed rates carry through to its cost sheet."
        );
    }

    public function print(Quotation $quotation): View
    {
        $this->authorize('quotations.view');

        $quotation->load(['customer', 'vendor', 'billingEntity.bank', 'currency', 'lines.chargeHead', 'lines.vehicleType', 'tradeLane']);

        return view('quotations.print', compact('quotation'));
    }

    /** The quotation as a PDF (also what is attached to the email). */
    public function pdf(Request $request, Quotation $quotation)
    {
        $this->authorize('quotations.view');

        $pdf = $this->renderPdf($quotation);
        $filename = 'Quotation ' . str_replace(['/', '\\'], '-', $quotation->quotation_no) . '.pdf';

        return $request->boolean('inline') ? $pdf->stream($filename) : $pdf->download($filename);
    }

    /** Emails the quotation to the customer, with the PDF attached and a link that records when it is opened. */
    public function email(Request $request, Quotation $quotation, \App\Services\Mail\TemplatedMail $mail): RedirectResponse
    {
        $this->authorize('quotations.edit');

        $data = $request->validate([
            'to' => ['required', 'email', 'max:191'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (in_array($quotation->status, ['converted', 'expired'], true)) {
            return back()->with('error', 'A ' . $quotation->status . ' quotation cannot be sent again. Revise it first.');
        }

        $quotation->load(['customer', 'billingEntity', 'currency']);

        try {
            // A customer quotation goes to the customer; a purchase quotation is the rate enquiry to the vendor.
            $log = $mail->send($quotation->direction === 'purchase' ? 'vendor.rate_enquiry' : 'quotation.sent', $data['to'], $quotation->direction === 'purchase' ? $quotation->vendor?->name : $quotation->customer?->name,
                app(\App\Services\Mail\MailValues::class)->forQuotation($quotation, $data['note'] ?? ''), $quotation, $request->user()->id, [
                'name' => 'Quotation ' . str_replace(['/', '\\'], '-', $quotation->quotation_no) . '.pdf',
                'mime' => 'application/pdf',
                'data' => $this->renderPdf($quotation)->output(),
            ]);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Emailing a draft is sending it: the status and the date follow.
        if ($quotation->status === 'draft') {
            $this->service->transition($quotation, 'sent', 'Emailed to ' . $data['to'], $request->user()->id);
        } elseif ($quotation->sent_at === null) {
            $quotation->update(['sent_at' => now()]);
        }

        return back()->with('success', 'Quotation emailed to ' . $data['to'] . ($log->status === 'queued' ? ' (queued for delivery).' : '.'));
    }

    /** What the customer sees when they open the emailed link. Opening it is recorded once. */
    public function publicView(Quotation $quotation): View
    {
        $quotation->load(['customer', 'vendor', 'billingEntity.bank', 'currency', 'lines.chargeHead', 'lines.vehicleType', 'tradeLane']);

        if ($quotation->viewed_at === null && $quotation->direction === 'sale') {
            $quotation->forceFill(['viewed_at' => now()])->save();
        }

        return view('quotations.print', [
            'quotation' => $quotation, 'public' => true,
            // The answer is posted to its own signed address, good for a couple of hours after the page was opened.
            'respondUrl' => $quotation->status === 'sent' && $quotation->direction === 'sale' && ! $this->lapsed($quotation)
                ? \Illuminate\Support\Facades\URL::temporarySignedRoute('quotations.public.respond', now()->addHours(2), $quotation)
                : null,
        ]);
    }

    private function lapsed(Quotation $quotation): bool
    {
        return $quotation->valid_until !== null && $quotation->valid_until->lt(now()->startOfDay());
    }

    /**
     * The customer's answer from the emailed link: accept, or decline with a reason. Who answered and when is kept in the
     * quotation's status history; the creator is told, and the customer thanked if that email is switched on. Only a sent
     * customer quotation that has not lapsed can be answered, and only once.
     */
    public function publicRespond(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accept,decline'],
            'name' => ['required', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:500', 'required_if:decision,decline'],
        ]);

        if ($quotation->direction !== 'sale' || $quotation->status !== 'sent' || $this->lapsed($quotation)) {
            return back()->with('error', 'This quotation can no longer be answered here. Please contact us.');
        }

        $who = 'by ' . strip_tags($data['name']) . ' from the emailed link';

        \App\Services\Mail\JobMailer::onBehalfOfSomeoneOutside(function () use ($quotation, $data, $who) {
            if ($data['decision'] === 'accept') {
                $this->service->transition($quotation, 'approved', 'Accepted online ' . $who);
            } else {
                $this->service->transition($quotation, 'rejected', 'Declined online ' . $who . ': ' . strip_tags((string) $data['reason']));
            }
        });

        return back()->with('success', $data['decision'] === 'accept' ? 'Thank you. The quotation is accepted and our team has been told.' : 'Thank you for letting us know. The quotation is marked as declined.');
    }

    private function renderPdf(Quotation $quotation)
    {
        $quotation->load(['customer', 'vendor', 'billingEntity.bank', 'currency', 'lines.chargeHead', 'lines.vehicleType', 'tradeLane']);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('quotations.print', ['quotation' => $quotation, 'pdf' => true])->setPaper('a4');
    }

    // ------------------------------------------------------------------ helpers

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'direction' => ['required', 'in:sale,purchase'],
            'quotation_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:quotation_date'],
            'billing_entity_id' => ['required', 'exists:billing_entities,id'],
            'financial_year_id' => ['required', 'exists:financial_years,id'],
            'customer_id' => ['required_if:direction,sale', 'nullable', 'exists:customers,id'],
            'vendor_id' => ['required_if:direction,purchase', 'nullable', 'exists:vendors,id'],
            'trade_lane_id' => ['nullable', 'exists:trade_lanes,id'],
            'operation_type' => ['required', 'in:road,rail,sea,air'],
            'shipment_type' => ['required', 'in:export,import,domestic'],
            'cargo_id' => ['nullable', 'exists:cargoes,id'],
            'loading_point' => ['nullable', 'string', 'max:191'],
            'delivery_point' => ['nullable', 'string', 'max:191'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'exchange_rate' => ['required', 'numeric', 'min:0.000001'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            // A quotation is its price: at least one charge line naming a charge (head or description) at a rate above zero.
            // The form always posts a starter line, so an empty array is not the test.
            'lines' => ['required', 'array', function (string $attribute, $value, \Closure $fail) {
                $priced = collect(is_array($value) ? $value : [])->contains(fn ($line) => is_array($line)
                    && (filled($line['charge_head_id'] ?? null) || filled($line['description'] ?? null))
                    && (float) ($line['rate'] ?? 0) > 0);

                if (! $priced) {
                    $fail('Add at least one charge line with a charge and a rate.');
                }
            }],
        ], ['lines.required' => 'Add at least one charge line with a charge and a rate.']);

        // The lines are saved by syncLines, not on the quotation itself.
        unset($data['lines']);

        return $data;
    }

    /**
     * Replaces the line set; quantity x rate is computed here, never posted. Each line may name the kind of truck it prices;
     * the quotation's own vehicle type is kept as that type when every line that names one agrees, and cleared otherwise.
     */
    private function syncLines(Quotation $quotation, array $lines): void
    {
        $quotation->lines()->delete();

        $typeIds = collect($lines)->pluck('vehicle_type_id')->filter()->unique()->values();
        $validTypes = $typeIds->isEmpty() ? collect() : VehicleType::whereKey($typeIds)->pluck('id');
        $used = [];

        $rate = (float) $quotation->exchange_rate ?: 1;
        $order = 0;

        foreach ($lines as $line) {
            if (blank($line['description'] ?? null) && blank($line['charge_head_id'] ?? null)) {
                continue;
            }

            $quantity = (float) ($line['quantity'] ?? 0);
            $unitRate = (float) ($line['rate'] ?? 0);
            $amount = round($quantity * $unitRate, 4);

            $head = ! empty($line['charge_head_id']) ? ChargeHead::find($line['charge_head_id']) : null;

            $quotation->lines()->create([
                'charge_head_id' => $head?->id,
                'vehicle_type_id' => $type = $validTypes->contains((int) ($line['vehicle_type_id'] ?? 0)) ? (int) $line['vehicle_type_id'] : null,
                'description' => $line['description'] ?: $head?->name ?: 'Charge',
                'basis' => $line['basis'] ?? $head?->default_basis ?? 'per_vehicle',
                'quantity' => $quantity,
                'rate' => $unitRate,
                'currency_id' => $quotation->currency_id,
                'exchange_rate' => $rate,
                'amount' => $amount,
                'amount_inr' => round($amount * $rate, 4),
                'sort_order' => $order++,
            ]);

            if ($type) {
                $used[$type] = true;
            }
        }

        $quotation->update(['vehicle_type_id' => count($used) === 1 ? array_key_first($used) : null]);
    }

    private function formData(): array
    {
        return [
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'tradeLanes' => TradeLane::where('is_active', true)->orderBy('name')->get(),
            'cargoes' => Cargo::where('is_active', true)->orderBy('name')->get(),
            'vehicleTypes' => VehicleType::where('is_active', true)->orderBy('name')->get(),
            'currencies' => Currency::where('is_active', true)->orderBy('code')->get(),
            'entities' => BillingEntity::where('is_active', true)->orderBy('name')->get(),
            'financialYears' => FinancialYear::orderByDesc('starts_on')->get(),
            'chargeHeads' => ChargeHead::where('is_active', true)->orderBy('sort_order')->get(),
            'modes' => Job::OPERATION_TYPES,
        ] + \App\Support\QuickAdd::lists(request()->user());
    }
}
