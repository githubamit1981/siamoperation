<?php

namespace Database\Seeders;

use App\Models\Designation;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserOperationType;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        self::syncPermissions(detach: true);

        foreach (['Director', 'Operations Manager', 'Operations Executive', 'Finance Manager', 'Accounts Executive', 'Border Coordinator'] as $title) {
            Designation::firstOrCreate(['name' => $title]);
        }

        $admin = Role::where('slug', Role::ADMIN)->first();
        $finance = Role::where('slug', Role::FINANCE)->first();
        $operation = Role::where('slug', Role::OPERATION)->first();

        $users = [
            ['name' => 'System Administrator', 'email' => 'admin@example.com', 'role' => $admin, 'ops' => []],
            ['name' => 'Finance Manager', 'email' => 'finance@example.com', 'role' => $finance, 'ops' => []],
            ['name' => 'Road Operations', 'email' => 'road.admin@example.com', 'role' => $operation, 'ops' => ['road']],
            ['name' => 'Sea Operations', 'email' => 'sea.admin@example.com', 'role' => $operation, 'ops' => ['sea']],
            ['name' => 'Air Operations', 'email' => 'air.admin@example.com', 'role' => $operation, 'ops' => ['air']],
            ['name' => 'Rail Operations', 'email' => 'rail.admin@example.com', 'role' => $operation, 'ops' => ['rail']],
        ];

        // A fixed demo password is used only on a local or test install AND only when SEED_DEMO_PASSWORD is set in the
        // environment. Otherwise the accounts get a random password, must change it at first sign-in, and it is printed once.
        $demo = app()->environment(['local', 'testing']) && filled(config('siam.demo_password'));
        $issued = [];

        foreach ($users as $data) {
            $user = User::firstOrNew(['email' => $data['email']]);
            $isNew = ! $user->exists;

            $user->fill([
                'name' => $data['name'],
                'role_id' => $data['role']?->id,
                'is_active' => true,
                'timezone' => 'Asia/Kolkata',
                'email_verified_at' => now(),
            ]);

            // Re-seeding must never reset a password somebody has since changed.
            if ($isNew) {
                $password = $demo ? (string) config('siam.demo_password') : Str::password(16);

                $user->fill([
                    'password' => Hash::make($password),
                    // The seeded demo accounts sign straight in. A real account created through the
                    // Users screen still has to set its own password at first sign-in (F-AUTH-01).
                    'must_change_password' => ! $demo,
                    'password_changed_at' => now(),
                ]);

                $issued[] = [$data['email'], $password];
            }

            $user->save();

            $user->operationTypes()->delete();

            foreach ($data['ops'] as $type) {
                UserOperationType::create(['user_id' => $user->id, 'operation_type' => $type]);
            }
        }

        if (! $demo && $issued) {
            $this->command?->warn('Seeded accounts were given random passwords. They are shown once:');
            $this->command?->table(['Account', 'Password'], $issued);
        }
    }

    /**
     * Makes the permission list and the three system roles match PermissionRegistry.
     *
     * With `$detach = false` (used when a new module ships) permissions are only ever
     * added to a role, so rights an administrator has edited through the Roles screen
     * are never taken away.
     *
     * @return array{created:int,granted:int}
     */
    public static function syncPermissions(bool $detach = true): array
    {
        $created = 0;

        foreach (PermissionRegistry::all() as $permission) {
            $model = Permission::updateOrCreate(['name' => $permission['name']], $permission);
            $created += $model->wasRecentlyCreated ? 1 : 0;
        }

        $roles = [
            ['name' => 'Admin', 'slug' => Role::ADMIN, 'description' => 'Full access - entry, modify, delete, finalise'],
            ['name' => 'Finance', 'slug' => Role::FINANCE, 'description' => 'Entry, modify and financial approvals'],
            ['name' => 'Operation', 'slug' => Role::OPERATION, 'description' => 'Entry and modify only - no delete, no finalise'],
            ['name' => 'Customer (portal)', 'slug' => Role::CUSTOMER, 'description' => 'A customer\'s own login: their jobs, tracking, invoices and shared documents only'],
            ['name' => 'Transporter (portal)', 'slug' => Role::TRANSPORTER, 'description' => 'A transporter\'s own login: their trips and bills only'],
        ];

        $granted = 0;

        foreach ($roles as $data) {
            $role = Role::updateOrCreate(
                ['slug' => $data['slug']],
                $data + ['is_system' => true, 'is_active' => true]
            );

            $ids = Permission::whereIn('name', PermissionRegistry::roleGrants($role->slug))->pluck('id');

            if ($detach) {
                $role->permissions()->sync($ids);
            } else {
                $granted += count($role->permissions()->syncWithoutDetaching($ids)['attached']);
            }
        }

        return ['created' => $created, 'granted' => $granted];
    }
}
