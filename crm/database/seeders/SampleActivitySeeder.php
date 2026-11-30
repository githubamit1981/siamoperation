<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\BillingEntity;
use App\Models\ChargeHead;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\DocumentType;
use App\Models\ExchangeRate;
use App\Models\ExpenseEntry;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\JobCostEstimate;
use App\Models\JobStatusHistory;
use App\Models\NumberSequence;
use App\Models\ParkingEntry;
use App\Models\ParkingRate;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\SavedFilter;
use App\Models\TradeLane;
use App\Models\TransportRate;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Compliance\ComplianceSignOff;
use App\Services\CostSheets\CostSheetBuilder;
use App\Services\Mail\JobMailer;
use App\Services\Quotations\QuotationService;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Fills every section that hangs off a job with related, plausible records, so screens, reports and the dashboard can be
 * judged with something on them: quotations, cost estimates, expenses, vendor bills and payments, parking, cost sheets,
 * invoices, a credit note, receipts, document tracking, compliance sign-off and notes. SampleModeData adds sea, air and rail
 * jobs, master shipments, clearance, detention, legs, licences, rate cards and an agent account.
 *
 * Everything is built on the jobs that already exist (their vehicles, milestone dates and detention), through the same services
 * the screens use, so totals, tax and numbering are the real calculations. The amounts and the extra parties are ILLUSTRATIVE,
 * not the client's figures. Every record created is written to a manifest, and `php artisan siam:sample-data --purge` removes
 * exactly those records again and gives back the numbers it took from the series. The whole load is one transaction: it either all lands or
 * none of it does.
 */
class SampleActivitySeeder extends Seeder
{
    use SampleModeData;

    /** @var array{created: array<int, array{0: string, 1: int}>, restore: array<int, array{0: string, 1: int, 2: array<string, mixed>}>, sequences: array<int, array{0: ?int, 1: ?int}>} */
    private array $manifest = ['created' => [], 'restore' => [], 'sequences' => []];

    private User $admin;

    public static function manifestPath(): string
    {
        // Tests keep their own manifest so they can never see, or remove, the one belonging to a real load.
        return app()->environment('testing') ? storage_path('framework/testing/sample-data-manifest.json') : storage_path('app/sample-data-manifest.json');
    }

    public function run(): void
    {
        if (File::exists(self::manifestPath())) {
            $this->command?->warn('Sample data is already loaded. Run `siam:sample-data --purge` first to load it again.');

            return;
        }

        // Whoever holds the Admin role now, since the seeded address may have been changed.
        $this->admin = User::where('email', 'admin@example.com')->first() ?? User::whereHas('role', fn ($q) => $q->where('slug', \App\Models\Role::ADMIN))->orderBy('id')->firstOrFail();
        auth()->setUser($this->admin);

        $before = NumberSequence::pluck('next_number', 'id');
        $lastHistoryId = (int) JobStatusHistory::max('id');

        // Loading examples must never email anyone, however the templates are switched.
        JobMailer::silently(fn () => DB::transaction(function () {
            $this->masters();

            // sale, cost: [freight, clearance, loading] per vehicle. invoice: date issued. receipt: date, share of the invoice paid, mode, reference.
            $plans = [
                'SL/EXP/26-27/1' => ['sale' => [62000, 3300, 600], 'cost' => [56000, 2800, 450], 'invoice' => '2026-07-06', 'receipt' => ['2026-08-12', 0.6, 'NEFT', 'UTR-SBIN26081200417'], 'end' => 'billed', 'credit' => true, 'quote' => -8, 'pay' => ['BILL' => 0.5, 'CHA' => 0.0, 'KTP' => 1.0, 'CWC' => 1.0]],
                'SL/EXP/26-27/2' => ['sale' => [66000, 3300, 600], 'cost' => [60000, 2800, 500], 'invoice' => '2026-06-27', 'receipt' => ['2026-07-28', 1.0, 'RTGS', 'UTR-HDFC26072800912'], 'end' => 'closed', 'credit' => false, 'quote' => -7, 'pay' => []],
                'SL/EXP/26-27/3' => ['sale' => [58500, 3300, 600], 'cost' => [54000, 2800, 450], 'invoice' => null, 'receipt' => null, 'end' => null, 'credit' => false, 'quote' => -9, 'pay' => []],
                'SL/DOM/26-27/1' => ['sale' => [41000, 0, 500], 'cost' => [36500, 0, 400], 'invoice' => null, 'receipt' => null, 'end' => null, 'credit' => false, 'quote' => null, 'pay' => []],
            ];

            foreach ($plans as $jobNo => $plan) {
                if ($job = Job::where('job_no', $jobNo)->first()) {
                    $this->jobTrail($job, $plan);
                }
            }

            $this->extraQuotations();
            $this->savedFilters();
            $this->modeData();
        }));

        // Billing a job moves its status on and writes a history row; those rows go with the load, and the status itself is put back by the manifest.
        $known = collect($this->manifest['created'])->filter(fn ($c) => $c[0] === JobStatusHistory::class)->pluck(1)->all();

        foreach (JobStatusHistory::where('id', '>', $lastHistoryId)->whereNotIn('id', $known)->get() as $row) {
            $this->track($row);
        }

        // Numbers taken from the series are given back on a purge, so the real invoice series does not start with a gap.
        foreach (NumberSequence::pluck('next_number', 'id') as $id => $after) {
            if (($before[$id] ?? null) !== $after) {
                $this->manifest['sequences'][$id] = [$before[$id] ?? null, $after];
            }
        }

        File::put(self::manifestPath(), json_encode($this->manifest, JSON_PRETTY_PRINT));
        $this->command?->info(count($this->manifest['created']) . ' sample records created. Remove them with `php artisan siam:sample-data --purge`.');
    }

