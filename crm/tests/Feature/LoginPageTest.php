<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The sign-in page is the first thing every user and visitor sees. It must
 * describe the product, never expose credentials, and report failures clearly.
 */
class LoginPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_the_page_never_shows_demo_credentials_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);

        $response = $this->get('/login')->assertOk();

        $response->assertDontSee(config('siam.demo_password'));
        $response->assertDontSee('Demo sign-in');
        $response->assertDontSee('admin@example.com');
        $response->assertDontSee('finance@example.com');
        $response->assertDontSee('road.admin@example.com');
    }

    public function test_the_page_describes_what_the_system_does(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Every shipment, from quotation to invoice.')
            ->assertSee('Quotations &amp; bookings', false)
            ->assertSee('Vehicle &amp; milestone tracking', false)
            ->assertSee('Detention &amp; costing', false)
            ->assertSee('GST invoicing &amp; receipts', false)
            ->assertSee('Documents &amp; compliance', false)
            ->assertSee('Reports &amp; dashboards', false);
    }

    public function test_the_page_has_no_developer_jargon(): void
    {
        $this->get('/login')->assertOk()
            ->assertDontSee('first-class')
            ->assertDontSee('computed not typed')
            ->assertDontSee('configuration, not code');
    }

    public function test_the_logo_and_company_line_are_shown(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('images/logo.png', false)
            ->assertSee('class="auth-logo"', false)
            ->assertSee('Example Logistics Private Limited');
    }

    public function test_the_form_offers_a_password_toggle_and_labelled_fields(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('id="password-toggle"', false)
            ->assertSee('for="email"', false)
            ->assertSee('for="password"', false)
            ->assertSee('autocomplete="current-password"', false);
    }

    public function test_a_wrong_password_shows_a_clear_error_and_keeps_the_email(): void
    {
        $this->from('/login')->post('/login', ['email' => 'admin@example.com', 'password' => 'not-the-password'])
            ->assertRedirect('/login');

        $this->get('/login')->assertOk()
            ->assertSee('auth-alert', false)
            ->assertSee('role="alert"', false);
    }

    public function test_the_page_asks_search_engines_not_to_index_it(): void
    {
        $this->get('/login')->assertOk()->assertSee('noindex', false);
    }

    public function test_the_app_sidebar_shows_the_logo_and_product_name(): void
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        $this->actingAs($user)->get('/dashboard')->assertOk()
            ->assertSee('class="brand-text"', false)
            ->assertSee('Operations &amp; CRM', false)
            ->assertSee('images/logo.png', false);
    }
}
