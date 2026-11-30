<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * State (by Country) and City (by State) suggestions from GeoNames - never a hard dependency, always
 * degrades to a plain, freely-typed box. With no query typed yet, both return the whole list for their
 * parent, so the box behaves like a real dropdown as soon as its parent is chosen.
 */
class GeoLookupTest extends TestCase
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

    public function test_without_a_geonames_username_configured_both_endpoints_return_an_empty_list(): void
    {
        config(['services.geonames.username' => null]);
        $admin = $this->admin();

        $this->actingAs($admin)->getJson('/geo/states?country=IN&q=West')->assertOk()->assertExactJson([]);
        $this->actingAs($admin)->getJson('/geo/cities?country=IN&q=Kolk')->assertOk()->assertExactJson([]);
    }

    public function test_a_country_that_is_not_a_two_letter_code_is_refused(): void
    {
        config(['services.geonames.username' => 'demo']);
        $admin = $this->admin();

        $this->actingAs($admin)->getJson('/geo/states?country=India&q=West')->assertStatus(422);
    }

    public function test_with_no_query_the_whole_list_for_the_country_is_offered_like_a_dropdown(): void
    {
        config(['services.geonames.username' => 'demo']);
        Http::fake(['secure.geonames.org/*' => Http::response([
            'geonames' => [['name' => 'Assam', 'adminCode1' => '01'], ['name' => 'Bihar', 'adminCode1' => '34']],
        ], 200)]);

        $response = $this->actingAs($this->admin())->getJson('/geo/states?country=IN')->assertOk();
        $response->assertJson([['name' => 'Assam', 'code' => '01'], ['name' => 'Bihar', 'code' => '34']]);

        Http::assertSent(fn ($request) => ! isset($request['name_startsWith']) && $request['country'] === 'IN');
    }

    public function test_a_successful_states_response_returns_name_and_geonames_code_deduplicated(): void
    {
        config(['services.geonames.username' => 'demo']);
        Http::fake([
            'secure.geonames.org/*' => Http::response([
                'geonames' => [
                    ['name' => 'West Bengal', 'adminCode1' => '28'],
                    ['name' => 'West Bengal', 'adminCode1' => '28'],
                    ['name' => 'Western Province', 'adminCode1' => '99'],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin())->getJson('/geo/states?country=IN&q=West')->assertOk();
        $response->assertJson([['name' => 'West Bengal', 'code' => '28'], ['name' => 'Western Province', 'code' => '99']]);

        Http::assertSent(fn ($request) => str_contains((string) $request->url(), 'secure.geonames.org/searchJSON')
            && $request['country'] === 'IN' && $request['name_startsWith'] === 'West' && $request['username'] === 'demo');
    }

    public function test_a_city_search_scoped_to_a_state_passes_its_geonames_code_through(): void
    {
        config(['services.geonames.username' => 'demo']);
        Http::fake(['secure.geonames.org/*' => Http::response(['geonames' => [['name' => 'Kolkata']]], 200)]);

        $this->actingAs($this->admin())->getJson('/geo/cities?country=IN&state=28&q=Kolk')->assertOk()
            ->assertJson(['Kolkata']);

        Http::assertSent(fn ($request) => $request['adminCode1'] === '28' && $request['country'] === 'IN');
    }

    public function test_a_city_search_with_no_state_yet_is_not_scoped_to_one(): void
    {
        config(['services.geonames.username' => 'demo']);
        Http::fake(['secure.geonames.org/*' => Http::response(['geonames' => []], 200)]);

        $this->actingAs($this->admin())->getJson('/geo/cities?country=IN&q=Kolk')->assertOk();

        Http::assertSent(fn ($request) => ! isset($request['adminCode1']));
    }

    public function test_a_failed_geonames_response_returns_an_empty_list_instead_of_an_error(): void
    {
        config(['services.geonames.username' => 'demo']);
        Http::fake(['secure.geonames.org/*' => Http::response([], 500)]);

        $this->actingAs($this->admin())->getJson('/geo/cities?country=IN&q=Kolk')->assertOk()->assertExactJson([]);
    }

    public function test_a_slow_geonames_service_does_not_hang_the_request(): void
    {
        config(['services.geonames.username' => 'demo']);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'));

        $this->actingAs($this->admin())->getJson('/geo/states?country=IN&q=West')->assertOk()->assertExactJson([]);
    }

    public function test_guests_cannot_use_the_lookup(): void
    {
        $this->getJson('/geo/states?country=IN&q=West')->assertUnauthorized();
    }
}
