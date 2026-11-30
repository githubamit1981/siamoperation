<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\CountryState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeoCascadeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        $u = User::where('email', 'admin@example.com')->firstOrFail();
        $u->forceFill(['must_change_password' => false])->save();
        return $u;
    }

    public function test_the_state_geocode_is_cached_when_provided_and_state_matches_existing(): void
    {
        $india = Country::where('iso2', 'IN')->firstOrFail();
        $existing = CountryState::create(['country_id' => $india->id, 'name' => 'Legacy State', 'is_active' => true]);
        $this->assertNull($existing->code);

        $this->actingAs($this->admin())->post('/masters/vendors', [
            'code' => 'VEN-CACHE', 'name' => 'Cache Test',
            'country_id' => $india->id, 'country_state_id' => 'Legacy State', 'country_state_id_geocode' => '28',
        ])->assertRedirect();

        $this->assertSame('28', $existing->fresh()->code);
    }

    public function test_the_state_geocode_is_saved_for_a_newly_created_state(): void
    {
        $india = Country::where('iso2', 'IN')->firstOrFail();

        $this->actingAs($this->admin())->post('/masters/vendors', [
            'code' => 'VEN-NEWCODE', 'name' => 'New Code Test',
            'country_id' => $india->id, 'country_state_id' => 'Brand New GeoNames State', 'country_state_id_geocode' => '77',
        ])->assertRedirect();

        $this->assertDatabaseHas('country_states', [
            'country_id' => $india->id, 'name' => 'Brand New GeoNames State', 'code' => '77',
        ]);
    }

    public function test_an_existing_code_is_never_overwritten_by_a_later_save(): void
    {
        $india = Country::where('iso2', 'IN')->firstOrFail();
        $existing = CountryState::create(['country_id' => $india->id, 'name' => 'Coded State', 'code' => '01', 'is_active' => true]);

        $this->actingAs($this->admin())->post('/masters/vendors', [
            'code' => 'VEN-KEEP', 'name' => 'Keep Code Test',
            'country_id' => $india->id, 'country_state_id' => 'Coded State', 'country_state_id_geocode' => '99',
        ])->assertRedirect();

        $this->assertSame('01', $existing->fresh()->code);
    }

    public function test_the_edit_form_renders_the_states_own_geocode_in_the_hidden_field(): void
    {
        $india = Country::where('iso2', 'IN')->firstOrFail();
        $state = CountryState::create(['country_id' => $india->id, 'name' => 'Rendered State', 'code' => '55', 'is_active' => true]);
        $vendor = \App\Models\Vendor::create(['code' => 'VEN-RENDER', 'name' => 'Render Test', 'country_id' => $india->id, 'country_state_id' => $state->id, 'is_active' => true]);

        $response = $this->actingAs($this->admin())->get("/masters/vendors/{$vendor->id}/edit")->assertOk();
        $response->assertSee('name="country_state_id_geocode"', false);
        $response->assertSee('value="55"', false);
    }
}
