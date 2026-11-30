<?php

namespace App\Console\Commands;

use App\Models\DatabaseBackupRun;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupVerify extends Command
{
    protected $signature = 'siam:backup-verify
        {--run= : Verify the backup with this history id (default: the latest good one)}';

    protected $description = 'Restore a backup into a scratch database and check every table against the backup (the restore drill)';

    public function handle(BackupService $backups): int
    {
        $run = $this->option('run')
            ? DatabaseBackupRun::find($this->option('run'))
            : DatabaseBackupRun::where('status', 'success')->whereNull('file_deleted_at')->latest('finished_at')->first();

        if (! $run) {
            $this->error('There is no backup to verify. Run siam:backup first.');

            return self::FAILURE;
        }

        $this->line("Restoring {$run->file_name} into a scratch database...");

        $result = $backups->verify($run);

        if ($result['ok']) {
            $this->info($result['note']);

            return self::SUCCESS;
        }

        $this->error($result['note']);

        foreach ($result['mismatches'] as $table => $diff) {
            $this->line(sprintf('  %s: backup had %d rows, restore has %s', $table, $diff['expected'], $diff['found'] ?? 'no such table'));
        }

        return self::FAILURE;
    }
}
