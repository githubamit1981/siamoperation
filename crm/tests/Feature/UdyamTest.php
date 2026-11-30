<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Consignee;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Services\Payables\MsmePayments;
use App\Support\ActionQueue;
use App\Support\TaxIds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Udyam (MSME) number on every kind of party, on the bill, and the 45-day rule for MSME vendors. */
class UdyamTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($this->admin);
    }

    public function test_the_number_is_checked_and_kept_in_one_form(): void
    {
        $this->assertTrue(TaxIds::isUdyam('UDYAM-WB-10-0039729'));
        $this->assertTrue(TaxIds::isUdyam('udyam wb 10 0039729'));
        $this->assertFalse(TaxIds::isUdyam('UDYAM-WB-10-003972'));
        $this->assertFalse(TaxIds::isUdyam('UAM-WB-10-0039729'));
        $this->assertSame('UDYAM-WB-10-0039729', TaxIds::normaliseUdyam('udyamwb100039729'));
    }

    public function test_every_kind_of_party_takes_a_udyam_number_and_category(): void
    {
        $parties = [
            'customers' => [Customer::class, ['sanction_status' => 'clear']],
            'consignees' => [Consignee::class, ['sanction_status' => 'clear']],
            'vendors' => [Vendor::class, []],
            'agents' => [Agent::class, []],
        ];

        foreach ($parties as $type => [$model, $extra]) {
            $name = 'Udyam ' . $type;
            $this->post("/masters/{$type}", ['name' => $name, 'udyam_no' => 'udyam-wb-10-0039729', 'msme_category' => 'small'] + $extra)->assertSessionHasNoErrors();
            $party = $model::where('name', $name)->firstOrFail();
            $this->assertSame('UDYAM-WB-10-0039729', $party->udyam_no, $type);
            $this->assertSame('small', $party->msme_category, $type);

            $this->post("/masters/{$type}", ['name' => $name . ' bad', 'udyam_no' => 'UDYAM-123', 'msme_category' => 'small'] + $extra)->assertSessionHasErrors('udyam_no');
            $this->post("/masters/{$type}", ['name' => $name . ' no cat', 'udyam_no' => 'UDYAM-WB-10-0039729'] + $extra)->assertSessionHasErrors('msme_category');
        }
    }

    public function test_the_customers_number_prints_on_the_bill(): void
    {
        $sheet = \App\Models\CostSheet::firstOrFail();
        $sheet->job->customer->update(['udyam_no' => 'UDYAM-MH-20-0001234', 'msme_category' => 'micro']);

        foreach (app(\App\Services\Billing\BillingGate::class)->check($sheet->job)['missing'] as $type) {
            $sheet->job->documentSubmissions()->create(['document_type_id' => $type->id, 'state' => 'received', 'received_on' => now()->toDateString()]);
        }
        $invoice = app(\App\Services\Billing\InvoiceBuilder::class)->draftFromJob($sheet->job->fresh(), $this->admin->id);

        $this->get("/invoices/{$invoice->id}/print")->assertOk()->assertSee('UDYAM-MH-20-0001234')->assertSee('Micro');
    }

    public function test_msme_vendor_bills_are_alerted_at_and_after_45_days(): void
    {
        $vendor = Vendor::firstOrFail();
        $vendor->update(['udyam_no' => 'UDYAM-WB-10-0039729', 'msme_category' => 'micro']);
        $bill = fn (string $no, int $daysAgo, string $status = 'approved') => VendorBill::create([
            'vendor_id' => $vendor->id, 'bill_no' => $no, 'bill_date' => now()->subDays($daysAgo), 'due_date' => now(), 'basic_amount' => 100,
            'total_amount' => 100, 'payable_amount' => 100, 'paid_amount' => 0, 'status' => $status, 'exchange_rate' => 1,
            'cgst_amount' => 0, 'sgst_amount' => 0, 'igst_amount' => 0, 'tds_amount' => 0, 'debit_note_amount' => 0,
        ]);

        $late = $bill('MS/1', 50);
        $bill('MS/2', 40);
        $bill('MS/3', 10);
        $bill('MS/4', 60, 'paid');

        $counts = app(MsmePayments::class)->alerts();
        $this->assertSame(1, $counts['late']);
        $this->assertSame(1, $counts['soon']);

        ActionQueue::forget($this->admin);
        $keys = array_column(ActionQueue::for($this->admin), 'key');
        $this->assertContains('msme-late', $keys);
        $this->assertContains('msme-soon', $keys);

        $this->get('/vendor-bills?msme=late')->assertOk()->assertSee('MS/1')->assertDontSee('MS/2');
        $this->get("/vendor-bills/{$late->id}")->assertOk()->assertSee('MSME · pay by')->assertSee('late');

        // A vendor without a Udyam number is not chased under the MSME rule.
        $vendor->update(['udyam_no' => null, 'msme_category' => null]);
        $this->assertSame(['late' => 0, 'soon' => 0], app(MsmePayments::class)->alerts());
    }

    public function test_a_portal_signup_carries_the_number_to_the_customer(): void
    {
        $signup = new \App\Models\CustomerSignup();
        $signup->forceFill(['company_name' => 'Small Works', 'udyam_no' => 'UDYAM-WB-10-0039729', 'msme_category' => 'small', 'email' => 'sw@example.com',
            'address' => 'Kolkata', 'city' => 'Kolkata', 'country_id' => \App\Models\Country::where('iso2', 'IN')->value('id'), 'contact_name' => 'A', 'mobile' => '9800000000', 'password' => bcrypt('secret-pass-1'),
            'status' => \App\Models\CustomerSignup::PENDING])->save();

        app(\App\Services\Portal\CustomerSignups::class)->approve($signup->fresh(), $this->admin, true);

        $customer = Customer::where('name', 'Small Works')->firstOrFail();
        $this->assertSame('UDYAM-WB-10-0039729', $customer->udyam_no);
        $this->assertSame('small', $customer->msme_category);
    }
}
