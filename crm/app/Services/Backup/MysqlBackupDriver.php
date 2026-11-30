<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

/** MySQL / MariaDB backups through the standard mysqldump and mysql clients. */
class MysqlBackupDriver implements BackupDriver
{
    /** Tables whose contents change constantly and mean nothing after a restore. */
    private const VOLATILE = ['sessions', 'cache', 'cache_locks', 'queue_jobs', 'queue_job_batches', 'queue_failed_jobs'];

    public function dump(string $sqlFile): void
    {
        $cfg = $this->config();

        $this->run([
            config('siam.backup.mysqldump'),
            '--host=' . $cfg['host'],
            '--port=' . $cfg['port'],
            '--user=' . $cfg['username'],
            '--single-transaction',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            '--result-file=' . $sqlFile,
            $cfg['database'],
        ], 'mysqldump');
    }

    public function createDatabase(string $name): void
    {
        DB::statement('CREATE DATABASE ' . $this->quote($name) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    public function restore(string $sqlFile, string $database): void
    {
        $cfg = $this->config();
        $handle = fopen($sqlFile, 'r');

        if ($handle === false) {
            throw new RuntimeException('The dump file could not be opened for restore.');
        }

        try {
            $this->run([
                config('siam.backup.mysql'),
                '--host=' . $cfg['host'],
                '--port=' . $cfg['port'],
                '--user=' . $cfg['username'],
                '--default-character-set=utf8mb4',
                $database,
            ], 'mysql', $handle);
        } finally {
            fclose($handle);
        }
    }

    public function dropDatabase(string $name): void
    {
        DB::statement('DROP DATABASE IF EXISTS ' . $this->quote($name));
    }

    public function counts(?string $database = null): array
    {
        $database ??= $this->config()['database'];

        $tables = DB::select(
            'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = ? AND table_type = ?',
            [$database, 'BASE TABLE']
        );

        $counts = [];

        foreach ($tables as $table) {
            if (in_array($table->name, self::VOLATILE, true)) {
                continue;
            }

            $counts[$table->name] = (int) DB::selectOne(
                'SELECT COUNT(*) AS n FROM ' . $this->quote($database) . '.' . $this->quote($table->name)
            )->n;
        }

        ksort($counts);

        return $counts;
    }

    /** @return array{host:string,port:string|int,username:string,password:?string,database:string} */
    private function config(): array
    {
        return config('database.connections.' . config('database.default'));
    }

    private function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    /** @param  resource|null  $input */
    private function run(array $command, string $label, $input = null): void
    {
        // The password travels in the environment, never on the command line.
        $process = new Process($command, null, ['MYSQL_PWD' => (string) ($this->config()['password'] ?? '')]);
        $process->setTimeout(900);

        if ($input !== null) {
            $process->setInput($input);
        }

        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException($label . ' failed: ' . trim($process->getErrorOutput() ?: $process->getOutput()));
        }
    }
}
