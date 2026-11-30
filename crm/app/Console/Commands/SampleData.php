<?php

namespace App\Console\Commands;

use Database\Seeders\SampleActivitySeeder;
use Illuminate\Console\Command;

/**
 * Loads (or removes) illustrative quotations, expenses, bills, invoices, receipts and more on top of the existing jobs, so every
 * screen has something on it. The amounts are examples, not the client's figures; a purge removes exactly what was loaded.
 */
class SampleData extends Command
{
    protected $signature = 'siam:sample-data {--purge : Remove what a previous load created}';

    protected $description = 'Load or remove illustrative activity records built on the existing jobs';

    public function handle(): int
    {
        if ($this->option('purge')) {
            $this->info(SampleActivitySeeder::purge() . ' sample records removed.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--class' => SampleActivitySeeder::class, '--force' => true]);

        return self::SUCCESS;
    }
}
