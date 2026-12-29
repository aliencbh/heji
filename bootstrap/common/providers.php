<?php

use App\common\Providers\ModuleServiceProvider;
use App\common\Providers\SiteAuthorizationServiceProvider;
use App\common\Providers\SiteCacheProtectionServiceProvider;
use App\common\Providers\SiteMigrationProtectionServiceProvider;
use App\common\Providers\SiteQueueProtectionServiceProvider;
use App\common\Providers\SiteRedisQueueServiceProvider;
use App\common\Providers\SiteWorkerProtectionServiceProvider;

return [
    SiteAuthorizationServiceProvider::class,
    SiteCacheProtectionServiceProvider::class,
    SiteMigrationProtectionServiceProvider::class,
    SiteQueueProtectionServiceProvider::class,
    SiteRedisQueueServiceProvider::class,
    SiteWorkerProtectionServiceProvider::class,
    ModuleServiceProvider::class,
];
