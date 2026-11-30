<?php

namespace Tests\Feature;

use App\Models\CostSheet;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobVehicle;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Jobs\MilestoneService;
use App\Services\Quotations\QuotationService;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The fixes from NEEDTOIMPLEMENT.md section 1: billing status rules, due dates, ready-to-bill automation, TDS, e-way alert. */
class NeedToImplementFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->admin());
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    /** The demo job that has a cost sheet, with every original already in hand so it can be billed. */
    private function billableJob(): Job
    {
        $job = CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        return $job->fresh();
    }

    private function setStatus(Job $job, string $status): Job
    {
        Job::whereKey($job->id)->update(['status' => $status]);   // quietly: no events

        return $job->fresh();
    }

    private function issued(Job $job, array $options = []): Invoice
    {
        $builder = app(InvoiceBuilder::class);

        return $builder->issue($builder->draftFromJob($job, $this->admin()->id, $options), $this->admin()->id)->fresh();
    }

    // ------------------------------------------------------------------------------------------------ D-1, D-2, D-3

    public function test_a_credit_note_never_reopens_a_closed_job(): void
    {
        $job = $this->setStatus($this->billableJob(), 'delivered');
        $invoice = $this->issued($job);
        $this->assertSame('billed', $job->fresh()->status);

        $this->setStatus($job, 'closed');
        $builder = app(InvoiceBuilder::class);
        $builder->issue($builder->creditNote($invoice, $this->admin()->id, 'Rate corrected'), $this->admin()->id);

        $this->assertSame('closed', $job->fresh()->status);
    }

    public function test_a_proforma_does_not_mark_the_job_billed(): void
    {
        $job = $this->setStatus($this->billableJob(), 'delivered');

        $this->issued($job, ['type' => 'proforma']);

        $this->assertNotSame('billed', $job->fresh()->status);
    }

    public function test_a_tax_invoice_marks_a_delivered_job_billed_and_says_so_in_its_history(): void
    {
        $job = $this->setStatus($this->billableJob(), 'delivered');

        $invoice = $this->issued($job);

        $this->assertSame('billed', $job->fresh()->status);
        $entry = $job->statusHistory()->where('to_status', 'billed')->first();
        $this->assertStringContainsString($invoice->invoice_no, $entry->reason);
    }

    public function test_an_invoice_raised_before_the_job_is_delivered_leaves_the_status_alone(): void
    {
        $job = $this->setStatus($this->billableJob(), 'in_transit');

        $this->issued($job);

        $this->assertSame('in_transit', $job->fresh()->status);
    }

    public function test_the_due_date_counts_from_the_invoice_date_not_from_today(): void
    {
        $job = $this->billableJob();
        $job->customer->update(['credit_days' => 30]);

        $invoice = app(InvoiceBuilder::class)->draftFromJob($job->fresh(), $this->admin()->id, ['invoice_date' => '2026-01-01']);

        $this->assertSame('2026-01-31', $invoice->due_date->toDateString());
    }

    // ------------------------------------------------------------------------------------------------ D-4

    public function test_a_delivered_job_waits_for_papers_and_becomes_ready_to_bill_when_the_last_original_arrives(): void
    {
        $job = CostSheet::firstOrFail()->job;
        $job->documentSubmissions()->delete();
        $job = $this->setStatus($job, 'in_transit');
        $missing = app(BillingGate::class)->check($job)['missing'];
        $this->assertNotEmpty($missing, 'the demo job needs originals for this test to mean anything');

        $job->update(['status' => 'delivered']);
        $this->assertSame('docs_pending', $job->fresh()->status);

        foreach ($missing as $i => $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
            $expected = $i === count($missing) - 1 ? 'billing_pending' : 'docs_pending';
            $this->assertSame($expected, $job->fresh()->status, 'ready only once the last original is in');
        }

        $reasons = $job->statusHistory()->pluck('reason')->implode(' | ');
        $this->assertStringContainsString('every original needed for billing is in hand', $reasons);
    }

    public function test_a_delivered_job_with_every_original_goes_straight_to_billing_pending(): void
    {
        $job = $this->setStatus($this->billableJob(), 'in_transit');

        $job->update(['status' => 'delivered']);

        $this->assertSame('billing_pending', $job->fresh()->status);
    }

    public function test_readiness_ignores_jobs_that_are_not_delivered_and_can_be_switched_off(): void
    {
        $job = $this->billableJob();

        foreach (['in_transit', 'billed', 'closed', 'cancelled'] as $status) {
            $this->setStatus($job, $status);
            $job->documentSubmissions()->first()?->touch();
            $job->documentSubmissions()->first()?->save();
            $this->assertSame($status, $job->fresh()->status);
        }

        $this->setStatus($job, 'in_transit');
        Setting::put('jobs.auto_status', false);
        $job->fresh()->update(['status' => 'delivered']);
        $this->assertSame('delivered', $job->fresh()->status);
    }

    public function test_a_vehicle_at_the_customs_yard_puts_the_job_under_clearance_until_it_is_cleared(): void
    {
        $vehicle = JobVehicle::whereHas('milestones', fn ($q) => $q->where('code', 'cwc_entry'))->whereHas('milestones', fn ($q) => $q->where('code', 'customs_clearance'))->firstOrFail();
        $job = $vehicle->job;
        $vehicle->milestones()->update(['is_completed' => false, 'actual_date' => null]);
        $vehicle->update(['status' => 'in_transit']);
        JobVehicle::where('job_id', $job->id)->where('id', '!=', $vehicle->id)->update(['status' => 'planned']);
        $this->setStatus($job, 'in_transit');

        $milestone = fn (string $code) => JobMilestone::where('job_vehicle_id', $vehicle->id)->where('code', $code)->firstOrFail();
        $service = app(MilestoneService::class);

        $service->complete($milestone('cwc_entry'), now()->toDateString());
        $this->assertSame('under_clearance', $job->fresh()->status);

        $service->complete($milestone('customs_clearance'), now()->toDateString());
        $this->assertSame('in_transit', $job->fresh()->status);
    }

    // ------------------------------------------------------------------------------------------------ D-5

    private function invoiceOf(int $total): Invoice
    {
        $job = Job::firstOrFail();

        return Invoice::create([
            'invoice_no' => 'T/' . random_int(1000, 9999), 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id,
            'type' => 'tax', 'invoice_date' => now()->subDays(10), 'due_date' => now()->addDays(10), 'grand_total' => $total, 'grand_total_inr' => $total,
            'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1, 'is_export' => false, 'is_lut' => false, 'is_zero_rated' => false,
        ]);
    }

    private function receive(Invoice $invoice, float $cash, float $tds, ?float $receiptAmount = null)
    {
        return $this->post('/receipts', [
            'customer_id' => $invoice->customer_id, 'receipt_date' => now()->toDateString(), 'amount' => $receiptAmount ?? $cash, 'exchange_rate' => 1, 'mode' => 'NEFT',
            'reference_no' => 'UTR-TDS', 'allocations' => [$invoice->id => $cash], 'tds' => [$invoice->id => $tds],
        ]);
    }

    public function test_a_customer_paying_net_of_tds_settles_the_invoice_and_the_tds_is_tracked_apart_from_the_cash(): void
    {
        $invoice = $this->invoiceOf(10000);

        $this->receive($invoice, 9800, 200)->assertRedirect()->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status, 'paid net of TDS is paid in full');
        $this->assertEqualsWithDelta(10000.0, (float) $invoice->paid_amount, 0.01);
        $this->assertEqualsWithDelta(200.0, (float) $invoice->tds_total, 0.01);

        $receipt = Receipt::firstOrFail();
        $this->assertEqualsWithDelta(9800.0, (float) $receipt->amount, 0.01, 'only the cash is received money');
        $allocation = $receipt->allocations->first();
        $this->assertEqualsWithDelta(9800.0, (float) $allocation->amount, 0.01);
        $this->assertEqualsWithDelta(200.0, (float) $allocation->tds_amount, 0.01);
    }

    public function test_tds_is_capped_at_the_balance_and_never_counted_against_the_receipt_amount(): void
    {
        $invoice = $this->invoiceOf(1000);

        // Cash 900 fills the receipt; TDS 500 is more than the 100 left on the invoice, so only 100 is taken.
        $this->receive($invoice, 900, 500, 900)->assertRedirect()->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertEqualsWithDelta(100.0, (float) $invoice->tds_total, 0.01);
        $this->assertEqualsWithDelta(1000.0, (float) $invoice->paid_amount, 0.01);
        $this->assertSame('paid', $invoice->status);
    }

    public function test_a_deduction_alone_can_be_recorded_and_shows_on_the_tds_report(): void
    {
        // Mid-month, so the report's "this month" covers today's records whatever day the suite runs.
        $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(12, 0));
        $invoice = $this->invoiceOf(5000);
        $customer = Customer::find($invoice->customer_id);
        $customer->update(['pan' => 'ABCDE1234F']);

        $this->post('/receipts', [
            'customer_id' => $invoice->customer_id, 'receipt_date' => now()->toDateString(), 'amount' => 4500, 'exchange_rate' => 1,
            'allocations' => [$invoice->id => 4500], 'tds' => [$invoice->id => 500],
        ])->assertRedirect();

        $page = $this->get('/reports/tds-receivable')->assertOk()->assertSee('TDS receivable')->assertSee($customer->name)->assertSee('ABCDE1234F');
        $this->assertEqualsWithDelta(500.0, (float) collect($page->viewData('byCustomer'))->sum('total'), 0.01);

        $export = $this->get('/reports/tds-receivable?export=csv')->assertOk();
        $this->assertStringContainsString('500', $export->streamedContent());
        $this->get('/reports')->assertSee('TDS Receivable');
    }

    public function test_the_receipt_page_and_form_show_the_tds_column(): void
    {
        $invoice = $this->invoiceOf(2000);
        $this->receive($invoice, 1900, 100);

        $this->get('/receipts/create?customer_id=' . $invoice->customer_id)->assertOk()->assertSee('TDS deducted');
        $this->get('/receipts/' . Receipt::firstOrFail()->id)->assertOk()->assertSee('TDS deducted');
    }

    // ------------------------------------------------------------------------------------------------ D-6 (already supported: pinned)

    public function test_a_domestic_quotation_can_be_made_approved_and_turned_into_a_domestic_job(): void
    {
        $customer = Customer::firstOrFail();
        $quotation = Quotation::create([
            'quotation_no' => 'Q/DOM/1', 'quotation_date' => now(), 'direction' => 'sale', 'customer_id' => $customer->id, 'operation_type' => 'road',
            'shipment_type' => 'domestic', 'status' => 'draft', 'grand_total' => 41000, 'billing_entity_id' => Job::firstOrFail()->billing_entity_id,
            'financial_year_id' => Job::firstOrFail()->financial_year_id,
        ]);
        $service = app(QuotationService::class);
        $service->transition($quotation, 'sent', null, $this->admin()->id);
        $service->transition($quotation, 'approved', null, $this->admin()->id);

        $job = $service->convertToJob($quotation->fresh(), [], $this->admin()->id);

        $this->assertSame('domestic', $job->shipment_type);
        $this->assertStringStartsWith('SLRD', $job->job_no);
    }

    // ------------------------------------------------------------------------------------------------ D-11

    public function test_the_queue_warns_about_an_expired_e_way_bill_only_on_a_vehicle_still_on_the_road(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $admin = $this->admin();
        $keys = function () use ($admin) {
            ActionQueue::forget($admin);

            return array_column(ActionQueue::for($admin), 'key');
        };

        $vehicle->forceFill(['status' => 'in_transit', 'way_bill_no' => '1234', 'way_bill_valid_until' => now()->subDay()->toDateString()])->save();
        $this->assertContains('eway-bills', $keys());

        $vehicle->forceFill(['way_bill_valid_until' => now()->addDays(3)->toDateString()])->save();
        $this->assertNotContains('eway-bills', $keys());

        $vehicle->forceFill(['status' => 'delivered', 'way_bill_valid_until' => now()->subDay()->toDateString()])->save();
        $this->assertNotContains('eway-bills', $keys(), 'a delivered vehicle no longer needs one');
    }
}
