<?php

namespace Tests\Feature;

use App\Jobs\SendPushMessage;
use App\Models\AppDevice;
use App\Models\Customer;
use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobVehicle;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\PortalNotification;
use App\Models\Role;
use App\Models\User;
use App\Services\Mail\PortalMailer;
use App\Support\PasswordFingerprint;
use Illuminate\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AppPushHooksTest extends TestCase
{
    use RefreshDatabase;

    private Job $job;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['push.enabled' => true, 'push.project_id' => 'siam-test']);
        Queue::fake();
        $this->job = Job::whereHas('vehicles')->with('customer')->firstOrFail();
        $this->customer = $this->job->customer;
    }

    private function user(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    private function login(string $email, array $over = []): User
    {
        $user = User::create($over + [
            'name' => 'Client', 'email' => $email, 'password' => 'Portal#Pass2026',
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => $this->customer->id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);
        $this->device($user);

        return $user;
    }

    private function device(User $user): AppDevice
    {
        return AppDevice::create([
            'user_id' => $user->id, 'platform' => 'android', 'push_token' => 'tok-' . uniqid(), 'device_name' => 'Pixel',
            'app_version' => '1.0.0', 'password_fingerprint' => PasswordFingerprint::of($user), 'last_seen_at' => now(),
        ]);
    }

    private function auto(string ...$keys): void
    {
        NotificationTemplate::whereIn('key', $keys)->update(['is_active' => true, 'auto_send' => true]);
    }

    private function invoice(): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'SLTR2627/777', 'billing_entity_id' => $this->job->billing_entity_id, 'job_id' => $this->job->id,
            'customer_id' => $this->customer->id, 'type' => 'tax', 'invoice_date' => now()->subDays(5), 'due_date' => now()->addDays(25),
            'grand_total' => 11800, 'grand_total_inr' => 11800, 'basic_total' => 10000, 'paid_amount' => 0, 'status' => 'issued', 'exchange_rate' => 1,
        ]);
    }

    private function pushedTo(int $userId, string $title): bool
    {
        $ids = AppDevice::where('user_id', $userId)->pluck('id')->all();

        return Queue::pushed(SendPushMessage::class, fn ($j) => in_array($j->deviceId, $ids, true) && $j->title === $title)->isNotEmpty();
    }

    public function test_an_invoice_pushes_to_each_customer_login_with_its_number(): void
    {
        $this->auto('portal.invoice_issued');
        $client = $this->login('client@customer.test');
        $this->actingAs($this->user('admin@example.com'));

        $this->invoice();

        $this->assertTrue($this->pushedTo($client->id, 'New invoice · SLTR2627/777'));
    }

    public function test_a_staff_expense_pushes_to_finance_with_the_job_number(): void
    {
        $ops = $this->user('road.admin@example.com');
        $finance = $this->user('finance@example.com');
        $this->device($finance);
        $this->actingAs($ops);

        ExpenseEntry::create(['job_id' => $this->job->id, 'narration_text' => 'Labour', 'quantity' => 1, 'rate' => 500, 'basic_amount' => 500, 'total_amount' => 500, 'total_amount_inr' => 500, 'exchange_rate' => 1, 'status' => 'submitted', 'created_by' => $ops->id]);

        $this->assertTrue($this->pushedTo($finance->id, 'Expense waiting for your approval · ' . $this->job->job_no));
    }

    public function test_staff_pushes_do_not_depend_on_the_email_switch(): void
    {
        NotificationTemplate::whereIn('key', ['expense.submitted', 'expense.decided'])->update(['auto_send' => false]);
        $ops = $this->user('road.admin@example.com');
        $finance = $this->user('finance@example.com');
        $this->device($finance);
        $this->device($ops);
        $this->actingAs($ops);

        $expense = ExpenseEntry::create(['job_id' => $this->job->id, 'narration_text' => 'Labour', 'quantity' => 1, 'rate' => 500, 'basic_amount' => 500, 'total_amount' => 500, 'total_amount_inr' => 500, 'exchange_rate' => 1, 'status' => 'submitted', 'created_by' => $ops->id]);
        $this->assertTrue($this->pushedTo($finance->id, 'Expense waiting for your approval · ' . $this->job->job_no));

        $this->actingAs($finance);
        $expense->update(['status' => 'rejected', 'rejection_reason' => 'Bill missing']);
        $this->assertTrue($this->pushedTo($ops->id, 'Your expense was decided · ' . $this->job->job_no));

        $this->assertSame(0, NotificationLog::whereIn('template_key', ['expense.submitted', 'expense.decided'])->count(), 'no email while switched off');
    }

    public function test_a_portal_staff_alert_still_pushes_when_the_email_is_not_automatic(): void
    {
        NotificationTemplate::where('key', 'portal.dispute_raised')->update(['auto_send' => false]);
        $admin = $this->user('admin@example.com');
        $this->device($admin);
        $this->actingAs($admin);

        app(PortalMailer::class)->disputeRaised($this->invoice());

        $this->assertTrue($this->pushedTo($admin->id, 'Invoice disputed by a customer · SLTR2627/777'));
        $this->assertSame(0, NotificationLog::where('template_key', 'portal.dispute_raised')->count());
    }

    private function lateUnit(): void
    {
        $unit = $this->job->vehicles()->firstOrFail();
        $unit->milestones()->delete();
        JobMilestone::create([
            'job_id' => $this->job->id, 'job_vehicle_id' => $unit->id, 'sequence' => 1, 'code' => 'x', 'name' => 'Loading',
            'planned_date' => now()->subDays(3)->toDateString(), 'is_completed' => false,
        ]);
        Job::whereKey($this->job->id)->update(['status' => 'confirmed']);
        JobVehicle::whereKey($unit->id)->update(['status' => 'planned']);
    }

    public function test_delay_alerts_write_a_bell_and_push_by_each_logins_own_choices(): void
    {
        $this->lateUnit();
        $this->auto('portal.delay_alert');
        $plain = $this->login('plain@customer.test');
        $noMail = $this->login('nomail@customer.test', ['portal_mail_off' => ['delays']]);
        $noPush = $this->login('nopush@customer.test', ['push_off' => ['delays']]);

        $this->artisan('siam:send-delay-alerts')->assertSuccessful();

        foreach ([$plain, $noMail, $noPush] as $user) {
            $bell = PortalNotification::where('user_id', $user->id)->where('template_key', 'portal.delay_alert')->first();
            $this->assertNotNull($bell, $user->email . ' bell');
            $this->assertSame('A shipment is running late', $bell->title);
        }
        $this->assertTrue($this->pushedTo($plain->id, 'A shipment is running late'));
        $this->assertTrue($this->pushedTo($noMail->id, 'A shipment is running late'));
        $this->assertFalse($this->pushedTo($noPush->id, 'A shipment is running late'));
        $this->assertCount(1, NotificationLog::where('template_key', 'portal.delay_alert')->where('to_email', 'plain@customer.test')->get());
        $this->assertCount(0, NotificationLog::where('template_key', 'portal.delay_alert')->where('to_email', 'nomail@customer.test')->get());
        $this->assertCount(1, NotificationLog::where('template_key', 'portal.delay_alert')->where('to_email', 'nopush@customer.test')->get());
    }

    public function test_delay_bell_and_push_do_not_depend_on_the_email_switch(): void
    {
        $this->lateUnit();
        NotificationTemplate::where('key', 'portal.delay_alert')->update(['is_active' => false, 'auto_send' => false]);
        $client = $this->login('client@customer.test');

        $this->artisan('siam:send-delay-alerts')->assertSuccessful();

        $this->assertSame(1, PortalNotification::where('user_id', $client->id)->where('template_key', 'portal.delay_alert')->count());
        $this->assertTrue($this->pushedTo($client->id, 'A shipment is running late'));
        $this->assertSame(0, NotificationLog::where('template_key', 'portal.delay_alert')->count());
    }

    public function test_a_failing_push_never_stops_the_invoice_or_its_email(): void
    {
        $this->auto('portal.invoice_issued');
        $client = $this->login('client@customer.test');
        // Pushing a message blows up; everything else on the bus still works.
        $this->app->extend(Dispatcher::class, fn ($real, $app) => new class($app, fn ($c) => $app->make('queue')->connection()) extends Dispatcher
        {
            public function dispatch($command)
            {
                if ($command instanceof SendPushMessage) {
                    throw new \RuntimeException('push is down');
                }

                return parent::dispatch($command);
            }
        });
        $this->actingAs($this->user('admin@example.com'));

        $invoice = $this->invoice();

        $this->assertNotNull($invoice->id);
        $this->assertSame(1, NotificationLog::where('template_key', 'portal.invoice_issued')->where('to_email', $client->email)->count());
    }

    public function test_push_preferences_round_trip(): void
    {
        $client = $this->login('client@customer.test');
        $this->actingAs($client)->get(route('profile.edit'))->assertOk()->assertSee('Phone alerts');
        $this->post(route('profile.push-preferences'), ['on' => ['shipments', 'invoices']])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing(['delays', 'documents', 'quotations', 'replies'], $client->fresh()->push_off);

        $staff = $this->user('finance@example.com');
        $this->actingAs($staff)->post(route('profile.push-preferences'), [])->assertSessionHas('success');
        $this->assertSame(['all'], $staff->fresh()->push_off);
        $this->post(route('profile.push-preferences'), ['phone' => '1'])->assertSessionHas('success');
        $this->assertSame([], $staff->fresh()->push_off);
    }

    public function test_nested_push_preference_input_is_a_clean_validation_error(): void
    {
        $client = $this->login('client@customer.test');
        $this->actingAs($client)->from('/profile')->post(route('profile.push-preferences'), ['on' => [['x']]])
            ->assertRedirect('/profile')->assertSessionHasErrors('on.0');
    }
}
