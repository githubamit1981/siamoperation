<?php

namespace Tests\Feature;

use App\Models\JobVehicle;
use App\Services\Jobs\MilestoneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A step nobody recorded on the way past is skipped, not pending. Otherwise a
 * delivered truck reports "next step: Vehicle Placement", on the customer's
 * Daily Status Report as well as on the job page.
 */
class MilestoneNextStepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function vehicle(): JobVehicle
    {
        return JobVehicle::with('milestones')->firstOrFail();
    }

    private function record(JobVehicle $vehicle, array $sequences): JobVehicle
    {
        foreach ($vehicle->milestones->whereIn('sequence', $sequences) as $milestone) {
            app(MilestoneService::class)->complete($milestone, now()->subDays(5)->toDateString());
        }

        return $vehicle->fresh('milestones');
    }

    public function test_a_truck_with_nothing_recorded_has_the_first_step_next(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->milestones()->update(['is_completed' => false, 'actual_date' => null]);
        $vehicle = $vehicle->fresh('milestones');

        $this->assertNull($vehicle->reachedSequence());
        $this->assertSame(1, $vehicle->nextMilestone()->sequence);
    }

    public function test_the_next_step_is_the_first_one_after_the_furthest_reached(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->milestones()->update(['is_completed' => false, 'actual_date' => null]);

        // Steps 2 and 3 recorded; step 1 was never entered.
        $vehicle = $this->record($vehicle->fresh('milestones'), [2, 3]);

        $this->assertSame(4, $vehicle->nextMilestone()->sequence);
    }

    public function test_a_step_before_the_furthest_one_is_skipped_not_pending(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->milestones()->update(['is_completed' => false, 'actual_date' => null]);
        $vehicle = $this->record($vehicle->fresh('milestones'), [2, 3]);

        $first = $vehicle->milestones->firstWhere('sequence', 1);
        $later = $vehicle->milestones->firstWhere('sequence', 5);

        $this->assertTrue($vehicle->isSkipped($first));
        $this->assertFalse($vehicle->isSkipped($later), 'a step ahead of the truck is still to come');
    }

    public function test_a_delivered_truck_has_no_next_step(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->milestones()->update(['is_completed' => false, 'actual_date' => null]);
        $all = $vehicle->fresh('milestones')->milestones->pluck('sequence')->all();

        // Everything but the first step recorded, ending at unloading.
        $vehicle = $this->record($vehicle->fresh('milestones'), array_slice($all, 1));

        $this->assertNull($vehicle->nextMilestone());
    }
}
