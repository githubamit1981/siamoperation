<?php

namespace Tests\Feature;

use App\Support\DashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesJobs;
use Tests\TestCase;

/** The dashboard's "Jobs by type": one card per mode, with its own figures. */
class DashboardByTypeTest extends TestCase
{
    use MakesJobs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signInAsAdmin();
    }

    public function test_each_mode_gets_its_own_card_with_directions_stages_and_checks(): void
    {
        $this->makeJob('sea', 'export', ['si_cut_off_on' => now()->addDay(), 'etd' => now()->addDays(3)]);
        $this->makeJob('sea', 'import', ['eta' => now()->subDays(2), 'status' => 'in_transit', 'bl_status' => 'issued']);
        $this->makeJob('air', 'export');

        $cards = collect((new DashboardData(auth()->user()))->byType())->keyBy('mode');

        $sea = $cards['sea'];
        $this->assertSame(2, $sea['open']);
        $this->assertSame(['Export' => 1, 'Import' => 1], collect($sea['directions'])->pluck('count', 'label')->all());
        $checks = collect($sea['checks'])->pluck('count', 'label');
        $this->assertSame(1, $checks['Running late (past ETA)']);
        $this->assertSame(1, $checks['Leaving in the next 7 days']);
        $this->assertSame(1, $checks['Cut-off due or missed (SI, VGM, gate)']);
        $this->assertSame(1, $checks['B/L issued, not released yet']);

        // Sea-only checks stay off the other modes.
        $this->assertSame(1, $cards['air']['open']);
        $this->assertFalse(collect($cards['air']['checks'])->pluck('label')->contains('B/L issued, not released yet'));
        $this->assertContains('Consignments on the move', collect($cards['air']['checks'])->pluck('label'));

        $this->get('/dashboard?refresh=1')->assertOk()->assertSee('Jobs by type')->assertSee('By Sea')->assertSee('By Air');
    }

    public function test_a_user_scoped_to_one_mode_sees_only_that_card(): void
    {
        $this->makeJob('sea', 'export');
        $this->makeJob('air', 'export');

        $user = \App\Models\User::factory()->create(['role_id' => \App\Models\Role::where('slug', 'operation')->value('id')]);
        $user->forceFill(['must_change_password' => false])->save();
        $user->operationTypes()->create(['operation_type' => 'sea']);
        $user->load('operationTypes');

        $modes = collect((new DashboardData($user))->byType())->pluck('mode')->all();
        $this->assertNotContains('air', $modes);
    }
}
