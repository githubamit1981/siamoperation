<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\ComplianceException;
use App\Models\Customer;
use App\Models\DocumentChecklistItem;
use App\Models\DocumentChecklistTemplate;
use App\Models\DocumentType;
use App\Models\Job;
use App\Models\Setting;
use App\Models\User;
use App\Services\Billing\BillingGate;
use App\Services\Compliance\ComplianceScreener;
use App\Services\Compliance\ComplianceSignOff;
use App\Services\Jobs\JobChecklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The per-job checklist, generated documents, and the compliance sign-off before customs filing. */
class DocumentsAndSignOffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        // The demo jobs are flagged as needing certificates; most tests here are about other rules, so start from none.
        Job::query()->update(['coo_required' => false, 'fumigation_required' => false, 'phyto_required' => false]);
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function job(): Job
    {
        return Job::whereNotNull('trade_lane_id')->firstOrFail();
    }

    // ---- checklist ------------------------------------------------------------------

    public function test_the_checklist_comes_from_the_lane_and_counts_mandatory_documents(): void
    {
        $job = $this->job();
        $job->documentSubmissions()->delete();
        $job->documents()->delete();

        $checklist = app(JobChecklist::class)->forJob($job->fresh());

        $this->assertNotNull($checklist['template']);
        $this->assertGreaterThan(0, $checklist['total']);
        $this->assertSame(0, $checklist['percent']);

        $type = $checklist['missing_mandatory']->first();
        $job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);

        $after = app(JobChecklist::class)->forJob($job->fresh());
        $this->assertSame(1, $after['done']);
        $this->assertSame((int) round(100 / $after['total']), $after['percent']);
    }

    public function test_optional_documents_do_not_count_towards_completeness(): void
    {
        $job = $this->job();
        $template = app(JobChecklist::class)->templateFor($job);
        DocumentChecklistItem::where('document_checklist_template_id', $template->id)->update(['is_mandatory' => false]);

        $checklist = app(JobChecklist::class)->forJob($job->fresh());

        $this->assertSame(0, $checklist['total']);
        $this->assertSame(100, $checklist['percent']);
    }

    public function test_a_checklist_item_that_blocks_billing_joins_the_billing_gate(): void
    {
        $job = $this->job();
        $extra = DocumentType::where('required_for_billing', false)->where('is_active', true)->firstOrFail();
        $template = app(JobChecklist::class)->templateFor($job);
        DocumentChecklistItem::updateOrCreate(
            ['document_checklist_template_id' => $template->id, 'document_type_id' => $extra->id],
            ['is_mandatory' => true, 'blocks_billing' => true, 'sort_order' => 99]
        );

        $gate = app(BillingGate::class)->check($job->fresh());

        $this->assertTrue(collect($gate['missing'])->concat($gate['received'])->contains('id', $extra->id));
    }

    public function test_the_documents_screen_shows_the_checklist_and_the_generate_buttons(): void
    {
        $job = $this->job();

        $this->actingAs($this->admin())->get("/jobs/{$job->id}/documents")
            ->assertOk()->assertSee('Document checklist')->assertSee('Packing List')->assertSee('Cargo Manifest');
    }

    // ---- generated documents ----------------------------------------------------------

    public function test_the_packing_list_and_cargo_manifest_show_the_jobs_vehicles(): void
    {
        $job = $this->job();
        $vehicle = $job->vehicles()->firstOrFail();
        $vehicle->forceFill(['no_of_packages' => 12, 'weight' => 9.5, 'lr_no' => 'LR-TEST-1', 'driver_name' => 'Ramesh Kumar'])->save();
        $admin = $this->admin();

        $this->actingAs($admin)->get("/jobs/{$job->id}/generate/packing-list")
            ->assertOk()->assertSee('Packing List')->assertSee($vehicle->displayVehicleNo())->assertSee('LR-TEST-1');

        $this->actingAs($admin)->get("/jobs/{$job->id}/generate/cargo-manifest")
            ->assertOk()->assertSee('Cargo Manifest')->assertSee('Ramesh Kumar');
    }

    public function test_generated_documents_download_as_pdf_and_reject_unknown_kinds(): void
    {
        $job = $this->job();
        $admin = $this->admin();

        foreach (['packing-list', 'cargo-manifest'] as $kind) {
            $response = $this->actingAs($admin)->get("/jobs/{$job->id}/generate/{$kind}/pdf")->assertOk();
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        $this->actingAs($admin)->get("/jobs/{$job->id}/generate/bill-of-lading")->assertNotFound();
    }

    public function test_a_job_with_no_vehicles_still_generates_and_says_so(): void
    {
        $job = $this->job();
        $job->vehicles()->delete();

        $this->actingAs($this->admin())->get("/jobs/{$job->id}/generate/packing-list")
            ->assertOk()->assertSee('No vehicle has been placed');
    }

    // ---- compliance sign-off -----------------------------------------------------------

    private function jobWithRestrictedCargo(): Job
    {
        $job = $this->job();
        $cargo = Cargo::create(['name' => 'Licensed goods', 'policy' => 'restricted']);
        $job->update(['cargo_id' => $cargo->id, 'sb_no' => null, 'be_no' => null]);
        $job->forceFill(['compliance_signed_off_at' => null])->save();

        return $job->fresh();
    }

    public function test_customs_details_are_locked_until_compliance_signs_off(): void
    {
        $job = $this->job();
        $job->update(['sb_no' => null]);
        // The job form carries customs only for sea, air and rail; a road job's SB goes on its LR,
        // where the same gate is tested (JobConnectionTest).
        $job->forceFill(['compliance_signed_off_at' => null, 'operation_type' => 'sea'])->save();
        Cargo::query()->update(['policy' => 'free', 'is_hazardous' => false, 'is_dual_use' => false]);
        $admin = $this->admin();

        $payload = fn (array $extra) => $extra + [
            'job_date' => $job->job_date->toDateString(), 'financial_year_id' => $job->financial_year_id,
            'billing_entity_id' => $job->billing_entity_id, 'shipment_type' => $job->shipment_type,
            'operation_type' => $job->operation_type, 'customer_id' => $job->customer_id, 'weight_type' => 'MTS',
            'exchange_rate' => 1, 'status' => $job->status, 'trade_lane_id' => $job->trade_lane_id,
        ];

        $this->actingAs($admin)->put("/jobs/{$job->id}", $payload(['sb_no' => '5551212']))->assertSessionHas('error');
        $this->assertNull($job->fresh()->sb_no);

        // Sign off, then the same edit goes through.
        $this->actingAs($admin)->post("/jobs/{$job->id}/compliance/sign-off", ['note' => 'Checked'])->assertSessionHas('success');
        $this->assertNotNull($job->fresh()->compliance_signed_off_at);
        $this->assertSame($admin->id, $job->fresh()->compliance_signed_off_by);

        $this->actingAs($admin)->put("/jobs/{$job->id}", $payload(['sb_no' => '5551212']))->assertSessionMissing('error');
        $this->assertSame('5551212', $job->fresh()->sb_no);
    }

    public function test_an_unresolved_restricted_finding_stops_the_sign_off_until_it_is_overridden(): void
    {
        $job = $this->jobWithRestrictedCargo();
        $admin = $this->admin();

        $this->actingAs($admin)->get("/jobs/{$job->id}/compliance")->assertOk();   // records the exception
        $this->actingAs($admin)->post("/jobs/{$job->id}/compliance/sign-off")->assertSessionHas('error');
        $this->assertNull($job->fresh()->compliance_signed_off_at);

        $exception = ComplianceException::where('job_id', $job->id)->where('severity', 'warning')->firstOrFail();
        $this->actingAs($admin)->post("/compliance/{$exception->id}/override", ['reason' => 'Licence copy is on file, checked'])->assertSessionHas('success');

        $this->actingAs($admin)->post("/jobs/{$job->id}/compliance/sign-off")->assertSessionHas('success');
        $this->assertNotNull($job->fresh()->compliance_signed_off_at);
    }

    public function test_viewing_the_compliance_screen_again_keeps_an_existing_override(): void
    {
        $job = $this->jobWithRestrictedCargo();
        $admin = $this->admin();

        $this->actingAs($admin)->get("/jobs/{$job->id}/compliance")->assertOk();
        $exception = ComplianceException::where('job_id', $job->id)->where('severity', 'warning')->firstOrFail();
        $this->actingAs($admin)->post("/compliance/{$exception->id}/override", ['reason' => 'Licence copy is on file, checked']);

        $this->actingAs($admin)->get("/jobs/{$job->id}/compliance")->assertOk();

        $this->assertTrue($exception->fresh()->was_overridden);
        $this->assertSame('Licence copy is on file, checked', $exception->fresh()->override_reason);
        $this->assertNotNull($exception->fresh()->approved_by);
    }

    public function test_a_blocked_party_can_never_be_signed_off_or_have_customs_details_entered(): void
    {
        $job = $this->job();
        Customer::whereKey($job->customer_id)->update(['sanction_status' => 'blocked']);

        $this->assertNotNull(app(ComplianceSignOff::class)->refusal($job->fresh()));
        $this->actingAs($this->admin())->post("/jobs/{$job->id}/compliance/sign-off")->assertSessionHas('error');

        // Even a job that was signed off earlier is stopped by a fresh block.
        $job->forceFill(['compliance_signed_off_at' => now()])->save();
        $this->assertStringContainsString('blocked', app(ComplianceSignOff::class)->filingBlock($job->fresh()));
    }

    public function test_the_sign_off_can_be_withdrawn_and_can_be_switched_off_in_settings(): void
    {
        $job = $this->job();
        Cargo::query()->update(['policy' => 'free', 'is_hazardous' => false, 'is_dual_use' => false]);
        $admin = $this->admin();
        $signOff = app(ComplianceSignOff::class);
        $job->forceFill(['compliance_signed_off_at' => null])->save();

        $this->assertNotNull($signOff->filingBlock($job->fresh()));

        $this->actingAs($admin)->post("/jobs/{$job->id}/compliance/sign-off", ['note' => 'ok']);
        $this->assertNull($signOff->filingBlock($job->fresh()));

        $this->actingAs($admin)->post("/jobs/{$job->id}/compliance/sign-off", ['withdraw' => 1]);
        $this->assertNull($job->fresh()->compliance_signed_off_at);
        $this->assertNotNull($signOff->filingBlock($job->fresh()));

        Setting::put('compliance.signoff_before_filing', false);
        $this->assertNull($signOff->filingBlock($job->fresh()));
    }

    // ---- destination-country certificates block customs filing ------------------------------------------

    private function jobBoundForACountryThatDemands(array $profile): Job
    {
        $job = $this->job();
        Cargo::query()->update(['policy' => 'free', 'is_hazardous' => false, 'is_dual_use' => false]);
        \App\Models\CountryRuleProfile::updateOrCreate(['country_id' => $job->tradeLane->destination_country_id], $profile + [
            'requires_certificate_of_origin' => false, 'requires_fumigation' => false, 'requires_phyto' => false,
            'requires_preshipment_inspection' => false, 'requires_import_licence' => false,
        ]);
        $job->update(['sb_no' => null, 'be_no' => null, 'coo_required' => false, 'fumigation_required' => false, 'phyto_required' => false]);
        $job->forceFill(['compliance_signed_off_at' => null])->save();
        $job->documentSubmissions()->delete();
        $job->documents()->delete();

        return $job->fresh();
    }

    public function test_a_missing_country_certificate_blocks_sign_off_and_customs_filing(): void
    {
        $job = $this->jobBoundForACountryThatDemands(['requires_phyto' => true, 'requires_import_licence' => true]);
        $signOff = app(ComplianceSignOff::class);

        $this->assertEqualsCanonicalizing(['Phytosanitary Certificate', 'Import Licence'], app(\App\Services\Compliance\CountryCertificates::class)->missing($job));
        $this->assertStringContainsString('Phytosanitary Certificate', $signOff->refusal($job));
        $this->assertStringContainsString('Import Licence', $signOff->filingBlock($job));

        $this->actingAs($this->admin())->post("/jobs/{$job->id}/compliance/sign-off")->assertSessionHas('error');
        $this->assertNull($job->fresh()->compliance_signed_off_at);
    }

    public function test_the_certificate_block_cannot_be_switched_off_in_settings(): void
    {
        $job = $this->jobBoundForACountryThatDemands(['requires_fumigation' => true]);
        Setting::put('compliance.signoff_before_filing', false);

        $this->assertStringContainsString('Fumigation Certificate', app(ComplianceSignOff::class)->filingBlock($job));
    }

    public function test_marking_a_certificate_received_or_uploading_it_lifts_the_block(): void
    {
        $job = $this->jobBoundForACountryThatDemands(['requires_phyto' => true, 'requires_fumigation' => true]);
        $signOff = app(ComplianceSignOff::class);

        $phyto = DocumentType::where('name', 'Phytosanitary Certificate')->firstOrFail();
        $job->documentSubmissions()->create(['document_type_id' => $phyto->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        $this->assertStringContainsString('Fumigation Certificate', $signOff->filingBlock($job->fresh()));
        $this->assertStringNotContainsString('Phytosanitary', $signOff->filingBlock($job->fresh()));

        $fumigation = DocumentType::where('name', 'Fumigation Certificate')->firstOrFail();
        \App\Models\Document::create([
            'documentable_type' => Job::class, 'documentable_id' => $job->id, 'document_type_id' => $fumigation->id, 'title' => 'Fumigation',
            'file_path' => 'documents/x.pdf', 'original_name' => 'x.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1, 'version' => 1,
        ]);

        $this->assertNull($signOff->refusal($job->fresh()));
        // With the certificates in hand only the ordinary sign-off step remains.
        $this->assertStringNotContainsString('certificates', (string) $signOff->filingBlock($job->fresh()));
    }

    public function test_a_ticked_certificate_on_the_job_counts_even_without_a_country_profile(): void
    {
        $job = $this->job();
        \App\Models\CountryRuleProfile::where('country_id', $job->tradeLane->destination_country_id)->delete();
        $job->update(['coo_required' => true, 'fumigation_required' => false, 'phyto_required' => false]);
        $job->documentSubmissions()->delete();
        $job->documents()->delete();

        $this->assertSame(['Certificate of Origin'], app(\App\Services\Compliance\CountryCertificates::class)->missing($job->fresh()));
    }

    public function test_the_documents_screen_and_closure_checklist_show_the_missing_certificates(): void
    {
        $job = $this->jobBoundForACountryThatDemands(['requires_certificate_of_origin' => true]);

        $this->actingAs($this->admin())->get("/jobs/{$job->id}/documents")->assertOk()
            ->assertSee('Customs filing is blocked until these certificates are in hand')->assertSee('Certificate of Origin');

        $closure = app(\App\Services\Jobs\JobClosure::class)->check($job);
        $this->assertContains('Destination-country certificates in hand', $closure['open']);
    }

    public function test_a_job_with_no_country_requirements_is_not_held_up(): void
    {
        $job = $this->jobBoundForACountryThatDemands([]);

        $this->assertSame([], app(\App\Services\Compliance\CountryCertificates::class)->missing($job));
    }

    public function test_operation_staff_cannot_sign_off_compliance(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();
        $job = $this->job();

        $this->actingAs($operation)->post("/jobs/{$job->id}/compliance/sign-off")->assertForbidden();
    }

    public function test_a_new_job_cannot_be_created_already_carrying_customs_numbers(): void
    {
        $template = $this->job();
        $before = Job::count();

        $this->actingAs($this->admin())->post('/jobs', [
            'job_date' => now()->toDateString(), 'financial_year_id' => $template->financial_year_id,
            // A sea job: the job form only takes customs numbers for sea, air and rail (road keeps them on the LR).
            'billing_entity_id' => $template->billing_entity_id, 'shipment_type' => 'export', 'operation_type' => 'sea',
            'customer_id' => $template->customer_id, 'quotation_id' => $this->approvedQuotationId($template->customer_id, 'sea', 'export'), 'weight_type' => 'MTS', 'exchange_rate' => 1, 'status' => 'draft',
            'sb_no' => '999',
        ])->assertSessionHas('error');

        $this->assertSame($before, Job::count());
    }
}
