<?php

namespace App\Console\Commands;

use Database\Seeders\AccessControlSeeder;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    protected $signature = 'siam:sync-permissions';

    protected $description = 'Add any new permissions (and their default role grants) without touching users, passwords or rights already edited';

    public function handle(): int
    {
        $result = AccessControlSeeder::syncPermissions(detach: false);

        $this->info("{$result['created']} new permission(s) created; {$result['granted']} grant(s) added to the system roles.");

        return self::SUCCESS;
    }
}