    /** Removes exactly what a previous run created and puts changed fields back. */
    public static function purge(): int
    {
        if (! File::exists(self::manifestPath())) {
            return 0;
        }

        $manifest = json_decode(File::get(self::manifestPath()), true);
        $removed = 0;
        $soft = fn (string $class) => in_array(SoftDeletes::class, class_uses_recursive($class), true);

        DB::transaction(function () use ($manifest, &$removed, $soft) {
            foreach (array_reverse($manifest['created']) as [$class, $id]) {
                $model = ($soft($class) ? $class::withTrashed() : $class::query())->find($id);

                if ($model) {
                    $soft($class) ? $model->forceDelete() : $model->delete();
                    $removed++;
                }
            }

            foreach ($manifest['restore'] as [$class, $id, $original]) {
                DB::table((new $class)->getTable())->where('id', $id)->update($original);
            }

            // Only rewound while nobody has taken a number since; otherwise the gap is the lesser evil.
            foreach ($manifest['sequences'] ?? [] as $id => [$was, $after]) {
                $row = DB::table('number_sequences')->where('id', $id)->where('next_number', $after);

                $was === null ? $row->delete() : $row->update(['next_number' => $was]);
            }
        });

        File::delete(self::manifestPath());

        return $removed;
    }

    // ------------------------------------------------------------------------------------------------ helpers

    private function track(object $model): object
    {
        $this->manifest['created'][] = [$model::class, $model->getKey()];

        return $model;
    }

    /** Remember a row's current values for the fields about to change, so a purge can put them back. */
    private function remember(object $model, array $fields): void
    {
        $this->manifest['restore'][] = [$model::class, $model->getKey(), collect($fields)->mapWithKeys(fn ($f) => [$f => $model->getRawOriginal($f)])->all()];
    }

    private function charge(string $code): ?int
    {
        return ChargeHead::where('code', $code)->value('id');
    }

    private function quotationNo(?int $entity, ?int $fy): string
    {
        return NumberSequence::nextFor('quotation', $entity, $fy, null, ['prefix' => 'QT', 'padding' => 4, 'format' => '{PREFIX}{FYC}/{SEQ}']);
    }

