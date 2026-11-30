<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Inside the phone app, pages get an app top bar and bottom tabs; a normal browser sees none of it. */
class AppLookTest extends TestCase
{
    use RefreshDatabase;

    private const APP_UA = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Mobile Safari/537.36 SiamApp/0.1.1 (android)';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function inApp(): static
    {
        return $this->withHeader('User-Agent', self::APP_UA);
    }

    /** The HTML between an opening marker and the closing tag that ends that element's block. */
    private function slice(string $html, string $from, string $to): string
    {
        $start = strpos($html, $from);
        $this->assertNotFalse($start, "'{$from}' not found");

        return substr($html, $start, strpos($html, $to, $start) - $start);
    }

    public function test_browser_staff_page_has_no_app_bars(): void
    {
        $this->actingAs($this->admin())->get(route('jobs.index'))->assertOk()
            ->assertDontSee('data-app-topbar', false)
            ->assertDontSee('data-app-tabbar', false);
    }

    public function test_app_staff_inner_page_has_back_title_and_tabs(): void
    {
        $html = $this->actingAs($this->admin())->inApp()->get(route('jobs.index'))->assertOk()
            ->assertSee('data-app-topbar', false)
            ->assertSee('data-app-back', false)
            ->assertSee('data-home="' . route('dashboard') . '"', false)
            ->assertSee('data-app-tabbar="staff"', false)
            ->assertSee('data-app-more', false)
            ->getContent();

        $tabs = $this->slice($html, 'data-app-tabbar', '</nav>');
        $this->assertStringContainsString(route('dashboard'), $tabs);
        $this->assertStringContainsString(route('jobs.index'), $tabs);
        $this->assertStringContainsString(route('vehicles.board'), $tabs);
    }

    public function test_app_staff_home_has_logo_not_back(): void
    {
        $this->actingAs($this->admin())->inApp()->get(route('dashboard'))->assertOk()
            ->assertSee('images/siam-mark.svg', false)
            ->assertDontSee('data-app-back', false);
    }

    public function test_app_tabs_respect_permissions(): void
    {
        $role = Role::create(['name' => 'Dashboard only', 'slug' => 'dashboard-only', 'is_active' => true]);
        $role->permissions()->attach(Permission::where('name', 'dashboard.view')->value('id'));
        $user = User::create([
            'name' => 'Viewer', 'email' => 'viewer@example.test', 'password' => 'Viewer#Pass2026', 'role_id' => $role->id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);

        $html = $this->actingAs($user)->inApp()->get(route('dashboard'))->assertOk()->getContent();
        $tabs = $this->slice($html, 'data-app-tabbar', '</nav>');

        $this->assertStringContainsString(route('dashboard'), $tabs);
        $this->assertStringNotContainsString(route('jobs.index'), $tabs);
        $this->assertStringNotContainsString(route('vehicles.board'), $tabs);
    }

    private function portalUser(string $slug): User
    {
        $customerId = $slug === Role::CUSTOMER ? \App\Models\Job::whereHas('vehicles')->firstOrFail()->customer_id : null;
        $vendorId = $slug === Role::TRANSPORTER ? \App\Models\Vendor::query()->firstOrFail()->id : null;

        return User::create([
            'name' => 'Portal ' . $slug, 'email' => $slug . '@portal.test', 'password' => 'Portal#Pass2026',
            'role_id' => Role::where('slug', $slug)->value('id'), 'customer_id' => $customerId, 'vendor_id' => $vendorId,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    public function test_browser_portal_has_no_app_bars(): void
    {
        $this->actingAs($this->portalUser(Role::CUSTOMER))->get(route('portal.home'))->assertOk()
            ->assertDontSee('data-app-topbar', false)
            ->assertDontSee('data-app-tabbar', false);
    }

    public function test_app_customer_reaches_every_menu_item(): void
    {
        $response = $this->actingAs($this->portalUser(Role::CUSTOMER))->inApp()->get(route('portal.jobs'))->assertOk()
            ->assertSee('data-app-tabbar="customer"', false)
            ->assertSee('data-app-back', false);

        foreach (['portal.home', 'portal.jobs', 'portal.requests', 'portal.invoices', 'portal.track', 'portal.quotations',
            'portal.queries', 'portal.statement', 'portal.reports', 'portal.notifications', 'profile.edit'] as $name) {
            $response->assertSee('href="' . route($name) . '"', false);
        }
        $response->assertSee('action="' . route('logout') . '"', false);
    }

    public function test_app_transporter_tabs(): void
    {
        $this->actingAs($this->portalUser(Role::TRANSPORTER))->inApp()->get(route('portal.home'))->assertOk()
            ->assertSee('data-app-tabbar="transporter"', false)
            ->assertSee('href="' . route('portal.trips') . '"', false)
            ->assertSee('href="' . route('portal.bills') . '"', false)
            ->assertSee('href="' . route('profile.edit') . '"', false)
            ->assertSee(route('logout'), false)
            ->assertDontSee('href="' . route('portal.invoices') . '"', false);
    }

    public function test_app_sign_in_pages_offer_switching_type(): void
    {
        $switch = route('app.start', ['change' => 1]);

        foreach (['login', 'customer.login'] as $page) {
            $this->inApp()->get(route($page))->assertOk()
                ->assertSee('Change sign-in type')->assertSee('href="' . $switch . '"', false);
            $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/133.0')->get(route($page))->assertOk()
                ->assertDontSee('Change sign-in type');
        }
    }

    public function test_staff_sign_in_offers_the_android_app_in_a_browser_only(): void
    {
        $apk = asset('images/siam-logistics-0.1.5-test.apk');

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/133.0 Mobile')->get(route('login'))->assertOk()
            ->assertSee('Download the Android app')->assertSee('href="' . $apk . '"', false);
        $this->inApp()->get(route('login'))->assertOk()
            ->assertDontSee('Download the Android app');
    }

    public function test_start_page_has_no_change_saved_choice(): void
    {
        $this->inApp()->get(route('app.start'))->assertOk()->assertDontSee('Change saved choice');
    }

    public function test_app_sidebar_has_account_links(): void
    {
        $html = $this->actingAs($this->admin())->inApp()->get(route('dashboard'))->assertOk()->getContent();
        $sidebar = $this->slice($html, 'class="app-sidebar"', '</aside>');

        $this->assertStringContainsString(route('profile.edit'), $sidebar);
        $this->assertStringContainsString(route('password.change'), $sidebar);
        $this->assertStringContainsString(route('logout'), $sidebar);
    }
}
