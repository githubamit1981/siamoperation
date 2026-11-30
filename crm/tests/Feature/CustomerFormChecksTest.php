<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The customer master form: impossible credit days are refused with a message, and MSME category may be left blank. */
class CustomerFormChecksTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_credit_days_beyond_a_year_are_refused_with_a_message_not_a_server_error(): void
    {
        // As happened on the live site: credit limit and credit days typed the wrong way round.
        $this->actingAs($this->admin())
            ->post('/masters/customers', ['name' => 'Swapped Fields Ltd', 'sanction_status' => 'clear', 'credit_limit' => 30, 'credit_days' => 20000000])
            ->assertSessionHasErrors('credit_days');

        $this->assertDatabaseMissing('customers', ['name' => 'Swapped Fields Ltd']);
    }

    public function test_a_year_of_credit_days_is_accepted(): void
    {
        $this->actingAs($this->admin())
            ->post('/masters/customers', ['name' => 'Long Credit Ltd', 'sanction_status' => 'clear', 'credit_limit' => 2000000, 'credit_days' => 365])
            ->assertSessionHasNoErrors();

        $this->assertSame(365, (int) Customer::where('name', 'Long Credit Ltd')->value('credit_days'));
    }

    public function test_msme_category_starts_blank_and_can_be_left_blank(): void
    {
        $this->actingAs($this->admin())->get('/masters/customers/create')->assertOk()
            ->assertSee('<option value="" selected>Select category</option>', false);

        $this->actingAs($this->admin())
            ->post('/masters/customers', ['name' => 'No Udyam Ltd', 'sanction_status' => 'clear', 'msme_category' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull(Customer::where('name', 'No Udyam Ltd')->value('msme_category'));
    }
}
