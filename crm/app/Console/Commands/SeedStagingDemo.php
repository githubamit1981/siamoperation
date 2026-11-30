<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fills the staging copy with demo data and creates the logins the store reviewers use.
 *
 * Staging holds demo records only, so live invoice numbering and the GST registers never see them. This refuses
 * to run anywhere else: on production it would put demo data into the real books.
 */
class SeedStagingDemo extends Command
{
    protected $signature = 'siam:seed-staging-demo';

    protected $description = 'Staging only: load the demo data and create the three app-review logins (staff, customer, transporter)';

    public const STAFF_EMAIL = 'review.staff@siam-demo.test';

    public const CUSTOMER_EMAIL = 'review.customer@siam-demo.test';

    public const TRANSPORTER_EMAIL = 'review.transporter@siam-demo.test';

    public function handle(): int
    {
        if (! app()->environment('staging')) {
            $this->error('Refused: this command only runs when APP_ENV=staging (now "' . app()->environment() . '"). Nothing was changed.');

            return self::FAILURE;
        }

        $this->call('db:seed', ['--class' => DemoDataSeeder::class, '--force' => true]);

        $customer = Customer::where('code', 'EPT01')->first() ?? Customer::query()->orderBy('id')->first();
        $vendor = Vendor::where('is_transporter', true)->where('code', 'BB01')->first()
            ?? Vendor::where('is_transporter', true)->orderBy('id')->first();

        if ($customer === null || $vendor === null) {
            $this->error('The demo data has no customer or transporter to link the reviewer logins to. Run `php artisan migrate --seed` first.');

            return self::FAILURE;
        }

        // Operation: sees jobs of every mode and can enter and edit, without the Admin settings or delete/finalise rights.
        $logins = [
            [self::STAFF_EMAIL, 'Review Staff', Role::OPERATION, null, null],
            [self::CUSTOMER_EMAIL, 'Review Customer', Role::CUSTOMER, $customer->id, null],
            [self::TRANSPORTER_EMAIL, 'Review Transporter', Role::TRANSPORTER, null, $vendor->id],
        ];

        $rows = [];

        foreach ($logins as [$email, $name, $slug, $customerId, $vendorId]) {
            $password = $this->password();
            $roleId = Role::where('slug', $slug)->value('id');

            $user = User::firstOrNew(['email' => $email]);
            $user->forceFill([
                'name' => $name,
                'password' => Hash::make($password),
                'role_id' => $roleId,
                'customer_id' => $customerId,
                'vendor_id' => $vendorId,
                'timezone' => 'Asia/Kolkata',
                'is_active' => true,
                'must_change_password' => false,
                'password_changed_at' => now(),
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            $rows[] = [$email, $slug, $password];
        }

        $this->table(['Login', 'Role', 'Password'], $rows);
        $this->warn('These passwords are shown once. Running this again creates new ones.');

        return self::SUCCESS;
    }

    /** Meets the site rule (10+ characters with a letter, a number and a symbol). */
    private function password(): string
    {
        return Str::password(16, true, true, true, false);
    }
}
