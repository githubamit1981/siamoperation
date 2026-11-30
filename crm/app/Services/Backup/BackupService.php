<?php

namespace App\Services\Backup;

use App\Models\DatabaseBackupRun;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Backs up the database and the uploaded files (and, when switched on, the application's own files) into one archive, keeps a history of
 * every run, prunes old archives, and can prove a backup restores by loading it into a
 * scratch database and comparing every table's row count with what was recorded.
 */
class BackupService
{
    public function __construct(private BackupDriver $driver)
    {
    }

    public function directory(): string
    {
        $dir = config('siam.backup.directory');

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("The backup folder {$dir} could not be created.");
        }

        return $dir;
    }

    public function pathFor(DatabaseBackupRun $run): string
    {
        return $this->directory() . DIRECTORY_SEPARATOR . $run->file_name;
    }

    /** Takes a backup. Never throws: a failure is recorded on the returned run. */
    public function run(string $type = 'manual', ?int $userId = null): DatabaseBackupRun
    {
        $run = DatabaseBackupRun::create([
            'type' => $type,
            'status' => 'running',
            'started_at' => now(),
            'user_id' => $userId,
        ]);

        $sql = tempnam(sys_get_temp_dir(), 'siamdump');

        try {
            $this->driver->dump($sql);

            if (! is_file($sql) || filesize($sql) < 1024) {
                throw new RuntimeException('The database dump came out empty, so no backup was kept.');
            }

            $counts = $this->driver->counts();
            // The run id keeps two backups taken in the same second from overwriting each other.
            $name = 'siam_backup_' . now()->format('Ymd_His') . '_' . $run->id . '.zip';
            $path = $this->directory() . DIRECTORY_SEPARATOR . $name;

            $files = $this->writeArchive($path, $sql, $counts);

            $run->update([
                'status' => 'success',
                'file_name' => $name,
                'file_size' => filesize($path),
                'files_included' => $files,
                'tables_count' => count($counts),
                'rows_count' => array_sum($counts),
                'table_counts' => $counts,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $run->update([
                'status' => 'failed',
                'error' => Str::limit($e->getMessage(), 1500),
                'finished_at' => now(),
            ]);
        } finally {
            if (is_file($sql)) {
                @unlink($sql);
            }
        }

        return $run->fresh();
    }

    /** Removes archives older than the retention period, always keeping the newest good one. */
    public function prune(?int $days = null): int
    {
        $days ??= (int) config('siam.backup.retention_days');
        $cutoff = now()->subDays(max($days, 1));

        $newest = DatabaseBackupRun::where('status', 'success')->whereNull('file_deleted_at')->latest('finished_at')->first();

        $removed = 0;

        DatabaseBackupRun::where('status', 'success')
            ->whereNull('file_deleted_at')
            ->where('finished_at', '<', $cutoff)
            ->when($newest, fn ($q) => $q->where('id', '!=', $newest->id))
            ->get()
            ->each(function (DatabaseBackupRun $run) use (&$removed) {
                $path = $this->pathFor($run);

                if (is_file($path)) {
                    @unlink($path);
                }

                $run->update(['file_deleted_at' => now()]);
                $removed++;
            });

        return $removed;
    }

    /**
     * Restores the archive into a throw-away database and compares every table with the
     * counts recorded at backup time. The live database is never touched.
     *
     * @return array{ok:bool,tables:int,rows:int,mismatches:array<string,array{expected:int,found:?int}>,note:string}
     */
    public function verify(DatabaseBackupRun $run): array
    {
        if (! $run->hasFile() || ! is_file($this->pathFor($run))) {
            return $this->record($run, ['ok' => false, 'tables' => 0, 'rows' => 0, 'mismatches' => [], 'note' => 'The archive file is missing, so it cannot be restored.']);
        }

        $expected = $run->table_counts ?? [];
        $scratch = 'siam_verify_' . strtolower(Str::random(8));
        $sql = tempnam(sys_get_temp_dir(), 'siamverify');
        $created = false;

        try {
            $zip = new ZipArchive();

            if ($zip->open($this->pathFor($run)) !== true || $zip->locateName('database.sql') === false) {
                throw new RuntimeException('The archive is damaged or has no database.sql inside.');
            }

            file_put_contents($sql, $zip->getFromName('database.sql'));
            $zip->close();

            $this->driver->createDatabase($scratch);
            $created = true;
            $this->driver->restore($sql, $scratch);

            $found = $this->driver->counts($scratch);
            $mismatches = [];

            foreach ($expected as $table => $count) {
                $got = $found[$table] ?? null;

                if ($got !== (int) $count) {
                    $mismatches[$table] = ['expected' => (int) $count, 'found' => $got];
                }
            }

            $ok = $mismatches === [] && count($found) >= count($expected);
            $result = [
                'ok' => $ok,
                'tables' => count($found),
                'rows' => array_sum($found),
                'mismatches' => $mismatches,
                'note' => $ok
                    ? 'Restored into a scratch database: ' . count($found) . ' tables and ' . number_format(array_sum($found)) . ' rows match the backup exactly.'
                    : 'The restored data does not match the backup (' . count($mismatches) . ' table(s) differ).',
            ];
        } catch (Throwable $e) {
            $result = ['ok' => false, 'tables' => 0, 'rows' => 0, 'mismatches' => [], 'note' => 'Restore failed: ' . Str::limit($e->getMessage(), 600)];
        } finally {
            if ($created) {
                $this->driver->dropDatabase($scratch);
            }

            if (is_file($sql)) {
                @unlink($sql);
            }
        }

        return $this->record($run, $result);
    }

    private function record(DatabaseBackupRun $run, array $result): array
    {
        $run->update([
            'verified_at' => now(),
            'verify_ok' => $result['ok'],
            'verify_note' => $result['note'],
        ]);

        return $result;
    }

    /** @param  array<string,int>  $counts  @return int number of uploaded files included */
    private function writeArchive(string $path, string $sqlFile, array $counts): int
    {
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The backup archive could not be created.');
        }

        $zip->addFile($sqlFile, 'database.sql');

        $files = 0;
        $disk = Storage::disk('local');

        foreach ($disk->allFiles() as $file) {
            // Placeholder files that keep empty folders in git are not user uploads.
            if (basename($file) === '.gitignore') {
                continue;
            }

            $zip->addFile($disk->path($file), 'files/' . $file);
            $files++;
        }

        $appFiles = 0;

        if (config('siam.backup.include_app')) {
            foreach ($this->applicationFiles() as $relative => $absolute) {
                $zip->addFile($absolute, 'app/' . $relative);
                $appFiles++;
            }
        }

        $zip->addFromString('manifest.json', json_encode([
            'app' => config('app.name'),
            'created_at' => now()->toIso8601String(),
            'database' => config('database.connections.' . config('database.default') . '.database'),
            'tables' => count($counts),
            'rows' => array_sum($counts),
            'uploaded_files' => $files,
            'application_files' => $appFiles,
            'table_counts' => $counts,
        ], JSON_PRETTY_PRINT));

        if (! $zip->close()) {
            throw new RuntimeException('The backup archive could not be written to disk.');
        }

        return $files + $appFiles;
    }

    /**
     * The application's own files, for a full-site backup: relative path => absolute path. What can be rebuilt (vendor, node_modules,
     * compiled caches), what is only noise (logs, sessions, other archives) and the backup folder itself are left out. Uploaded
     * documents are already in the archive under files/, so storage/app/private is skipped here.
     *
     * @return array<string, string>
     */
    public function applicationFiles(): array
    {
        $root = str_replace('\\', '/', rtrim((string) realpath(base_path()), '/\\'));
        $backupDir = realpath(config('siam.backup.directory')) ?: null;
        $backupDir = $backupDir ? str_replace('\\', '/', rtrim($backupDir, '/\\')) : null;

        $skipDirs = ['vendor', 'node_modules', '.git', 'storage/logs', 'storage/framework', 'storage/app/private', 'storage/app/backups', 'bootstrap/cache', 'public/storage'];
        $includeEnv = (bool) config('siam.backup.include_env');
        $found = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $item) use ($root, $skipDirs, $backupDir) {
                    $path = str_replace('\\', '/', $item->getPathname());
                    $relative = ltrim(substr($path, strlen($root)), '/');

                    if ($item->isLink()) {
                        return false;
                    }

                    if ($item->isDir()) {
                        return ! in_array($relative, $skipDirs, true) && ($backupDir === null || $path !== $backupDir);
                    }

                    return true;
                }
            )
        );

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (! $file->isFile()) {
                continue;
            }

            $relative = ltrim(substr(str_replace('\\', '/', $file->getPathname()), strlen($root)), '/');
            $name = $file->getFilename();

            // Placeholders, archives, logs and test caches are not part of the site.
            if ($name === '.gitignore' || $name === '.phpunit.result.cache' || str_ends_with($name, '.zip') || str_ends_with($name, '.log') || str_ends_with($name, '.sql')) {
                continue;
            }

            if ($relative === '.env' && ! $includeEnv) {
                continue;
            }

            $found[$relative] = $file->getPathname();
        }

        ksort($found);

        return $found;
    }
}
