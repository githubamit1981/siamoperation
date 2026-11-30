<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Cargo;
use App\Models\ComplianceException;
use App\Models\Country;
use App\Models\Job;
use App\Models\User;
use App\Services\Compliance\ComplianceScreener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Acceptance criterion 9.8: a `restricted` party produces an overridable
 * warning with the reason and approval logged; a `blocked` party cannot be
 * booked at all.
 */
class ComplianceGateTest extends TestCase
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

    private function draftJob(): Job
    {
        $job = Job::firstOrFail();
        $job->forceFill(['status' => 'draft'])->save();

        return $job->fresh();
    }

    public function test_a_clean_job_raises_nothing(): void
    {
        $findings = app(ComplianceScreener::class)->screen($this->draftJob());

        $this->assertTrue($findings->isEmpty(), 'The seeded demo job should screen clean.');
    }

    public function test_a_blocked_customer_stops_the_job_being_confirmed(): void
    {
        $admin = $this->admin();
        $job = $this->draftJob();

        $job->customer->update(['sanction_status' => 'blocked', 'sanction_note' => 'Under investigation.']);

        $this->actingAs($admin)
            ->patch("/jobs/{$job->id}/status", ['status' => 'confirmed', 'reason' => 'Ready to work'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('draft', $job->fresh()->status, 'A blocked party must not be bookable.');

        $this->assertDatabaseHas('compliance_exceptions', [
            'job_id' => $job->id,
            'severity' => 'block',
        ]);
    }

    public function test_a_restricted_customer_warns_but_lets_the_job_through(): void
    {
        $admin = $this->admin();
        $job = $this->draftJob();

        $job->customer->update(['sanction_status' => 'restricted', 'sanction_note' => 'Payment history under review.']);

        $this->actingAs($admin)
            ->patch("/jobs/{$job->id}/status", ['status' => 'confirmed', 'reason' => 'Ready to work'])
            ->assertRedirect();

        $this->assertSame('confirmed', $job->fresh()->status);

        $this->assertDatabaseHas('compliance_exceptions', [
            'job_id' => $job->id,
            'severity' => 'warning',
            'was_overridden' => false,
        ]);
    }

    public function test_a_blocked_destination_country_stops_the_job(): void
    {
        $admin = $this->admin();
        $job = $this->draftJob();

        Country::where('iso2', 'BD')->update(['sanction_status' => 'blocked']);

        $this->actingAs($admin)
            ->patch("/jobs/{$job->id}/status", ['status' => 'confirmed', 'reason' => 'Ready'])
            ->assertSessionHas('error');

        $this->assertSame('draft', $job->fresh()->status);
    }

    public function test_prohibited_cargo_blocks_and_restricted_cargo_warns(): void
    {
        $screener = app(ComplianceScreener::class);
        $job = $this->draftJob();

        $job->cargo->update(['policy' => 'prohibited']);
        $this->assertTrue($screener->hasBlocker($job->fresh()));

        $job->cargo->update(['policy' => 'restricted']);
        $findings = $screener->screen($job->fresh());

        $this->assertFalse($screener->hasBlocker($job->fresh()));
        $this->assertTrue($findings->contains(fn ($f) => $f['rule_code'] === 'cargo.restricted'));
    }

    public function test_hazardous_cargo_raises_a_documentation_warning(): void
    {
        $job = $this->draftJob();
        $job->cargo->update(['is_hazardous' => true, 'imdg_class' => '3']);

        $findings = app(ComplianceScreener::class)->screen($job->fresh());

        $hazard = $findings->firstWhere('rule_code', 'cargo.hazardous');

        $this->assertNotNull($hazard);
        $this->assertSame('warning', $hazard['severity']);
        // The standard is named, because class 3 means different things
        // under IMDG and IATA DGR.
        $this->assertStringContainsString('IMDG class 3', $hazard['message']);
    }

    public function test_an_override_records_the_reason_and_the_approver(): void
    {
        $admin = $this->admin();
        $job = $this->draftJob();

        $job->customer->update(['sanction_status' => 'restricted']);

        $findings = app(ComplianceScreener::class)->screen($job->fresh());
        app(ComplianceScreener::class)->record($job, $findings);

        $exception = ComplianceException::where('job_id', $job->id)->firstOrFail();

        $this->actingAs($admin)
            ->post("/compliance/{$exception->id}/override", [
                'reason' => 'Cleared with the customer by the director on 18 September.',
            ])
            ->assertRedirect();

        $overridden = $exception->fresh();

        $this->assertTrue((bool) $overridden->was_overridden);
        $this->assertSame($admin->id, $overridden->approved_by);
        $this->assertNotNull($overridden->approved_at);
        $this->assertStringContainsString('director', $overridden->override_reason);
    }

    public function test_a_hard_block_cannot_be_overridden_from_the_register(): void
    {
        $admin = $this->admin();
        $job = $this->draftJob();

        $job->customer->update(['sanction_status' => 'blocked']);

        $findings = app(ComplianceScreener::class)->screen($job->fresh());
        app(ComplianceScreener::class)->record($job, $findings);

        $exception = ComplianceException::where('job_id', $job->id)->where('severity', 'block')->firstOrFail();

        $this->actingAs($admin)
            ->post("/compliance/{$exception->id}/override", ['reason' => 'Attempting to force this through'])
            ->assertSessionHas('error');

        $this->assertFalse((bool) $exception->fresh()->was_overridden);
    }

    public function test_operation_cannot_override_a_compliance_finding(): void
    {
        $operation = User::where('email', 'road.admin@example.com')->firstOrFail();
        $operation->forceFill(['must_change_password' => false])->save();

        $job = $this->draftJob();
        $job->customer->update(['sanction_status' => 'restricted']);

        $findings = app(ComplianceScreener::class)->screen($job->fresh());
        app(ComplianceScreener::class)->record($job, $findings);

        $exception = ComplianceException::where('job_id', $job->id)->firstOrFail();

        $this->actingAs($operation)
            ->post("/compliance/{$exception->id}/override", ['reason' => 'Trying to approve my own booking'])
            ->assertForbidden();
    }

    // ------------------------------------------------------------ audit trail

    public function test_a_financial_change_is_written_to_the_audit_trail(): void
    {
        $admin = $this->admin();
        $job = Job::firstOrFail();

        ActivityLog::query()->delete();

        $this->actingAs($admin)
            ->patch("/jobs/{$job->id}/status", ['status' => 'delivered', 'reason' => 'All vehicles unloaded'])
            ->assertRedirect();

        // A delivered job may move on automatically afterwards, so look for the entry that recorded the change made here.
        $entry = ActivityLog::where('auditable_type', Job::class)
            ->where('auditable_id', $job->id)
            ->where('event', 'updated')
            ->orderBy('id')
            ->get()
            ->first(fn ($log) => ($log->new_values['status'] ?? null) === 'delivered');

        $this->assertNotNull($entry, 'A job status change must leave an audit entry.');
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertSame('delivered', $entry->new_values['status'] ?? null);
        $this->assertArrayHasKey('status', $entry->old_values ?? []);
    }

    public function test_the_audit_trail_never_stores_a_password(): void
    {
        $admin = $this->admin();

        ActivityLog::query()->delete();

        $user = User::where('email', 'finance@example.com')->firstOrFail();
        $user->update(['name' => 'Finance Lead', 'password' => 'a-brand-new-secret-123']);

        $entry = ActivityLog::where('auditable_type', User::class)
            ->where('auditable_id', $user->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('Finance Lead', $entry->new_values['name'] ?? null);
        $this->assertArrayNotHasKey('password', $entry->new_values ?? []);
        $this->assertArrayNotHasKey('password', $entry->old_values ?? []);
    }
}
