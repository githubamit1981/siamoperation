<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Reference data and configuration: safe everywhere.
        $this->call([
            AccessControlSeeder::class,
            ReferenceDataSeeder::class,
            MasterDataSeeder::class,
            OperationsConfigSeeder::class,
            NotificationTemplateSeeder::class,
        ]);

        // Sample customers, jobs and money records are for trying the system out. They carry
        // invented GSTINs, so they must never reach a live database.
        if (app()->environment(['local', 'testing'])) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
