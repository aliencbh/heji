<?php

use App\common\Providers\ModuleServiceProvider;
use App\common\Providers\SiteCacheProtectionServiceProvider;
use App\common\Providers\SiteMigrationProtectionServiceProvider;
use App\common\Providers\SiteQueueProtectionServiceProvider;
use App\common\Providers\SiteWorkerProtectionServiceProvider;

return [
    SiteCacheProtectionServiceProvider::class,
    SiteMigrationProtectionServiceProvider::class,
    SiteQueueProtectionServiceProvider::class,
    SiteWorkerProtectionServiceProvider::class,
    ModuleServiceProvider::class,
];
