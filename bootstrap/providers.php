<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\FortifyServiceProvider::class,
    App\Providers\HorizonServiceProvider::class,
    App\common\Providers\ModuleServiceProvider::class,
    App\common\Providers\SiteAuthorizationServiceProvider::class,
    App\common\Providers\SiteCacheProtectionServiceProvider::class,
    App\common\Providers\SiteMigrationProtectionServiceProvider::class,
    App\common\Providers\SiteQueueProtectionServiceProvider::class,
    App\common\Providers\SiteWorkerProtectionServiceProvider::class,
];
