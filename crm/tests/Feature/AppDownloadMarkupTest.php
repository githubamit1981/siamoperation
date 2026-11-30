<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The markup contract the phone app's bridge relies on: a[data-download] opens the file in the native viewer,
 * a[data-download][data-share] opens the share sheet. Browsers ignore both attributes.
 */
class AppDownloadMarkupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function client(Job $job): User
    {
        return User::create([
            'name' => 'Client', 'email' => 'client@customer.test', 'password' => 'Portal#Pass2026',
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => $job->customer_id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    private function invoice(Job $job): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'SLTR2627/' . random_int(500, 999), 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id,
            'customer_id' => $job->customer_id, 'type' => 'tax', 'invoice_date' => now()->subDays(5), 'due_date' => now()->addDays(25),
            'grand_total' => 11800, 'grand_total_inr' => 11800, 'basic_total' => 10000, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1,
        ]);
    }

    /** The opening tag of the first link to $href that carries data-download. */
    private function assertMarked(string $html, string $href, bool $share = false): void
    {
        $this->assertSame(1, preg_match('/<a\b[^>]*\bdata-download\b[^>]*href="' . preg_quote($href, '/') . '"[^>]*>|<a\b[^>]*href="' . preg_quote($href, '/') . '"[^>]*\bdata-download\b[^>]*>/', $html, $m), "No data-download link to {$href}");
        $this->assertSame($share, str_contains($m[0], 'data-share'), "data-share on {$href}");
    }

    public function test_the_staff_invoice_and_quotation_pdf_links_are_marked(): void
    {
        $job = Job::whereHas('vehicles')->firstOrFail();
        $invoice = $this->invoice($job);
        $quotation = Quotation::where('direction', 'sale')->firstOrFail();

        $this->actingAs($this->admin());
        $this->assertMarked($this->get(route('invoices.show', $invoice))->assertOk()->getContent(), route('invoices.pdf', $invoice));
        $this->assertMarked($this->get(route('quotations.show', $quotation))->assertOk()->getContent(), route('quotations.pdf', $quotation));
    }

    public function test_the_job_list_excel_export_is_marked_for_sharing(): void
    {
        $this->actingAs($this->admin());
        $html = $this->get(route('jobs.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<a data-download data-share href="[^"]*export=xlsx/', $html);
    }

    public function test_the_portal_invoice_list_marks_each_pdf_and_the_shipment_zip_is_shared(): void
    {
        $job = Job::whereHas('vehicles')->whereHas('customer')->firstOrFail();
        $invoice = $this->invoice($job);
        $other = $this->invoice($job);

        $this->actingAs($this->client($job));
        $html = $this->get(route('portal.invoices'))->assertOk()->getContent();
        $this->assertMarked($html, route('portal.invoices.pdf', $invoice->id));
        $this->assertMarked($html, route('portal.invoices.pdf', $other->id));

        $this->assertMarked($this->get(route('portal.job', $job->id))->assertOk()->getContent(), route('portal.job.zip', $job->id), share: true);
    }
}
