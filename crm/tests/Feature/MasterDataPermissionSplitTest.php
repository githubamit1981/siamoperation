<?php

namespace Tests\Feature;

use App\Http\Controllers\MasterDataController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\MasterRegistry;
use App\Support\PermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master Data is no longer one switch for all 33 registers: a role is granted each of the seven groups
 * (MasterRegistry::PERMISSION_GROUPS) separately, so it can see Fleet without seeing Parties, for example.
 */
class MasterDataPermissionSplitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function roleLimitedTo(string $module, array $actions = ['view']): User
    {
        $role = Role::create(['name' => 'Fleet Only', 'slug' => 'fleet-only', 'is_system' => false, 'is_active' => true]);

        $ids = Permission::where('module', $module)->whereIn('action', $actions)->pluck('id');
        $role->permissions()->sync($ids);

        return User::create([
            'name' => 'Fleet Clerk', 'email' => 'fleet.clerk@example.com', 'role_id' => $role->id,
            'password' => bcrypt('irrelevant'), 'is_active' => true, 'must_change_password' => false,
            'password_changed_at' => now(), 'email_verified_at' => now(),
        ]);
    }

    public function test_the_permission_registry_grants_master_data_per_group_not_as_one_switch(): void
    {
        $modules = array_keys(PermissionRegistry::modules());

        $this->assertNotContains('masters', $modules, 'The old blanket "masters" module should be gone.');

        foreach (MasterRegistry::PERMISSION_GROUPS as $module) {
            $this->assertContains($module, $modules, "{$module} should be its own permission module.");
        }
    }

    public function test_every_master_belongs_to_one_of_the_seven_permission_groups(): void
    {
        foreach (MasterRegistry::all() as $key => $master) {
            $this->assertContains(
                $master['permission'],
                array_values(MasterRegistry::PERMISSION_GROUPS),
                "The '{$key}' master's group ('{$master['group']}') has no matching permission module."
            );
        }
    }

    public function test_a_role_with_only_fleet_view_sees_fleet_but_not_parties(): void
    {
        $user = $this->roleLimitedTo('masters_fleet', ['view']);

        $response = $this->actingAs($user)->get('/masters')->assertOk();
        $response->assertSee('Fleet');
        $response->assertDontSee('Parties');

        $this->actingAs($user)->get('/masters/vehicles')->assertOk();
        $this->actingAs($user)->get('/masters/customers')->assertForbidden();
    }

    public function test_a_role_with_only_fleet_edit_cannot_edit_a_parties_record(): void
    {
        $user = $this->roleLimitedTo('masters_fleet', ['view', 'create', 'edit', 'delete']);

        $this->actingAs($user)->get('/masters/vehicles/create')->assertOk();
        $this->actingAs($user)->get('/masters/customers/create')->assertForbidden();
    }

    public function test_a_user_with_no_master_permissions_at_all_is_forbidden_the_index(): void
    {
        $user = $this->roleLimitedTo('masters_fleet', []);

        $this->actingAs($user)->get('/masters')->assertForbidden();
    }

    public function test_the_sidebar_shows_master_data_for_a_role_with_just_one_group(): void
    {
        $user = $this->roleLimitedTo('masters_fleet', ['view']);

        $this->actingAs($user)->get('/masters/vehicles')
            ->assertOk()
            ->assertSee('Global Master Data');
    }

    public function test_admin_and_operation_keep_working_as_before_the_split(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        foreach (MasterRegistry::PERMISSION_GROUPS as $module) {
            $this->assertTrue($admin->hasPermission("{$module}.delete"));
        }

        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();
        foreach (MasterRegistry::PERMISSION_GROUPS as $module) {
            $this->assertTrue($operation->hasPermission("{$module}.view"));
            $this->assertFalse($operation->hasPermission("{$module}.edit"));
        }
    }

    public function test_anymasterpermission_is_true_only_when_at_least_one_group_grants_the_action(): void
    {
        $user = $this->roleLimitedTo('masters_fleet', ['view', 'create']);

        $this->assertTrue(MasterDataController::anyMasterPermission($user, 'create'));
        $this->assertFalse(MasterDataController::anyMasterPermission($user, 'delete'));
    }
}
