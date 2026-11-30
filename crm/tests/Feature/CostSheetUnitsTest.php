<?php

namespace Tests\Feature;

use App\Models\ChargeHead;
use App\Models\Customer;
use App\Models\Job;
use App\Models\Quotation;
use App\Services\CostSheets\CostSheetBuilder;
use App\Services\Quotations\QuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A job can move several units (wagons, containers, trucks, consignments). The quotation agrees the rate;
 * the cost sheet, and so the invoice, charges it on what the job actually moved.
 */
class CostSheetUnitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /** A rail job converted from a quotation of ₹10,000 per wagon (quoted for 1) and ₹500 per MT (quoted for 50 MT). */
    private function railJob(): Job
    {
        $quotation = Quotation::findOrFail($this->approvedQuotationId(Customer::firstOrFail()->id, 'rail', 'export'));
        $quotation->lines()->create(['charge_head_id' => ChargeHead::where('code', 'TRANS')->value('id'), 'description' => 'Rail freight per wagon',
            'basis' => 'per_vehicle', 'quantity' => 1, 'rate' => 10000, 'exchange_rate' => 1, 'amount' => 10000, 'amount_inr' => 10000, 'sort_order' => 1]);
        $quotation->lines()->create(['charge_head_id' => ChargeHead::where('code', 'LOAD')->value('id'), 'description' => 'Loading per MT',
            'basis' => 'per_mt', 'quantity' => 50, 'rate' => 500, 'exchange_rate' => 1, 'amount' => 25000, 'amount_inr' => 25000, 'sort_order' => 2]);
        $quotation->forceFill(['billing_entity_id' => \App\Models\BillingEntity::value('id'), 'financial_year_id' => \App\Models\FinancialYear::where('is_current', true)->value('id')])->save();

        return app(QuotationService::class)->convertToJob($quotation->fresh(), [], \App\Models\User::value('id'));
    }

    private function sale(Job $job, string $code): float
    {
        $sheet = app(CostSheetBuilder::class)->buildFor($job->fresh());

        return (float) $sheet->lines()->where('charge_head_id', ChargeHead::where('code', $code)->value('id'))->value('sale_amount');
    }

    public function test_before_any_wagon_is_added_the_quoted_quantity_is_charged(): void
    {
        $job = $this->railJob();

        $this->assertEqualsWithDelta(10000, $this->sale($job, 'TRANS'), 0.01);
        $this->assertEqualsWithDelta(25000, $this->sale($job, 'LOAD'), 0.01);
    }

    public function test_a_per_wagon_rate_is_charged_for_every_wagon_and_a_per_mt_rate_on_the_tonnes_loaded(): void
    {
        $job = $this->railJob();
        $job->vehicles()->create(['vehicle_no' => 'WGN-1001', 'weight' => 58.5, 'weight_type' => 'MTS', 'status' => 'loaded']);
        $job->vehicles()->create(['vehicle_no' => 'WGN-1002', 'weight' => 61000, 'weight_type' => 'KGS', 'status' => 'loaded']);
        $job->vehicles()->create(['vehicle_no' => 'WGN-1003', 'weight' => 60, 'weight_type' => 'MTS', 'status' => 'cancelled']);

        // Two live wagons (the cancelled one does not count), 58.5 MT + 61,000 kg = 119.5 MT.
        $this->assertEqualsWithDelta(20000, $this->sale($job, 'TRANS'), 0.01);
        $this->assertEqualsWithDelta(59750, $this->sale($job, 'LOAD'), 0.01);

        $sheet = $job->fresh()->costSheet;
        $this->assertEqualsWithDelta(2, (float) $sheet->lines()->where('charge_head_id', ChargeHead::where('code', 'TRANS')->value('id'))->value('quantity'), 0.001);
    }
}
