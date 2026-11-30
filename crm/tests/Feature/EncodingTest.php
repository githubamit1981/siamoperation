<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The site works in UTF-8 end to end, so text in any language is stored, shown and downloaded unchanged. */
class EncodingTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = [
        'Hindi' => 'हिन्दी लॉजिस्टिक्स', 'Bengali' => 'বাংলা পরিবহন', 'Tamil' => 'தமிழ் சரக்கு', 'Arabic' => 'شركة الشحن',
        'Chinese' => '中国物流公司', 'Japanese' => '日本の物流', 'Russian' => 'Русская логистика', 'Emoji' => 'Cargo 🚚📦',
    ];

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

    public function test_text_in_any_language_is_stored_and_shown_unchanged(): void
    {
        foreach (self::NAMES as $language => $name) {
            $customer = Customer::create(['code' => 'ENC-' . $language, 'name' => $name, 'is_active' => true, 'sanction_status' => 'clear']);
            $this->assertSame($name, Customer::find($customer->id)->name, "{$language} came back changed");
        }

        $page = $this->actingAs($this->admin())->get('/masters/customers?per_page=100')->assertOk();
        $this->assertStringContainsStringIgnoringCase('charset=utf-8', (string) $page->headers->get('Content-Type'));
        $this->assertStringContainsString('<meta charset="utf-8">', $page->getContent());
        foreach (self::NAMES as $name) {
            $page->assertSee($name);
        }
    }

    public function test_csv_downloads_are_marked_utf8_so_excel_reads_any_language(): void
    {
        // Mid-month, so "today's" invoice falls inside "this month" whatever day the suite runs (see BillingNotesAndReturnsTest).
        $this->travelTo(now()->startOfMonth()->addDays(14)->setTime(12, 0));
        $job = \App\Models\Job::whereHas('customer')->firstOrFail();
        $job->customer->update(['name' => self::NAMES['Hindi']]);
        \App\Models\Invoice::create(['invoice_no' => 'ENC/1', 'billing_entity_id' => $job->billing_entity_id, 'job_id' => $job->id, 'customer_id' => $job->customer_id,
            'type' => 'tax', 'invoice_date' => now(), 'grand_total' => 100, 'grand_total_inr' => 100, 'basic_total' => 100, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1]);

        $from = now()->startOfMonth()->toDateString();
        $to = now()->endOfMonth()->toDateString();
        $csv = $this->actingAs($this->admin())->get("/reports/gst-register?from={$from}&to={$to}&export=csv")->assertOk();

        $this->assertStringContainsStringIgnoringCase('charset=utf-8', (string) $csv->headers->get('Content-Type'));
        $body = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body, 'the UTF-8 mark Excel needs');
        $this->assertStringContainsString(self::NAMES['Hindi'], $body);
    }
}
