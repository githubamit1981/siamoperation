<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\LrRegister;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Quotations\QuotationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A job often moves many units: a rake of wagons, a vessel of containers, several trucks. Each unit is tracked on
 * its own, but the job page works on them together, and the job's totals and status follow all of them.
 */
class MultiUnitJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function job(string $mode, string $direction): Job
    {
        $quotation = Quotation::findOrFail($this->approvedQuotationId(Customer::firstOrFail()->id, $mode, $direction));
        $quotation->forceFill(['billing_entity_id' => BillingEntity::value('id'), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id')])->save();

        return app(QuotationService::class)->convertToJob($quotation->fresh(), [], $this->admin()->id);
    }

    public function test_every_mode_and_direction_has_a_milestone_chain(): void
    {
        foreach (['rail' => ['export', 'import', 'domestic'], 'sea' => ['export', 'import'], 'air' => ['export', 'import'], 'road' => ['export', 'import', 'domestic']] as $mode => $directions) {
            foreach ($directions as $direction) {
                $this->assertNotNull(\App\Models\MilestoneTemplate::defaultFor($mode, $direction), "{$mode} {$direction} has no milestone chain");
            }
        }
    }

    public function test_a_rake_of_wagons_is_added_at_once_each_with_its_chain(): void
    {
        $job = $this->job('rail', 'import');
        $job->vehicles()->create(['vehicle_no' => 'WGN-0001', 'weight_type' => 'MTS', 'status' => 'planned']);

        $this->actingAs($this->admin())->post(route('vehicles.bulk', $job), [
            // Duplicates and a number already on the job are skipped; spacing and case are tidied.
            'numbers' => "WGN-0001\nwgn-0002\n WGN 0003 \nWGN-0002\n\nWGN-0004", 'unit_ref' => 'RR 552190', 'weight' => 61.5, 'weight_type' => 'MTS',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $wagons = $job->vehicles()->orderBy('id')->get();
        $this->assertSame(['WGN-0001', 'WGN-0002', 'WGN0003', 'WGN-0004'], $wagons->pluck('vehicle_no')->all());
        $this->assertSame('RR 552190', $wagons->last()->unit_ref);
        $this->assertSame(4, (int) $job->fresh()->no_of_vehicles);
        foreach ($wagons->skip(1) as $wagon) {
            $this->assertSame(6, $wagon->milestones()->count(), 'the Rail Import chain is applied');
        }
    }

    public function test_road_trucks_are_not_bulk_added_they_come_through_their_lr(): void
    {
        $job = $this->job('road', 'domestic');

        $this->actingAs($this->admin())->post(route('vehicles.bulk', $job), ['numbers' => "WB01A1111\nWB01A2222", 'weight_type' => 'MTS'])
            ->assertSessionHas('error');
        $this->assertSame(0, $job->vehicles()->count());
    }

    public function test_one_milestone_is_recorded_for_several_wagons_and_moves_them_and_the_job(): void
    {
        $job = $this->job('rail', 'export');
        $this->actingAs($this->admin())->post(route('vehicles.bulk', $job), ['numbers' => "W1\nW2\nW3", 'weight_type' => 'MTS']);
        [$w1, $w2, $w3] = $job->vehicles()->orderBy('id')->get()->all();

        $this->actingAs($this->admin())->post(route('milestones.bulk', $job), [
            'code' => 'rake_departed', 'actual_date' => now()->toDateString(), 'actual_time' => '14:30', 'unit_ids' => [$w1->id, $w2->id],
        ])->assertSessionHas('success');

        foreach ([$w1, $w2] as $wagon) {
            $this->assertNotNull($wagon->milestones()->where('code', 'rake_departed')->value('actual_date'));
            $this->assertSame('in_transit', $wagon->fresh()->status, 'a departed rake puts its wagons in transit');
        }
        $this->assertNull($w3->milestones()->where('code', 'rake_departed')->value('actual_date'), 'an unticked wagon is untouched');
        $this->assertSame('in_transit', $job->fresh()->status);

        // Again for all three: the two already recorded keep their date and are reported.
        $this->actingAs($this->admin())->post(route('milestones.bulk', $job), [
            'code' => 'rake_departed', 'actual_date' => now()->subDay()->toDateString(), 'unit_ids' => [$w1->id, $w2->id, $w3->id],
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'for 1 wagons') && str_contains($m, 'W1'));
        $this->assertSame(now()->toDateString(), $w1->milestones()->where('code', 'rake_departed')->first()->actual_date->toDateString());
    }

    public function test_a_future_date_is_refused_in_bulk_too(): void
    {
        $job = $this->job('rail', 'export');
        $this->actingAs($this->admin())->post(route('vehicles.bulk', $job), ['numbers' => "W1\nW2", 'weight_type' => 'MTS']);

        $this->actingAs($this->admin())->post(route('milestones.bulk', $job), [
            'code' => 'rake_departed', 'actual_date' => now()->addDay()->toDateString(), 'unit_ids' => $job->vehicles()->pluck('id')->all(),
        ])->assertSessionHasErrors('actual_date');
    }

    public function test_a_vessel_sailing_puts_the_containers_in_transit(): void
    {
        $job = $this->job('sea', 'import');
        $this->actingAs($this->admin())->post(route('vehicles.bulk', $job), ['numbers' => "MSKU1234565\nMSKU7654321", 'weight_type' => 'KGS']);

        $this->actingAs($this->admin())->post(route('milestones.bulk', $job), [
            'code' => 'sailed', 'actual_date' => now()->toDateString(), 'unit_ids' => $job->vehicles()->pluck('id')->all(),
        ])->assertSessionHas('success');

        $this->assertSame(['in_transit'], $job->vehicles()->pluck('status')->unique()->values()->all());
        $this->assertSame('in_transit', $job->fresh()->status);
    }

    /** The LR form's fields for a truck on $job. */
    private function lr(Job $job, array $extra): array
    {
        return $extra + [
            'for_job_id' => $job->id, 'billing_entity_id' => BillingEntity::value('id'), 'lr_date' => now()->toDateString(),
            'consignor_name' => 'Consignor', 'consignee_name' => 'Consignee', 'from_place' => 'HALDIA', 'to_place' => 'ASANSOL',
            'risk_type' => 'owner', 'freight_terms' => 'tbb',
        ];
    }

    public function test_a_road_jobs_weight_and_packages_are_the_total_of_all_its_trucks(): void
    {
        $job = $this->job('road', 'domestic');
        $admin = $this->admin();

        $this->actingAs($admin)->post('/lr/document', $this->lr($job, ['vehicle_no' => 'WB29A7948', 'actual_weight' => 24.15, 'charged_weight' => 24.20, 'weight_unit' => 'MTS', 'packages_count' => '966 BAGS']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/lr/document', $this->lr($job, ['vehicle_no' => 'WB25F7019', 'actual_weight' => 20000, 'weight_unit' => 'KGS', 'packages_count' => '800 BAGS']))->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertEqualsWithDelta(44.15, (float) $job->net_weight, 0.001, '24.15 MT + 20,000 kg');
        $this->assertEqualsWithDelta(44.20, (float) $job->gross_weight, 0.001, 'a truck with no gross weight counts its net');
        $this->assertSame('MTS', $job->weight_type);
        $this->assertSame(1766, (int) $job->no_of_packages);
        $this->assertSame('BAGS', $job->packing_type);
    }

    public function test_moving_an_lr_to_another_job_re_totals_the_job_it_left(): void
    {
        $from = $this->job('road', 'domestic');
        $to = $this->job('road', 'domestic');
        $admin = $this->admin();

        $this->actingAs($admin)->post('/lr/document', $this->lr($from, ['vehicle_no' => 'WB11D2201', 'actual_weight' => 25, 'weight_unit' => 'MTS', 'packages_count' => '1000 BAGS']));
        $this->actingAs($admin)->post('/lr/document', $this->lr($from, ['vehicle_no' => 'WB73C4410', 'actual_weight' => 22.5, 'weight_unit' => 'MTS', 'packages_count' => '900 BAGS']));
        $this->assertEqualsWithDelta(47.5, (float) $from->fresh()->net_weight, 0.001);

        $truck = $to->vehicles()->create(['vehicle_no' => 'WB73C4410', 'weight_type' => 'MTS', 'status' => 'planned']);
        $moving = LrRegister::latest('id')->firstOrFail();
        $this->actingAs($admin)->put("/lr/{$moving->id}", $this->lr($to, ['job_vehicle_id' => $truck->id, 'vehicle_no' => 'WB73C4410', 'actual_weight' => 22.5, 'weight_unit' => 'MTS', 'packages_count' => '900 BAGS']))
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(25, (float) $from->fresh()->net_weight, 0.001);
        $this->assertSame(1000, (int) $from->fresh()->no_of_packages);
        $this->assertEqualsWithDelta(22.5, (float) $to->fresh()->net_weight, 0.001);
    }

    public function test_the_transport_record_lists_units_whose_chain_has_no_reporting_step(): void
    {
        $sea = $this->job('sea', 'export');
        $this->actingAs($this->admin())->post(route('vehicles.bulk', $sea), ['numbers' => 'MSKU1234565', 'weight_type' => 'KGS']);

        $range = ['from' => now()->subMonth()->toDateString(), 'to' => now()->addDay()->toDateString()];
        $this->actingAs($this->admin())->get(route('reports.transport-record', $range))->assertOk()->assertSee('MSKU1234565');
    }

    public function test_the_job_page_offers_the_bulk_tools_for_the_mode(): void
    {
        $rail = $this->job('rail', 'export');
        $this->actingAs($this->admin())->post(route('vehicles.bulk', $rail), ['numbers' => "W1\nW2", 'weight_type' => 'MTS']);

        $this->actingAs($this->admin())->get("/jobs/{$rail->id}")->assertOk()
            ->assertSee('Record a milestone for several wagons')->assertSee('Add several wagons');

        $road = $this->job('road', 'domestic');
        $this->actingAs($this->admin())->get("/jobs/{$road->id}")->assertOk()->assertDontSee('Add several vehicles');
    }
}