    /** @param array<int, array{0: ?int, 1: string, 2: float|int}> $lines */
    private function quotation(array $attributes, array $lines, int $quantity, ?int $currency): Quotation
    {
        $quotation = $this->track(Quotation::create($attributes + [
            'version' => 1, 'currency_id' => $currency, 'exchange_rate' => 1, 'status' => 'draft', 'created_by' => $this->admin->id,
        ]));

        foreach (array_values($lines) as $i => [$head, $description, $rate]) {
            $quotation->lines()->create(['charge_head_id' => $head, 'description' => $description, 'basis' => 'per_vehicle', 'quantity' => $quantity, 'rate' => $rate, 'currency_id' => $currency, 'exchange_rate' => 1, 'amount' => $rate * $quantity, 'amount_inr' => $rate * $quantity, 'sort_order' => $i]);
        }

        $total = (float) $quotation->lines()->sum('amount');
        $quotation->update(['subtotal' => $total, 'grand_total' => $total]);

        return $quotation;
    }

    // ------------------------------------------------------------------------------------------------ masters

    private function masters(): void
    {
        $inr = Currency::where('code', 'INR')->value('id');

        foreach (['USD' => 84.15, 'EUR' => 91.40, 'BDT' => 0.69] as $code => $rate) {
            if ($from = Currency::where('code', $code)->value('id')) {
                $this->track(ExchangeRate::create(['from_currency_id' => $from, 'to_currency_id' => $inr, 'rate' => $rate, 'effective_date' => '2026-09-01', 'source' => 'Sample entry', 'created_by' => $this->admin->id]));
            }
        }

        foreach ([['AGT-BD1', 'Benapole Border Clearing Agent (sample)', 'BD', true], ['AGT-NP1', 'Kathmandu Freight Agent (sample)', 'NP', false]] as [$code, $name, $iso, $coloader]) {
            $this->track(Agent::create(['code' => $code, 'name' => $name, 'country_id' => Country::where('iso2', $iso)->value('id'), 'is_coloader' => $coloader, 'currency_id' => $inr, 'sanction_status' => 'clear', 'approval_status' => 'approved', 'is_active' => true]));
        }

        foreach ([[7, 6, 400.0, 24], [8, 7, 350.0, 24]] as [$portId, $vendorId, $rate, $free]) {
            $this->track(ParkingRate::create(['port_id' => $portId, 'vendor_id' => $vendorId, 'rate_per_day' => $rate, 'free_hours' => $free, 'effective_from' => '2026-04-01', 'is_active' => true]));
        }

        $lane = TradeLane::where('name', 'like', 'India (Petrapole) to Bangladesh%')->value('id');
        foreach ([['BISHU01', 56000], ['RGS01', 54000], ['BB01', 57500]] as [$code, $cost]) {
            if ($vendor = Vendor::where('code', $code)->value('id')) {
                $this->track(TransportRate::create([
                    'vendor_id' => $vendor, 'trade_lane_id' => $lane, 'loading_point' => 'Kolkata', 'delivery_point' => 'Benapole',
                    'transport_cost' => $cost, 'detention_free_days' => 1, 'detention_slab1_rate' => 1200, 'detention_slab2_rate' => 1200,
                    'currency_id' => $inr, 'effective_from' => '2026-04-01', 'is_active' => true,
                ]));
            }
        }
    }

    // ------------------------------------------------------------------------------------------------ one job's whole trail

