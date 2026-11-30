<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\CostSheet;
use App\Models\Invoice;
use App\Models\InvoiceCategory;
use App\Models\Job;
use App\Models\User;
use App\Services\Billing\InvoiceBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Bill types: a job is billed on one bill per type (Service, Transport, Transport exempted, Reimbursement), each with
 * its own GST process and number series. The four sample bills from the client are rebuilt here and must total the same.
 */
class InvoiceTypesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Job $job;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();

        // A job billed inside West Bengal (CGST + SGST), with an empty cost sheet the tests fill.
        $this->job = CostSheet::firstOrFail()->job;
        $entity = $this->job->billingEntity;
        $this->job->customer->forceFill(['country_state_id' => $entity->country_state_id, 'country_id' => $entity->country_id, 'gstin' => '19AADCH6006H1ZP'])->save();
        $this->job->costSheet->lines()->delete();
    }

    /** Sell lines on the job's cost sheet: [charge head code, amount]. */
    private function sell(array $lines): void
    {
        $sheet = $this->job->costSheet;

        foreach ($lines as $i => [$code, $amount]) {
            $sheet->lines()->create([
                'charge_head_id' => ChargeHead::where('code', $code)->value('id'), 'description' => $code, 'basis' => 'lumpsum', 'quantity' => 1,
                'exchange_rate' => 1, 'payment_terms' => 'prepaid', 'sale_rate' => $amount, 'sale_amount' => $amount, 'sale_amount_inr' => $amount,
                'cost_rate' => 0, 'cost_amount' => 0, 'cost_amount_inr' => 0, 'is_manual' => true, 'sort_order' => $i,
            ]);
        }

        $sheet->refresh()->recalculateTotals();
        $sheet->save();
        $this->job->refresh();
    }

    private function draft(string $category, array $options = []): Invoice
    {
        return app(InvoiceBuilder::class)->draftFromJob($this->job, $this->admin->id, $options + [
            'invoice_category_id' => InvoiceCategory::where('code', $category)->value('id'),
            'override_gate' => true,
        ]);
    }

    public function test_the_service_sample_totals_2_37_416_with_cgst_and_sgst_at_9_percent(): void
    {
        $this->sell([['CLEAR', 130000], ['SERVICE', 30000], ['FUMI', 10000], ['BND', 1200], ['ADDCLEAR', 20000], ['UNLOAD', 10000]]);

        $invoice = $this->draft('SERVICE');

        $this->assertEqualsWithDelta(201200, (float) $invoice->basic_total, 0.01);
        $this->assertEqualsWithDelta(18108, (float) $invoice->cgst_total, 0.01);
        $this->assertEqualsWithDelta(18108, (float) $invoice->sgst_total, 0.01);
        $this->assertEqualsWithDelta(237416, (float) $invoice->grand_total, 0.01);
    }

    public function test_the_transport_sample_shows_5_percent_under_reverse_charge_but_totals_8_500(): void
    {
        $this->sell([['TRANS', 8500]]);

        $invoice = $this->draft('TRANSPORT', ['gta_option' => 'rcm5']);

        $this->assertEqualsWithDelta(212.5, (float) $invoice->cgst_total, 0.01);
        $this->assertEqualsWithDelta(212.5, (float) $invoice->sgst_total, 0.01);
        $this->assertEqualsWithDelta(8500, (float) $invoice->grand_total, 0.01, 'reverse-charge tax is not added to the total');
        $this->assertTrue((bool) $invoice->is_reverse_charge);
        $this->assertTrue((bool) $invoice->lines->first()->is_rcm);
    }

    public function test_a_transport_bill_on_forward_charge_adds_the_tax(): void
    {
        $this->sell([['TRANS', 10000]]);

        $this->assertEqualsWithDelta(11200, (float) $this->draft('TRANSPORT', ['gta_option' => 'fwd12'])->grand_total, 0.01);
    }

    public function test_the_exempted_transport_sample_has_no_tax_and_prints_996511(): void
    {
        $this->sell([['TRANS', 320000]]);
        $lineId = $this->job->costSheet->lines->first()->id;

        $invoice = $this->draft('TRANSPORT_EXEMPT', ['line_ids' => [$lineId], 'exemption_confirmed' => true]);

        $this->assertEqualsWithDelta(320000, (float) $invoice->grand_total, 0.01);
        $this->assertEqualsWithDelta(0, (float) $invoice->cgst_total + (float) $invoice->sgst_total + (float) $invoice->igst_total, 0.01);
        $this->assertSame('996511', $invoice->lines->first()->hsn_sac_code);
        $this->assertStringContainsString('Notification No. 12/2017', $invoice->exemption_text);
        $this->assertSame($this->admin->id, $invoice->exemption_confirmed_by);
    }

    public function test_an_exempted_bill_needs_the_user_to_confirm_the_goods_are_exempt(): void
    {
        $this->sell([['TRANS', 320000]]);

        $this->expectException(RuntimeException::class);
        $this->draft('TRANSPORT_EXEMPT', ['line_ids' => [$this->job->costSheet->lines->first()->id]]);
    }

    public function test_the_reimbursement_sample_has_no_gst_and_no_sac(): void
    {
        $this->sell([['DUTY', 3894]]);

        $invoice = $this->draft('REIMBURSEMENT');

        $this->assertEqualsWithDelta(3894, (float) $invoice->grand_total, 0.01);
        $this->assertNull($invoice->lines->first()->hsn_sac_code);
    }

    public function test_a_job_is_split_over_bills_and_a_charge_is_never_billed_twice(): void
    {
        $this->sell([['CLEAR', 1000], ['TRANS', 5000], ['DUTY', 300]]);

        $service = $this->draft('SERVICE');
        $this->assertCount(1, $service->lines, 'only the service charge goes on the service bill');

        $this->expectException(RuntimeException::class);
        $this->draft('SERVICE');
    }

    public function test_each_bill_type_numbers_in_its_own_series_and_the_job_is_billed_only_when_all_is_invoiced(): void
    {
        $this->sell([['CLEAR', 1000], ['TRANS', 5000]]);
        $this->job->forceFill(['status' => 'billing_pending'])->save();
        $builder = app(InvoiceBuilder::class);
        $fy = $this->job->financialYear->short_label;

        $service = $builder->issue($this->draft('SERVICE'), $this->admin->id);
        $this->assertSame("SLCF/{$fy}/001", $service->invoice_no);
        $this->assertSame('billing_pending', $this->job->fresh()->status, 'the transport charge is not billed yet');

        $transport = $builder->issue($this->draft('TRANSPORT'), $this->admin->id);
        $this->assertSame("SLTR/{$fy}/001", $transport->invoice_no);
        $this->assertSame('billed', $this->job->fresh()->status);
    }

    public function test_a_proforma_may_include_charges_already_on_a_bill(): void
    {
        $this->sell([['CLEAR', 1000]]);
        $this->draft('SERVICE');

        $proforma = $this->draft('SERVICE', ['type' => 'proforma', 'line_ids' => [$this->job->costSheet->lines->first()->id]]);

        $this->assertSame('proforma', $proforma->type);
        $this->assertCount(1, $proforma->lines);
    }

    public function test_sending_the_form_with_nothing_ticked_says_so_in_plain_words(): void
    {
        $this->sell([['CLEAR', 1000]]);

        $this->actingAs($this->admin)->post("/jobs/{$this->job->id}/invoices", [
            'invoice_category_id' => InvoiceCategory::where('code', 'SERVICE')->value('id'), 'invoice_date' => now()->toDateString(), 'type' => 'tax',
        ])->assertSessionHasErrors(['line_ids' => 'Tick at least one charge to bill. A charge already on a bill cannot be ticked again on a tax invoice.']);
    }

    public function test_the_invoice_screen_offers_the_bill_types(): void
    {
        $this->sell([['CLEAR', 1000]]);

        $this->actingAs($this->admin)->get("/jobs/{$this->job->id}/invoices/create")->assertOk()
            ->assertSee('Transport Service Invoice')->assertSee('Transport Service (Exempted Item)')
            ->assertSee('Service Invoice')->assertSee('Reimbursement Bill')
            ->assertSee('The goods on this bill are exempt from GST');
    }
}
