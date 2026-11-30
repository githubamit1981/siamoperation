<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backups (F-SYS-05)
    |--------------------------------------------------------------------------
    |
    | `directory` should be outside the web root and, on a live server, on a
    | different disk from the database. `mysqldump` / `mysql` are the client
    | binaries; on XAMPP they live under C:/xampp/mysql/bin.
    |
    */
    // The password given to the seeded demo accounts on a local or test install. Deliberately has no default: unset, the
    // accounts get a random password that is printed once, so no known password is ever written into the code.
    'demo_password' => env('SEED_DEMO_PASSWORD'),

    // Time of day (server time) the daily status report goes out to subscribed customers.
    'dsr_time' => env('DSR_TIME', '08:00'),

    'backup' => [
        'directory' => env('BACKUP_DIR', storage_path('app/backups')),
        'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
        'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),
        'mysql' => env('MYSQL_PATH', 'mysql'),
        // Also put the application's own files (code, public folder, configuration) in the archive, so a lost server can be rebuilt
        // from one file. Off by default. \`.env\` holds passwords and the app key: leave it out with BACKUP_INCLUDE_ENV=false if the
        // archives are kept anywhere less safe than the server itself.
        'include_app' => (bool) env('BACKUP_INCLUDE_APP', false),
        'include_env' => (bool) env('BACKUP_INCLUDE_ENV', true),
        // A backup older than this many hours is reported as overdue on the Backups screen.
        'overdue_after_hours' => (int) env('BACKUP_OVERDUE_HOURS', 26),
    ],

];
