<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Consignee;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Only masters_parties.approve (admin, by default) may finalise a Customer, Vendor, Consignee or Agent.
 * Anyone else with edit rights can still add or change one, but it stays "pending" and is kept out of
 * is_active, so it cannot be picked anywhere else until approved.
 */
class PartyApprovalTest extends TestCase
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

    /** Finance has create/edit on Master Data: Parties but not .approve - exactly the "other user" this feature is about. */
    private function financeUser(): User
    {
        $user = User::where('email', 'finance@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    public function test_a_customer_added_by_a_non_admin_starts_pending_and_inactive(): void
    {
        $this->actingAs($this->financeUser())->post('/masters/customers', [
            'name' => 'Pending Co', 'sanction_status' => 'clear',
        ])->assertRedirect();

        $this->assertDatabaseHas('customers', ['name' => 'Pending Co', 'approval_status' => 'pending', 'is_active' => 0]);
    }

    public function test_ticking_active_does_not_bypass_the_gate_for_a_non_admin(): void
    {
        $this->actingAs($this->financeUser())->post('/masters/customers', [
            'name' => 'Trying To Activate', 'sanction_status' => 'clear', 'is_active' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('customers', ['name' => 'Trying To Activate', 'is_active' => 0]);
    }

    public function test_a_customer_added_by_admin_is_approved_immediately(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/masters/customers', [
            'name' => 'Admin Added Co', 'sanction_status' => 'clear', 'is_active' => '1',
        ])->assertRedirect();

        $customer = Customer::where('name', 'Admin Added Co')->firstOrFail();
        $this->assertSame('approved', $customer->approval_status);
        $this->assertTrue($customer->is_active);
        $this->assertSame($admin->id, $customer->approved_by);
        $this->assertNotNull($customer->approved_at);
    }

    public function test_admin_can_approve_a_pending_vendor(): void
    {
        $admin = $this->admin();
        $vendor = Vendor::create(['code' => 'PEND01', 'name' => 'Pending Vendor', 'approval_status' => 'pending', 'is_active' => false]);

        $this->actingAs($admin)->post("/masters/vendors/{$vendor->id}/approve")->assertRedirect();

        $vendor->refresh();
        $this->assertSame('approved', $vendor->approval_status);
        $this->assertTrue($vendor->is_active);
        $this->assertSame($admin->id, $vendor->approved_by);
    }

    public function test_admin_can_reject_a_pending_agent_with_a_reason(): void
    {
        $admin = $this->admin();
        $agent = Agent::create(['code' => 'PEND01', 'name' => 'Pending Agent', 'approval_status' => 'pending', 'is_active' => false]);

        $this->actingAs($admin)->post("/masters/agents/{$agent->id}/reject", ['reason' => 'Duplicate of an existing agent'])
            ->assertRedirect();

        $agent->refresh();
        $this->assertSame('rejected', $agent->approval_status);
        $this->assertFalse($agent->is_active);
        $this->assertSame('Duplicate of an existing agent', $agent->rejection_reason);
    }

    public function test_rejecting_without_a_reason_is_refused(): void
    {
        $admin = $this->admin();
        $consignee = Consignee::create(['name' => 'Pending Consignee', 'approval_status' => 'pending', 'is_active' => false]);

        $this->actingAs($admin)->post("/masters/consignees/{$consignee->id}/reject", [])->assertSessionHasErrors('reason');
        $this->assertSame('pending', $consignee->fresh()->approval_status);
    }

    public function test_a_non_admin_cannot_approve_or_reject(): void
    {
        $finance = $this->financeUser();
        $customer = Customer::create(['code' => 'PEND01', 'name' => 'Pending Customer', 'approval_status' => 'pending', 'is_active' => false]);

        $this->actingAs($finance)->post("/masters/customers/{$customer->id}/approve")->assertForbidden();
        $this->actingAs($finance)->post("/masters/customers/{$customer->id}/reject", ['reason' => 'no'])->assertForbidden();
        $this->assertSame('pending', $customer->fresh()->approval_status);
    }

    public function test_editing_an_already_approved_record_does_not_need_re_approval_and_active_can_be_toggled(): void
    {
        $finance = $this->financeUser();
        $customer = Customer::create([
            'code' => 'APR01', 'name' => 'Approved Co', 'approval_status' => 'approved', 'is_active' => true, 'sanction_status' => 'clear',
        ]);

        $this->actingAs($finance)->put("/masters/customers/{$customer->id}", [
            'name' => 'Approved Co Renamed', 'sanction_status' => 'clear', 'is_active' => '0',
        ])->assertRedirect();

        $customer->refresh();
        $this->assertSame('approved', $customer->approval_status, 'Editing an approved record must not reset its approval.');
        $this->assertFalse((bool) $customer->is_active, 'A non-admin may still deactivate an already-approved record.');
    }

    public function test_a_non_admin_editing_a_still_pending_record_cannot_switch_it_active(): void
    {
        $finance = $this->financeUser();
        $customer = Customer::create(['code' => 'PEND01', 'name' => 'Still Pending', 'approval_status' => 'pending', 'is_active' => false, 'sanction_status' => 'clear']);

        $this->actingAs($finance)->put("/masters/customers/{$customer->id}", [
            'name' => 'Still Pending', 'sanction_status' => 'clear', 'is_active' => '1',
        ])->assertRedirect();

        $this->assertFalse((bool) $customer->fresh()->is_active);
        $this->assertSame('pending', $customer->fresh()->approval_status);
    }

    public function test_a_pending_customer_is_not_offered_when_creating_a_job(): void
    {
        $admin = $this->admin();
        Customer::create(['code' => 'PEND01', 'name' => 'Not Yet Approved Customer', 'approval_status' => 'pending', 'is_active' => false]);
        Customer::create(['code' => 'APR01', 'name' => 'Already Approved Customer', 'approval_status' => 'approved', 'is_active' => true]);

        $response = $this->actingAs($admin)->get('/jobs/create')->assertOk();
        $response->assertDontSee('Not Yet Approved Customer');
        $response->assertSee('Already Approved Customer');
    }

    public function test_a_pending_customer_is_not_offered_when_creating_a_quotation(): void
    {
        $admin = $this->admin();
        Customer::create(['code' => 'PEND01', 'name' => 'Quote Pending Customer', 'approval_status' => 'pending', 'is_active' => false]);

        $response = $this->actingAs($admin)->get('/quotations/create')->assertOk();
        $response->assertDontSee('Quote Pending Customer');
    }

    public function test_a_pending_customer_never_gets_the_daily_status_report(): void
    {
        // The only email tied directly to a party record: it already only queries is_active customers,
        // which a pending record can never be, so approval and email-eligibility stay in sync automatically.
        Customer::create([
            'code' => 'PEND01', 'name' => 'Pending DSR Customer', 'approval_status' => 'pending', 'is_active' => false,
            'dsr_daily' => true, 'dsr_email' => 'pending@example.com',
        ]);

        \Illuminate\Support\Facades\Artisan::call('siam:send-dsr', ['--dry-run' => true]);
        $output = \Illuminate\Support\Facades\Artisan::output();

        $this->assertStringNotContainsString('Pending DSR Customer', $output);
    }

    public function test_the_list_page_shows_the_approval_column_and_the_pending_filter_works(): void
    {
        $admin = $this->admin();
        Customer::create(['code' => 'PEND01', 'name' => 'Filter Pending Co', 'approval_status' => 'pending', 'is_active' => false]);
        Customer::create(['code' => 'APR01', 'name' => 'Filter Approved Co', 'approval_status' => 'approved', 'is_active' => true]);

        $this->actingAs($admin)->get('/masters/customers')->assertOk()
            ->assertSee('Filter Pending Co')->assertSee('Filter Approved Co')->assertSee('Approval');

        $filtered = $this->actingAs($admin)->get('/masters/customers?status=pending')->assertOk();
        $filtered->assertSee('Filter Pending Co')->assertDontSee('Filter Approved Co');
    }

    public function test_the_edit_page_shows_approve_and_reject_buttons_only_to_someone_who_can_approve(): void
    {
        $customer = Customer::create(['code' => 'PEND01', 'name' => 'Buttons Test Co', 'approval_status' => 'pending', 'is_active' => false]);

        $adminView = $this->actingAs($this->admin())->get("/masters/customers/{$customer->id}/edit")->assertOk();
        $adminView->assertSee('Approve')->assertSee('Reject');

        $financeView = $this->actingAs($this->financeUser())->get("/masters/customers/{$customer->id}/edit")->assertOk();
        $financeView->assertDontSee('>Approve<', false);
        $financeView->assertSee('Waiting for approval');
    }

    public function test_admin_editing_a_pending_record_approves_it_as_part_of_that_save(): void
    {
        // Admin does not need a separate click on Approve - touching it through the ordinary edit form
        // and saving is enough, exactly as if they had used the Approve button.
        $admin = $this->admin();
        $customer = Customer::create(['code' => 'PEND01', 'name' => 'Pending Edited By Admin', 'approval_status' => 'pending', 'is_active' => false, 'sanction_status' => 'clear']);

        $this->actingAs($admin)->put("/masters/customers/{$customer->id}", [
            'name' => 'Pending Edited By Admin', 'sanction_status' => 'clear', 'is_active' => '1',
        ])->assertRedirect();

        $customer->refresh();
        $this->assertSame('approved', $customer->approval_status);
        $this->assertTrue($customer->is_active);
        $this->assertSame($admin->id, $customer->approved_by);
    }

    public function test_the_active_checkbox_is_hidden_entirely_from_a_non_admin_but_shown_to_admin(): void
    {
        $admin = $this->admin();
        $finance = $this->financeUser();

        $createAsAdmin = $this->actingAs($admin)->get('/masters/customers/create')->assertOk();
        $createAsAdmin->assertSee('id="f-is_active"', false);

        $createAsFinance = $this->actingAs($finance)->get('/masters/customers/create')->assertOk();
        $createAsFinance->assertDontSee('id="f-is_active"', false);

        $pending = Customer::create(['code' => 'PEND01', 'name' => 'Checkbox Test Co', 'approval_status' => 'pending', 'is_active' => false]);

        $editAsAdmin = $this->actingAs($admin)->get("/masters/customers/{$pending->id}/edit")->assertOk();
        $editAsAdmin->assertSee('id="f-is_active"', false);

        $editAsFinance = $this->actingAs($finance)->get("/masters/customers/{$pending->id}/edit")->assertOk();
        $editAsFinance->assertDontSee('id="f-is_active"', false);
    }

    public function test_the_active_checkbox_is_shown_to_a_non_admin_once_the_record_is_already_approved(): void
    {
        // Approval only ever matters once - a non-admin freely toggling Active on an already-approved
        // record (deactivating a customer no longer used, say) is ordinary editing, not re-approval.
        $approved = Customer::create(['code' => 'APR01', 'name' => 'Already Approved Checkbox Co', 'approval_status' => 'approved', 'is_active' => true]);

        $view = $this->actingAs($this->financeUser())->get("/masters/customers/{$approved->id}/edit")->assertOk();
        $view->assertSee('id="f-is_active"', false);
    }

    public function test_project_is_gated_the_same_way_as_the_other_four_registers(): void
    {
        $finance = $this->financeUser();
        $admin = $this->admin();

        $this->actingAs($finance)->post('/masters/projects', ['name' => 'Pending Project'])->assertRedirect();
        $this->assertDatabaseHas('projects', ['name' => 'Pending Project', 'approval_status' => 'pending', 'is_active' => 0]);

        $this->actingAs($admin)->post('/masters/projects', ['name' => 'Admin Project'])->assertRedirect();
        $project = \App\Models\Project::where('name', 'Admin Project')->firstOrFail();
        $this->assertSame('approved', $project->approval_status);
        $this->assertTrue($project->is_active);
    }

    public function test_all_four_registers_gate_new_records_the_same_way(): void
    {
        $finance = $this->financeUser();

        $this->actingAs($finance)->post('/masters/vendors', ['name' => 'Gate Test Vendor'])->assertRedirect();
        $this->actingAs($finance)->post('/masters/consignees', ['name' => 'Gate Test Consignee', 'sanction_status' => 'clear'])->assertRedirect();
        $this->actingAs($finance)->post('/masters/agents', ['name' => 'Gate Test Agent'])->assertRedirect();

        $this->assertDatabaseHas('vendors', ['name' => 'Gate Test Vendor', 'approval_status' => 'pending', 'is_active' => 0]);
        $this->assertDatabaseHas('consignees', ['name' => 'Gate Test Consignee', 'approval_status' => 'pending', 'is_active' => 0]);
        $this->assertDatabaseHas('agents', ['name' => 'Gate Test Agent', 'approval_status' => 'pending', 'is_active' => 0]);
    }

    public function test_existing_records_from_before_this_feature_stay_approved_and_usable(): void
    {
        // What the migration's backfill guarantees: nothing already in use silently stops working.
        $customer = Customer::where('is_active', true)->firstOrFail();
        $this->assertSame('approved', $customer->approval_status);
    }
}
