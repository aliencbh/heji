<?php

use App\common\Console\Commands\ClearSiteAccountsCommand;
use App\common\Console\Commands\CreateSiteAdminCommand;
use App\common\Console\Commands\DatabaseBackupCommand;
use App\common\Console\Commands\DeploySiteDatabaseCommand;
use App\common\Console\Commands\GrantSiteDeveloperCommand;
use App\common\Console\Commands\ImportTestLogsCommand;
use App\common\Console\Commands\ProvisionSiteManagerCommand;
use App\common\Console\Commands\SecureDatabaseAuditCommand;
use App\common\Console\Commands\SetupApplicationCommand;
use App\common\Foundation\SiteApplication;
use App\common\Http\Middleware\EnsureTrustedSiteHost;
use App\common\Http\Middleware\IdentifyDatabaseAuditActor;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecureResponseHeaders;
use App\recipe\Http\Middleware\EnsureRecipeProfile;
use App\shop\Http\Middleware\EnsureShopProfile;
use App\stock\Http\Middleware\EnsureStockProfile;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return SiteApplication::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            require __DIR__.'/../routes/common/internal-container-errors.php';
        },
    )
    ->withCommands([
        CreateSiteAdminCommand::class,
        ClearSiteAccountsCommand::class,
        GrantSiteDeveloperCommand::class,
        ProvisionSiteManagerCommand::class,
        ImportTestLogsCommand::class,
        DatabaseBackupCommand::class,
        DeploySiteDatabaseCommand::class,
        SecureDatabaseAuditCommand::class,
        SetupApplicationCommand::class,
    ])
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('heji:database-backup')->everyMinute()->withoutOverlapping(65)->onOneServer();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(EnsureTrustedSiteHost::class);
        $middleware->append(SecureResponseHeaders::class);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureShopProfile::class);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureStockProfile::class);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureRecipeProfile::class);
        $middleware->web(append: [
            AuthenticateSession::class,
            IdentifyDatabaseAuditActor::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
