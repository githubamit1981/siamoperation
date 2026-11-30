<?php

namespace Tests\Feature;

use App\Models\BillingEntity;
use App\Models\Country;
use App\Models\CountryRuleProfile;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\FinancialYear;
use App\Models\NumberSequence;
use App\Models\User;
use App\Support\MasterRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The configuration masters: rates, reference data, financial years, numbering and company entities. */
class MasterConfigTest extends TestCase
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

    public function test_every_new_master_lists_and_opens_its_form(): void
    {
        $admin = $this->admin();

        foreach (['parking-rates', 'exchange-rates', 'states', 'designations', 'country-rules', 'financial-years', 'number-sequences', 'billing-entities'] as $key) {
            $this->actingAs($admin)->get("/masters/{$key}")->assertOk();

            if (MasterRegistry::allows(MasterRegistry::find($key), 'create')) {
                $this->actingAs($admin)->get("/masters/{$key}/create")->assertOk();
            }
        }

        $this->actingAs($admin)->get('/masters')->assertOk()->assertSee('Company')->assertSee('Numbering Rules');
    }

    public function test_every_master_opens_its_list_new_form_and_edit_form(): void
    {
        $admin = $this->admin();

        foreach (MasterRegistry::all() as $key => $config) {
            $this->actingAs($admin)->get("/masters/{$key}")->assertOk("List of {$key} failed.");

            if (MasterRegistry::allows($config, 'create')) {
                $this->actingAs($admin)->get("/masters/{$key}/create")->assertOk("New {$key} form failed.");
            }

            $id = $config['model']::query()->value('id');

            if ($id && MasterRegistry::allows($config, 'edit')) {
                $this->actingAs($admin)->get("/masters/{$key}/{$id}/edit")->assertOk("Edit {$key} form failed.");
            }
        }
    }

    public function test_a_vendor_can_be_saved_with_country_state_city_and_pin_code(): void
    {
        // Country stays a dropdown of the local master; State is typed by name (a suggestion, or by hand) and
        // is matched against an existing state for that country, or a new one is added automatically.
        $admin = $this->admin();
        $india = Country::where('iso2', 'IN')->firstOrFail();
        $state = \App\Models\CountryState::where('country_id', $india->id)->firstOrFail();

        $this->actingAs($admin)->post('/masters/vendors', [
            'code' => 'VEN-GEO', 'name' => 'Geo Test Transporters',
            'city' => 'Kolkata', 'country_id' => $india->id, 'country_state_id' => $state->name, 'pincode' => '700001',
        ])->assertRedirect();

        $this->assertDatabaseHas('vendors', [
            'code' => 'VEN-GEO', 'city' => 'Kolkata', 'country_id' => $india->id, 'country_state_id' => $state->id, 'pincode' => '700001',
        ]);
    }

    public function test_typing_a_state_that_does_not_exist_yet_creates_it(): void
    {
        $admin = $this->admin();
        $india = Country::where('iso2', 'IN')->firstOrFail();

        $this->actingAs($admin)->post('/masters/vendors', [
            'code' => 'VEN-NEWSTATE', 'name' => 'New State Transporters',
            'country_id' => $india->id, 'country_state_id' => 'A Brand New State',
        ])->assertRedirect();

        $this->assertDatabaseHas('country_states', ['country_id' => $india->id, 'name' => 'A Brand New State']);
        $this->assertDatabaseHas('vendors', [
            'code' => 'VEN-NEWSTATE',
            'country_state_id' => \App\Models\CountryState::where('name', 'A Brand New State')->value('id'),
        ]);
    }

    public function test_typing_a_state_name_that_already_exists_reuses_it_case_insensitively(): void
    {
        $admin = $this->admin();
        $india = Country::where('iso2', 'IN')->firstOrFail();
        $state = \App\Models\CountryState::where('country_id', $india->id)->firstOrFail();
        $before = \App\Models\CountryState::count();

        $this->actingAs($admin)->post('/masters/vendors', [
            'code' => 'VEN-REUSE', 'name' => 'Reuse State Transporters',
            'country_id' => $india->id, 'country_state_id' => mb_strtoupper($state->name),
        ])->assertRedirect();

        $this->assertSame($before, \App\Models\CountryState::count());
        $this->assertDatabaseHas('vendors', ['code' => 'VEN-REUSE', 'country_state_id' => $state->id]);
    }

    public function test_leaving_the_state_blank_does_not_block_saving_a_vendor(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/masters/vendors', [
            'code' => 'VEN-NOSTATE', 'name' => 'No State Transporters',
        ])->assertRedirect();

        $this->assertDatabaseHas('vendors', ['code' => 'VEN-NOSTATE', 'country_state_id' => null]);
    }

    public function test_a_vendors_micr_code_is_saved_alongside_its_other_bank_details(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/masters/vendors', [
            'code' => 'VEN-MICR', 'name' => 'MICR Test Transporters',
            'bank_name' => 'State Bank of India', 'bank_account' => '1234567890', 'bank_ifsc' => 'SBIN0001234', 'bank_micr' => '700002099',
        ])->assertRedirect();

        $this->assertDatabaseHas('vendors', ['code' => 'VEN-MICR', 'bank_micr' => '700002099']);
    }

    public function test_a_bank_can_be_saved_with_a_micr_code(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/masters/banks', [
            'name' => 'State Bank of India', 'branch' => 'Park Street', 'ifsc' => 'SBIN0001234', 'micr_code' => '700002099',
        ])->assertRedirect();

        $this->assertDatabaseHas('banks', ['name' => 'State Bank of India', 'micr_code' => '700002099']);
    }

    public function test_a_select_falls_back_to_the_code_column_when_the_table_has_no_name(): void
    {
        $this->assertSame('code', MasterRegistry::labelColumn(\App\Models\HsnSacCode::class));
        $this->assertSame('vehicle_no', MasterRegistry::labelColumn(\App\Models\Vehicle::class));
        $this->assertSame('name', MasterRegistry::labelColumn(Country::class));
        $this->assertSame('iso3', MasterRegistry::labelColumn(Country::class, 'iso3'));
    }

    public function test_an_exchange_rate_records_who_entered_it(): void
    {
        $admin = $this->admin();
        $usd = Currency::where('code', 'USD')->firstOrFail();
        $inr = Currency::where('code', 'INR')->firstOrFail();

        $this->actingAs($admin)->post('/masters/exchange-rates', [
            'from_currency_id' => $usd->id, 'to_currency_id' => $inr->id,
            'rate' => 83.5, 'effective_date' => '2026-09-01', 'source' => 'RBI',
        ])->assertRedirect();

        $this->assertDatabaseHas('exchange_rates', ['from_currency_id' => $usd->id, 'rate' => 83.5, 'created_by' => $admin->id]);
    }

    public function test_an_exchange_rate_needs_two_different_currencies(): void
    {
        $usd = Currency::where('code', 'USD')->firstOrFail();

        $this->actingAs($this->admin())->post('/masters/exchange-rates', [
            'from_currency_id' => $usd->id, 'to_currency_id' => $usd->id, 'rate' => 1, 'effective_date' => '2026-09-01',
        ])->assertSessionHasErrors('to_currency_id');
    }

    public function test_only_one_financial_year_is_current(): void
    {
        $admin = $this->admin();
        $before = FinancialYear::where('is_current', true)->firstOrFail();

        $this->actingAs($admin)->post('/masters/financial-years', [
            'label' => '2099-2100', 'short_label' => '99-00',
            'starts_on' => '2099-04-01', 'ends_on' => '2100-03-31', 'is_current' => 1,
        ])->assertRedirect();

        $this->assertSame(1, FinancialYear::where('is_current', true)->count());
        $this->assertFalse($before->fresh()->is_current);
        $this->assertSame('2099-2100', FinancialYear::where('is_current', true)->first()->label);
    }

    public function test_financial_years_cannot_be_deleted(): void
    {
        $year = FinancialYear::firstOrFail();

        $this->actingAs($this->admin())->delete("/masters/financial-years/{$year->id}")->assertRedirect('/masters/financial-years')->assertSessionHas('warning');
        $this->assertDatabaseHas('financial_years', ['id' => $year->id]);
    }

    public function test_a_numbering_series_can_only_move_forward(): void
    {
        $admin = $this->admin();
        $series = NumberSequence::firstOrFail();
        $series->update(['next_number' => 50]);

        $payload = fn (int $next) => [
            'prefix' => $series->prefix, 'segment' => $series->segment, 'padding' => $series->padding,
            'format' => $series->format, 'next_number' => $next,
        ];

        $this->actingAs($admin)->put("/masters/number-sequences/{$series->id}", $payload(10))
            ->assertSessionHasErrors('next_number');
        $this->assertSame(50, $series->fresh()->next_number);

        $this->actingAs($admin)->put("/masters/number-sequences/{$series->id}", $payload(75))->assertRedirect();
        $this->assertSame(75, $series->fresh()->next_number);
    }

    public function test_a_numbering_format_must_keep_the_sequence_token(): void
    {
        $series = NumberSequence::firstOrFail();

        $this->actingAs($this->admin())->put("/masters/number-sequences/{$series->id}", [
            'prefix' => 'SL', 'segment' => 'EXP', 'padding' => 4, 'format' => '{PREFIX}/{FY}', 'next_number' => $series->next_number,
        ])->assertSessionHasErrors('format');
    }

    public function test_numbering_rules_cannot_be_created_or_deleted_by_hand(): void
    {
        $admin = $this->admin();
        $series = NumberSequence::firstOrFail();

        $this->actingAs($admin)->get('/masters/number-sequences/create')->assertRedirect('/masters/number-sequences')->assertSessionHas('warning');
        $this->actingAs($admin)->delete("/masters/number-sequences/{$series->id}")->assertRedirect('/masters/number-sequences')->assertSessionHas('warning');
    }

    public function test_a_company_entity_still_in_use_can_be_edited_but_not_deleted(): void
    {
        $admin = $this->admin();
        $entity = BillingEntity::firstOrFail();

        $response = $this->actingAs($admin)->delete("/masters/billing-entities/{$entity->id}")
            ->assertRedirect('/masters/billing-entities')->assertSessionHas('warning');
        $this->assertStringContainsString('cannot be deleted', $response->getSession()->get('warning'));
        $this->assertDatabaseHas('billing_entities', ['id' => $entity->id]);

        $this->actingAs($admin)->put("/masters/billing-entities/{$entity->id}", [
            'name' => $entity->name, 'short_code' => $entity->short_code, 'tax_regime' => 'IndiaGST',
            'invoice_footer' => 'Subject to Delhi jurisdiction.',
        ])->assertRedirect();

        $this->assertSame('Subject to Delhi jurisdiction.', $entity->fresh()->invoice_footer);
    }

    public function test_a_company_entity_with_nothing_depending_on_it_can_be_deleted(): void
    {
        $admin = $this->admin();
        $entity = BillingEntity::create(['name' => 'Unused Entity', 'short_code' => 'UNU', 'tax_regime' => 'IndiaGST', 'is_active' => true]);

        $this->actingAs($admin)->delete("/masters/billing-entities/{$entity->id}")
            ->assertRedirect('/masters/billing-entities')->assertSessionHas('success');

        $this->assertSoftDeleted('billing_entities', ['id' => $entity->id]);
    }

    public function test_a_company_entity_used_only_by_a_customers_preferred_entity_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $entity = BillingEntity::create(['name' => 'Preferred Only Entity', 'short_code' => 'PRE', 'tax_regime' => 'IndiaGST', 'is_active' => true]);
        Customer::create(['code' => 'PREFTEST', 'name' => 'Prefers This Entity', 'preferred_billing_entity_id' => $entity->id, 'sanction_status' => 'clear', 'is_active' => true]);

        $response = $this->actingAs($admin)->delete("/masters/billing-entities/{$entity->id}")
            ->assertRedirect('/masters/billing-entities')->assertSessionHas('warning');

        $this->assertStringContainsString('1 customer', $response->getSession()->get('warning'));
        $this->assertDatabaseHas('billing_entities', ['id' => $entity->id]);
    }

    public function test_a_countrys_requirements_are_carried_onto_new_jobs_and_shown_on_the_documents_screen(): void
    {
        $admin = $this->admin();
        $lane = \App\Models\TradeLane::whereNotNull('destination_country_id')->firstOrFail();
        CountryRuleProfile::updateOrCreate(['country_id' => $lane->destination_country_id], [
            'requires_fumigation' => true, 'requires_phyto' => true, 'requires_certificate_of_origin' => false,
            'packaging_rules' => 'Heat-treated pallets only.',
        ]);
        $template = \App\Models\Job::firstOrFail();

        $this->actingAs($admin)->post('/jobs', [
            'job_date' => now()->toDateString(), 'financial_year_id' => $template->financial_year_id,
            'billing_entity_id' => $template->billing_entity_id, 'shipment_type' => 'export', 'operation_type' => 'road',
            'customer_id' => $template->customer_id, 'quotation_id' => $this->approvedQuotationId($template->customer_id), 'trade_lane_id' => $lane->id, 'weight_type' => 'MTS',
            'exchange_rate' => 1, 'status' => 'draft',
        ])->assertRedirect();

        $job = \App\Models\Job::latest('id')->firstOrFail();
        $this->assertTrue((bool) $job->fumigation_required);
        $this->assertTrue((bool) $job->phyto_required);
        $this->assertFalse((bool) $job->coo_required);

        $this->actingAs($admin)->get("/jobs/{$job->id}/documents")->assertOk()->assertSee('Heat-treated pallets only.')->assertSee('fumigation, phytosanitary certificate');
    }

    public function test_a_country_has_one_rule_profile_but_it_can_be_edited(): void
    {
        $admin = $this->admin();
        $country = Country::where('iso2', 'NP')->first() ?? Country::firstOrFail();
        CountryRuleProfile::where('country_id', $country->id)->delete();

        $this->actingAs($admin)->post('/masters/country-rules', [
            'country_id' => $country->id, 'requires_fumigation' => 1, 'packaging_rules' => 'Heat-treated pallets only.',
        ])->assertRedirect();

        $profile = CountryRuleProfile::where('country_id', $country->id)->firstOrFail();
        $this->assertTrue($profile->requires_fumigation);

        // A second profile for the same country is refused...
        $this->actingAs($admin)->post('/masters/country-rules', ['country_id' => $country->id])
            ->assertSessionHasErrors('country_id');

        // ...but the existing one can be saved again without tripping over itself.
        $this->actingAs($admin)->put("/masters/country-rules/{$profile->id}", [
            'country_id' => $country->id, 'requires_phyto' => 1,
        ])->assertRedirect();
        $this->assertTrue($profile->fresh()->requires_phyto);
        $this->assertFalse($profile->fresh()->requires_fumigation);
    }
}
