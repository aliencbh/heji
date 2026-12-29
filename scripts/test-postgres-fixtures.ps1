param(
    [switch]$Full
)
$ErrorActionPreference = 'Stop'
Set-Location (Split-Path -Parent $PSScriptRoot)
if (!(Test-Path 'vendor/bin/pest') -or !(Test-Path '.env.testing.example')) {
    throw 'Run from a project with installed Composer dependencies.'
}
function Docker-Checked {
    & docker @args
    if ($LASTEXITCODE -ne 0) { throw "Docker command failed ($LASTEXITCODE)." }
}
& docker info --format '{{.ServerVersion}}' | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Start Docker Desktop (Linux engine) first.' }
$name = 'heji-test-' + [Guid]::NewGuid().ToString('N')
$admin = [Guid]::NewGuid().ToString('N')
$password = [Guid]::NewGuid().ToString('N')
$image = 'postgres:19.0-trixie@sha256:a3b48114862b375a73475637947e96ac529f8833eb805f85e9b3c7257e5f03e8'
$keys = @('APP_ENV','DB_CONNECTION','DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD','DB_URL','HEJI_AUDIT_TEST_ADMIN_PASSWORD','HEJI_SITE_PROFILE','HEJI_DATABASE_DEPLOY_PASSWORD','HEJI_DATABASE_DEPLOY_ADMINISTRATOR','COMPOSER_NO_INTERACTION')
$saved = @{}
foreach ($key in $keys) { $saved[$key] = [Environment]::GetEnvironmentVariable($key,'Process') }
$created = $false
try {
    Docker-Checked run --detach --name $name --label heji.disposable-test=true --publish '127.0.0.1::5432' --env "POSTGRES_PASSWORD=$admin" $image | Out-Null
    $created = $true
    $ready = $false
    for ($i=0; $i -lt 90; $i++) {
        & docker exec $name pg_isready -h 127.0.0.1 -U postgres -d postgres | Out-Null
        if ($LASTEXITCODE -eq 0) { $ready = $true; break }
        Start-Sleep -Seconds 2
    }
    if (!$ready) { throw 'PostgreSQL readiness timeout.' }
    $sql = @'
CREATE ROLE heji_testing LOGIN PASSWORD :'test_password';
CREATE DATABASE heji_testing OWNER heji_testing;
CREATE ROLE heji_shop_dev NOLOGIN;
CREATE DATABASE heji_shop_dev;
COMMENT ON DATABASE heji_shop_dev IS 'Disposable Heji audit permission test database';
CREATE ROLE heji_stock_dev NOLOGIN;
CREATE DATABASE heji_stock_dev OWNER heji_stock_dev;
COMMENT ON DATABASE heji_stock_dev IS 'Disposable Heji site deployment test database';
'@
    $sql | & docker exec -i $name psql -X -U postgres -d postgres --set=ON_ERROR_STOP=1 "--set=test_password=$password"
    if ($LASTEXITCODE -ne 0) { throw 'Fixture initialization failed.' }
    $binding = Docker-Checked port $name 5432/tcp
    if ($binding -notmatch '^127\.0\.0\.1:(\d+)$') { throw 'Unexpected Docker port binding.' }
    $port = $Matches[1]
    $env:APP_ENV = 'testing'
    $env:DB_CONNECTION = 'pgsql'
    $env:DB_HOST = '127.0.0.1'
    $env:DB_PORT = $port
    $env:DB_DATABASE = 'heji_testing'
    $env:DB_USERNAME = 'heji_testing'
    $env:DB_PASSWORD = $password
    $env:DB_URL = ''
    $env:HEJI_AUDIT_TEST_ADMIN_PASSWORD = $admin
    foreach ($key in @('HEJI_SITE_PROFILE','HEJI_DATABASE_DEPLOY_PASSWORD','HEJI_DATABASE_DEPLOY_ADMINISTRATOR','COMPOSER_NO_INTERACTION')) {
        [Environment]::SetEnvironmentVariable($key,$null,'Process')
    }
    if (Test-Path 'bootstrap/cache/config.php') { throw 'Cached Laravel configuration exists. Clear it before running.' }
    # Verify Laravel actually resolves the isolated connection before running destructive tests.
    $probe = @'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config('database.connections.pgsql');
if (!app()->environment('testing') || config('database.default') !== 'pgsql' || $c['host'] !== '127.0.0.1' || (string)$c['port'] !== getenv('DB_PORT') || $c['database'] !== 'heji_testing' || $c['username'] !== 'heji_testing' || $c['password'] !== getenv('DB_PASSWORD') || !empty($c['url'])) { exit(2); }
echo "Isolated database configuration verified.\n";
'@
    # Feed PHP through stdin to avoid Windows command-line quoting issues.
    ("<?php`n" + $probe) | & php
    if ($LASTEXITCODE -ne 0) { throw 'Laravel database configuration verification failed.' }
    # PHPUnit may override process environment; refuse conflicting forced DB settings.
    [xml]$xml = Get-Content phpunit.xml -Raw
    foreach ($entry in @($xml.phpunit.php.env) + @($xml.phpunit.php.server)) {
        if ($entry.name -in @('DB_HOST','DB_PORT','DB_PASSWORD','DB_URL','DB_DATABASE','DB_USERNAME','DB_CONNECTION','APP_ENV') -and $entry.force -eq 'true') {
            if ([string]$entry.value -ne [string]([Environment]::GetEnvironmentVariable([string]$entry.name,'Process'))) {
                throw "Conflicting forced PHPUnit setting: $($entry.name). Review phpunit.xml before running."
            }
        }
    }
    if ($Full) {
        & php -d memory_limit=512M vendor/bin/pest --display-skipped --fail-on-skipped
    } else {
        & php -d memory_limit=512M vendor/bin/pest '--filter=(DeploySiteDatabaseTest|SecureDatabaseAuditTest)' --display-skipped --fail-on-skipped
    }
    if ($LASTEXITCODE -ne 0) { throw "Pest failed ($LASTEXITCODE)." }
} finally {
    foreach ($key in $keys) { [Environment]::SetEnvironmentVariable($key,$saved[$key],'Process') }
    if ($created) {
        & docker rm -f -v $name | Out-Null
        if ($LASTEXITCODE -ne 0) { throw "Cleanup failed. Remove only the disposable container: $name" }
        $remaining = Docker-Checked ps -a --filter "name=^/$name$" --format '{{.Names}}'
        if ($remaining) { throw "Disposable container still exists: $name" }
        Write-Host 'Disposable PostgreSQL container cleanup verified.'
    }
}
