<?php

use App\common\Providers\ModuleServiceProvider;
use App\common\Providers\SiteAuthorizationServiceProvider;
use App\common\Providers\SiteCacheProtectionServiceProvider;
use App\common\Providers\SiteMigrationProtectionServiceProvider;
use App\common\Providers\SiteQueueProtectionServiceProvider;
use App\common\Providers\SiteWorkerProtectionServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
    ModuleServiceProvider::class,
    SiteAuthorizationServiceProvider::class,
    SiteCacheProtectionServiceProvider::class,
    SiteMigrationProtectionServiceProvider::class,
    SiteQueueProtectionServiceProvider::class,
    SiteWorkerProtectionServiceProvider::class,
];
