<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'siam:backup
        {--scheduled : Mark this run as a scheduled one in the history}
        {--no-prune : Keep old archives instead of applying the retention period}';

    protected $description = 'Back up the database and uploaded files into one archive and prune old archives';

    public function handle(BackupService $backups): int
    {
        $run = $backups->run($this->option('scheduled') ? 'scheduled' : 'manual');

        if (! $run->isSuccess()) {
            $this->error('Backup FAILED: ' . $run->error);

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Backup saved: %s (%s KB, %d tables, %s rows, %d files).',
            $run->file_name,
            number_format($run->file_size / 1024, 1),
            $run->tables_count,
            number_format($run->rows_count),
            $run->files_included
        ));

        if (! $this->option('no-prune')) {
            $removed = $backups->prune();
            $removed && $this->line("Pruned {$removed} archive(s) past the retention period.");
        }

        return self::SUCCESS;
    }
}
