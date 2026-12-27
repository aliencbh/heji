<?php

use App\common\Foundation\SiteApplication;

$app = app();

return [
    // Persist the selected profile in config:cache, not in an environment file.
    'profile' => $app instanceof SiteApplication ? $app->siteProfile()?->value : null,

    'backups' => [
        'directory' => storage_path('app/private/database-backups'),
        'pg_dump_binary' => env('PG_DUMP_BINARY', 'pg_dump'),
        'timeout' => 3600,
        'lock_seconds' => 3600,
    ],
];
