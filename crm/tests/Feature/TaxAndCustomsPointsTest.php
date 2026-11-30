<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\ChargeHead;
use App\Models\CostSheet;
use App\Models\DutyRate;
use App\Models\ExpenseEntry;
use App\Models\HsnSacCode;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\Setting;
use App\Models\Vendor;
use App\Services\Billing\BillingGate;
use App\Services\Billing\InvoiceBuilder;
use App\Services\Billing\Lut;
use App\Services\Jobs\DutyEstimator;
use App\Support\ActionQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** LUT on the company entity, e-invoice references, the customs duty estimate and reverse charge on ocean freight. */
class TaxAndCustomsPointsTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    private static int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    private function entity(array $lut = []): BillingEntity
    {
        $entity = BillingEntity::where('short_code', 'SLPL')->firstOrFail();
        $entity->update($lut + ['lut_no' => null, 'lut_valid_from' => null, 'lut_valid_to' => null]);

        return $entity->fresh();
    }

    /** A job with an approved cost sheet and its billing documents in place, ready to invoice. */
    private function billable(): Job
    {
        $job = CostSheet::firstOrFail()->job;

        foreach (app(BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }

        return $job->fresh();
    }

    private function issued(array $options = []): Invoice
    {
        $builder = app(InvoiceBuilder::class);

        return $builder->issue($builder->draftFromJob($this->billable(), $this->admin->id, $options + ['invoice_date' => now()->toDateString()]), $this->admin->id)->fresh();
    }

    // ---------------------------------------------------------------------------------------------------- LUT

    public function test_the_lut_status_runs_from_none_to_expired(): void
    {
        $lut = app(Lut::class);
        $this->assertSame('none', $lut->status($this->entity()));

        $this->assertSame('valid', $lut->status($this->entity(['lut_no' => 'AD1', 'lut_valid_from' => now()->subMonths(2), 'lut_valid_to' => now()->addMonths(6)])));
        $this->assertSame('expiring', $lut->status($this->entity(['lut_no' => 'AD1', 'lut_valid_from' => now()->subYear(), 'lut_valid_to' => now()->addDays(10)])));
        $this->assertSame('expired', $lut->status($this->entity(['lut_no' => 'AD1', 'lut_valid_from' => now()->subYear(), 'lut_valid_to' => now()->subDay()])));
        $this->assertSame('not_started', $lut->status($this->entity(['lut_no' => 'AD1', 'lut_valid_from' => now()->addDays(5), 'lut_valid_to' => now()->addYear()])));
        $this->assertNull($lut->problem($this->entity(['lut_no' => 'AD1', 'lut_valid_from' => now()->subMonth(), 'lut_valid_to' => now()->addMonth()])));
        $this->assertStringContainsString('expired on', $lut->problem($this->entity(['lut_no' => 'AD1', 'lut_valid_to' => now()->subDay()])));
    }

    public function test_an_export_invoice_under_a_valid_lut_carries_the_lut_number_and_prints_it(): void
    {
        $this->entity(['lut_no' => 'AD190426012345', 'lut_valid_from' => now()->subMonths(2), 'lut_valid_to' => now()->addMonths(9)]);

        $invoice = $this->issued(['is_export' => true]);

        $this->assertTrue($invoice->is_lut);
        $this->assertSame('AD190426012345', $invoice->lut_no);
        $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('LUT No. AD190426012345');
        $this->get("/invoices/{$invoice->id}")->assertOk()->assertSee('AD190426012345');
    }

    public function test_an_expired_lut_stops_an_export_invoice_under_lut_but_not_a_domestic_one_nor_one_with_igst(): void
    {
        $this->entity(['lut_no' => 'AD-OLD', 'lut_valid_from' => now()->subYear(), 'lut_valid_to' => now()->subDays(3)]);
        $builder = app(InvoiceBuilder::class);
        $job = $this->billable();

        try {
            $builder->draftFromJob($job, $this->admin->id, ['is_export' => true, 'is_lut' => true, 'invoice_date' => now()->toDateString()]);
            $this->fail('An invoice under an expired LUT should be refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('expired on', $e->getMessage());
        }

        $this->assertSame(0, Invoice::count());
        $this->assertNotNull($builder->draftFromJob($job, $this->admin->id, ['is_export' => true, 'is_lut' => false, 'export_with_payment' => true, 'invoice_date' => now()->toDateString()]), 'with IGST it is allowed');
        $this->assertNull(Invoice::firstOrFail()->lut_no);
        $this->assertNotNull($builder->draftFromJob($job, $this->admin->id, ['is_export' => false, 'is_lut' => false, 'invoice_date' => now()->toDateString()]), 'domestic is unaffected');
    }

    public function test_with_no_lut_recorded_the_company_wide_setting_still_decides(): void
    {
        $this->entity();
        Setting::put('billing.lut_on_file', true);

        $invoice = app(InvoiceBuilder::class)->draftFromJob($this->billable(), $this->admin->id, ['is_export' => true, 'invoice_date' => now()->toDateString()]);

        $this->assertTrue($invoice->is_lut);
        $this->assertNull($invoice->lut_no);
    }

    public function test_the_bell_warns_of_an_expired_or_expiring_lut_and_the_master_takes_the_fields(): void
    {
        $this->entity(['lut_no' => 'AD1', 'lut_valid_from' => now()->subYear(), 'lut_valid_to' => now()->addDays(12)]);
        ActionQueue::forget($this->admin);
        $keys = collect(ActionQueue::for($this->admin))->keyBy('key');
        $this->assertSame(1, $keys['lut-expiring']['count']);
        $this->assertArrayNotHasKey('lut-expired', $keys->all());

        $this->entity(['lut_no' => 'AD1', 'lut_valid_to' => now()->subDay()]);
        ActionQueue::forget($this->admin);
        $this->assertSame(1, collect(ActionQueue::for($this->admin))->keyBy('key')['lut-expired']['count']);

        $id = BillingEntity::where('short_code', 'SLPL')->value('id');
        $this->get("/masters/billing-entities/{$id}/edit")->assertOk()->assertSee('Letter of Undertaking')->assertSee('LUT valid to');
    }

    // ------------------------------------------------------------------------------------------- e-invoice IRN

    private function irn(string $seed = 'a'): string
    {
        return str_repeat($seed, 64);
    }

    public function test_an_irn_is_recorded_against_an_issued_invoice_and_printed(): void
    {
        $invoice = $this->issued();

        $this->post("/invoices/{$invoice->id}/irn", ['irn' => strtoupper($this->irn('b')), 'irn_ack_no' => '112310012345678', 'irn_ack_on' => now()->toDateString()])->assertSessionHas('success');

        $invoice = $invoice->fresh();
        $this->assertSame($this->irn('b'), $invoice->irn, 'stored lower-case');
        $this->assertSame('112310012345678', $invoice->irn_ack_no);
        $this->get("/invoices/{$invoice->id}")->assertOk()->assertSee($this->irn('b'))->assertSee('112310012345678');
        $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('IRN:')->assertSee($this->irn('b'))->assertSee('Ack No: 112310012345678');
    }

    public function test_a_bad_duplicate_or_misdated_irn_and_a_draft_or_proforma_are_refused(): void
    {
        $invoice = $this->issued();
        $this->post("/invoices/{$invoice->id}/irn", ['irn' => 'not-an-irn'])->assertSessionHas('error');
        $this->post("/invoices/{$invoice->id}/irn", ['irn' => str_repeat('z', 64)])->assertSessionHas('error');
        $this->post("/invoices/{$invoice->id}/irn", ['irn' => $this->irn('c'), 'irn_ack_on' => now()->addDay()->toDateString()])->assertSessionHas('error');
        $this->post("/invoices/{$invoice->id}/irn", ['irn' => $this->irn('c'), 'irn_ack_on' => now()->subDays(40)->toDateString()])->assertSessionHas('error');
        $this->assertNull($invoice->fresh()->irn);

        $this->post("/invoices/{$invoice->id}/irn", ['irn' => $this->irn('c')])->assertSessionHas('success');
        $other = Invoice::create([
            'invoice_no' => 'T/IRN/2', 'billing_entity_id' => $invoice->billing_entity_id, 'job_id' => $invoice->job_id, 'customer_id' => $invoice->customer_id, 'type' => 'tax',
            'invoice_date' => now(), 'grand_total' => 1, 'grand_total_inr' => 1, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1, 'is_export' => false, 'is_lut' => false, 'is_zero_rated' => false,
        ]);
        $this->post("/invoices/{$other->id}/irn", ['irn' => $this->irn('c')])->assertSessionHas('error');

        $draft = Invoice::create(['invoice_no' => 'DRAFT-X', 'billing_entity_id' => $invoice->billing_entity_id, 'job_id' => $invoice->job_id, 'customer_id' => $invoice->customer_id, 'type' => 'tax', 'invoice_date' => now(), 'status' => 'draft', 'exchange_rate' => 1, 'is_export' => false, 'is_lut' => false, 'is_zero_rated' => false]);
        $this->post("/invoices/{$draft->id}/irn", ['irn' => $this->irn('d')])->assertSessionHas('error');
        $proforma = $other->replicate(['invoice_no'])->fill(['invoice_no' => 'PF/1', 'type' => 'proforma']);
        $proforma->save();
        $this->post("/invoices/{$proforma->id}/irn", ['irn' => $this->irn('e')])->assertSessionHas('error');
    }

    public function test_only_billing_staff_who_can_finalise_may_record_an_irn(): void
    {
        $invoice = $this->issued();

        $this->actingAs($this->userNamed('road.admin@example.com'))->post("/invoices/{$invoice->id}/irn", ['irn' => $this->irn('f')])->assertForbidden();
        $this->actingAs($this->userNamed('finance@example.com'))->post("/invoices/{$invoice->id}/irn", ['irn' => $this->irn('f')])->assertSessionHas('success');
    }

    public function test_the_missing_irn_alert_is_off_until_the_setting_is_on_and_counts_registered_customers_and_exports(): void
    {
        $invoice = $this->issued();
        $invoice->customer->update(['gstin' => '19AAACS1234A1Z5']);
        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('einvoice-missing', collect(ActionQueue::for($this->admin))->keyBy('key')->all(), 'off by default');

        Setting::put('einvoice.enabled', true);
        ActionQueue::forget($this->admin);
        $this->assertSame(1, collect(ActionQueue::for($this->admin))->keyBy('key')['einvoice-missing']['count']);

        $this->post("/invoices/{$invoice->id}/irn", ['irn' => $this->irn('a')])->assertSessionHas('success');
        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('einvoice-missing', collect(ActionQueue::for($this->admin))->keyBy('key')->all());

        $invoice->customer->update(['gstin' => null]);
        $invoice->replicate(['invoice_no', 'irn', 'irn_ack_no'])->fill(['invoice_no' => 'T/B2C/1'])->save();
        ActionQueue::forget($this->admin);
        $this->assertArrayNotHasKey('einvoice-missing', collect(ActionQueue::for($this->admin))->keyBy('key')->all(), 'a customer without a GSTIN is not e-invoiced');
    }

    // --------------------------------------------------------------------------------------------- duty estimate

    private function importJob(array $extra = []): Job
    {
        $hsn = HsnSacCode::create(['code' => '8479' . (++self::$seq) . '0', 'type' => 'hsn', 'description' => 'Machinery', 'is_active' => true]);
        $job = $this->makeJob('sea', 'import', $extra + ['hsn_sac_code_id' => $hsn->id, 'invoice_value' => 100000, 'exchange_rate' => 1]);
        DutyRate::create(['hsn_sac_code_id' => $hsn->id, 'bcd_percent' => 10, 'sws_percent' => 10, 'cess_percent' => 0, 'igst_percent' => 18, 'effective_from' => now()->subYear(), 'is_active' => true]);

        return $job;
    }

    public function test_the_duty_cascade_is_assessable_value_then_bcd_sws_and_igst_on_the_lot(): void
    {
        $job = $this->importJob();
        $estimate = app(DutyEstimator::class)->estimate($job, 5000, 1000, true);

        $this->assertEqualsWithDelta(1060.0, $estimate['landing'], 0.01, '1% of CIF 106,000');
        $this->assertEqualsWithDelta(107060.0, $estimate['assessable'], 0.01);
        $this->assertEqualsWithDelta(10706.0, $estimate['bcd'], 0.01);
        $this->assertEqualsWithDelta(1070.6, $estimate['sws'], 0.01, '10% of the BCD');
        $this->assertEqualsWithDelta(21390.59, $estimate['igst'], 0.01, '18% of 107,060 + 10,706 + 1,070.60');
        $this->assertEqualsWithDelta(33167.19, $estimate['total'], 0.01);

        $plain = app(DutyEstimator::class)->estimate($job, 0, 0, false);
        $this->assertEqualsWithDelta(100000.0, $plain['assessable'], 0.01);
        $this->assertEqualsWithDelta(10000.0, $plain['bcd'], 0.01);
    }

    public function test_other_duty_enters_before_igst_and_a_foreign_currency_value_is_converted(): void
    {
        $job = $this->importJob(['invoice_value' => 1000, 'exchange_rate' => 84]);
        DutyRate::where('hsn_sac_code_id', $job->hsn_sac_code_id)->update(['cess_percent' => 5]);

        $estimate = app(DutyEstimator::class)->estimate($job->fresh(), 0, 0, false);

        $this->assertEqualsWithDelta(84000.0, $estimate['invoice_inr'], 0.01);
        $this->assertEqualsWithDelta(4200.0, $estimate['other'], 0.01, '5% of 84,000');
        $this->assertEqualsWithDelta((84000 + 8400 + 840 + 4200) * 0.18, $estimate['igst'], 0.01);
    }

    public function test_the_rate_used_is_the_one_valid_on_the_date_and_a_missing_rate_or_hs_code_is_explained(): void
    {
        $job = $this->importJob();
        DutyRate::create(['hsn_sac_code_id' => $job->hsn_sac_code_id, 'bcd_percent' => 20, 'sws_percent' => 10, 'cess_percent' => 0, 'igst_percent' => 18, 'effective_from' => now()->subDays(5), 'is_active' => true]);
        DutyRate::create(['hsn_sac_code_id' => $job->hsn_sac_code_id, 'bcd_percent' => 99, 'sws_percent' => 10, 'cess_percent' => 0, 'igst_percent' => 18, 'effective_from' => now()->addMonth(), 'is_active' => true]);
        DutyRate::create(['hsn_sac_code_id' => $job->hsn_sac_code_id, 'bcd_percent' => 77, 'sws_percent' => 10, 'cess_percent' => 0, 'igst_percent' => 18, 'effective_from' => now()->subDays(2), 'is_active' => false]);

        $this->assertEqualsWithDelta(20.0, (float) app(DutyEstimator::class)->rateFor($job)->bcd_percent, 0.001, 'newest current rate; future and inactive rows ignored');

        $noHs = $this->makeJob('sea', 'import', ['invoice_value' => 1000]);
        $this->expectExceptionMessage('Choose the HS code');
        app(DutyEstimator::class)->estimate($noHs);
    }

    public function test_no_rate_no_value_and_export_jobs_are_refused(): void
    {
        $noRate = $this->makeJob('sea', 'import', ['hsn_sac_code_id' => HsnSacCode::create(['code' => '9999990', 'type' => 'hsn', 'description' => 'x', 'is_active' => true])->id, 'invoice_value' => 5000]);
        $this->post("/jobs/{$noRate->id}/duty-estimate")->assertSessionHas('error');

        $noValue = $this->importJob(['invoice_value' => 0]);
        $this->post("/jobs/{$noValue->id}/duty-estimate")->assertSessionHas('error');

        $export = $this->makeJob('sea', 'export', ['hsn_sac_code_id' => $noRate->hsn_sac_code_id, 'invoice_value' => 5000]);
        $this->post("/jobs/{$export->id}/duty-estimate")->assertSessionHas('error');
    }

    public function test_the_job_page_shows_the_breakdown_and_can_carry_the_total_into_the_duty_amount_until_duty_is_paid(): void
    {
        $job = $this->importJob();

        $this->post("/jobs/{$job->id}/duty-estimate", ['freight_inr' => 5000, 'insurance_inr' => 1000, 'landing' => 1])->assertSessionHas('duty_estimate');
        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('Duty estimate')->assertSee('Estimated duty');

        $this->post("/jobs/{$job->id}/duty-estimate/apply", ['freight_inr' => 5000, 'insurance_inr' => 1000, 'landing' => 1])->assertSessionHas('success');
        $this->assertEqualsWithDelta(33167.19, (float) $job->fresh()->duty_amount, 0.01);

        $job->update(['duty_paid_on' => now()]);
        $this->post("/jobs/{$job->id}/duty-estimate/apply", ['landing' => 1])->assertSessionHas('error');
        $this->assertEqualsWithDelta(33167.19, (float) $job->fresh()->duty_amount, 0.01, 'a paid duty is never overwritten');

        $export = $this->makeJob('sea', 'export');
        $this->flushSession();
        $this->get("/jobs/{$export->id}")->assertOk()->assertDontSee('Duty estimate');
    }

    public function test_a_user_scoped_to_another_mode_cannot_estimate_and_the_rates_master_works(): void
    {
        $job = $this->importJob();
        $this->actingAs($this->userNamed('road.admin@example.com'))->post("/jobs/{$job->id}/duty-estimate")->assertNotFound();
        $this->actingAs($this->admin);

        $this->get('/masters/duty-rates')->assertOk()->assertSee('Customs Duty Rates');
        $this->get('/masters/duty-rates/create')->assertOk()->assertSee('Basic customs duty %');
        $this->post('/masters/duty-rates', ['hsn_sac_code_id' => $job->hsn_sac_code_id, 'bcd_percent' => 7.5, 'sws_percent' => 10, 'cess_percent' => 0, 'igst_percent' => 18, 'effective_from' => now()->toDateString(), 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, DutyRate::where('hsn_sac_code_id', $job->hsn_sac_code_id)->count());
    }

    // ------------------------------------------------------------------------------------------------- RCM

    private function freightExpense(Job $job, ?Vendor $vendor, array $extra = []): ExpenseEntry
    {
        $this->post("/jobs/{$job->id}/expenses", $extra + [
            'charge_head_id' => ChargeHead::where('code', 'OFRT')->value('id'), 'vendor_id' => $vendor?->id, 'basis' => 'lumpsum', 'quantity' => 1, 'rate' => 100000, 'exchange_rate' => 1,
        ])->assertSessionHasNoErrors();

        return ExpenseEntry::latest('id')->firstOrFail();
    }

    private function line(?string $gstin = null): Vendor
    {
        return Vendor::create(['code' => 'OL' . (++self::$seq), 'name' => 'Ocean Line ' . self::$seq, 'gstin' => $gstin, 'is_active' => true]);
    }

    public function test_ocean_freight_on_an_import_from_a_foreign_line_is_marked_reverse_charge_only_when_the_setting_is_on(): void
    {
        $job = $this->makeJob('sea', 'import');
        $off = $this->freightExpense($job, $this->line());
        $this->assertFalse($off->is_rcm, 'off by default');

        Setting::put('tax.rcm_ocean_freight_import', true);
        $on = $this->freightExpense($job, $this->line());
        $this->assertTrue($on->is_rcm);
        $this->assertEqualsWithDelta(5.0, (float) $on->rcm_percent, 0.001);
    }

    public function test_reverse_charge_is_not_applied_to_a_registered_supplier_an_export_or_another_charge_and_an_explicit_percent_is_kept(): void
    {
        Setting::put('tax.rcm_ocean_freight_import', true);
        $import = $this->makeJob('sea', 'import');
        $export = $this->makeJob('sea', 'export');

        $this->assertFalse($this->freightExpense($import, $this->line('19AAACM1234A1Z5'))->is_rcm, 'a GST-registered line charges its own tax');
        $this->assertFalse($this->freightExpense($export, $this->line())->is_rcm);
        $this->assertFalse($this->freightExpense($import, $this->line(), ['charge_head_id' => ChargeHead::where('code', 'DUTY')->value('id')])->is_rcm);
        $this->assertEqualsWithDelta(12.0, (float) $this->freightExpense($import, $this->line(), ['is_rcm' => 1, 'rcm_percent' => 12])->rcm_percent, 0.001);
    }

    public function test_a_marked_expense_reaches_the_reverse_charge_row_of_the_gstr_3b_summary(): void
    {
        Setting::put('tax.rcm_ocean_freight_import', true);
        $expense = $this->freightExpense($this->makeJob('sea', 'import'), $this->line());
        $expense->update(['status' => 'approved', 'approved_at' => Carbon::now()]);

        $summary = app(\App\Services\Billing\Gstr3bSummary::class)->build(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());

        $this->assertEqualsWithDelta(100000.0, $summary['rcm_inward']['taxable'], 0.01);
        $this->assertEqualsWithDelta(5000.0, $summary['rcm_inward']['tax'], 0.01);
    }
}
