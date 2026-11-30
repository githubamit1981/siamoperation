<?php

namespace Tests\Feature;

use App\Jobs\SendPushMessage;
use App\Models\AppDevice;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\Push\AppPush;
use App\Services\Push\FcmClient;
use App\Support\PasswordFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AppPushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['push.enabled' => true, 'push.project_id' => 'siam-test']);
        Queue::fake();
    }

    private function staff(): User
    {
        return User::where('email', 'admin@example.com')->firstOrFail();
    }

    private function customerUser(?array $pushOff = null): User
    {
        return User::create([
            'name' => 'Client', 'email' => 'client@customer.test', 'password' => 'Portal#Pass2026',
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => Customer::firstOrFail()->id,
            'is_active' => true, 'must_change_password' => false, 'push_off' => $pushOff,
        ]);
    }

    private function device(User $user, array $over = []): AppDevice
    {
        return AppDevice::create($over + [
            'user_id' => $user->id, 'platform' => 'android', 'push_token' => 'tok-' . uniqid(), 'device_name' => 'Pixel',
            'app_version' => '1.0.0', 'password_fingerprint' => PasswordFingerprint::of($user), 'last_seen_at' => now(),
        ]);
    }

    public function test_one_job_per_active_device_with_a_token(): void
    {
        $user = $this->staff();
        $this->device($user);
        $this->device($user);
        $this->device($user, ['revoked_at' => now()]);
        $this->device($user, ['push_token' => null]);
        $this->device($user, ['last_seen_at' => now()->subDays(40)]);

        AppPush::send($user, 'expense.submitted', 'JOB/1', '/expenses');

        Queue::assertPushed(SendPushMessage::class, 2);
        Queue::assertPushed(SendPushMessage::class, fn ($j) => $j->title === 'Expense waiting for your approval · JOB/1' && $j->url === '/expenses');
    }

    public function test_nothing_when_all_is_off_or_config_disabled(): void
    {
        $user = $this->staff();
        $this->device($user);

        $user->forceFill(['push_off' => ['all']])->save();
        AppPush::send($user, 'expense.submitted', null, null);
        Queue::assertNothingPushed();

        $user->forceFill(['push_off' => null])->save();
        config(['push.enabled' => false]);
        AppPush::send($user, 'expense.submitted', null, null);
        Queue::assertNothingPushed();
    }

    public function test_customer_group_off_skips_only_that_group(): void
    {
        $user = $this->customerUser(['invoices']);
        $this->device($user);

        AppPush::send($user, 'portal.invoice_issued', null, null);
        Queue::assertNothingPushed();

        AppPush::send($user, 'portal.query_answered', null, null);
        Queue::assertPushed(SendPushMessage::class, 1);
    }

    public function test_dead_token_is_cleared(): void
    {
        $device = $this->device($this->staff(), ['push_token' => 'dead-token']);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']]]], 404)]);

        $job = (new SendPushMessage($device->id, 'New invoice', null, 0))->withFakeQueueInteractions();
        $job->handle(new FcmClient(fn () => 'access'));

        $this->assertNull($device->fresh()->push_token);
        $job->assertNotReleased();
    }

    public function test_server_error_is_released_for_retry_and_message_shape(): void
    {
        $device = $this->device($this->staff(), ['push_token' => 'good']);
        Http::fake(['fcm.googleapis.com/*' => Http::response([], 503)]);

        $job = (new SendPushMessage($device->id, 'New invoice', '/x', 4))->withFakeQueueInteractions();
        $job->handle(new FcmClient(fn () => 'access'));

        $job->assertReleased(60);
        $this->assertSame('good', $device->fresh()->push_token);
        Http::assertSent(function ($request) {
            $m = $request['message'];

            return str_ends_with($request->url(), '/projects/siam-test/messages:send')
                && $m['notification'] === ['title' => 'Example Logistics', 'body' => 'New invoice']
                && $m['data']['url'] === '/x' && $m['apns']['payload']['aps']['badge'] === 4
                && $m['android']['notification']['notification_count'] === 4;
        });
    }

    public function test_plain_not_found_without_unregistered_detail_keeps_the_token(): void
    {
        $device = $this->device($this->staff(), ['push_token' => 'good-token']);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.']], 404)]);

        $job = (new SendPushMessage($device->id, 'New invoice', null, 0))->withFakeQueueInteractions();
        $job->handle(new FcmClient(fn () => 'access'));

        $this->assertSame('good-token', $device->fresh()->push_token);
        $job->assertNotReleased();
    }

    public function test_401_forgets_the_cached_access_token(): void
    {
        $device = $this->device($this->staff());
        \Illuminate\Support\Facades\Cache::put('push.fcm.access_token', 'stale', 3000);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNAUTHENTICATED']], 401)]);

        (new FcmClient(fn () => 'access'))->send($device->push_token, 'x', null, 0);

        $this->assertNull(\Illuminate\Support\Facades\Cache::get('push.fcm.access_token'));
    }

    public function test_no_push_to_a_deactivated_user(): void
    {
        $user = $this->staff();
        $this->device($user);
        $user->forceFill(['is_active' => false])->save();

        AppPush::send($user->fresh(), 'expense.submitted', 'JOB/1', '/expenses');

        Queue::assertNothingPushed();
    }

    public function test_no_push_when_the_customer_company_is_inactive(): void
    {
        $user = $this->customerUser();
        $this->device($user);
        $user->customer->forceFill(['is_active' => false])->save();

        AppPush::send($user->fresh(), 'invoice.sent', 'INV/1', '/portal');

        Queue::assertNothingPushed();
    }

    public function test_no_push_to_a_phone_registered_before_a_password_change(): void
    {
        $user = $this->staff();
        $stale = $this->device($user);
        $user->forceFill(['password' => 'Another#Pass2027'])->save();
        $current = $this->device($user->fresh());

        AppPush::send($user->fresh(), 'expense.submitted', 'JOB/1', '/expenses');

        Queue::assertPushed(SendPushMessage::class, 1);
        Queue::assertPushed(SendPushMessage::class, fn ($j) => $j->deviceId === $current->id);
        $this->assertNotSame($stale->id, $current->id);
    }
}
