<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\User;
use App\Support\TaxIds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GSTIN and PAN structure checks, and the data-readiness command. */
class TaxIdAndDataCheckTest extends TestCase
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

    public function test_real_gstins_pass_and_a_single_wrong_character_fails(): void
    {
        foreach (['27AAPFU0939F1ZV', '29AAGCB7007B1Z0', '21AADCG4004G1ZD', '19AAACS5005S1ZX'] as $gstin) {
            $this->assertTrue(TaxIds::isGstin($gstin), $gstin);
            // Change any one of the first fourteen characters and the check digit no longer agrees.
            $broken = substr_replace($gstin, $gstin[8] === '0' ? '1' : '0', 8, 1);
            $this->assertFalse(TaxIds::isGstin($broken), $broken);
        }
    }

    public function test_structure_rules_are_enforced(): void
    {
        $this->assertFalse(TaxIds::isGstin(''));
        $this->assertFalse(TaxIds::isGstin('27AAPFU0939F1Z'));          // too short
        $this->assertFalse(TaxIds::isGstin('99AAPFU0939F1ZV'));         // 99 is valid as a state code, but the check digit is wrong here
        $this->assertFalse(TaxIds::isGstin('00AAPFU0939F1ZV'));         // no state 00
        $this->assertFalse(TaxIds::isGstin('27AAPFU0939F1XV'));         // the 14th character must be Z
        $this->assertTrue(TaxIds::isGstin(' 27aapfu0939f1zv '));        // case and spaces do not matter
    }

    public function test_pan_structure(): void
    {
        $this->assertTrue(TaxIds::isPan('AAPFU0939F'));
        $this->assertTrue(TaxIds::isPan('aapfu0939f'));
        $this->assertFalse(TaxIds::isPan('AAPFU09391'));
        $this->assertFalse(TaxIds::isPan('AAPF0939FU'));
        $this->assertFalse(TaxIds::isPan(null));
    }

    public function test_the_customer_form_refuses_a_bad_gstin_and_stores_a_good_one_in_capitals(): void
    {
        $admin = $this->admin();
        $customer = Customer::firstOrFail();
        $base = ['name' => $customer->name, 'code' => $customer->code, 'sanction_status' => 'clear'];

        $this->actingAs($admin)->put("/masters/customers/{$customer->id}", $base + ['gstin' => '27AAPFU0939F1ZX'])->assertSessionHasErrors('gstin');
        $this->actingAs($admin)->put("/masters/customers/{$customer->id}", $base + ['pan' => 'NOTAPAN'])->assertSessionHasErrors('pan');

        $this->actingAs($admin)->put("/masters/customers/{$customer->id}", $base + ['gstin' => '27aapfu0939f1zv', 'pan' => 'aapfu0939f'])->assertSessionHasNoErrors();
        $this->assertSame('27AAPFU0939F1ZV', $customer->fresh()->gstin);
        $this->assertSame('AAPFU0939F', $customer->fresh()->pan);
    }

    public function test_a_blank_gstin_is_still_allowed_for_foreign_and_unregistered_parties(): void
    {
        $customer = Customer::firstOrFail();

        $this->actingAs($this->admin())->put("/masters/customers/{$customer->id}", [
            'name' => $customer->name, 'code' => $customer->code, 'sanction_status' => 'clear', 'gstin' => '', 'pan' => '',
        ])->assertSessionHasNoErrors();
    }

    public function test_the_data_check_reports_problems_and_fails_until_they_are_fixed(): void
    {
        // No bank of its own and no default account either: nothing to print on the bills.
        BillingEntity::query()->update(['gstin' => '19AABCP1234A1Z5', 'bank_id' => null]);
        \App\Models\Bank::query()->update(['is_default' => false]);
        Customer::query()->update(['gstin' => null, 'pan' => null]);

        $this->artisan('siam:data-check')
            ->expectsOutputToContain('GSTIN 19AABCP1234A1Z5 is not valid')
            ->expectsOutputToContain('no bank account')
            ->expectsOutputToContain('no GSTIN or PAN')
            ->assertFailed();
    }

    public function test_the_data_check_passes_on_clean_data(): void
    {
        $bank = \App\Models\Bank::firstOrFail();
        BillingEntity::query()->update(['gstin' => '19AAACS5005S1ZX', 'pan' => 'AAACS5005S', 'bank_id' => $bank->id, 'address' => 'Kolkata']);
        Customer::query()->update(['gstin' => '27AAPFU0939F1ZV', 'pan' => 'AAPFU0939F', 'credit_limit' => 100000]);
        \App\Models\Vendor::query()->update(['gstin' => null, 'pan' => null]);
        \App\Models\ExchangeRate::create(['from_currency_id' => 1, 'to_currency_id' => 2, 'rate' => 1, 'effective_date' => now()]);
        FinancialYear::query()->update(['is_current' => false]);
        FinancialYear::create(['label' => 'Now', 'short_label' => 'NW', 'starts_on' => now()->subMonths(2), 'ends_on' => now()->addMonths(9), 'is_current' => true]);

        $this->artisan('siam:data-check')->expectsOutputToContain('No problems found.')->assertSuccessful();
    }

    public function test_a_financial_year_that_no_longer_covers_today_is_flagged(): void
    {
        FinancialYear::query()->update(['is_current' => false]);
        FinancialYear::create(['label' => 'Old', 'short_label' => 'OL', 'starts_on' => now()->subYears(2), 'ends_on' => now()->subYear(), 'is_current' => true]);

        $this->artisan('siam:data-check')->expectsOutputToContain('does not include today')->assertFailed();
    }
}
