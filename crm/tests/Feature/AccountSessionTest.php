<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A session only lasts as long as the account behind it may sign in: deactivating the login or its company, or
 * changing its password elsewhere, ends it on the next click rather than at the next sign-in.
 */
class AccountSessionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Portal#Pass2026';

    private Customer $customer;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->customer = Job::whereHas('vehicles')->firstOrFail()->customer;
        $this->client = User::create([
            'name' => 'Client', 'email' => 'client@customer.test', 'password' => self::PASSWORD,
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => $this->customer->id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    public function test_a_login_deactivated_while_signed_in_is_signed_out_on_the_next_click(): void
    {
        $this->actingAs($this->client)->get(route('portal.home'))->assertOk();

        $this->client->update(['is_active' => false]);

        $this->get(route('portal.home'))->assertRedirect(route('customer.login'));
        $this->assertGuest();
    }

    public function test_deactivating_the_company_ends_its_logins_and_refuses_new_sign_ins(): void
    {
        $this->actingAs($this->client)->get(route('portal.home'))->assertOk();

        $this->customer->update(['is_active' => false]);
        // A real request loads the account afresh; in a test the signed-in object is reused, so reload it.
        $this->client->refresh();

        $this->get(route('portal.home'))->assertRedirect(route('customer.login'));
        $this->assertGuest();

        $this->post(route('customer.login.store'), ['email' => $this->client->email, 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Switched back on, the same login works again.
        $this->customer->update(['is_active' => true]);
        $this->post(route('customer.login.store'), ['email' => $this->client->email, 'password' => self::PASSWORD])->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($this->client);
    }

    public function test_a_deactivated_member_of_staff_is_signed_out_too(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();

        $admin->update(['is_active' => false]);

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_password_changed_elsewhere_ends_this_session(): void
    {
        $this->actingAs($this->client)->get(route('portal.home'))->assertOk();

        // Changed in another session, or reset by email or by an administrator.
        $this->client->forceFill(['password' => 'Changed#Pass2026'])->save();

        $this->get(route('portal.home'))->assertRedirect(route('customer.login'));
        $this->assertGuest();
    }

    public function test_the_session_that_changes_the_password_stays_signed_in(): void
    {
        $this->actingAs($this->client)->get(route('portal.home'))->assertOk();

        $this->put(route('password.update'), [
            'current_password' => self::PASSWORD, 'password' => 'Brand#New2026pass', 'password_confirmation' => 'Brand#New2026pass',
        ])->assertSessionHasNoErrors();

        $this->get(route('portal.home'))->assertOk();
        $this->assertAuthenticatedAs($this->client);
    }
}
