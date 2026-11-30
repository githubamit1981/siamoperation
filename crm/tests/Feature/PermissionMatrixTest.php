<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\LrRegister;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\MasterRegistry;
use App\Support\PermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The role screen's boxes do what they say: a ticked box allows the action, a cleared one blocks it on the server
 * (not only by hiding the button), and every box listed controls something.
 */
class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /** A user on a fresh role holding exactly these boxes. */
    private function userWith(array $permissions, bool $roleActive = true): User
    {
        $role = Role::create(['name' => 'Limited ' . uniqid(), 'slug' => 'limited-' . uniqid(), 'is_system' => false, 'is_active' => $roleActive]);
        $role->permissions()->sync(Permission::whereIn('name', $permissions)->pluck('id'));

        return User::create([
            'name' => 'Limited User', 'email' => uniqid('limited') . '@siamglobal.in', 'role_id' => $role->id,
            'password' => bcrypt('irrelevant'), 'is_active' => true, 'must_change_password' => false,
            'password_changed_at' => now(), 'email_verified_at' => now(),
        ]);
    }

    public function test_every_box_on_the_role_screen_is_checked_somewhere_in_the_code(): void
    {
        $source = '';
        foreach (['app', 'routes', 'resources/views'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && ! str_ends_with($file->getPathname(), 'PermissionRegistry.php')) {
                    $source .= file_get_contents($file->getPathname());
                }
            }
        }

        // Master Data groups are checked by name built at run time ($config['permission'] . '.edit' and so on).
        $dynamicModules = array_values(MasterRegistry::PERMISSION_GROUPS);

        $unchecked = collect(PermissionRegistry::all())
            ->reject(fn ($p) => in_array($p['module'], $dynamicModules, true) && $p['action'] !== PermissionRegistry::EXPORT)
            ->reject(fn ($p) => str_contains($source, "'{$p['name']}'"))
            ->pluck('name')->all();

        $this->assertSame([], $unchecked, 'These boxes are on the role screen but nothing checks them: ' . implode(', ', $unchecked));
    }

    public function test_saving_a_new_lr_needs_create_not_just_view(): void
    {
        $viewer = $this->userWith(['lr.view']);

        $this->actingAs($viewer)->post('/lr/document', ['lr_date' => now()->toDateString()])->assertForbidden();
    }

    public function test_cancelling_an_lr_needs_finalise_not_edit(): void
    {
        $lr = LrRegister::where('status', '!=', 'cancelled')->where('status', '!=', 'used')->first()
            ?? LrRegister::create(['lr_no' => 'PMT-1', 'lr_date' => now()->toDateString(), 'status' => 'issued']);

        $this->actingAs($this->userWith(['lr.view', 'lr.edit']))
            ->patch("/lr/{$lr->id}/cancel", ['remarks' => 'Wrong stationery'])
            ->assertForbidden();
        $this->assertNotSame('cancelled', $lr->fresh()->status);

        $this->actingAs($this->userWith(['lr.view', 'lr.finalise']))
            ->patch("/lr/{$lr->id}/cancel", ['remarks' => 'Wrong stationery'])
            ->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $lr->fresh()->status);
    }

    /** @return array<string, array{0:string, 1:array<int,string>, 2:string}> */
    public static function downloads(): array
    {
        return [
            'jobs' => ['/jobs?export=xlsx', ['jobs.view'], 'jobs.export'],
            'invoices' => ['/invoices?export=xlsx', ['invoices.view', 'cost_sheets.view'], 'invoices.export'],
            'expenses' => ['/expenses?export=xlsx', ['expenses.view'], 'expenses.export'],
            'vendor bills' => ['/vendor-bills?export=xlsx', ['vendor_bills.view'], 'vendor_bills.export'],
            'receipts' => ['/receipts?export=xlsx', ['receipts.view'], 'receipts.export'],
            'export realisation' => ['/export-realisation?csv=1', ['export_realisation.view'], 'export_realisation.export'],
            'accounts export' => ['/reports/accounts-export?export=xlsx', ['reports.view', 'invoices.view', 'vendor_bills.view'], 'reports.export'],
            'tds receivable' => ['/reports/tds-receivable?export=xlsx', ['reports.view'], 'reports.export'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('downloads')]
    public function test_a_download_needs_the_export_box(string $url, array $view, string $export): void
    {
        $this->actingAs($this->userWith($view))->get($url)->assertForbidden();

        $file = $this->actingAs($this->userWith([...$view, $export]))->get($url)->assertOk()->assertDownload()->streamedContent();
        $this->assertNotSame('', $file, 'The download came back empty.');
    }

    public function test_the_agent_ledger_csv_needs_the_export_box(): void
    {
        $agent = Agent::create(['code' => 'PMT-AG', 'name' => 'Matrix Agent', 'is_active' => true]);

        $this->actingAs($this->userWith(['agent_ledger.view']))->get("/agent-ledger/{$agent->id}?csv=1")->assertForbidden();
        $this->actingAs($this->userWith(['agent_ledger.view', 'agent_ledger.export']))->get("/agent-ledger/{$agent->id}?csv=1")->assertOk()->assertDownload();
    }

    public function test_the_excel_button_shows_only_with_export(): void
    {
        $this->actingAs($this->userWith(['receipts.view']))->get('/receipts')->assertOk()->assertDontSee('export=xlsx', false);
        $this->actingAs($this->userWith(['receipts.view', 'receipts.export']))->get('/receipts')->assertOk()->assertSee('export=xlsx', false);
    }

    public function test_a_switched_off_role_grants_nothing(): void
    {
        $user = $this->userWith(['jobs.view'], roleActive: false);

        $this->assertFalse($user->hasPermission('jobs.view'));
        $this->actingAs($user)->get('/jobs')->assertForbidden();
    }

    public function test_saving_the_admin_role_keeps_every_permission(): void
    {
        $admin = User::whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN))->firstOrFail();
        $role = $admin->role;

        // The boxes are locked on screen, so nothing is posted for them.
        $this->actingAs($admin)->put("/roles/{$role->id}", ['name' => $role->name])->assertSessionHasNoErrors();

        $this->assertSame(Permission::count(), $role->permissions()->count());
        $this->actingAs($admin)->get("/roles/{$role->id}/edit")->assertSee('Admin always has full access.');
    }

    public function test_the_user_page_says_where_the_access_comes_from(): void
    {
        $admin = User::whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN))->firstOrFail();
        $user = $this->userWith(['jobs.view']);
        $user->permissionOverrides()->attach(Permission::where('name', 'jobs.create')->value('id'), ['granted' => true]);

        $this->actingAs($admin)->get("/users/{$user->id}/edit")
            ->assertOk()
            ->assertSee('What this user can do')
            ->assertSee('+ added')
            ->assertSee('Create Jobs / Bookings');
    }
}