    private function jobTrail(Job $job, array $plan): void
    {
        $job->load(['vehicles.milestones', 'customer']);
        $this->remember($job, ['quotation_id', 'status', 'closed_at', 'closed_by', 'compliance_signed_off_at', 'compliance_signed_off_by', 'compliance_signoff_note']);

        $count = max(1, $job->vehicles->where('status', '!=', 'cancelled')->count());
        $entity = $job->billing_entity_id;
        $inr = $job->currency_id;
        [$saleFreight, $saleClear, $saleLoad] = $plan['sale'];
        [$costFreight, $costClear, $costLoad] = $plan['cost'];
        $domestic = $job->shipment_type === 'domestic';
        $transporterId = $job->vehicles->pluck('transporter_id')->filter()->first();
        $service = app(QuotationService::class);

        // ---- the customer's quotation, approved and converted into this job
        if ($plan['quote'] !== null) {
            $quoteDate = $job->job_date->copy()->addDays($plan['quote']);
            $quotation = $this->quotation([
                'quotation_no' => $this->quotationNo($entity, $job->financial_year_id), 'billing_entity_id' => $entity, 'financial_year_id' => $job->financial_year_id,
                'quotation_date' => $quoteDate, 'valid_until' => $quoteDate->copy()->addDays(30), 'direction' => 'sale', 'customer_id' => $job->customer_id,
                'trade_lane_id' => $job->trade_lane_id, 'operation_type' => $job->operation_type, 'shipment_type' => $job->shipment_type,
                'loading_point' => $job->loadingPoint?->name ?? 'Kolkata', 'delivery_point' => $job->deliveryPoint?->name ?? 'Benapole',
                'terms' => "Rates are per vehicle, exclusive of GST.\nDetention beyond the free period is charged per day as agreed.\nPayment within the customer's credit period.",
            ], array_values(array_filter([
                [$this->charge('TRANS'), 'Transportation Charges (Kolkata to Benapole)', $saleFreight],
                $saleClear ? [$this->charge('CLEAR'), 'Customs Clearance Charges', $saleClear] : null,
                [$this->charge('LOAD'), 'Loading Charges', $saleLoad],
            ])), $count, $inr);

            foreach (['sent', 'approved', 'converted'] as $step) {
                $service->transition($quotation, $step, null, $this->admin->id);
            }
            $quotation->update(['sent_at' => $quoteDate->copy()->addDay(), 'viewed_at' => $quoteDate->copy()->addDays(2), 'decided_at' => $quoteDate->copy()->addDays(3)]);
            $job->update(['quotation_id' => $quotation->id]);

            // The rate enquiry to the transporter: the buy side of the same movement.
            if ($transporterId) {
                $purchase = $this->quotation([
                    'quotation_no' => $this->quotationNo($entity, $job->financial_year_id), 'billing_entity_id' => $entity, 'financial_year_id' => $job->financial_year_id,
                    'quotation_date' => $quoteDate->copy()->subDay(), 'valid_until' => $quoteDate->copy()->addDays(20), 'direction' => 'purchase', 'vendor_id' => $transporterId,
                    'trade_lane_id' => $job->trade_lane_id, 'operation_type' => $job->operation_type, 'shipment_type' => $job->shipment_type,
                    'loading_point' => 'Kolkata', 'delivery_point' => 'Benapole',
                ], [[$this->charge('TRANS'), 'Vehicle hire, per vehicle', $costFreight]], $count, $inr);

                foreach (['sent', 'approved'] as $step) {
                    $service->transition($purchase, $step, null, $this->admin->id);
                }
            }
        }

        // ---- what this job was expected to cost, entered up front
        foreach ([['TRANS', 'Freight to transporter', ($costFreight - 1500) * $count], ['CLEAR', 'Customs clearance agent', $costClear * $count], ['LOAD', 'Loading labour', ($costLoad - 50) * $count], ['KTPARK', 'Border and yard parking', $domestic ? 0 : 2400 * $count]] as [$code, $desc, $amount]) {
            if ($amount > 0) {
                $this->track(JobCostEstimate::create(['job_id' => $job->id, 'charge_head_id' => $this->charge($code), 'description' => $desc, 'amount_inr' => $amount, 'created_by' => $this->admin->id]));
            }
        }

        // ---- parking at Kalitala and CWC, from the dates each vehicle actually reached them
        $parking = [6 => 0.0, 7 => 0.0];
        foreach ($job->vehicles as $vehicle) {
            $on = fn (string $code) => $vehicle->milestones->firstWhere('code', $code)?->actual_date;

            foreach ([[7, 6, 'kt_entry', 'cwc_entry', 400, 'KT'], [8, 7, 'cwc_entry', 'customs_clearance', 350, 'CWC']] as [$portId, $vendorId, $from, $to, $rate, $prefix]) {
                if ($on($from) && $on($to)) {
                    $days = max(1, (int) Carbon::parse($on($from))->diffInDays(Carbon::parse($on($to))) + 1);
                    $parking[$vendorId] += $days * $rate;
                    $this->track(ParkingEntry::create([
                        'job_vehicle_id' => $vehicle->id, 'port_id' => $portId, 'vendor_id' => $vendorId, 'slip_no' => $prefix . '-' . Carbon::parse($on($from))->format('ymd') . '-' . $vehicle->id,
                        'entry_date' => $on($from), 'exit_date' => $on($to), 'amount' => $days * $rate, 'is_billable' => true, 'remarks' => "{$days} day(s) at {$rate} per day",
                    ]));
                }
            }
        }

        // ---- expenses: booked by Operation, approved by Finance once the work is done
        $done = in_array($job->status, ['delivered', 'docs_pending', 'billing_pending', 'billed', 'closed'], true);
        $book = function (string $code, string $text, ?int $vendor, float|int $qty, float|int $rate, array $tax, string $status) use ($job, $inr) {
            $expense = new ExpenseEntry([
                'job_id' => $job->id, 'charge_head_id' => $this->charge($code), 'vendor_id' => $vendor, 'narration_text' => $text, 'basis' => 'per_vehicle',
                'quantity' => $qty, 'rate' => $rate, 'currency_id' => $inr, 'exchange_rate' => 1, 'status' => $status, 'created_by' => $this->admin->id,
                'approved_by' => $status === 'approved' ? $this->admin->id : null, 'approved_at' => $status === 'approved' ? now() : null,
            ] + $tax);
            $expense->recalculate();
            $expense->save();

            return $this->track($expense);
        };

        $status = $done ? 'approved' : ($domestic ? 'draft' : 'submitted');
        $freight = $book('TRANS', $domestic ? 'Freight, transporter to be confirmed' : 'Vehicle hire, Kolkata to Benapole', $transporterId, $count, $costFreight, ['cgst_percent' => 2.5, 'sgst_percent' => 2.5], $status);
        $clear = $costClear ? $book('CLEAR', 'Customs clearance and documentation', 8, $count, $costClear, ['cgst_percent' => 9, 'sgst_percent' => 9], $status) : null;
        $book('LOAD', 'Loading labour at the factory', null, $count, $costLoad, [], $status);
        $kt = $parking[6] > 0 ? $book('KTPARK', 'Kalitala yard parking', 6, 1, $parking[6], [], $status) : null;
        $cwc = $parking[7] > 0 ? $book('CWCPARK', 'CWC yard parking', 7, 1, $parking[7], [], $status) : null;

        // ---- vendor bills with TDS withheld, and payments (some settled, some still due)
        if ($done) {
            $unloaded = $job->vehicles->flatMap(fn ($v) => $v->milestones)->where('code', 'unloading')->max('actual_date');
            $billDate = Carbon::parse($unloaded ?? $job->job_date->copy()->addDays(10))->addDays(3);
            $n = 0;

            foreach ([['BILL', $freight, 1.0], ['CHA', $clear, 2.0], ['KTP', $kt, 0.0], ['CWC', $cwc, 0.0]] as [$tag, $expense, $tdsPercent]) {
                if (! $expense) {
                    continue;
                }

                $tds = round((float) $expense->basic_amount * $tdsPercent / 100, 4);
                $payable = round((float) $expense->total_amount - $tds, 4);
                $bill = $this->track(VendorBill::create([
                    'vendor_id' => $expense->vendor_id, 'job_id' => $job->id, 'bill_no' => $tag . '/' . preg_replace('/\D/', '', substr($job->job_no, -5)) . '/' . (++$n),
                    'bill_date' => $billDate, 'due_date' => $billDate->copy()->addDays(30), 'basic_amount' => $expense->basic_amount, 'cgst_amount' => $expense->cgst_amount,
                    'sgst_amount' => $expense->sgst_amount, 'igst_amount' => 0, 'tds_amount' => $tds, 'debit_note_amount' => 0, 'total_amount' => $expense->total_amount,
                    'payable_amount' => $payable, 'paid_amount' => 0, 'currency_id' => $inr, 'exchange_rate' => 1, 'status' => 'approved', 'approved_by' => $this->admin->id,
                ]));
                $expense->update(['vendor_bill_id' => $bill->id]);

                $paid = round($payable * ($plan['pay'][$tag] ?? 1.0), 2);
                if ($paid > 0) {
                    $payment = $this->track(VendorPayment::create([
                        'payment_no' => NumberSequence::nextFor('vendor_payment', null, null, null, ['prefix' => 'VP', 'padding' => 5, 'format' => '{PREFIX}/{SEQ}']),
                        'vendor_id' => $bill->vendor_id, 'payment_date' => $billDate->copy()->addDays(12), 'amount' => $paid, 'currency_id' => $inr, 'mode' => 'NEFT',
                        'reference_no' => 'PAY' . $billDate->format('ymd') . $n, 'is_advance' => false, 'remarks' => 'Sample entry', 'created_by' => $this->admin->id,
                    ]));
                    $this->track($payment->allocations()->create(['vendor_bill_id' => $bill->id, 'amount' => $paid]));
                    $bill->update(['paid_amount' => $paid, 'status' => $paid >= $payable - 0.005 ? 'paid' : 'part_paid']);
                }
            }
        }

        $this->documents($job, $done);

        // ---- the cost sheet: quotation revenue, approved expenses and detention on both sides. Job 6's existing sheet is left alone.
        if ($plan['quote'] !== null) {
            $sheet = app(CostSheetBuilder::class)->buildFor($job->fresh(), $this->admin->id);
            $this->track($sheet);

            if ($done) {
                app(CostSheetBuilder::class)->approve($sheet, $this->admin->id, $plan['end'] === 'closed');
            }
        }

        if ($plan['invoice'] && $done) {
            $this->billing($job->fresh(), $plan);
        }

        foreach ($this->notes($job) as $body) {
            $this->track($job->notes()->create(['body' => $body, 'is_internal' => true, 'created_by' => $this->admin->id]));
        }
    }

