<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use App\Support\Iso6346;
use App\Support\UnitLabels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sea, air and rail depth, part one: a container, air consignment or wagon is a unit of a job, like a vehicle. */
class SeaAirRailUnitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin);
    }

    private function job(string $mode, string $type = 'export'): Job
    {
        $this->post('/jobs', [
            'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => $type, 'operation_type' => $mode,
            'customer_id' => Customer::firstOrFail()->id, 'quotation_id' => $this->approvedQuotationId(Customer::firstOrFail()->id, $mode, $type), 'weight_type' => 'KGS', 'exchange_rate' => 1, 'status' => 'draft',
        ])->assertSessionHasNoErrors();

        return Job::latest('id')->firstOrFail();
    }

    // ------------------------------------------------------------------------------------------------ ISO 6346

    public function test_a_container_number_is_checked_against_the_iso_6346_check_digit(): void
    {
        $this->assertTrue(Iso6346::valid('CSQU3054383'), 'a published example');
        $this->assertTrue(Iso6346::valid('csqu 305438-3'), 'spaces, dashes and case are normalised');
        $this->assertFalse(Iso6346::valid('CSQU3054384'), 'wrong check digit');
        $this->assertFalse(Iso6346::valid('CSQ3054383'), 'too short');
        $this->assertFalse(Iso6346::valid('CSQA3054383'), 'the fourth letter must be U, J or Z');
        $this->assertFalse(Iso6346::valid('WB25M4715'), 'a truck number is not a container');
        $this->assertSame(3, Iso6346::checkDigit('CSQU305438'));
    }

    // ------------------------------------------------------------------------------------------------ labels

    public function test_each_mode_names_its_unit_and_road_is_unchanged(): void
    {
        $this->assertSame('vehicle', UnitLabels::for('road')['noun']);
        $this->assertSame('container', UnitLabels::for('sea')['noun']);
        $this->assertSame('consignment', UnitLabels::for('air')['noun']);
        $this->assertSame('wagon', UnitLabels::for('rail')['noun']);
        $this->assertSame('Containers', UnitLabels::title('sea', true));
        $this->assertSame('vehicle', UnitLabels::for(null)['noun'], 'an unknown mode falls back to road');
    }

    public function test_the_job_page_and_form_use_the_words_of_the_mode(): void
    {
        $sea = $this->job('sea');
        $rail = $this->job('rail');
        $road = $this->job('road');
        $this->flushSession();   // the "job created" message from the last booking would otherwise appear on the next page

        $this->get("/jobs/{$sea->id}")->assertOk()->assertSee('Add container')->assertSeeInOrder(['data-bs-target="#tab-vehicles"', 'Containers'], false)->assertDontSee('Add vehicle');
        $this->get("/jobs/{$rail->id}")->assertOk()->assertSee('Add wagon');
        // A road job's trucks come in through their LR.
        $this->get("/jobs/{$road->id}")->assertOk()->assertSee('Add LR')->assertDontSee('Add vehicle');

        $this->get("/jobs/{$sea->id}/vehicles/create")->assertOk()->assertSee('Container number')->assertSee('Seal number')->assertSee('Booking / bill of lading no');
        $this->get("/jobs/{$road->id}/vehicles/create")->assertOk()->assertSee('Vehicle number')->assertDontSee('Seal number');
    }

    // ------------------------------------------------------------------------------------------------ containers

    public function test_a_sea_job_takes_containers_with_a_seal_size_and_booking_and_refuses_a_bad_number(): void
    {
        $job = $this->job('sea');

        $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'CSQU3054384', 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasErrors('vehicle_no');
        $this->assertSame(0, $job->vehicles()->count());

        $this->post("/jobs/{$job->id}/vehicles", [
            'vehicle_no' => 'csqu3054383', 'vehicle_size' => '40HC', 'seal_no' => 'sl123456', 'unit_ref' => 'BKG/778899', 'weight' => 21500, 'weight_type' => 'KGS', 'status' => 'planned',
        ])->assertSessionHasNoErrors()->assertRedirect(route('jobs.show', $job))->assertSessionHas('success', 'Container added and milestone chain applied.');

        $container = $job->vehicles()->firstOrFail();
        $this->assertSame('40HC', $container->vehicle_size);
        $this->assertSame('sl123456', $container->seal_no);
        $this->assertSame('BKG/778899', $container->unit_ref);
        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('40HC')->assertSee('seal sl123456');
    }

    public function test_the_container_check_applies_only_to_sea_so_a_wagon_or_a_flight_takes_any_reference(): void
    {
        $air = $this->job('air');
        $rail = $this->job('rail');

        $this->post("/jobs/{$air->id}/vehicles", ['vehicle_no' => 'PMC-44210', 'unit_ref' => 'AI 305', 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasNoErrors();
        $this->post("/jobs/{$rail->id}/vehicles", ['vehicle_no' => 'WGN 3300 1234', 'unit_ref' => 'RR-5567', 'weight_type' => 'MTS', 'status' => 'planned'])->assertSessionHasNoErrors();

        $this->assertSame('AI 305', $air->vehicles()->firstOrFail()->unit_ref);
        $this->assertSame('RR-5567', $rail->vehicles()->firstOrFail()->unit_ref);
    }

    public function test_every_unit_gets_its_own_milestone_chain_from_the_modes_template(): void
    {
        $chains = [];

        foreach (['sea' => 'CSQU3054383', 'air' => 'PMC-44210', 'rail' => 'WGN 3300 1234'] as $mode => $number) {
            $job = $this->job($mode);
            $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => $number, 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasNoErrors();
            $chains[$mode] = $job->vehicles()->firstOrFail()->milestones()->count();
        }

        foreach ($chains as $mode => $count) {
            $this->assertGreaterThan(0, $count, "a {$mode} unit has no milestone chain");
        }
    }

    public function test_editing_a_container_keeps_its_check_and_road_editing_is_untouched(): void
    {
        $job = $this->job('sea');
        $this->post("/jobs/{$job->id}/vehicles", ['vehicle_no' => 'CSQU3054383', 'weight_type' => 'KGS', 'status' => 'planned']);
        $container = $job->vehicles()->firstOrFail();

        $this->get("/vehicles/{$container->id}/edit")->assertOk()->assertSee('Seal number');
        $this->put("/vehicles/{$container->id}", ['vehicle_no' => 'CSQU3054380', 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasErrors('vehicle_no');
        $this->put("/vehicles/{$container->id}", ['vehicle_no' => 'CSQU3054383', 'seal_no' => 'S9', 'weight_type' => 'KGS', 'status' => 'loaded'])->assertSessionHasNoErrors();
        $this->assertSame('S9', $container->fresh()->seal_no);

        $road = $this->job('road');
        $this->post("/jobs/{$road->id}/vehicles", ['vehicle_no' => 'WB25M4715', 'weight_type' => 'KGS', 'status' => 'planned'])->assertSessionHasNoErrors();
    }

    public function test_the_customer_portal_speaks_of_containers_too(): void
    {
        $job = $this->job('sea');
        $customer = User::create([
            'name' => 'Portal', 'email' => 'sea@customer.test', 'password' => 'Portal#Pass2026', 'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'),
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false, 'customer_id' => $job->customer_id,
        ]);

        $this->actingAs($customer)->get("/portal/shipments/{$job->id}")->assertOk()->assertSee('No container has been placed');
    }
}
