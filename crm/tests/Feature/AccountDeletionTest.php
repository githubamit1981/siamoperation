<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use App\Models\AppDevice;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use App\Support\PasswordFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const APP_UA = 'Mozilla/5.0 SiamApp/1.0.0 (android)';

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();

        $customer = Job::whereHas('vehicles')->firstOrFail()->customer;
        $this->client = User::create([
            'name' => 'Client', 'email' => 'client@customer.test', 'password' => 'Portal#Pass2026',
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => $customer->id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    public function test_customer_requests_deletion_and_sees_pending_state(): void
    {
        $this->actingAs($this->client)->post(route('profile.delete-request'), ['reason' => 'Not shipping any more'])
            ->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('account_deletion_requests', ['user_id' => $this->client->id, 'status' => 'pending', 'reason' => 'Not shipping any more']);
        $this->actingAs($this->client)->get(route('profile.edit'))->assertSee('Your request is with our team')->assertDontSee('Request account deletion');
    }

    public function test_second_request_does_not_duplicate(): void
    {
        $this->actingAs($this->client)->post(route('profile.delete-request'));
        $this->actingAs($this->client)->post(route('profile.delete-request'));

        $this->assertSame(1, AccountDeletionRequest::where('user_id', $this->client->id)->count());
    }

    public function test_staff_cannot_request(): void
    {
        $this->actingAs($this->admin())->post(route('profile.delete-request'))->assertForbidden();
        $this->assertSame(0, AccountDeletionRequest::count());
    }

    public function test_admin_completes_and_login_is_closed(): void
    {
        $device = AppDevice::create(['user_id' => $this->client->id, 'platform' => 'android', 'device_name' => 'Pixel', 'app_version' => '1.0.0', 'last_seen_at' => now(), 'push_token' => 'tok', 'password_fingerprint' => PasswordFingerprint::of($this->client)]);
        $token = $device->issueResumeToken();
        $device->save();
        $req = AccountDeletionRequest::create(['user_id' => $this->client->id]);
        $invoices = Invoice::count();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertSee('Account deletion requests');
        $this->actingAs($admin)->post(route('users.deletion.complete', $req))->assertRedirect();

        $req->refresh();
        $this->assertSame('done', $req->status);
        $this->assertSame($admin->id, $req->handled_by);
        $this->assertNotNull($req->handled_at);
        $this->assertFalse($this->client->fresh()->is_active);
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame($invoices, Invoice::count());

        auth()->logout();
        $this->flushSession();
        $this->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/resume', ['device_id' => $device->id, 'resume_token' => $token])->assertStatus(401);
        $this->assertGuest();
    }

    public function test_non_admin_cannot_complete(): void
    {
        $req = AccountDeletionRequest::create(['user_id' => $this->client->id]);

        $staff = User::create(['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'Portal#Pass2026', 'role_id' => Role::where('slug', Role::OPERATION)->value('id'), 'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false]);
        $this->actingAs($staff)->post(route('users.deletion.complete', $req))->assertForbidden();
        $this->assertSame('pending', $req->fresh()->status);
    }

    public function test_privacy_page_opens_for_signed_in_portal_and_staff_users(): void
    {
        $this->actingAs($this->client)->get('/privacy')->assertOk();
        $this->actingAs($this->admin())->get('/privacy')->assertOk();
    }

    public function test_privacy_page_is_public(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('push token', false)->assertSee('Delete my account');
    }

    public function test_a_removed_login_with_a_pending_request_does_not_break_the_users_screen(): void
    {
        $req = AccountDeletionRequest::create(['user_id' => $this->client->id]);
        $admin = $this->admin();
        $this->client->delete();

        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertDontSee('Account deletion requests');
        $this->actingAs($admin)->post(route('users.deletion.complete', $req))->assertRedirect();
        $this->assertSame('done', $req->fresh()->status);
    }

    public function test_removing_a_login_closes_its_pending_requests(): void
    {
        $req = AccountDeletionRequest::create(['user_id' => $this->client->id]);
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('users.destroy', $this->client))->assertRedirect();

        $req->refresh();
        $this->assertSame('done', $req->status);
        $this->assertSame($admin->id, $req->handled_by);
        $this->assertNotNull($req->handled_at);
    }
}
