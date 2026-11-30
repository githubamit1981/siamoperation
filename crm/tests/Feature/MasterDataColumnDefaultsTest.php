<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A "nullable" field on a master-data form is only nullable there - several underlying columns are NOT
 * NULL with their own default (a credit limit defaults to 0, not to no value at all). Leaving one of those
 * blank must save with the column's real default, not fail with "column cannot be null" at the database.
 */
class MasterDataColumnDefaultsTest extends TestCase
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

    public function test_a_customer_can_be_created_with_credit_limit_and_credit_days_left_blank(): void
    {
        // Reproduces the exact report: a real browser still submits the number inputs, empty, rather than
        // omitting them - which is what actually tripped "credit_limit cannot be null" before this fix.
        $this->actingAs($this->admin())->post('/masters/customers', [
            'name' => 'Amit', 'address' => 'ressa', 'city' => 'Lucknow', 'pincode' => '5234778',
            'sanction_status' => 'clear', 'credit_limit' => '', 'credit_days' => '',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('customers', ['name' => 'Amit', 'credit_limit' => 0, 'credit_days' => 0]);
    }

    public function test_a_vendor_can_be_created_with_tds_percent_and_payment_terms_left_blank(): void
    {
        $this->actingAs($this->admin())->post('/masters/vendors', ['name' => 'A Vendor', 'tds_percent' => '', 'payment_terms_days' => ''])
            ->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('vendors', ['name' => 'A Vendor', 'tds_percent' => 0, 'payment_terms_days' => 0]);
    }

    public function test_an_hsn_code_can_be_created_with_every_tax_percent_left_blank(): void
    {
        $this->actingAs($this->admin())->post('/masters/hsn-sac', [
            'code' => '999999', 'type' => 'hsn', 'description' => 'Test',
            'cgst_percent' => '', 'sgst_percent' => '', 'igst_percent' => '', 'rcm_percent' => '',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('hsn_sac_codes', ['code' => '999999', 'cgst_percent' => 0, 'sgst_percent' => 0, 'igst_percent' => 0]);
    }

    public function test_clearing_a_previously_set_credit_limit_on_edit_resets_it_to_the_columns_default(): void
    {
        $customer = Customer::create(['code' => 'SLPLC001', 'name' => 'Has A Limit', 'credit_limit' => 500, 'sanction_status' => 'clear', 'is_active' => true]);

        // A real browser still submits the number input, empty, rather than omitting it from the form.
        $this->actingAs($this->admin())->put("/masters/customers/{$customer->id}", [
            'name' => 'Has A Limit', 'sanction_status' => 'clear', 'credit_limit' => '',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertSame('0.0000', $customer->fresh()->credit_limit);
    }

    public function test_a_genuinely_nullable_field_is_still_saved_as_null_not_coerced(): void
    {
        // expires_on has no database default and is truly nullable - leaving it blank must stay null.
        $vendor = Vendor::create(['code' => 'SLPLV001', 'name' => 'No Coercion Vendor', 'is_active' => true]);

        $this->actingAs($this->admin())->put("/masters/vendors/{$vendor->id}", ['name' => 'No Coercion Vendor'])
            ->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertNull($vendor->fresh()->bank_name);
    }
}
