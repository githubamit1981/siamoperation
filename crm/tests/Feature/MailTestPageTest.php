<?php

namespace Tests\Feature;

use App\Models\NotificationLog;
use App\Models\Permission;
use App\Models\User;
use App\Services\Mail\MailTester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The test-email page: sending straight away and through the queue, showing the server's answer, and who may use it. */
class MailTestPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = $this->user('admin@example.com');
    }

    private function user(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    public function test_the_page_shows_the_mail_setup_without_the_password_and_is_linked_from_the_email_log(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.example-host.test', 'mail.mailers.smtp.port' => 465, 'mail.mailers.smtp.username' => 'crm@example-host.test', 'mail.mailers.smtp.password' => 'SuperSecret123']);

        $this->actingAs($this->admin)->get('/notifications/test')->assertOk()
            ->assertSee('Test email')->assertSee('mail.example-host.test')->assertSee('crm@example-host.test')->assertSee($this->admin->email)
            ->assertDontSee('SuperSecret123');

        $this->actingAs($this->admin)->get('/notifications')->assertOk()->assertSee('Send a test email');
    }

    public function test_a_mailer_that_only_writes_to_a_file_is_called_out(): void
    {
        config(['mail.default' => 'log']);

        $this->actingAs($this->admin)->get('/notifications/test')->assertOk()->assertSee('Mail is not connected');
    }

    public function test_a_direct_test_is_sent_at_once_and_recorded(): void
    {
        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'someone@example.org', 'method' => 'direct'])->assertRedirect('/notifications/test');

        $log = NotificationLog::where('template_key', MailTester::DIRECT)->firstOrFail();
        $this->assertSame('sent', $log->status);
        $this->assertSame('someone@example.org', $log->to_email);
        $this->assertStringContainsString($this->admin->name, $log->body);
        $this->assertSame($this->admin->id, $log->sent_by);
        $this->actingAs($this->admin)->get('/notifications/test')->assertSee('someone@example.org')->assertSee('Direct')->assertSee('Sent');
    }

    public function test_the_mailer_that_delivers_nothing_says_so_instead_of_claiming_success(): void
    {
        config(['mail.default' => 'array']);

        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'someone@example.org', 'method' => 'direct'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'nothing was delivered'));
    }

    public function test_a_mail_server_that_cannot_be_reached_shows_its_own_error_and_is_logged_as_failed(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.scheme' => null, 'mail.mailers.smtp.timeout' => 2]);

        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'someone@example.org', 'method' => 'direct'])
            ->assertSessionHas('error', fn ($m) => str_starts_with($m, 'The mail server refused it: ') && strlen($m) > 40);

        $log = NotificationLog::where('template_key', MailTester::DIRECT)->firstOrFail();
        $this->assertSame('failed', $log->status);
        $this->assertNotEmpty($log->error);

        $this->actingAs($this->admin)->get('/notifications/test')->assertSee('Failed');
    }

    public function test_a_queued_test_goes_through_the_same_delivery_job_as_real_email(): void
    {
        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'someone@example.org', 'method' => 'queued'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'scheduler'));

        $log = NotificationLog::where('template_key', MailTester::QUEUED)->firstOrFail();
        $this->assertSame('sent', $log->status, 'the test queue runs at once; on the server the scheduler delivers it within a minute');
        $this->actingAs($this->admin)->get('/notifications/test')->assertSee('Queue');
    }

    public function test_a_queued_test_stays_waiting_until_the_queue_runs(): void
    {
        config(['queue.default' => 'database']);

        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'someone@example.org', 'method' => 'queued']);

        $this->assertSame('queued', NotificationLog::where('template_key', MailTester::QUEUED)->firstOrFail()->status);
        $this->actingAs($this->admin)->get('/notifications/test')->assertSee('Waiting')->assertSee('scheduler cron line');
    }

    public function test_the_address_and_the_method_are_validated(): void
    {
        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'not-an-email', 'method' => 'direct'])->assertSessionHasErrors('to');
        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'a@example.org', 'method' => 'both'])->assertSessionHasErrors('method');
        $this->actingAs($this->admin)->post('/notifications/test', ['method' => 'direct'])->assertSessionHasErrors('to');
        $this->assertSame(0, NotificationLog::whereIn('template_key', [MailTester::DIRECT, MailTester::QUEUED])->count());
    }

    public function test_only_the_admin_role_can_use_it_even_when_others_are_given_the_settings_permissions(): void
    {
        foreach (['finance@example.com', 'road.admin@example.com'] as $email) {
            $this->actingAs($this->user($email))->get('/notifications/test')->assertForbidden();
            $this->actingAs($this->user($email))->post('/notifications/test', ['to' => 'a@example.org', 'method' => 'direct'])->assertForbidden();
        }

        // Given both settings permissions, Finance can open the Email log, but not the test tool, and sees no button for it.
        $finance = $this->user('finance@example.com');
        $finance->permissionOverrides()->attach(Permission::whereIn('name', ['settings.view', 'settings.edit'])->pluck('id')->mapWithKeys(fn ($id) => [$id => ['granted' => true]])->all());
        $finance = $finance->fresh();

        $this->actingAs($finance)->get('/notifications')->assertOk()->assertDontSee('Send a test email');
        $this->actingAs($finance)->get('/notifications/test')->assertForbidden();
        $this->actingAs($finance)->post('/notifications/test', ['to' => 'a@example.org', 'method' => 'direct'])->assertForbidden();
        $this->assertSame(0, NotificationLog::where('template_key', MailTester::DIRECT)->count());
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/notifications/test')->assertRedirect('/login');
        $this->post('/notifications/test', ['to' => 'a@example.org', 'method' => 'direct'])->assertRedirect('/login');
    }

    // ------------------------------------------------------------------ the company logo at the top of every email

    private function sentMessages(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->all();
    }

    public function test_every_email_carries_the_company_logo_inside_the_message(): void
    {
        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'someone@example.org', 'method' => 'direct'])->assertRedirect();
        $this->actingAs($this->admin)->post('/notifications/test', ['to' => 'someone@example.org', 'method' => 'queued'])->assertRedirect();

        $sent = $this->sentMessages();
        $this->assertCount(2, $sent, 'one email straight away, one through the real delivery job');

        foreach ($sent as $message) {
            $raw = $message->toString();
            $this->assertStringContainsString('image/png', $raw, 'the logo is attached to the message');
            $this->assertStringContainsString('Content-ID', $raw);
            $this->assertMatchesRegularExpression('/<img src=3D"cid:|<img src="cid:/', $raw, 'and the picture at the top points at it');
        }
    }

    public function test_the_logo_comes_before_the_words_of_the_email(): void
    {
        $html = view('emails.templated', ['body' => "Dear customer,\n\nYour job is booked.", 'subject' => 'Booked'])->render();

        $this->assertLessThan(strpos($html, 'Dear customer'), strpos($html, '<img'), 'the logo is at the very top');
        $this->assertStringContainsString('/images/logo.png', $html, 'shown from the site address where it is previewed outside a message');
    }

    public function test_an_email_without_a_logo_file_still_shows_the_company_name_at_the_top(): void
    {
        $logo = public_path('images/logo.png');
        $moved = $logo . '.hidden';
        rename($logo, $moved);

        try {
            $html = view('emails.templated', ['body' => 'Hello', 'subject' => 'Hi'])->render();
            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringContainsString(config('app.name'), $html);
        } finally {
            rename($moved, $logo);
        }
    }
}