    private function documents(Job $job, bool $done): void
    {
        if ($job->shipment_type === 'domestic') {
            return;
        }

        $when = $job->job_date->copy();
        $type = fn (string $name) => DocumentType::where('name', $name)->value('id');
        $add = fn (string $name, array $extra) => ($id = $type($name)) ? $this->track($job->documentSubmissions()->create(['document_type_id' => $id, 'state' => 'received'] + $extra)) : null;

        if ($done) {
            // The originals that gate billing, then the export set sent on to head office.
            foreach (app(BillingGate::class)->check($job)['missing'] as $missing) {
                $this->track($job->documentSubmissions()->create(['document_type_id' => $missing->id, 'state' => 'received', 'received_on' => $when->copy()->addDays(12)]));
            }
            foreach (['Export Invoice', 'Export Packing List', 'Shipping Bill'] as $i => $name) {
                $add($name, ['received_on' => $when->copy()->addDays(2 + $i), 'state' => 'sent', 'sent_on' => $when->copy()->addDays(20 + $i), 'sent_mode' => 'Courier', 'ho_received_on' => $when->copy()->addDays(24 + $i), 'reference_no' => 'AWB' . $job->id . $i . '77']);
            }
        } else {
            $add('Lorry Receipt (LR)', ['received_on' => $when->copy()->addDay()]);
            $add('Export Invoice', ['received_on' => $when->copy()->addDay()]);
            $add('Export Packing List', ['received_on' => $when->copy()->addDay()]);
        }

        // Compliance signs off before the customs details are entered.
        $signOff = app(ComplianceSignOff::class);
        if ($signOff->refusal($job) === null) {
            $signOff->signOff($job, $this->admin, 'Parties and cargo checked against the compliance flags before the Shipping Bill was filed.');
        }
    }

