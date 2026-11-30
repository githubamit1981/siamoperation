<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The cascading Country -> State -> City wiring renders on every register that opted into it. */
class GeoFormRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_all_four_registers_render_the_cascading_geo_inputs(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();

        foreach (['customers', 'vendors', 'consignees', 'billing-entities'] as $master) {
            $response = $this->actingAs($admin)->get("/masters/{$master}/create")->assertOk();
            $response->assertSee('data-geo="state"', false);
            $response->assertSee('data-geo="city"', false);
            $response->assertSee('data-geo-state-field="f-country_state_id"', false);
            $response->assertSee('name="country_state_id_geocode"', false);
            $response->assertSee('data-iso2=', false);
        }
    }
}
