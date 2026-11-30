<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\HsnSacCode;
use App\Models\ItcHsCode;
use App\Models\Job;
use App\Models\User;
use App\Services\Compliance\ComplianceScreener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The full ISO lists, who/when stamping on compliance flags, and the ITC-HS policy list. */
class ReferenceAndComplianceDataTest extends TestCase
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

    public function test_the_seeded_masters_carry_the_full_iso_lists(): void
    {
        $this->assertGreaterThanOrEqual(249, Country::count());
        $this->assertGreaterThanOrEqual(150, Currency::count());
        $this->assertDatabaseHas('countries', ['iso2' => 'NO', 'iso3' => 'NOR']);
        $this->assertDatabaseHas('currencies', ['code' => 'NOK', 'numeric_code' => '578']);
    }

    public function test_refreshing_only_adds_and_never_overwrites_what_staff_set(): void
    {
        $india = Country::where('iso2', 'IN')->firstOrFail();
        $india->update(['name' => 'Bharat (edited)', 'is_active' => true]);
        $inactive = Country::where('iso2', 'NO')->firstOrFail();
        $inactive->update(['is_active' => true]);
        $before = Country::count();

        $this->artisan('siam:refresh-reference')->assertSuccessful();

        $this->assertSame($before, Country::count());
        $this->assertSame('Bharat (edited)', $india->fresh()->name);
        $this->assertTrue($inactive->fresh()->is_active);
    }

    public function test_a_removed_country_is_restored_not_duplicated(): void
    {
        Country::where('iso2', 'NO')->firstOrFail()->delete();

        $this->artisan('siam:refresh-reference')->assertSuccessful();

        $this->assertSame(1, Country::withTrashed()->where('iso2', 'NO')->count());
    }

    public function test_the_compliance_flag_records_who_set_it_and_when(): void
    {
        $admin = $this->admin();
        $customer = Customer::firstOrFail();

        $this->actingAs($admin);
        $customer->update(['sanction_status' => 'restricted', 'sanction_note' => 'Under review']);

        $customer->refresh();
        $this->assertSame(now()->toDateString(), $customer->sanction_effective_from->toDateString());
        $this->assertSame($admin->id, $customer->sanction_set_by);
    }

    public function test_saving_other_fields_does_not_re_stamp_the_flag(): void
    {
        $customer = Customer::firstOrFail();
        $customer->forceFill(['sanction_status' => 'restricted', 'sanction_effective_from' => '2026-01-05', 'sanction_set_by' => null])->saveQuietly();

        $this->actingAs($this->admin());
        $customer->refresh()->update(['phone' => '9000000000']);

        $this->assertSame('2026-01-05', $customer->fresh()->sanction_effective_from->toDateString());
    }

    public function test_a_country_flag_edited_through_the_master_is_stamped(): void
    {
        $admin = $this->admin();
        $country = Country::where('iso2', 'MM')->firstOrFail();

        $this->actingAs($admin)->put("/masters/countries/{$country->id}", [
            'iso2' => 'MM', 'iso3' => 'MMR', 'name' => $country->name, 'sanction_status' => 'restricted', 'sanction_note' => 'Licence needed',
        ])->assertRedirect();

        $this->assertSame($admin->id, $country->fresh()->sanction_set_by);
        $this->assertNotNull($country->fresh()->sanction_effective_from);
    }

    public function test_itc_hs_lookup_prefers_the_most_specific_line(): void
    {
        ItcHsCode::create(['hs_code' => '0713', 'description' => 'Pulses', 'policy' => 'restricted']);
        ItcHsCode::create(['hs_code' => '071310', 'description' => 'Peas', 'policy' => 'prohibited']);

        $this->assertSame('071310', ItcHsCode::coveringCode('0713.10.00')->hs_code);
        $this->assertSame('0713', ItcHsCode::coveringCode('07132000')->hs_code);
        $this->assertNull(ItcHsCode::coveringCode('0801'));
        $this->assertNull(ItcHsCode::coveringCode(null));
    }

    public function test_a_prohibited_hs_line_blocks_a_cargo_that_is_marked_free(): void
    {
        ItcHsCode::create(['hs_code' => '0713', 'description' => 'Pulses', 'policy' => 'prohibited', 'policy_note' => 'Export banned.']);

        $job = Job::firstOrFail();
        $hsn = HsnSacCode::firstOrFail();
        $hsn->update(['code' => '07131000']);
        $cargo = Cargo::create(['name' => 'Yellow peas', 'hsn_sac_code_id' => $hsn->id, 'policy' => 'free']);
        $job->update(['cargo_id' => $cargo->id]);

        $findings = app(ComplianceScreener::class)->screen($job->fresh());

        $this->assertTrue($findings->contains(fn ($f) => $f['rule_code'] === 'cargo.prohibited' && $f['severity'] === 'block'));
        $this->assertStringContainsString('Export banned.', $findings->firstWhere('rule_code', 'cargo.prohibited')['message']);
        // The cargo record itself is not rewritten by screening.
        $this->assertSame('free', $cargo->fresh()->policy);
    }

    public function test_a_line_not_yet_effective_or_inactive_is_ignored(): void
    {
        ItcHsCode::create(['hs_code' => '0713', 'description' => 'Future ban', 'policy' => 'prohibited', 'effective_from' => now()->addMonth()->toDateString()]);
        ItcHsCode::create(['hs_code' => '0714', 'description' => 'Withdrawn', 'policy' => 'prohibited', 'is_active' => false]);

        $this->assertNull(ItcHsCode::coveringCode('0713.10.00'));
        $this->assertNull(ItcHsCode::coveringCode('07141000'));
    }

    public function test_the_itc_hs_master_screen_works_and_keeps_codes_unique(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/masters/itc-hs-codes')->assertOk();
        $this->actingAs($admin)->post('/masters/itc-hs-codes', ['hs_code' => '9306', 'description' => 'Ammunition', 'policy' => 'prohibited'])->assertRedirect();

        $line = ItcHsCode::where('hs_code', '9306')->firstOrFail();
        $this->actingAs($admin)->post('/masters/itc-hs-codes', ['hs_code' => '9306', 'description' => 'Again', 'policy' => 'restricted'])
            ->assertSessionHasErrors('hs_code');

        // Editing a line keeps its own code without tripping the uniqueness rule.
        $this->actingAs($admin)->put("/masters/itc-hs-codes/{$line->id}", ['hs_code' => '9306', 'description' => 'Ammunition and parts', 'policy' => 'prohibited'])->assertRedirect();
        $this->assertSame('Ammunition and parts', $line->fresh()->description);
    }

    public function test_the_locode_import_adds_only_missing_ports_for_the_chosen_countries(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'lc');
        file_put_contents($csv, implode('
', [
            'Change,Country,Location,Name,NameWoDiacritics,Subdivision,Status,Function,Date,IATA,Coordinates,Remarks',
            ',IN,XYZ,Test Harbour,Test Harbour,,AI,1-------,0601,,,',
            ',IN,ABC,Test Airfield,Test Airfield,,AI,----4---,0601,ABC,,',
            ',IN,DEF,Inland Depot,Inland Depot,,AI,--3-----,0601,,,',
            ',IN,GHI,Withdrawn Port,Withdrawn Port,,XX,1-------,0601,,,',
            ',BD,BCD,Other Country Port,Other Country Port,,AI,1-------,0601,,,',
        ]));

        $before = \App\Models\Port::count();
        $this->artisan('siam:import-locodes', ['--file' => $csv, '--countries' => 'IN'])->assertSuccessful();

        $this->assertSame($before + 2, \App\Models\Port::count());
        $this->assertDatabaseHas('ports', ['code' => 'INXYZ', 'type' => 'seaport']);
        $this->assertDatabaseHas('ports', ['code' => 'INABC', 'iata_code' => 'ABC', 'type' => 'airport']);
        $this->assertDatabaseMissing('ports', ['code' => 'INDEF']);
        $this->assertDatabaseMissing('ports', ['code' => 'INGHI']);
        $this->assertDatabaseMissing('ports', ['code' => 'BDBCD']);

        // Running it again adds nothing.
        $this->artisan('siam:import-locodes', ['--file' => $csv, '--countries' => 'IN'])->assertSuccessful();
        $this->assertSame($before + 2, \App\Models\Port::count());
        @unlink($csv);
    }
}