    private function billing(Job $job, array $plan): void
    {
        $builder = app(InvoiceBuilder::class);
        $date = Carbon::parse($plan['invoice']);

        $invoice = $builder->draftFromJob($job, $this->admin->id, ['invoice_date' => $date->toDateString()]);
        $invoice->forceFill(['due_date' => $date->copy()->addDays($job->customer?->credit_days ?: 0)->toDateString()])->save();
        $invoice = $builder->issue($invoice, $this->admin->id)->fresh();
        $invoice->forceFill(['issued_at' => $date->copy()->setTime(11, 20)])->save();
        $this->track($invoice);

        if ($plan['credit']) {
            $line = $invoice->lines->first(fn ($l) => str_contains(strtolower((string) $l->narration_text), 'detention'));
            $credit = $builder->creditNote($invoice, $this->admin->id, 'Detention charge on one vehicle waived by agreement with the customer.', $line ? [$line->id] : null);
            $credit->forceFill(['invoice_date' => $date->copy()->addDays(9)->toDateString(), 'due_date' => $date->copy()->addDays(9)->toDateString()])->save();
            $credit = $builder->issue($credit, $this->admin->id)->fresh();
            $this->track($credit);
        }

        if ($plan['receipt']) {
            [$receiptDate, $share, $mode, $reference] = $plan['receipt'];
            $amount = round((float) $invoice->grand_total_inr * $share, 2);

            $receipt = $this->track(Receipt::create([
                'receipt_no' => NumberSequence::nextFor('receipt', $invoice->billing_entity_id, null, null, ['prefix' => 'RC', 'padding' => 5, 'format' => '{PREFIX}/{SEQ}']),
                'customer_id' => $invoice->customer_id, 'billing_entity_id' => $invoice->billing_entity_id, 'receipt_date' => $receiptDate, 'amount' => $amount,
                'currency_id' => $invoice->currency_id, 'exchange_rate' => 1, 'mode' => $mode, 'reference_no' => $reference, 'remarks' => 'Sample entry', 'created_by' => $this->admin->id,
            ]));
            $this->track($receipt->allocations()->create(['invoice_id' => $invoice->id, 'amount' => $amount]));
            $invoice->forceFill(['paid_amount' => $amount, 'status' => $share >= 1 ? 'paid' : 'part_paid'])->save();
        }

        // ---- the job's progress to its final status, with a history line for each step
        // Each step is dated when it would really have happened, so "latest movement" reads true.
        $from = 'delivered';
        foreach ($plan['end'] === 'closed' ? ['billing_pending', 'billed', 'closed'] : ['billing_pending', 'billed'] as $to) {
            $at = match ($to) {
                'billing_pending' => $date->copy()->subDay()->setTime(16, 5),
                'billed' => $date->copy()->setTime(11, 20),
                default => Carbon::parse($plan['receipt'][0])->addDays(2)->setTime(10, 40),
            };
            $entry = JobStatusHistory::create(['job_id' => $job->id, 'from_status' => $from, 'to_status' => $to, 'changed_by' => $this->admin->id, 'reason' => match ($to) {
                'billing_pending' => 'All originals received; ready to bill',
                'billed' => 'Invoice ' . $invoice->invoice_no . ' issued',
                default => 'Paid in full and every check cleared',
            }]);
            $entry->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
            $this->track($entry);
            $from = $to;
        }

        $closed = $plan['end'] === 'closed';
        $job->forceFill(['status' => $plan['end'], 'closed_at' => $closed ? Carbon::parse($plan['receipt'][0])->addDays(2) : null, 'closed_by' => $closed ? $this->admin->id : null])->save();
    }

