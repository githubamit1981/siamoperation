<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MasterRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The master-data index is the front door to every reference list, so it has to
 * describe each master, show how healthy the data is, and respect permissions.
 */
class MastersIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    public function test_every_master_has_a_description_for_the_index(): void
    {
        foreach (MasterRegistry::all() as $key => $master) {
            $this->assertNotEmpty($master['description'] ?? null, "The '{$key}' master has no description.");
        }
    }

    public function test_the_index_lists_every_master_with_its_description_under_its_group(): void
    {
        $response = $this->actingAs($this->user('admin@example.com'))->get('/masters')->assertOk();

        foreach (MasterRegistry::all() as $key => $master) {
            $response->assertSee(route('masters.list', $key), false);
            $response->assertSee(e($master['description']), false);
        }

        foreach (array_keys(MasterRegistry::grouped()) as $group) {
            $response->assertSee($group);
        }
    }

    public function test_the_summary_strip_reports_the_data_health(): void
    {
        $response = $this->actingAs($this->user('admin@example.com'))->get('/masters')->assertOk();

        $response->assertSee('master-summary', false);
        $response->assertSee('Empty masters');
        $response->assertSee('Inactive records');
        // The seed leaves at least the agent list empty, and says so on that row.
        $response->assertSee('master-row__tag--empty', false);
    }

    public function test_a_user_who_can_create_sees_the_quick_add_buttons(): void
    {
        $this->actingAs($this->user('admin@example.com'))->get('/masters')
            ->assertOk()
            ->assertSee(route('masters.create', 'customers'), false);
    }

    public function test_a_view_only_user_sees_the_list_but_no_quick_add_buttons(): void
    {
        $this->actingAs($this->user('road.admin@example.com'))->get('/masters')
            ->assertOk()
            ->assertSee(route('masters.list', 'customers'), false)
            ->assertDontSee(route('masters.create', 'customers'), false);
    }

    public function test_the_index_has_a_search_box(): void
    {
        $this->actingAs($this->user('admin@example.com'))->get('/masters')
            ->assertOk()
            ->assertSee('id="master-search"', false);
    }
}
