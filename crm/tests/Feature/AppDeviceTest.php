<?php

namespace Tests\Feature;

use App\Models\AppDevice;
use App\Models\Customer;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\Totp;
use App\Support\PasswordFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The mobile app registers each phone as a device and the site knows when it is being shown inside the app. */
class AppDeviceTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Portal#Pass2026';

    private const APP_UA = 'Mozilla/5.0 SiamApp/1.0.0 (android)';

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        // The built asset manifest only lists entries present at the last front-end build.
        $this->withoutVite();

        $customer = Job::whereHas('vehicles')->firstOrFail()->customer;
        $this->client = User::create([
            'name' => 'Client', 'email' => 'client@customer.test', 'password' => self::PASSWORD,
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

    private function payload(array $extra = []): array
    {
        return $extra + ['platform' => 'android', 'device_name' => 'Pixel 8', 'app_version' => '1.0.0', 'push_token' => 'fcm-token-1'];
    }

    public function test_signed_in_app_user_registers_a_device(): void
    {
        $user = $this->admin();

        $json = $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload())
            ->assertOk()->assertJsonStructure(['device_id', 'resume_token'])->json();

        $this->assertSame(64, strlen($json['resume_token']));
        $device = AppDevice::findOrFail($json['device_id']);
        $this->assertSame($user->id, $device->user_id);
        $this->assertSame(hash('sha256', $json['resume_token']), $device->resume_token_hash);
        $this->assertSame(PasswordFingerprint::of($user), $device->password_fingerprint);
        $this->assertTrue($device->matchesToken($json['resume_token']));
        $this->assertFalse($device->matchesToken('wrong'));
    }

    public function test_browser_cannot_register_a_device(): void
    {
        $this->actingAs($this->admin())->postJson('/app/devices', $this->payload())->assertForbidden();
        $this->assertSame(0, AppDevice::count());
    }

    public function test_guest_cannot_register(): void
    {
        $this->withHeaders(['User-Agent' => self::APP_UA])->post('/app/devices', $this->payload())->assertRedirect(route('login'));
    }

    public function test_portal_user_can_reach_app_routes(): void
    {
        $this->actingAs($this->client)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload())->assertOk();
    }

    public function test_refresh_keeps_one_row_per_device(): void
    {
        $user = $this->admin();
        $first = $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])->postJson('/app/devices', $this->payload())->json();

        $second = $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload(['device_id' => $first['device_id'], 'app_version' => '1.1.0']))
            ->assertOk()->json();

        $this->assertSame($first['device_id'], $second['device_id']);
        $this->assertNotSame($first['resume_token'], $second['resume_token']);
        $this->assertSame(1, AppDevice::count());
        $this->assertSame('1.1.0', AppDevice::first()->app_version);
        $this->assertSame(hash('sha256', $second['resume_token']), AppDevice::first()->resume_token_hash);

        // Someone else's device id is not found.
        $this->actingAs($this->client)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload(['device_id' => $first['device_id']]))->assertNotFound();
    }

    public function test_in_app_body_class(): void
    {
        $user = $this->admin();

        $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])->get('/dashboard')->assertOk()->assertSee('in-app');
        $this->actingAs($user)->withHeaders(['User-Agent' => 'Mozilla/5.0 Chrome'])->get('/dashboard')->assertOk()->assertDontSee('in-app');
    }

    public function test_register_flag_after_full_sign_in(): void
    {
        $user = $this->admin();

        $this->withHeaders(['User-Agent' => self::APP_UA])
            ->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')])->assertRedirect();
        $this->get('/dashboard')->assertOk()->assertSee('siam-app-register', false);
        // It stays until the phone has registered, however many pages come first.
        $this->get('/dashboard')->assertSee('siam-app-register', false);

        $this->postJson('/app/devices', $this->payload())->assertOk();
        $this->get('/dashboard')->assertDontSee('siam-app-register', false);
    }

    public function test_register_flag_survives_a_forced_password_change(): void
    {
        $user = $this->admin();
        $user->forceFill(['must_change_password' => true])->save();

        $this->withHeaders(['User-Agent' => self::APP_UA])
            ->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')])
            ->assertRedirect(route('password.change'));

        // Not offered on the password page (the device cannot register from there)...
        $this->get(route('password.change'))->assertOk()->assertDontSee('siam-app-register', false);

        $this->put(route('password.update'), [
            'current_password' => config('siam.demo_password'), 'password' => 'New#Password2026x', 'password_confirmation' => 'New#Password2026x',
        ])->assertRedirect(route('dashboard'));

        // ...but is offered on the next page, and registration then works.
        $this->get('/dashboard')->assertOk()->assertSee('siam-app-register', false);
        $this->postJson('/app/devices', $this->payload())->assertOk();
        $this->get('/dashboard')->assertDontSee('siam-app-register', false);
    }

    public function test_register_flag_with_two_factor_only_after_the_code(): void
    {
        $user = $this->admin();
        $totp = app(Totp::class);
        $this->actingAs($user)->post('/profile/two-factor')->assertRedirect();
        $secret = $user->fresh()->two_factor_secret;
        $this->actingAs($user)->post('/profile/two-factor/confirm', ['code' => $totp->code($secret)])->assertRedirect();
        auth()->logout();

        $this->withHeaders(['User-Agent' => self::APP_UA])
            ->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')])
            ->assertRedirect(route('two-factor.challenge'));
        $this->get('/two-factor')->assertOk()->assertDontSee('siam-app-register', false);

        $this->post('/two-factor', ['code' => $totp->code($secret)])->assertRedirect();
        $this->get('/dashboard')->assertOk()->assertSee('siam-app-register', false);
    }

    public function test_browser_sign_in_sets_no_flag(): void
    {
        $user = $this->admin();
        $this->post('/login', ['email' => $user->email, 'password' => config('siam.demo_password')])->assertRedirect();
        $this->get('/dashboard')->assertDontSee('siam-app-register', false);
    }

    private function register(User $user, string $name = 'Pixel 8'): AppDevice
    {
        $json = $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload(['device_name' => $name]))->assertOk()->json();
        auth()->logout();
        $this->flushSession();

        return AppDevice::findOrFail($json['device_id']);
    }

    public function test_refresh_does_not_revive_a_revoked_device(): void
    {
        $user = $this->admin();
        $device = $this->register($user);
        $device->forceFill(['revoked_at' => now()])->save();

        $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload(['device_id' => $device->id]))->assertNotFound();

        $this->assertNotNull($device->fresh()->revoked_at);
    }

    public function test_user_revokes_own_device_and_resume_is_refused(): void
    {
        $user = $this->admin();
        $json = $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload())->json();
        $device = AppDevice::findOrFail($json['device_id']);

        $this->actingAs($user)->delete(route('app.devices.destroy', $device))->assertRedirect();
        auth()->logout();
        $this->flushSession();

        $device->refresh();
        $this->assertNotNull($device->revoked_at);
        $this->assertNull($device->push_token);
        $this->assertNull($device->resume_token_hash);
        $this->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/resume', ['device_id' => $device->id, 'resume_token' => $json['resume_token']])
            ->assertStatus(401);
    }

    public function test_user_cannot_revoke_someone_elses_device(): void
    {
        $device = $this->register($this->admin());

        $this->actingAs($this->client)->delete(route('app.devices.destroy', $device))->assertNotFound();
        $this->assertNull($device->fresh()->revoked_at);
    }

    public function test_profile_lists_active_phones(): void
    {
        $user = $this->admin();
        $this->register($user, 'Pixel 8');
        $gone = $this->register($user, 'Old Moto');
        $gone->forceFill(['revoked_at' => now()])->save();

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('Your phones')->assertSee('Pixel 8')->assertDontSee('Old Moto');
    }

    public function test_admin_revokes_a_users_device_from_the_users_screen(): void
    {
        $device = $this->register($this->client);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('users.edit', $this->client))->assertOk()->assertSee('Phones')->assertSee('Pixel 8');
        $this->actingAs($admin)->delete(route('users.devices.destroy', [$this->client, $device]))->assertRedirect();
        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertNull($device->fresh()->resume_token_hash);
    }

    public function test_admin_revoke_with_wrong_user_is_404(): void
    {
        $device = $this->register($this->client);
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('users.devices.destroy', [$admin, $device]))->assertNotFound();
        $this->assertNull($device->fresh()->revoked_at);
    }

    public function test_user_without_users_edit_cannot_revoke_via_users_screen(): void
    {
        $device = $this->register($this->client);
        $staff = User::create([
            'name' => 'Ops', 'email' => 'ops@example.com', 'password' => self::PASSWORD,
            'role_id' => Role::where('slug', Role::OPERATION)->value('id'),
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);

        $this->actingAs($staff)->delete(route('users.devices.destroy', [$this->client, $device]))->assertForbidden();
        $this->assertNull($device->fresh()->revoked_at);
    }

    public function test_registering_again_without_device_id_leaves_the_token_on_the_newest_row_only(): void
    {
        $first = $this->register($this->admin());
        $second = $this->register($this->client);

        $this->assertNull($first->fresh()->push_token);
        $this->assertSame('fcm-token-1', $second->fresh()->push_token);

        $third = $this->register($this->client);
        $this->assertNull($second->fresh()->push_token);
        $this->assertSame('fcm-token-1', $third->fresh()->push_token);
    }

    public function test_in_app_sign_out_revokes_the_phone(): void
    {
        $user = $this->admin();
        $json = $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload())->assertOk()->json();

        $this->withHeaders(['User-Agent' => self::APP_UA])->post(route('logout'))->assertRedirect();

        $device = AppDevice::findOrFail($json['device_id']);
        $this->assertNotNull($device->revoked_at);
        $this->assertNull($device->push_token);
        $this->flushSession();
        $this->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/resume', ['device_id' => $device->id, 'resume_token' => $json['resume_token']])->assertStatus(401);
    }

    public function test_browser_sign_out_leaves_the_phone_alone(): void
    {
        $user = $this->admin();
        $json = $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', $this->payload())->assertOk()->json();

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 Chrome'])->post(route('logout'))->assertRedirect();

        $this->assertNull(AppDevice::findOrFail($json['device_id'])->revoked_at);
    }
}
