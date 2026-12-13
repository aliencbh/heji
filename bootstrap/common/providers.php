<?php

use App\common\Providers\ModuleServiceProvider;
use App\common\Providers\SiteCacheProtectionServiceProvider;
use App\common\Providers\SiteWorkerProtectionServiceProvider;

return [
    SiteCacheProtectionServiceProvider::class,
    SiteWorkerProtectionServiceProvider::class,
    ModuleServiceProvider::class,
];
