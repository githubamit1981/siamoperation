<?php

namespace Tests\Feature;

use App\Models\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** Multi-leg jobs: a road leg for a sea import, linked to the sea job but billed and tracked as its own job. */
class JobLegsTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    public function test_a_road_leg_is_created_for_a_sea_import_copying_the_customer_and_cargo_with_its_own_number(): void
    {
        $sea = $this->makeJob('sea', 'import', ['gross_weight' => 18000, 'no_of_packages' => 300, 'item_details' => 'Machine parts', 'supplier_name' => 'ACME GmbH']);

        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road', 'leg_label' => '<b>Port</b> to factory'])->assertSessionHas('success');

        $leg = Job::where('parent_job_id', $sea->id)->firstOrFail();
        $this->assertNotSame($sea->job_no, $leg->job_no);
        $this->assertSame('road', $leg->operation_type);
        $this->assertSame('import', $leg->shipment_type);
        $this->assertSame('Port to factory', $leg->leg_label, 'markup stripped');
        $this->assertSame('draft', $leg->status);
        $this->assertSame($sea->customer_id, $leg->customer_id);
        $this->assertSame('Machine parts', $leg->item_details);
        $this->assertSame(300, $leg->no_of_packages);
        $this->assertEqualsWithDelta(18000.0, (float) $leg->gross_weight, 0.001);
        $this->assertNull($leg->hbl_awb_cn_no, 'shipment references stay with the sea job');
        $this->assertDatabaseHas('job_status_history', ['job_id' => $leg->id, 'to_status' => 'draft']);
    }

    public function test_the_parent_lists_its_legs_and_a_leg_links_back_and_to_its_siblings(): void
    {
        $sea = $this->makeJob('sea', 'import');
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road', 'leg_label' => 'Port to factory']);
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'rail', 'leg_label' => 'Port to ICD']);
        [$road, $rail] = Job::where('parent_job_id', $sea->id)->orderBy('id')->get()->all();
        $this->flushSession();

        $this->get("/jobs/{$sea->id}")->assertOk()->assertSee($road->job_no)->assertSee($rail->job_no)->assertSee('Port to factory')->assertSee('data-bs-target="#leg-modal"', false);
        $this->get("/jobs/{$road->id}")->assertOk()->assertSee('leg of')->assertSee($sea->job_no)->assertSee($rail->job_no)->assertDontSee('id="leg-modal"', false);
    }

    public function test_a_leg_cannot_have_a_leg_and_a_closed_job_takes_none(): void
    {
        $sea = $this->makeJob('sea', 'import');
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road']);
        $leg = Job::where('parent_job_id', $sea->id)->firstOrFail();

        $this->post("/jobs/{$leg->id}/legs", ['operation_type' => 'road'])->assertSessionHas('error');
        $this->assertSame(1, Job::whereNotNull('parent_job_id')->count());

        $closed = $this->makeJob('sea', 'import', ['status' => 'cancelled']);
        $this->post("/jobs/{$closed->id}/legs", ['operation_type' => 'road'])->assertSessionHas('error');
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'boat'])->assertSessionHasErrors('operation_type');
    }

    public function test_a_job_with_legs_cannot_be_deleted_until_they_are_gone(): void
    {
        $sea = $this->makeJob('sea', 'import');
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road']);
        $leg = Job::where('parent_job_id', $sea->id)->firstOrFail();

        $this->assertContains('1 linked leg job(s) (remove or delete the legs first)', $sea->deletionBlockers());
        $this->delete("/jobs/{$sea->id}")->assertSessionHas('error');
        $this->assertNotNull(Job::find($sea->id));

        $this->delete("/jobs/{$leg->id}")->assertSessionHas('success');
        $this->assertSame([], array_values(array_filter($sea->fresh()->deletionBlockers(), fn ($b) => str_contains($b, 'leg'))));
    }

    public function test_a_scoped_user_cannot_add_a_leg_in_a_mode_they_may_not_handle_or_to_a_job_they_cannot_see(): void
    {
        $sea = $this->makeJob('sea', 'import');
        $road = $this->makeJob('road', 'import');

        $seaUser = $this->userNamed('sea.admin@example.com');
        $this->actingAs($seaUser)->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road'])->assertSessionHasErrors('operation_type');
        $this->actingAs($seaUser)->post("/jobs/{$road->id}/legs", ['operation_type' => 'sea'])->assertNotFound();
        $this->actingAs($seaUser)->post("/jobs/{$sea->id}/legs", ['operation_type' => 'sea', 'leg_label' => 'Feeder'])->assertSessionHas('success');
    }

    public function test_a_user_who_cannot_see_the_parent_still_opens_the_leg_without_a_broken_link(): void
    {
        $sea = $this->makeJob('sea', 'import');
        $this->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road']);
        $leg = Job::where('parent_job_id', $sea->id)->firstOrFail();

        $this->actingAs($this->userNamed('road.admin@example.com'))->get("/jobs/{$leg->id}")->assertOk()->assertSee('a job you cannot see')->assertDontSee(route('jobs.show', $sea));
    }

    public function test_someone_without_the_right_to_create_jobs_sees_no_button_and_cannot_add_a_leg(): void
    {
        $sea = $this->makeJob('sea', 'import');
        $this->flushSession();
        $viewer = $this->userNamed('finance@example.com');
        $viewer->permissionOverrides()->attach(\App\Models\Permission::where('name', 'jobs.create')->value('id'), ['granted' => false]);
        $viewer = $viewer->fresh();
        $this->assertFalse($viewer->hasPermission('jobs.create'));

        $this->actingAs($viewer)->get("/jobs/{$sea->id}")->assertOk()->assertDontSee('data-bs-target="#leg-modal"', false);
        $this->actingAs($viewer)->post("/jobs/{$sea->id}/legs", ['operation_type' => 'road'])->assertForbidden();
        $this->assertDatabaseMissing('jobs', ['parent_job_id' => $sea->id]);
    }
}
