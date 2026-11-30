<?php

namespace App\Services\Backup;

/**
 * The database operations a backup needs. MySQL is the real implementation;
 * tests substitute a fake so they never need a MySQL server or its binaries.
 */
interface BackupDriver
{
    /** Writes a full SQL dump of the live database to $sqlFile. */
    public function dump(string $sqlFile): void;

    /** Creates an empty scratch database. */
    public function createDatabase(string $name): void;

    /** Loads a SQL dump into an existing database. */
    public function restore(string $sqlFile, string $database): void;

    public function dropDatabase(string $name): void;

    /**
     * Exact row count per table, ignoring volatile tables (sessions, cache, queue).
     * With no argument it counts the live database.
     *
     * @return array<string, int>
     */
    public function counts(?string $database = null): array;
}
