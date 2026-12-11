<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    ...require __DIR__.'/common/providers.php',
    ...require __DIR__.'/shop/providers.php',
    ...require __DIR__.'/stock/providers.php',
    ...require __DIR__.'/recipe/providers.php',
];
