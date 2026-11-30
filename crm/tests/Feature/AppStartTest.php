<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The app's first screen: pick staff or customer sign-in. */
class AppStartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
    }

    public function test_guest_sees_both_sign_in_buttons(): void
    {
        $this->get(route('app.start'))->assertOk()
            ->assertSee('Company staff')->assertSee('Customer or transporter')
            ->assertSee(route('login'), false)->assertSee(route('customer.login'), false);
    }

    public function test_demo_link_is_hidden_until_enabled(): void
    {
        config(['app.staging_url' => 'https://staging.example.test']);

        $this->get(route('app.start'))->assertOk()->assertDontSee('Try the demo')->assertDontSee('staging.example.test');

        Setting::put('app.demo_link_enabled', true);
        $this->get(route('app.start'))->assertSee('Try the demo')->assertSee('https://staging.example.test', false);
    }

    public function test_signed_in_customer_is_redirected_home(): void
    {
        $customer = Job::whereHas('vehicles')->firstOrFail()->customer;
        $user = User::create([
            'name' => 'Client', 'email' => 'client@customer.test', 'password' => 'Portal#Pass2026',
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => $customer->id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);

        $this->actingAs($user)->get(route('app.start'))->assertRedirect(route('portal.home'));
    }
}