    /** @return array<int, string> */
    private function notes(Job $job): array
    {
        return match ($job->job_no) {
            'SL/EXP/26-27/1' => ['Customer asked for daily status on all four trucks; the DSR was sent each morning.', 'One truck waited longer at Benapole than the others. Detention is on the cost sheet; we agreed to waive it on one vehicle (credit note raised).', 'Originals for the file reached head office by courier.'],
            'SL/EXP/26-27/2' => ['Two trucks, heavy parts. Customer paid in full on the first reminder.'],
            'SL/EXP/26-27/3' => ['Both trucks were released from the factory gate on 27 June and have not reached Kalitala. Chased the transporter by phone; do not advance freight until they are on the road.'],
            default => ['Domestic movement to Malda. Transporter not confirmed yet; freight entered as a draft so the cost sheet has a figure.'],
        };
    }

    // ------------------------------------------------------------------------------------------------ registers that stand alone

    private function extraQuotations(): void
    {
        $entity = BillingEntity::orderBy('id')->value('id');
        $fy = FinancialYear::where('is_current', true)->value('id');
        $lane = TradeLane::where('name', 'like', 'India (Petrapole) to Bangladesh%')->value('id');
        $importLane = TradeLane::where('name', 'like', 'Bangladesh (Benapole) to India%')->value('id');
        $inr = Currency::where('code', 'INR')->value('id');
        $service = app(QuotationService::class);

        // customer, lane, shipment, final state, freight rate, vehicles, quotation date, rejection reason
        foreach ([
            ['Northfield Power Projects', $lane, 'export', 'sent', 62500, 2, '2026-09-12', null],
            ['Delta Civil Works Ltd', $lane, 'export', 'approved', 64000, 3, '2026-09-08', null],
            ['Voltline Electricals Pvt Ltd', $lane, 'export', 'draft', 61000, 1, '2026-09-18', null],
            ['Voltline Electricals Pvt Ltd', $lane, 'export', 'rejected', 71000, 2, '2026-08-20', 'Customer found a lower rate'],
            ['Northfield Power Projects', $importLane, 'import', 'sent', 54000, 2, '2026-09-15', null],
            ['Delta Civil Works Ltd', $lane, 'export', 'expired', 65500, 1, '2026-07-01', null],
        ] as [$customerName, $laneId, $shipment, $state, $rate, $vehicles, $date, $reason]) {
            $customer = Customer::where('name', 'like', $customerName . '%')->first();

            if (! $customer || ! $entity || ! $fy) {
                continue;
            }

            $quotation = $this->quotation([
                'quotation_no' => $this->quotationNo($entity, $fy), 'billing_entity_id' => $entity, 'financial_year_id' => $fy, 'quotation_date' => $date,
                'valid_until' => Carbon::parse($date)->addDays(30), 'direction' => 'sale', 'customer_id' => $customer->id, 'trade_lane_id' => $laneId,
                'operation_type' => 'road', 'shipment_type' => $shipment, 'loading_point' => $shipment === 'import' ? 'Benapole' : 'Kolkata', 'delivery_point' => $shipment === 'import' ? 'Kolkata' : 'Benapole',
                'terms' => 'Rates are per vehicle, exclusive of GST. Valid for 30 days.',
            ], [[$this->charge('TRANS'), $shipment === 'import' ? 'Transportation Charges (Benapole to Kolkata)' : 'Transportation Charges (Kolkata to Benapole)', $rate], [$this->charge('CLEAR'), 'Customs Clearance Charges', 3300]], $vehicles, $inr);

            $path = ['draft' => [], 'sent' => ['sent'], 'approved' => ['sent', 'approved'], 'rejected' => ['sent', 'rejected'], 'expired' => ['expired']][$state];
            foreach ($path as $step) {
                $service->transition($quotation, $step, $step === 'rejected' ? $reason : null, $this->admin->id);
            }

            if (in_array('sent', $path, true)) {
                $quotation->update(['sent_at' => Carbon::parse($date)->addDay()]);
            }
        }
    }

    private function savedFilters(): void
    {
        foreach ([['jobs', 'In transit now', ['status' => 'in_transit']], ['jobs', 'Delivered, not yet closed', ['status' => 'delivered']], ['jobs', 'Billed, awaiting payment', ['status' => 'billed']]] as [$area, $name, $query]) {
            $this->track(SavedFilter::create(['user_id' => $this->admin->id, 'area' => $area, 'name' => $name, 'query' => $query]));
        }
    }
}
