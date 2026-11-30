<?php

namespace Tests\Feature;

use App\Models\AppDevice;
use App\Models\Job;
use App\Models\LoginLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\PasswordFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A registered phone gets a fresh session back after the fingerprint check, and is refused in every doubtful case. */
class AppResumeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Portal#Pass2026';

    private const APP_UA = 'Mozilla/5.0 SiamApp/1.0.0 (android)';

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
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

    /** Registers a phone for the user the way the app does, then drops the session (the app was closed). @return array{0: int, 1: string} */
    private function register(User $user): array
    {
        $json = $this->actingAs($user)->withHeaders(['User-Agent' => self::APP_UA])
            ->postJson('/app/devices', ['platform' => 'android', 'device_name' => 'Pixel 8', 'app_version' => '1.0.0'])
            ->assertOk()->json();
        $this->signOut();

        return [$json['device_id'], $json['resume_token']];
    }

    private function signOut(): void
    {
        auth()->logout();
        $this->flushSession();
    }

    private function resume(int $deviceId, string $token)
    {
        return $this->withHeaders(['User-Agent' => self::APP_UA])->postJson('/app/resume', ['device_id' => $deviceId, 'resume_token' => $token]);
    }

    private function assertRefused($response): void
    {
        $response->assertStatus(401)->assertExactJson(['error' => 'resume_refused']);
        $this->assertGuest();
    }

    public function test_valid_token_signs_in_and_rotates(): void
    {
        $user = $this->admin();
        [$id, $token] = $this->register($user);
        AppDevice::whereKey($id)->update(['last_seen_at' => now()->subDays(10)]);

        $json = $this->resume($id, $token)->assertOk()->assertJsonStructure(['resume_token', 'redirect'])->json();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(route('home'), $json['redirect']);
        $this->assertSame(64, strlen($json['resume_token']));
        $this->assertNotSame($token, $json['resume_token']);
        $device = AppDevice::findOrFail($id);
        $this->assertTrue($device->matchesToken($json['resume_token']));
        $this->assertTrue($device->last_seen_at->gt(now()->subMinute()));

        $log = LoginLog::where('user_id', $user->id)->latest('id')->first();
        $this->assertTrue($log->successful);
        $this->assertSame('app resume', $log->failure_reason);
        $this->assertSame(self::APP_UA, $log->user_agent);

        // The old token is now dead.
        $this->signOut();
        $this->assertRefused($this->resume($id, $token));
    }

    public function test_resumed_session_is_not_bounced_and_sets_no_register_flag(): void
    {
        $user = $this->admin();
        [$id, $token] = $this->register($user);

        $this->resume($id, $token)->assertOk();
        $this->get(route('home'))->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertOk()->assertDontSee('siam-app-register', false);
    }

    public function test_resume_follows_the_per_sign_in_rules(): void
    {
        config(['session.driver' => 'database']);
        Setting::put('security.single_session', true);
        $user = $this->admin();
        $user->forceFill(['last_login_at' => now()->subYear()])->save();
        [$id, $token] = $this->register($user);

        foreach (['other-a', 'other-b'] as $sid) {
            DB::table('sessions')->insert(['id' => $sid, 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        }
        DB::table('sessions')->insert(['id' => 'someone-else', 'user_id' => 999, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->resume($id, $token)->assertOk();

        $this->assertSame(0, DB::table('sessions')->whereIn('id', ['other-a', 'other-b'])->count());
        $this->assertSame(1, DB::table('sessions')->where('id', 'someone-else')->count());
        $user->refresh();
        $this->assertTrue($user->last_login_at->gt(now()->subMinute()));
    }

    public function test_wrong_token_refused(): void
    {
        [$id] = $this->register($this->admin());

        $this->assertRefused($this->resume($id, str_repeat('x', 64)));
        $log = LoginLog::latest('id')->first();
        $this->assertFalse($log->successful);
        $this->assertSame('app resume refused', $log->failure_reason);
    }

    public function test_unknown_device_and_bad_input_refused_alike(): void
    {
        $this->assertRefused($this->resume(999999, str_repeat('x', 64)));
        $this->assertRefused($this->withHeaders(['User-Agent' => self::APP_UA])->postJson('/app/resume', []));
    }

    public function test_browser_cannot_resume(): void
    {
        [$id, $token] = $this->register($this->admin());

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 Chrome'])->postJson('/app/resume', ['device_id' => $id, 'resume_token' => $token])->assertForbidden();
        $this->assertGuest();
    }

    public function test_revoked_device_refused(): void
    {
        [$id, $token] = $this->register($this->admin());
        AppDevice::whereKey($id)->update(['revoked_at' => now()]);

        $this->assertRefused($this->resume($id, $token));
    }

    public function test_token_unused_31_days_refused(): void
    {
        [$id, $token] = $this->register($this->admin());
        AppDevice::whereKey($id)->update(['last_seen_at' => now()->subDays(31)]);

        $this->assertRefused($this->resume($id, $token));
    }

    public function test_inactive_user_refused(): void
    {
        $user = $this->admin();
        [$id, $token] = $this->register($user);
        $user->forceFill(['is_active' => false])->save();

        $this->assertRefused($this->resume($id, $token));
    }

    public function test_inactive_customer_company_refused(): void
    {
        [$id, $token] = $this->register($this->client);
        $this->client->customer->forceFill(['is_active' => false])->save();
        $this->assertFalse($this->client->fresh()->canSignIn());

        $this->assertRefused($this->resume($id, $token));
    }

    public function test_password_changed_since_registration_refused(): void
    {
        [$id, $token] = $this->register($this->client);
        $this->client->forceFill(['password' => 'Changed#Pass2027'])->save();
        $this->assertNotSame(PasswordFingerprint::of($this->client->fresh()), AppDevice::find($id)->password_fingerprint);

        $this->assertRefused($this->resume($id, $token));

        // The person signs in normally with the new password: no loop.
        $this->withHeaders(['User-Agent' => self::APP_UA])
            ->post(route('customer.login.store'), ['email' => $this->client->email, 'password' => 'Changed#Pass2027'])
            ->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($this->client);
    }

    public function test_changing_the_password_with_a_hash_also_kills_the_token(): void
    {
        $user = $this->admin();
        [$id, $token] = $this->register($user);
        $user->forceFill(['password' => Hash::make('Other#Pass2027x')])->save();

        $this->assertRefused($this->resume($id, $token));
    }

    public function test_portal_user_resumed_still_walled_off(): void
    {
        [$id, $token] = $this->register($this->client);

        $this->resume($id, $token)->assertOk();
        $this->assertAuthenticatedAs($this->client);
        $this->get('/dashboard')->assertRedirect(route('portal.home'));
    }

    public function test_locked_account_refused(): void
    {
        $user = $this->admin();
        [$id, $token] = $this->register($user);
        $user->forceFill(['locked_until' => now()->addMinutes(10)])->save();

        $this->assertRefused($this->resume($id, $token));
    }

    public function test_must_change_password_still_forced(): void
    {
        $user = $this->admin();
        [$id, $token] = $this->register($user);
        // Flagged after registering (an administrator asks for a new one without changing it).
        $user->forceFill(['must_change_password' => true])->save();

        $this->resume($id, $token)->assertOk();
        $this->get('/dashboard')->assertRedirect(route('password.change'));
    }

    public function test_the_same_token_cannot_be_used_twice_and_a_lost_rotation_is_refused(): void
    {
        [$id, $token] = $this->register($this->admin());

        $this->resume($id, $token)->assertOk();
        $this->signOut();
        $this->assertRefused($this->resume($id, $token));

        // A rival resume rotates the hash between the read and the write.
        [$id2, $token2] = $this->register($this->admin());
        $raced = false;
        DB::listen(function ($query) use (&$raced, $id2) {
            if (! $raced && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'app_devices')) {
                $raced = true;
                DB::table('app_devices')->where('id', $id2)->update(['resume_token_hash' => hash('sha256', 'rival')]);
            }
        });
        $this->assertRefused($this->resume($id2, $token2));
    }
}
