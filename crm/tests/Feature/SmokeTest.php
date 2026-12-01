<?php

namespace Tests\Feature;

use App\Models\DetentionEntry;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Walks every screen an authenticated user can reach, and checks the two
 * access-control rules the scope makes acceptance criteria: Operation cannot
 * delete or finalise, and a mode-scoped user cannot see other modes' data.
 */
class SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seeded = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return tap(User::where('email', 'admin@example.com')->firstOrFail())
            ->forceFill(['must_change_password' => false])->save() ?: User::where('email', 'admin@example.com')->firstOrFail();
    }

    private function signedInAdmin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function signedInOperation(): User
    {
        $user = User::where('email', 'road.admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    public function test_the_sign_in_screen_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_every_main_screen_loads_for_an_admin(): void
    {
        $admin = $this->signedInAdmin();

        $job = Job::firstOrFail();
        $vehicle = JobVehicle::firstOrFail();
        $detention = DetentionEntry::firstOrFail();

        $routes = [
            '/dashboard',
            '/jobs', '/jobs/create', "/jobs/{$job->id}", "/jobs/{$job->id}/edit",
            "/jobs/{$job->id}/vehicles/create",
            '/vehicles', "/vehicles/{$vehicle->id}/edit",
            "/milestones/vehicle/{$vehicle->id}",
            '/detention', "/detention/{$detention->id}",
            '/lr',
            '/reports', '/reports/transport-record', '/reports/detention-register',
            '/reports/dsr', '/reports/jobs-register',
            '/masters', '/masters/customers', '/masters/customers/create',
            '/masters/vendors', '/masters/detention-rules', '/masters/countries',
            '/masters/vehicles', '/masters/charge-heads', '/masters/hsn-sac',
            '/trade-lanes', '/trade-lanes/create',
            '/users', '/users/create', '/roles',
            '/audit', '/audit/logins', '/profile',
        ];

        // Modules added with the billing chain.
        $quotation = \App\Models\Quotation::firstOrFail();
        $sheet = \App\Models\CostSheet::firstOrFail();
        // An approved expense is deliberately not editable, so the walk uses
        // one that is still open.
        $expense = \App\Models\ExpenseEntry::where('status', '!=', 'approved')->firstOrFail();

        $routes = array_merge($routes, [
            '/quotations',
            '/quotations?direction=purchase',
            '/quotations/create',
            "/quotations/{$quotation->id}",
            "/quotations/{$quotation->id}/print",
            '/expenses',
            "/expenses/{$expense->id}/edit",
            "/jobs/{$job->id}/expenses/create",
            '/cost-sheets',
            '/cost-sheets/profitability',
            '/cost-sheets/profitability?by=lane',
            '/cost-sheets/profitability?by=mode',
            '/cost-sheets/profitability?by=month',
            "/cost-sheets/{$sheet->id}",
            '/invoices',
            '/invoices/ageing',
            "/jobs/{$job->id}/invoices/create",
            '/receipts',
            '/receipts/create',
            "/jobs/{$job->id}/documents",
            "/jobs/{$job->id}/cover-sheet",
            "/jobs/{$job->id}/compliance",
            '/vendor-bills',
            '/vendor-bills/create',
            '/vendor-bills/ageing',
            '/parking',
            '/compliance',
            '/documents/expiring',
            '/lr/create',
            '/reports/gst-register',
            '/reports/billing-register',
            '/reports/milestone-tat',
        ]);

        foreach ($routes as $route) {
            $this->actingAs($admin)->get($route)->assertOk("Route {$route} did not return 200.");
        }

        // The old milestone list now hands over to the vehicle board's card view.
        $this->actingAs($admin)->get('/milestones')->assertRedirect(route('vehicles.board', ['view' => 'cards', 'sort' => 'stale']));
    }

    public function test_an_issued_invoice_renders_its_printable_version(): void
    {
        $admin = $this->signedInAdmin();
        $job = \App\Models\CostSheet::firstOrFail()->job;

        foreach (app(\App\Services\Billing\BillingGate::class)->check($job)['missing'] as $type) {
            $job->documentSubmissions()->create([
                'document_type_id' => $type->id,
                'state' => 'received',
                'received_on' => now()->toDateString(),
            ]);
        }

        $builder = app(\App\Services\Billing\InvoiceBuilder::class);
        $invoice = $builder->draftFromJob($job->fresh(), $admin->id);
        $builder->issue($invoice, $admin->id);

        $this->actingAs($admin)->get("/invoices/{$invoice->id}")->assertOk();
        $this->actingAs($admin)->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('Tax Invoice');
    }

    public function test_a_road_scoped_user_cannot_open_a_job_in_another_mode(): void
    {
        $operation = $this->signedInOperation();

        $job = Job::firstOrFail();
        $job->forceFill(['operation_type' => 'sea'])->save();

        $this->actingAs($operation)->get("/jobs/{$job->id}")->assertNotFound();
    }

    public function test_a_road_scoped_user_sees_only_road_jobs_in_the_register(): void
    {
        $operation = $this->signedInOperation();

        $job = Job::firstOrFail();
        $job->forceFill(['operation_type' => 'air'])->save();

        $this->actingAs($operation)
            ->get('/jobs')
            ->assertOk()
            ->assertDontSee($job->job_no);
    }

    public function test_operation_cannot_delete_a_job(): void
    {
        $operation = $this->signedInOperation();
        $job = Job::firstOrFail();

        $this->actingAs($operation)->delete("/jobs/{$job->id}")->assertForbidden();

        $this->assertDatabaseHas('jobs', ['id' => $job->id, 'deleted_at' => null]);
    }

    // Operation may close a job that has cleared its checklist (JobFunctionsTest), but not one with items open.
    public function test_operation_cannot_close_a_job_with_items_open(): void
    {
        $operation = $this->signedInOperation();
        $job = Job::firstOrFail();

        $this->actingAs($operation)
            ->patch("/jobs/{$job->id}/status", ['status' => 'closed', 'reason' => 'trying to finalise'])
            ->assertSessionHas('error');

        $this->assertNotSame('closed', $job->fresh()->status);
    }

    public function test_operation_cannot_cancel_a_job(): void
    {
        $operation = $this->signedInOperation();
        $job = Job::firstOrFail();

        $this->actingAs($operation)
            ->patch("/jobs/{$job->id}/status", ['status' => 'cancelled', 'reason' => 'trying to finalise'])
            ->assertForbidden();

        $this->assertNotSame('cancelled', $job->fresh()->status);
    }

    public function test_operation_cannot_reach_user_administration(): void
    {
        $operation = $this->signedInOperation();

        $this->actingAs($operation)->get('/users')->assertForbidden();
        $this->actingAs($operation)->get('/roles')->assertForbidden();
    }

    public function test_admin_can_close_a_job(): void
    {
        $admin = $this->signedInAdmin();
        $job = Job::firstOrFail();

        // A seeded job still has open items, so closing needs the override reason (see JobFunctionsTest
        // for the checklist itself).
        $this->actingAs($admin)
            ->patch("/jobs/{$job->id}/status", [
                'status' => 'closed',
                'reason' => 'All work complete',
                'override_reason' => 'Demo job closed by the smoke test.',
            ])
            ->assertRedirect();

        $this->assertSame('closed', $job->fresh()->status);
        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $job->id,
            'to_status' => 'closed',
        ]);
    }

    public function test_a_user_with_a_pending_password_change_is_held_on_that_screen(): void
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('password.change'));
    }

    public function test_creating_a_job_generates_a_number_from_the_series(): void
    {
        $admin = $this->signedInAdmin();
        $template = Job::firstOrFail();

        $response = $this->actingAs($admin)->post('/jobs', [
            'job_date' => now()->toDateString(),
            'financial_year_id' => $template->financial_year_id,
            'billing_entity_id' => $template->billing_entity_id,
            'shipment_type' => 'export',
            'operation_type' => 'road',
            'customer_id' => $template->customer_id, 'quotation_id' => $this->approvedQuotationId($template->customer_id),
            'weight_type' => 'MTS',
            'exchange_rate' => 1,
            'status' => 'draft',
        ]);

        $response->assertRedirect();

        $created = Job::latest('id')->first();
        $this->assertStringStartsWith('SLRE', $created->job_no);
        $this->assertNotSame($template->job_no, $created->job_no);
    }
}
