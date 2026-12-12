<?php

use App\common\Foundation\SiteApplication;

$app = app();

return [
    // Persist the selected profile in config:cache, not in an environment file.
    'profile' => $app instanceof SiteApplication ? $app->siteProfile()?->value : null,
];
