<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The staging demo command: refuses anywhere but staging, and gives the store reviewers their three logins. */
class SeedStagingDemoTest extends TestCase
{
    use RefreshDatabase;

    private const EMAILS = ['review.staff@siam-demo.test', 'review.customer@siam-demo.test', 'review.transporter@siam-demo.test'];

    private string $originalEnv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->originalEnv = $this->app['env'];
    }

    protected function tearDown(): void
    {
        $this->app['env'] = $this->originalEnv;
        parent::tearDown();
    }

    public function test_it_refuses_outside_staging_and_writes_nothing(): void
    {
        $this->app['env'] = 'production';
        $users = User::count();

        $this->artisan('siam:seed-staging-demo')->assertExitCode(1);

        $this->assertSame($users, User::count());
        $this->assertSame(0, User::whereIn('email', self::EMAILS)->count());
    }

    public function test_on_staging_it_creates_the_three_reviewer_logins(): void
    {
        $this->app['env'] = 'staging';

        $this->artisan('siam:seed-staging-demo')->assertExitCode(0);

        $staff = User::where('email', 'review.staff@siam-demo.test')->firstOrFail();
        $customer = User::where('email', 'review.customer@siam-demo.test')->firstOrFail();
        $transporter = User::where('email', 'review.transporter@siam-demo.test')->firstOrFail();

        $this->assertSame(Role::OPERATION, $staff->role->slug);
        $this->assertSame(Role::CUSTOMER, $customer->role->slug);
        $this->assertNotNull($customer->customer_id);
        $this->assertSame(Role::TRANSPORTER, $transporter->role->slug);
        $this->assertTrue((bool) $transporter->vendor->is_transporter);

        foreach ([$staff, $customer, $transporter] as $user) {
            $this->assertTrue($user->is_active);
            $this->assertFalse($user->must_change_password);
            $this->assertSame('Asia/Kolkata', $user->timezone);
        }
    }

    public function test_rerunning_resets_passwords_without_duplicating_users(): void
    {
        $this->app['env'] = 'staging';
        $this->artisan('siam:seed-staging-demo')->assertExitCode(0);
        $before = User::count();
        $oldHash = User::where('email', 'review.staff@siam-demo.test')->value('password');

        $this->artisan('siam:seed-staging-demo')->assertExitCode(0);

        $this->assertSame($before, User::count());
        $this->assertNotSame($oldHash, User::where('email', 'review.staff@siam-demo.test')->value('password'));
        $this->assertTrue(Hash::check('wrong', $oldHash) === false);
    }

    public function test_the_printed_password_works_and_meets_the_site_rule(): void
    {
        $this->app['env'] = 'staging';
        Artisan::call('siam:seed-staging-demo');
        $output = Artisan::output();

        foreach (self::EMAILS as $email) {
            $this->assertSame(1, preg_match('/' . preg_quote($email, '/') . '\s*\|\s*\w+\s*\|\s*(\S+)\s*\|/', $output, $m), $email);
            $password = $m[1];

            $this->assertGreaterThanOrEqual(10, strlen($password));
            $this->assertMatchesRegularExpression('/[A-Za-z]/', $password);
            $this->assertMatchesRegularExpression('/\d/', $password);
            $this->assertMatchesRegularExpression('/[^A-Za-z0-9]/', $password);
            $this->assertTrue(Hash::check($password, User::where('email', $email)->value('password')));
        }
    }
}
