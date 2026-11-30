<?php

namespace Tests\Feature;

use App\Models\CostSheet;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The gate before any portal opens (P6-GATE-01): one customer or transporter must never see another's records,
 * and neither audience may reach the other's screens. Every portal route is exercised with ids that belong to
 * someone else.
 */
class PortalIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Customer $alpha;

    private Customer $bravo;

    private User $alphaUser;

    private User $bravoUser;

    private Job $alphaJob;

    private Job $bravoJob;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        [$this->alpha, $this->bravo] = Customer::query()->whereHas('jobs')->limit(2)->get()->all();
        $this->alphaJob = Job::where('customer_id', $this->alpha->id)->firstOrFail();
        $this->bravoJob = Job::where('customer_id', $this->bravo->id)->firstOrFail();

        $this->alphaUser = $this->portalUser('alpha@customer.test', Role::CUSTOMER, ['customer_id' => $this->alpha->id]);
        $this->bravoUser = $this->portalUser('bravo@customer.test', Role::CUSTOMER, ['customer_id' => $this->bravo->id]);
    }

    private function portalUser(string $email, string $role, array $link): User
    {
        return User::create([
            'name' => 'Portal ' . $email, 'email' => $email, 'password' => 'Portal#Pass2026',
            'role_id' => Role::where('slug', $role)->value('id'), 'timezone' => 'Asia/Kolkata',
            'is_active' => true, 'must_change_password' => false,
        ] + $link);
    }

    private function invoiceFor(Customer $customer, Job $job, string $status = 'issued', string $type = 'tax', ?string $no = null): Invoice
    {
        return Invoice::create([
            'invoice_no' => $no ?? 'PT/' . uniqid(), 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id,
            'customer_id' => $customer->id, 'type' => $type, 'invoice_date' => now(), 'due_date' => now()->addDays(30),
            'grand_total' => 1180, 'grand_total_inr' => 1180, 'basic_total' => 1000, 'paid_amount' => 0, 'status' => $status, 'exchange_rate' => 1,
        ]);
    }

    private function sharedFile(Job $job, bool $visible): Document
    {
        Storage::disk('local')->put("documents/jobs/{$job->id}/f-" . ($visible ? 'v' : 'h') . '.pdf', '%PDF-1.4 test');

        return Document::create([
            'documentable_type' => Job::class, 'documentable_id' => $job->id, 'title' => $visible ? 'Shared packing list' : 'Internal cost note',
            'file_path' => "documents/jobs/{$job->id}/f-" . ($visible ? 'v' : 'h') . '.pdf', 'original_name' => 'f.pdf', 'mime_type' => 'application/pdf',
            'size_bytes' => 12, 'version' => 1, 'is_customer_visible' => $visible,
        ]);
    }

    // ---- a customer sees their own, and only their own -------------------------------------------

    public function test_a_customer_sees_their_own_shipments_and_gets_not_found_for_anyone_elses(): void
    {
        $this->actingAs($this->alphaUser)->get("/portal/shipments/{$this->alphaJob->id}")->assertOk()->assertSee($this->alphaJob->job_no);
        $this->actingAs($this->alphaUser)->get("/portal/shipments/{$this->bravoJob->id}")->assertNotFound();
        $this->actingAs($this->bravoUser)->get("/portal/shipments/{$this->alphaJob->id}")->assertNotFound();
    }

    public function test_walking_every_job_id_only_the_customers_own_ever_open(): void
    {
        foreach (Job::all() as $job) {
            $mine = $job->customer_id === $this->alpha->id || $job->billing_to_customer_id === $this->alpha->id;
            $this->actingAs($this->alphaUser)->get("/portal/shipments/{$job->id}")->assertStatus($mine ? 200 : 404);
        }
    }

    public function test_the_shipment_list_holds_only_the_customers_jobs(): void
    {
        $listed = collect($this->actingAs($this->alphaUser)->get('/portal/shipments')->assertOk()->viewData('jobs')->items())->pluck('id');

        $this->assertTrue($listed->contains($this->alphaJob->id));
        $this->assertFalse($listed->contains($this->bravoJob->id));

        // Searching for another customer's job number finds nothing.
        $found = $this->actingAs($this->alphaUser)->get('/portal/shipments?q=' . urlencode($this->bravoJob->job_no))->assertOk()->viewData('jobs');
        $this->assertSame(0, $found->total());
    }

    public function test_a_job_billed_to_the_customer_shows_up_for_them(): void
    {
        $this->bravoJob->update(['billing_to_customer_id' => $this->alpha->id]);

        $this->actingAs($this->alphaUser)->get("/portal/shipments/{$this->bravoJob->id}")->assertOk();
    }

    public function test_the_job_page_shows_no_internal_figures_or_notes(): void
    {
        $this->alphaJob->notes()->create(['body' => 'INTERNAL: margin is thin on this one', 'is_internal' => true, 'created_by' => 1]);
        $this->alphaJob->update(['remarks' => 'INTERNAL remark about the customer']);
        $sheet = CostSheet::where('job_id', $this->alphaJob->id)->first();

        $page = $this->actingAs($this->alphaUser)->get("/portal/shipments/{$this->alphaJob->id}")->assertOk();

        // What the customer can read: the page styles (which say "margin" for spacing) are not shown to anyone.
        $text = strip_tags(preg_replace('~<(style|script)\b.*?</\1>~si', '', $page->getContent()));
        foreach (['INTERNAL', 'margin', 'Cost sheet', 'Profit'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
        }
        if ($sheet) {
            $page->assertDontSee(number_format((float) $sheet->cost_total_inr, 2));
        }
    }

    // ---- invoices --------------------------------------------------------------------------------

    public function test_a_customer_downloads_only_their_own_issued_invoices(): void
    {
        $mine = $this->invoiceFor($this->alpha, $this->alphaJob);
        $theirs = $this->invoiceFor($this->bravo, $this->bravoJob);

        $this->actingAs($this->alphaUser)->get("/portal/invoices/{$mine->id}/pdf")->assertOk();
        $this->actingAs($this->alphaUser)->get("/portal/invoices/{$theirs->id}/pdf")->assertNotFound();

        $list = $this->actingAs($this->alphaUser)->get('/portal/invoices')->assertOk();
        $list->assertSee($mine->invoice_no)->assertDontSee($theirs->invoice_no);
    }

    public function test_drafts_proformas_and_cancelled_invoices_are_never_shown(): void
    {
        $draft = $this->invoiceFor($this->alpha, $this->alphaJob, 'draft', 'tax', 'DRAFT-ALPHA');
        $proforma = $this->invoiceFor($this->alpha, $this->alphaJob, 'issued', 'proforma', 'PRO-ALPHA');
        $cancelled = $this->invoiceFor($this->alpha, $this->alphaJob, 'cancelled', 'tax', 'CAN-ALPHA');

        foreach ([$draft, $proforma, $cancelled] as $invoice) {
            $this->actingAs($this->alphaUser)->get("/portal/invoices/{$invoice->id}/pdf")->assertNotFound();
        }

        $this->actingAs($this->alphaUser)->get('/portal/invoices')->assertOk()
            ->assertDontSee('DRAFT-ALPHA')->assertDontSee('PRO-ALPHA')->assertDontSee('CAN-ALPHA');
    }

    public function test_the_statement_and_home_totals_count_only_the_customers_own_money(): void
    {
        $this->invoiceFor($this->alpha, $this->alphaJob);
        $this->invoiceFor($this->bravo, $this->bravoJob)->update(['grand_total_inr' => 99999, 'grand_total' => 99999]);

        $statement = $this->actingAs($this->alphaUser)->get('/portal/statement')->assertOk();

        $this->assertEqualsWithDelta(1180.0, (float) $statement->viewData('outstanding'), 0.01);
        $this->assertSame(0, collect($statement->viewData('invoices'))->where('customer_id', $this->bravo->id)->count());
        $this->assertSame(0, collect($statement->viewData('receipts'))->where('customer_id', $this->bravo->id)->count());
    }

    // ---- documents -----------------------------------------------------------------------------------

    public function test_only_files_staff_shared_can_be_downloaded_and_only_for_the_owner(): void
    {
        Storage::fake('local');
        $shared = $this->sharedFile($this->alphaJob, true);
        $hidden = $this->sharedFile($this->alphaJob, false);
        $others = $this->sharedFile($this->bravoJob, true);

        $this->actingAs($this->alphaUser)->get("/portal/documents/{$shared->id}")->assertOk();
        $this->actingAs($this->alphaUser)->get("/portal/documents/{$hidden->id}")->assertNotFound();
        $this->actingAs($this->alphaUser)->get("/portal/documents/{$others->id}")->assertNotFound();
        $this->actingAs($this->bravoUser)->get("/portal/documents/{$shared->id}")->assertNotFound();

        $page = $this->actingAs($this->alphaUser)->get("/portal/shipments/{$this->alphaJob->id}")->assertOk();
        $page->assertSee('Shared packing list')->assertDontSee('Internal cost note');
    }

    // ---- walls between audiences -------------------------------------------------------------------------

    public function test_a_portal_user_is_turned_away_from_every_internal_screen(): void
    {
        $job = $this->alphaJob;
        $internal = ['/dashboard', '/jobs', "/jobs/{$job->id}", "/jobs/{$job->id}/edit", '/vehicles', '/lr', '/invoices', '/receipts', '/cost-sheets',
            '/expenses', '/vendor-bills', '/detention', '/reports', '/reports/gst-register', '/masters', '/masters/customers', '/users', '/roles',
            '/audit', '/backups', '/settings', '/notifications', '/imports', '/templates', '/trade-lanes', '/compliance', '/quotations', "/jobs/{$job->id}/documents",
            '/fleet-expiry', '/detention/alerts'];

        foreach ($internal as $url) {
            $this->actingAs($this->alphaUser)->get($url)->assertRedirect(route('portal.home'));
        }
    }

    public function test_a_portal_user_cannot_write_to_internal_routes(): void
    {
        $before = Job::count();

        $this->actingAs($this->alphaUser)->post('/jobs', ['job_date' => now()->toDateString()])->assertRedirect(route('portal.home'));
        $this->actingAs($this->alphaUser)->delete("/jobs/{$this->alphaJob->id}")->assertRedirect(route('portal.home'));
        $this->actingAs($this->alphaUser)->patch("/jobs/{$this->alphaJob->id}/status", ['status' => 'closed'])->assertRedirect(route('portal.home'));
        $this->actingAs($this->alphaUser)->post('/users', ['name' => 'x'])->assertRedirect(route('portal.home'));

        $this->assertSame($before, Job::count());
        $this->assertNotSame('closed', $this->alphaJob->fresh()->status);
    }

    public function test_staff_can_never_open_a_portal_page(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();

        foreach (['/portal', '/portal/shipments', "/portal/shipments/{$this->alphaJob->id}", '/portal/invoices', '/portal/statement', '/portal/trips', '/portal/bills'] as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }
    }

    public function test_a_portal_user_can_still_reach_their_profile_and_sign_out(): void
    {
        $this->actingAs($this->alphaUser)->get('/profile')->assertOk()->assertSee('Customer Portal');
        // A customer goes back to the customer sign-in page, not the staff one.
        $this->actingAs($this->alphaUser)->post('/logout')->assertRedirect(route('customer.login'));
    }

    public function test_the_root_and_login_send_a_portal_user_to_the_portal(): void
    {
        $this->actingAs($this->alphaUser)->get('/')->assertRedirect(route('portal.home'));

        auth()->logout();
        $this->post('/login', ['email' => 'alpha@customer.test', 'password' => 'Portal#Pass2026'])->assertRedirect(route('portal.home'));
    }

    // ---- accounts must be tied to a party ---------------------------------------------------------------------------

    public function test_a_customer_login_without_a_linked_customer_sees_nothing(): void
    {
        $orphan = $this->portalUser('orphan@customer.test', Role::CUSTOMER, []);

        // Such a login cannot be signed in at all: it is signed out and sent to the customer sign-in page.
        foreach (['/portal', '/portal/shipments', '/portal/invoices', '/portal/statement'] as $url) {
            $this->actingAs($orphan)->get($url)->assertRedirect(route('customer.login'));
            $this->assertGuest();
        }
    }

    public function test_the_user_form_requires_the_link_for_a_portal_role_and_drops_it_for_staff(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->forceFill(['must_change_password' => false])->save();
        $payload = fn (string $email, string $role, array $extra = []) => $extra + [
            'name' => 'New Person', 'email' => $email, 'role_id' => Role::where('slug', $role)->value('id'), 'timezone' => 'Asia/Kolkata', 'is_active' => 1,
        ];

        $this->actingAs($admin)->post('/users', $payload('a@x.test', Role::CUSTOMER))->assertSessionHasErrors('customer_id');
        $this->actingAs($admin)->post('/users', $payload('b@x.test', Role::TRANSPORTER))->assertSessionHasErrors('vendor_id');

        $this->actingAs($admin)->post('/users', $payload('c@x.test', Role::CUSTOMER, ['customer_id' => $this->alpha->id]))->assertSessionHasNoErrors();
        $this->assertSame($this->alpha->id, User::where('email', 'c@x.test')->firstOrFail()->customer_id);

        // A staff role never keeps a portal link, even if one is sent.
        $this->actingAs($admin)->post('/users', $payload('d@x.test', Role::OPERATION, ['customer_id' => $this->alpha->id]))->assertSessionHasNoErrors();
        $this->assertNull(User::where('email', 'd@x.test')->firstOrFail()->customer_id);
    }

    public function test_a_portal_role_holds_no_internal_permissions(): void
    {
        foreach ([Role::CUSTOMER, Role::TRANSPORTER] as $slug) {
            $this->assertSame(0, Role::where('slug', $slug)->firstOrFail()->permissions()->count());
        }
    }

    // ---- transporter portal ---------------------------------------------------------------------------------------------

    private function transporters(): array
    {
        $vendors = Vendor::where('is_transporter', true)->limit(2)->get();
        $this->assertCount(2, $vendors);

        return [
            $vendors[0], $vendors[1],
            $this->portalUser('t1@transport.test', Role::TRANSPORTER, ['vendor_id' => $vendors[0]->id]),
            $this->portalUser('t2@transport.test', Role::TRANSPORTER, ['vendor_id' => $vendors[1]->id]),
        ];
    }

    public function test_a_transporter_sees_only_their_own_trips_and_bills(): void
    {
        [$one, $two, $userOne, $userTwo] = $this->transporters();
        $vehicles = JobVehicle::limit(2)->get();
        $vehicles[0]->update(['transporter_id' => $one->id, 'vehicle_no' => 'WB-ONE-0001']);
        $vehicles[1]->update(['transporter_id' => $two->id, 'vehicle_no' => 'WB-TWO-0002']);

        $billOne = VendorBill::create(['vendor_id' => $one->id, 'job_id' => $vehicles[0]->job_id, 'bill_no' => 'VB-ONE', 'bill_date' => now(), 'payable_amount' => 500, 'paid_amount' => 0, 'status' => 'approved']);
        VendorBill::create(['vendor_id' => $two->id, 'job_id' => $vehicles[1]->job_id, 'bill_no' => 'VB-TWO', 'bill_date' => now(), 'payable_amount' => 900, 'paid_amount' => 0, 'status' => 'approved']);
        VendorBill::create(['vendor_id' => $one->id, 'job_id' => $vehicles[0]->job_id, 'bill_no' => 'VB-ONE-DRAFT', 'bill_date' => now(), 'payable_amount' => 100, 'paid_amount' => 0, 'status' => 'draft']);

        $this->actingAs($userOne)->get('/portal/trips')->assertOk()->assertSee('WB-ONE-0001')->assertDontSee('WB-TWO-0002');
        $this->actingAs($userTwo)->get('/portal/trips')->assertOk()->assertSee('WB-TWO-0002')->assertDontSee('WB-ONE-0001');

        $this->actingAs($userOne)->get('/portal/bills')->assertOk()->assertSee('VB-ONE')->assertDontSee('VB-TWO')->assertDontSee('VB-ONE-DRAFT');
        $this->assertSame($billOne->id, $this->actingAs($userOne)->get('/portal/bills')->viewData('bills')->first()->id);

        $home = $this->actingAs($userOne)->get('/portal')->assertOk();
        $this->assertEqualsWithDelta(500.0, (float) $home->viewData('unpaid'), 0.01);
    }

    public function test_customers_and_transporters_cannot_use_each_others_screens(): void
    {
        [, , $transporter] = $this->transporters();

        foreach (['/portal/shipments', '/portal/invoices', '/portal/statement', "/portal/shipments/{$this->alphaJob->id}"] as $url) {
            $this->actingAs($transporter)->get($url)->assertForbidden();
        }

        foreach (['/portal/trips', '/portal/bills'] as $url) {
            $this->actingAs($this->alphaUser)->get($url)->assertForbidden();
        }
    }

    public function test_a_transporter_is_walled_off_from_internal_screens_too(): void
    {
        [, , $transporter] = $this->transporters();

        foreach (['/dashboard', '/jobs', '/vendor-bills', '/detention', '/masters/vendors'] as $url) {
            $this->actingAs($transporter)->get($url)->assertRedirect(route('portal.home'));
        }
    }

    public function test_a_deactivated_portal_user_cannot_sign_in(): void
    {
        $this->alphaUser->update(['is_active' => false]);

        $this->post('/login', ['email' => 'alpha@customer.test', 'password' => 'Portal#Pass2026'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
