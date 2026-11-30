<?php

namespace Tests\Feature;

use App\Models\DetentionRule;
use App\Models\JobVehicle;
use App\Models\Vendor;
use App\Services\Detention\DetentionCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Which detention rate card applies. The seeded lane default and a
 * transporter's own contract can both qualify; the contract has to win.
 */
class DetentionRuleResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function contract(array $overrides = []): DetentionRule
    {
        return DetentionRule::create(array_merge([
            'name' => 'Test contract',
            'side' => DetentionRule::SIDE_PAYABLE,
            'free_days' => 1,
            'slab1_days' => 0,
            'slab1_rate_per_day' => 1200,
            'slab2_rate_per_day' => 1200,
            'effective_from' => '2026-04-01',
            'is_active' => true,
        ], $overrides));
    }

    public function test_a_transporters_own_contract_beats_the_lane_default(): void
    {
        $vendor = Vendor::where('is_transporter', true)->firstOrFail();
        $vehicle = JobVehicle::firstOrFail();
        $vehicle->forceFill(['transporter_id' => $vendor->id])->save();

        // The seeded Bangladesh-road default is pinned by lane; the contract by vendor.
        $this->assertNotNull($vehicle->job->trade_lane_id);
        $contract = $this->contract(['vendor_id' => $vendor->id]);

        $resolved = app(DetentionCalculator::class)->resolveRule($vehicle->fresh(), DetentionRule::SIDE_PAYABLE);

        $this->assertSame($contract->id, $resolved->id);
    }

    public function test_a_customer_contract_beats_the_lane_default_on_the_billable_side(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $contract = $this->contract([
            'side' => DetentionRule::SIDE_BILLABLE,
            'customer_id' => $vehicle->job->customer_id,
        ]);

        $resolved = app(DetentionCalculator::class)->resolveRule($vehicle, DetentionRule::SIDE_BILLABLE);

        $this->assertSame($contract->id, $resolved->id);
    }

    public function test_a_rule_for_another_transporter_is_ignored(): void
    {
        $vehicle = JobVehicle::firstOrFail();
        $other = Vendor::where('is_transporter', true)->where('id', '!=', $vehicle->transporter_id ?? 0)->firstOrFail();
        $this->contract(['vendor_id' => $other->id]);

        $resolved = app(DetentionCalculator::class)->resolveRule($vehicle, DetentionRule::SIDE_PAYABLE);

        $this->assertNull($resolved->vendor_id, 'someone else\'s contract must not apply');
    }

    public function test_the_matching_contract_reproduces_the_client_sheet(): void
    {
        // The client's own sheet: 1 free day then 1,200 a day. KT 12 Jun -> unloaded 20 Jun
        // is 9 days counting both ends, so 8 chargeable = 9,600.
        $rule = $this->contract();

        $result = app(DetentionCalculator::class)->applySlabs(9, $rule);

        $this->assertEqualsWithDelta(9600.0, $result['total'], 0.01);
        $this->assertSame(8, $result['chargeable_days']);
    }
}
