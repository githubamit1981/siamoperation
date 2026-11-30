<?php

namespace Tests\Feature;

use App\Models\MasterShipment;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** Master (MBL / MAWB) shipments and the house jobs that travel under them. */
class MasterShipmentTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    private function master(array $extra = []): MasterShipment
    {
        $this->post('/master-shipments', $extra + ['master_no' => 'MAEU123456', 'mode' => 'sea', 'status' => 'open', 'vessel_name' => 'MSC ANNA', 'voyage_no' => '044W'])->assertSessionHasNoErrors();

        return MasterShipment::latest('id')->firstOrFail();
    }

    public function test_a_master_is_created_with_its_details_and_the_number_is_unique_within_a_mode(): void
    {
        $master = $this->master(['etd' => '2026-10-01', 'eta' => '2026-10-20', 'remarks' => '<b>LCL</b> box']);

        $this->assertSame('MAEU123456', $master->master_no);
        $this->assertSame('LCL box', $master->remarks, 'markup stripped');

        $this->post('/master-shipments', ['master_no' => 'MAEU123456', 'mode' => 'sea', 'status' => 'open'])->assertSessionHasErrors('master_no');
        $this->post('/master-shipments', ['master_no' => 'MAEU123456', 'mode' => 'air', 'status' => 'open'])->assertSessionHasNoErrors();
        $this->post('/master-shipments', ['master_no' => 'X1', 'mode' => 'sea', 'status' => 'open', 'etd' => '2026-10-10', 'eta' => '2026-10-01'])->assertSessionHasErrors('eta');
    }

    public function test_the_carrier_chosen_from_vendors_names_the_carrier_on_the_documents(): void
    {
        $line = Vendor::create(['code' => 'MSC1', 'name' => 'MSC Mediterranean', 'is_active' => true]);
        $master = $this->master(['carrier_id' => $line->id]);

        $this->assertSame('MSC Mediterranean', $master->carrier_name);
    }

    public function test_house_jobs_are_attached_taken_off_and_only_in_the_same_mode_and_once(): void
    {
        $master = $this->master();
        $a = $this->makeJob('sea');
        $b = $this->makeJob('sea');
        $air = $this->makeJob('air');

        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $a->id])->assertSessionHas('success');
        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $a->id])->assertSessionHas('error');
        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $air->id])->assertSessionHas('error');

        $other = $this->master(['master_no' => 'OTHER1']);
        $this->post("/master-shipments/{$other->id}/jobs", ['job_id' => $a->id])->assertSessionHas('error');

        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $b->id])->assertSessionHas('success');
        $this->assertSame(2, $master->jobs()->count());

        $this->delete("/master-shipments/{$master->id}/jobs/{$a->id}")->assertSessionHas('success');
        $this->assertNull($a->fresh()->master_shipment_id);
        $this->post("/master-shipments/{$other->id}/jobs", ['job_id' => $a->id])->assertSessionHas('success');
    }

    public function test_master_details_flow_down_to_the_house_jobs_and_a_blank_never_wipes_a_job(): void
    {
        $master = $this->master(['carrier_name' => 'MSC', 'etd' => '2026-10-01', 'eta' => '2026-10-20', 'cut_off_on' => '2026-09-28']);
        $job = $this->makeJob('sea', 'export', ['vessel_name' => 'OLD NAME', 'remarks' => 'keep']);

        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $job->id])->assertSessionHas('success');
        $job = $job->fresh();
        $this->assertSame('MAEU123456', $job->mawb_no);
        $this->assertSame('MSC ANNA', $job->vessel_name);
        $this->assertSame('044W', $job->voyage_no);
        $this->assertSame('2026-10-20', $job->eta->toDateString());

        $this->patch("/master-shipments/{$master->id}", ['master_no' => 'MAEU123456', 'mode' => 'sea', 'status' => 'departed', 'vessel_name' => 'MSC BELLA', 'eta' => '2026-10-25'])
            ->assertSessionHas('success');
        $job = $job->fresh();
        $this->assertSame('MSC BELLA', $job->vessel_name, 'a changed vessel reaches the house job');
        $this->assertSame('2026-10-25', $job->eta->toDateString());
        $this->assertSame('keep', $job->remarks);
    }

    public function test_the_master_shows_house_totals(): void
    {
        $master = $this->master();
        $a = $this->makeJob('sea', 'export', ['gross_weight' => 1200.5, 'volume' => 8.25, 'no_of_packages' => 40]);
        $b = $this->makeJob('sea', 'export', ['gross_weight' => 799.5, 'volume' => 1.75, 'no_of_packages' => 10]);
        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $a->id]);
        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $b->id]);

        $totals = $this->get("/master-shipments/{$master->id}")->assertOk()->assertSee($a->job_no)->assertSee($b->job_no)->viewData('totals');
        $this->assertSame(2, $totals['houses']);
        $this->assertSame(50, $totals['packages']);
        $this->assertEqualsWithDelta(2000.0, $totals['weight'], 0.001);
        $this->assertEqualsWithDelta(10.0, $totals['volume'], 0.001);
    }

    public function test_the_job_page_and_the_bl_draft_show_the_master(): void
    {
        $master = $this->master();
        $job = $this->makeJob('sea');
        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $job->id]);

        $this->get("/jobs/{$job->id}")->assertOk()->assertSee('House shipment under master')->assertSee('MAEU123456');
        $this->get("/jobs/{$job->id}/print/bl-draft")->assertOk()->assertSee('Master bill of lading no')->assertSee('MAEU123456');
    }

    public function test_a_master_with_houses_cannot_be_deleted_or_change_mode_and_an_empty_one_can_be_deleted(): void
    {
        $master = $this->master();
        $job = $this->makeJob('sea');
        $this->post("/master-shipments/{$master->id}/jobs", ['job_id' => $job->id]);

        $this->delete("/master-shipments/{$master->id}")->assertSessionHas('error');
        $this->assertNotNull(MasterShipment::find($master->id));
        $this->patch("/master-shipments/{$master->id}", ['master_no' => 'MAEU123456', 'mode' => 'air', 'status' => 'open'])->assertStatus(422);

        $this->delete("/master-shipments/{$master->id}/jobs/{$job->id}");
        $this->delete("/master-shipments/{$master->id}")->assertSessionHas('success');
        $this->assertNull(MasterShipment::find($master->id));
    }

    public function test_the_list_filters_and_a_scoped_user_sees_only_their_modes(): void
    {
        $sea = $this->master();
        $air = $this->master(['master_no' => 'AIR-176-1', 'mode' => 'air']);

        $this->get('/master-shipments')->assertOk()->assertSee('MAEU123456')->assertSee('AIR-176-1');
        $this->get('/master-shipments?mode=air')->assertOk()->assertDontSee('MAEU123456')->assertSee('AIR-176-1');

        $road = $this->userNamed('road.admin@example.com');
        $this->actingAs($road)->get('/master-shipments')->assertOk()->assertDontSee('MAEU123456')->assertDontSee('AIR-176-1');
        $this->actingAs($road)->get("/master-shipments/{$sea->id}")->assertNotFound();
        $this->actingAs($road)->post('/master-shipments', ['master_no' => 'R1', 'mode' => 'sea', 'status' => 'open'])->assertSessionHasErrors('mode');

        $seaUser = $this->userNamed('sea.admin@example.com');
        $this->actingAs($seaUser)->get("/master-shipments/{$sea->id}")->assertOk();
        $this->actingAs($seaUser)->get("/master-shipments/{$air->id}")->assertNotFound();
    }

    public function test_changes_are_audited(): void
    {
        $master = $this->master();
        $this->assertDatabaseHas('activity_logs', ['auditable_type' => MasterShipment::class, 'auditable_id' => $master->id]);
    }
}
