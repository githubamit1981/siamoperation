<?php

namespace Tests\Feature;

use App\Models\DatabaseBackupRun;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Backup\BackupDriver;
use App\Services\Backup\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Backups must be recorded, restorable and prunable. The database work is done by a
 * fake driver so these tests need neither MySQL nor its command-line tools.
 */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private object $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'siam_test_backups_' . uniqid();
        config(['siam.backup.directory' => $this->dir]);
        Storage::fake('local');

        $this->driver = new class implements BackupDriver
        {
            public bool $emptyDump = false;

            public ?string $failWith = null;

            public array $live = ['jobs' => 4, 'customers' => 7];

            public array $restored = ['jobs' => 4, 'customers' => 7];

            public array $created = [];

            public array $dropped = [];

            public function dump(string $sqlFile): void
            {
                if ($this->failWith) {
                    throw new RuntimeException($this->failWith);
                }

                file_put_contents($sqlFile, $this->emptyDump ? '' : str_repeat("-- dump\n", 400));
            }

            public function createDatabase(string $name): void
            {
                $this->created[] = $name;
            }

            public function restore(string $sqlFile, string $database): void
            {
            }

            public function dropDatabase(string $name): void
            {
                $this->dropped[] = $name;
            }

            public function counts(?string $database = null): array
            {
                return $database === null ? $this->live : $this->restored;
            }
        };

        $this->app->instance(BackupDriver::class, $this->driver);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function service(): BackupService
    {
        return $this->app->make(BackupService::class);
    }

    private function user(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    public function test_a_backup_is_saved_as_one_archive_and_recorded(): void
    {
        $run = $this->service()->run('manual', $this->user('admin@example.com')->id);

        $this->assertTrue($run->isSuccess());
        $this->assertSame(2, $run->tables_count);
        $this->assertSame(11, $run->rows_count);
        $this->assertFileExists($this->service()->pathFor($run));

        $zip = new ZipArchive();
        $zip->open($this->service()->pathFor($run));
        $this->assertNotFalse($zip->locateName('database.sql'));
        $this->assertNotFalse($zip->locateName('manifest.json'));
        $this->assertSame(11, json_decode($zip->getFromName('manifest.json'), true)['rows']);
    }

    public function test_uploaded_documents_are_included_in_the_archive(): void
    {
        Storage::disk('local')->put('documents/job-6/invoice.pdf', 'pdf-bytes');
        Storage::disk('local')->put('.gitignore', '*');

        $run = $this->service()->run();

        $this->assertSame(1, $run->files_included, 'the placeholder .gitignore is not an upload');

        $zip = new ZipArchive();
        $zip->open($this->service()->pathFor($run));
        $this->assertSame('pdf-bytes', $zip->getFromName('files/documents/job-6/invoice.pdf'));
    }

    public function test_an_empty_dump_is_a_failure_and_keeps_no_file(): void
    {
        $this->driver->emptyDump = true;

        $run = $this->service()->run();

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('empty', $run->error);
        $this->assertNull($run->file_name);
        $this->assertSame([], glob($this->dir . '/*.zip') ?: []);
    }

    public function test_a_failing_dump_is_recorded_not_thrown(): void
    {
        $this->driver->failWith = 'mysqldump failed: access denied';

        $run = $this->service()->run('scheduled');

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('access denied', $run->error);
        $this->assertSame('scheduled', $run->type);
    }

    public function test_a_matching_restore_is_verified_and_the_scratch_database_is_dropped(): void
    {
        $run = $this->service()->run();

        $result = $this->service()->verify($run);

        $this->assertTrue($result['ok']);
        $this->assertTrue($run->fresh()->verify_ok);
        $this->assertNotNull($run->fresh()->verified_at);
        $this->assertCount(1, $this->driver->created);
        $this->assertSame($this->driver->created, $this->driver->dropped, 'the scratch database must always be removed');
    }

    public function test_a_restore_that_lost_rows_is_reported_as_failed(): void
    {
        $run = $this->service()->run();
        $this->driver->restored = ['jobs' => 3, 'customers' => 7];

        $result = $this->service()->verify($run);

        $this->assertFalse($result['ok']);
        $this->assertSame(['expected' => 4, 'found' => 3], $result['mismatches']['jobs']);
        $this->assertFalse($run->fresh()->verify_ok);
        $this->assertSame($this->driver->created, $this->driver->dropped);
    }

    public function test_a_missing_table_after_restore_is_reported(): void
    {
        $run = $this->service()->run();
        $this->driver->restored = ['jobs' => 4];

        $result = $this->service()->verify($run);

        $this->assertFalse($result['ok']);
        $this->assertNull($result['mismatches']['customers']['found']);
    }

    public function test_verifying_a_deleted_archive_fails_cleanly(): void
    {
        $run = $this->service()->run();
        unlink($this->service()->pathFor($run));

        $result = $this->service()->verify($run);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('missing', $result['note']);
        $this->assertSame([], $this->driver->created, 'nothing is restored when there is no archive');
    }

    public function test_old_archives_are_pruned_but_the_newest_good_one_is_always_kept(): void
    {
        $old = $this->service()->run();
        $old->update(['finished_at' => now()->subDays(90)]);

        $older = $this->service()->run();
        $older->update(['finished_at' => now()->subDays(45)]);

        $newest = $this->service()->run();
        $newest->update(['finished_at' => now()->subDays(40)]);   // also past retention, but it is the newest good one

        $removed = $this->service()->prune(30);

        $this->assertSame(2, $removed);
        $this->assertFileDoesNotExist($this->service()->pathFor($old));
        $this->assertFileDoesNotExist($this->service()->pathFor($older));
        $this->assertFileExists($this->service()->pathFor($newest), 'the last good backup is never pruned');
        $this->assertNotNull($old->fresh()->file_deleted_at);
        $this->assertNull($newest->fresh()->file_deleted_at);
    }

    public function test_the_backup_command_runs_and_reports(): void
    {
        $this->artisan('siam:backup', ['--scheduled' => true])->assertSuccessful();

        $this->assertSame('scheduled', DatabaseBackupRun::first()->type);
    }

    public function test_the_backup_command_fails_loudly(): void
    {
        $this->driver->failWith = 'disk full';

        $this->artisan('siam:backup')->assertFailed();
    }

    public function test_the_verify_command_needs_a_backup_first(): void
    {
        $this->artisan('siam:backup-verify')->assertFailed();

        $this->service()->run();

        $this->artisan('siam:backup-verify')->assertSuccessful();
    }

    public function test_backups_are_scheduled_daily_with_a_weekly_restore_test(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('siam:backup --scheduled')
            ->expectsOutputToContain('siam:backup-verify')
            ->assertSuccessful();
    }

    // ------------------------------------------------------------------ screen and permissions

    public function test_an_admin_sees_the_history_and_can_take_and_download_a_backup(): void
    {
        $admin = $this->user('admin@example.com');

        $this->actingAs($admin)->get('/backups')->assertOk()->assertSee('No backup has been taken yet.');

        $this->actingAs($admin)->post('/backups')->assertSessionHas('success');

        $run = DatabaseBackupRun::firstOrFail();

        $this->actingAs($admin)->get('/backups')
            ->assertOk()
            ->assertSee('Backups are up to date.')
            ->assertSee($run->file_name);

        $this->actingAs($admin)->get("/backups/{$run->id}/download")->assertOk()->assertDownload($run->file_name);
    }

    public function test_the_test_restore_button_records_the_result(): void
    {
        $admin = $this->user('admin@example.com');
        $run = $this->service()->run();

        $this->actingAs($admin)->post("/backups/{$run->id}/verify")->assertSessionHas('success');

        $this->assertTrue($run->fresh()->verify_ok);
    }

    public function test_an_old_backup_shows_the_overdue_warning(): void
    {
        $run = $this->service()->run();
        $run->update(['finished_at' => now()->subHours(40)]);

        $this->actingAs($this->user('admin@example.com'))->get('/backups')
            ->assertOk()->assertSee('out of date');
    }

    public function test_finance_and_operation_cannot_reach_backups(): void
    {
        foreach (['finance@example.com', 'road.admin@example.com'] as $email) {
            $this->actingAs($this->user($email))->get('/backups')->assertForbidden();
            $this->actingAs($this->user($email))->post('/backups')->assertForbidden();
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        auth()->logout();

        $this->get('/backups')->assertRedirect('/login');
    }

    public function test_a_deleted_archive_cannot_be_downloaded(): void
    {
        $run = $this->service()->run();
        unlink($this->service()->pathFor($run));

        $this->actingAs($this->user('admin@example.com'))->get("/backups/{$run->id}/download")->assertNotFound();
    }

    // ------------------------------------------------------------------ permission sync

    public function test_syncing_permissions_adds_new_ones_without_removing_custom_grants(): void
    {
        $finance = Role::where('slug', Role::FINANCE)->firstOrFail();
        $custom = Permission::where('name', 'users.view')->firstOrFail();
        $finance->permissions()->attach($custom->id);                 // an admin gave Finance a right it lacks by default
        Permission::where('name', 'backups.view')->delete();          // pretend the module is new

        $this->artisan('siam:sync-permissions')->assertSuccessful();

        $this->assertTrue(Permission::where('name', 'backups.view')->exists(), 'the missing permission is restored');
        $this->assertTrue($finance->fresh()->permissions()->where('name', 'users.view')->exists(), 'a custom grant survives');
    }

    private function archiveNames(string $path): array
    {
        $zip = new ZipArchive();
        $zip->open($path);

        return collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();
    }

    public function test_by_default_only_the_database_and_uploads_are_archived(): void
    {
        $run = $this->service()->run();

        $this->assertSame([], array_values(array_filter($this->archiveNames($this->service()->pathFor($run)), fn ($n) => str_starts_with($n, 'app/'))));
    }

    public function test_the_full_site_option_adds_the_application_files_and_leaves_out_what_can_be_rebuilt(): void
    {
        config(['siam.backup.include_app' => true, 'siam.backup.include_env' => false]);

        $run = $this->service()->run();
        $names = $this->archiveNames($this->service()->pathFor($run));

        foreach (['app/artisan', 'app/composer.json', 'app/app/Models/Job.php', 'app/routes/web.php', 'app/config/siam.php', 'app/public/index.php', 'app/resources/views/partials/sidebar.blade.php', 'database.sql', 'manifest.json'] as $expected) {
            $this->assertContains($expected, $names, "{$expected} should be in the archive");
        }

        foreach ($names as $name) {
            $this->assertDoesNotMatchRegularExpression('#^app/(vendor|node_modules|\.git|storage/logs|storage/framework|bootstrap/cache)/#', $name, "{$name} can be rebuilt or is only noise");
            $this->assertNotSame('app/.env', $name, '.env is left out when BACKUP_INCLUDE_ENV is false');
            $this->assertStringEndsNotWith('.zip', $name);
            $this->assertStringEndsNotWith('.log', $name);
        }

        $zip = new ZipArchive();
        $zip->open($this->service()->pathFor($run));
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertGreaterThan(100, $manifest['application_files']);
        $this->assertSame($manifest['uploaded_files'] + $manifest['application_files'], $run->files_included);
    }

    public function test_the_env_file_is_included_only_when_asked_for_and_present(): void
    {
        config(['siam.backup.include_app' => true, 'siam.backup.include_env' => true]);
        $withEnv = $this->archiveNames($this->service()->pathFor($this->service()->run()));

        config(['siam.backup.include_env' => false]);
        $withoutEnv = $this->archiveNames($this->service()->pathFor($this->service()->run()));

        $this->assertNotContains('app/.env', $withoutEnv);
        $this->assertSame(file_exists(base_path('.env')), in_array('app/.env', $withEnv, true), 'present in the archive exactly when the file exists');
    }

    public function test_the_backup_folder_is_never_archived_into_itself_even_inside_the_project(): void
    {
        $inside = base_path('storage/app/backups_test_' . uniqid());
        config(['siam.backup.directory' => $inside, 'siam.backup.include_app' => true]);

        $first = $this->service()->run();
        $second = $this->service()->run();

        foreach ([$first, $second] as $run) {
            $names = $this->archiveNames($this->service()->pathFor($run));
            $this->assertSame([], array_values(array_filter($names, fn ($n) => str_contains($n, 'backups_test_') || str_contains($n, 'siam_backup_'))), 'no archive inside an archive');
        }

        File::deleteDirectory($inside);
    }

    // ------------------------------------------------------------------ deleting a backup

    public function test_an_admin_deletes_a_backup_and_its_archive_goes_from_disk_and_list(): void
    {
        $admin = $this->user('admin@example.com');
        $run = $this->service()->run();
        $path = $this->service()->pathFor($run);
        $this->assertFileExists($path);

        $this->actingAs($admin)->get('/backups')->assertOk()->assertSee('Delete this backup')->assertSee('newest good backup');
        $this->actingAs($admin)->delete("/backups/{$run->id}")->assertSessionHas('success');

        $this->assertFileDoesNotExist($path);
        $this->assertNull(DatabaseBackupRun::find($run->id));
        $this->assertDatabaseHas('activity_logs', ['auditable_type' => DatabaseBackupRun::class, 'auditable_id' => $run->id, 'event' => 'deleted', 'user_id' => $admin->id]);
    }

    public function test_a_failed_entry_or_one_whose_archive_is_already_gone_is_just_removed_from_the_list(): void
    {
        $admin = $this->user('admin@example.com');
        $this->driver->failWith = 'mysqldump failed';
        $failed = $this->service()->run();
        $this->driver->failWith = null;
        $gone = $this->service()->run();
        @unlink($this->service()->pathFor($gone));

        $this->actingAs($admin)->delete("/backups/{$failed->id}")->assertSessionHas('success', 'Entry removed from the list.');
        $this->actingAs($admin)->delete("/backups/{$gone->id}")->assertSessionHas('success', 'Entry removed from the list.');
        $this->assertSame(0, DatabaseBackupRun::count());
    }

    public function test_a_backup_still_running_is_not_deleted(): void
    {
        $run = DatabaseBackupRun::create(['type' => 'manual', 'status' => 'running', 'started_at' => now()]);

        $this->actingAs($this->user('admin@example.com'))->delete("/backups/{$run->id}")->assertSessionHas('error');
        $this->assertNotNull(DatabaseBackupRun::find($run->id));
    }

    public function test_a_doctored_file_name_cannot_delete_anything_outside_the_backup_folder(): void
    {
        $outside = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'siam_outside_' . uniqid() . '.txt';
        file_put_contents($outside, 'keep me');
        $run = DatabaseBackupRun::create(['type' => 'manual', 'status' => 'success', 'started_at' => now(), 'finished_at' => now(), 'file_name' => '../' . basename($outside)]);

        $this->actingAs($this->user('admin@example.com'))->delete("/backups/{$run->id}")->assertSessionHas('success');

        $this->assertFileExists($outside, 'the file outside the backup folder is untouched');
        $this->assertNull(DatabaseBackupRun::find($run->id));
        @unlink($outside);
    }

    public function test_only_an_admin_can_delete_a_backup(): void
    {
        $run = $this->service()->run();

        foreach (['finance@example.com', 'road.admin@example.com'] as $email) {
            $this->actingAs($this->user($email))->delete("/backups/{$run->id}")->assertForbidden();
        }

        auth()->logout();
        $this->delete("/backups/{$run->id}")->assertRedirect();
        $this->assertNotNull(DatabaseBackupRun::find($run->id));
        $this->assertFileExists($this->service()->pathFor($run));
    }
}
