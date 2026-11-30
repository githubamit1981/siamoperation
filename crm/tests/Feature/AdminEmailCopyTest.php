<?php

namespace Tests\Feature;

use App\Jobs\DeliverTemplatedMail;
use App\Models\NotificationLog;
use App\Models\Quotation;
use App\Models\Setting;
use App\Models\User;
use App\Services\Mail\TemplatedMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Settings > Email > Admin email: a copy of every email the system sends, and a note when one does not go. */
class AdminEmailCopyTest extends TestCase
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

    /** @return Email[] */
    private function sent(): array
    {
        return array_map(fn ($m) => $m->getOriginalMessage(), app('mailer')->getSymfonyTransport()->messages()->all());
    }

    /** @return Email[] the messages that went to this address */
    private function to(string $address): array
    {
        return array_values(array_filter($this->sent(), fn (Email $m) => in_array($address, array_map(fn ($a) => $a->getAddress(), $m->getTo()), true)));
    }

    public function test_the_admin_addresses_are_saved_from_settings_tidied_and_checked(): void
    {
        $this->actingAs($this->admin())->put('/settings', ['mail_admin_copy' => ' Owner@Example.test,accounts@example.test , owner@example.test'])
            ->assertSessionHasNoErrors();
        $this->assertSame('owner@example.test, accounts@example.test', Setting::get('mail.admin_copy'));

        $this->actingAs($this->admin())->put('/settings', ['mail_admin_copy' => 'owner@example.test, not-an-email'])
            ->assertSessionHasErrors('mail_admin_copy');
        $this->assertSame('owner@example.test, accounts@example.test', Setting::get('mail.admin_copy'));

        $this->actingAs($this->admin())->get('/settings')->assertOk()->assertSee('Admin email: a copy of every email');
    }

    public function test_every_admin_address_gets_its_own_copy_with_the_details_and_the_attachment(): void
    {
        Setting::put('mail.admin_copy', 'owner@example.test, accounts@example.test', 'email');
        $quotation = Quotation::where('direction', 'sale')->firstOrFail();
        $quotation->update(['status' => 'draft']);

        $this->actingAs($this->admin())->post("/quotations/{$quotation->id}/email", ['to' => 'buyer@example.com'])->assertSessionHas('success');

        // The customer's email names only the customer.
        $original = $this->to('buyer@example.com');
        $this->assertCount(1, $original);
        $this->assertSame([], $original[0]->getBcc());

        // One separate copy to both admins, saying where it went, about what, by whom, with the PDF.
        $copies = $this->to('owner@example.test');
        $this->assertCount(1, $copies);
        $copy = $copies[0];
        $this->assertContains('accounts@example.test', array_map(fn ($a) => $a->getAddress(), $copy->getTo()));
        $this->assertStringStartsWith('[Copy] ', $copy->getSubject());
        $html = $copy->getHtmlBody();
        $this->assertStringContainsString('buyer@example.com', $html);
        $this->assertStringContainsString($quotation->quotation_no, $html);
        $this->assertStringContainsString($this->admin()->name, $html);
        // Besides the logo every email carries inline: the quotation PDF.
        $this->assertContains('application/pdf', array_map(fn ($a) => $a->getMediaType() . '/' . $a->getMediaSubtype(), $copy->getAttachments()));

        // The copy is not an email of its own in the log.
        $this->assertSame(1, NotificationLog::count());
    }

    public function test_no_copies_when_no_admin_address_is_set(): void
    {
        $quotation = Quotation::where('direction', 'sale')->firstOrFail();
        $quotation->update(['status' => 'draft']);

        $this->actingAs($this->admin())->post("/quotations/{$quotation->id}/email", ['to' => 'buyer@example.com']);

        $this->assertCount(1, $this->sent());
    }

    public function test_the_admins_hear_of_a_skipped_and_a_failed_email(): void
    {
        Setting::put('mail.admin_copy', 'owner@example.test', 'email');

        app(TemplatedMail::class)->skip('invoice.sent', 'The customer has no email address.', 'Acme Exports');
        $note = $this->to('owner@example.test');
        $this->assertCount(1, $note);
        $this->assertStringStartsWith('[Not sent - skipped] ', $note[0]->getSubject());
        $this->assertStringContainsString('The customer has no email address.', $note[0]->getHtmlBody());

        $log = NotificationLog::create(['template_key' => 'invoice.sent', 'to_email' => 'buyer@example.com', 'subject' => 'Invoice 1', 'body' => 'Hello', 'status' => 'queued']);
        (new DeliverTemplatedMail($log->id))->failed(new \RuntimeException('Connection refused'));
        $notes = $this->to('owner@example.test');
        $this->assertCount(2, $notes);
        $this->assertStringStartsWith('[Not sent - failed] ', $notes[1]->getSubject());
        $this->assertStringContainsString('Connection refused', $notes[1]->getHtmlBody());
    }

    public function test_a_password_link_is_never_copied(): void
    {
        Setting::put('mail.admin_copy', 'owner@example.test', 'email');
        $user = User::where('email', 'finance@example.com')->firstOrFail();

        $this->post('/forgot-password', ['email' => $user->email]);

        $this->assertCount(1, $this->to($user->email));
        $copy = $this->to('owner@example.test');
        $this->assertCount(1, $copy);
        $this->assertStringNotContainsString('reset-password', $copy[0]->getHtmlBody());
        $this->assertStringContainsString('personal sign-in or password link', $copy[0]->getHtmlBody());
    }

    public function test_a_broken_copy_never_stops_the_real_email(): void
    {
        Setting::put('mail.admin_copy', 'owner@example.test', 'email');
        $log = NotificationLog::create(['template_key' => 'invoice.sent', 'to_email' => 'buyer@example.com', 'subject' => 'Invoice 1', 'body' => 'Hello', 'status' => 'queued',
            'related_type' => 'App\\Models\\NoSuchModel', 'related_id' => 1]);

        (new DeliverTemplatedMail($log->id))->handle();

        $this->assertSame('sent', $log->fresh()->status);
        $this->assertCount(1, $this->to('buyer@example.com'));
    }
}
