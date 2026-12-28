<?php

use App\common\Foundation\SiteApplication;

$app = app();

return [
    // Persist the selected profile in config:cache, not in an environment file.
    'profile' => $app instanceof SiteApplication ? $app->siteProfile()?->value : null,

    // Production must use the compiled manifest unless development is explicitly enabled.
    'vite_dev_server' => filter_var(env('HEJI_VITE_DEV_SERVER', false), FILTER_VALIDATE_BOOL),

    'backups' => [
        'directory' => storage_path('app/private/database-backups'),
        'pg_dump_binary' => env('PG_DUMP_BINARY', 'pg_dump'),
        'timeout' => 3600,
        'lock_seconds' => 3600,
    ],
];
