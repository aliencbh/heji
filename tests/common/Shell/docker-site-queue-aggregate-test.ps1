param(
    [string]$ProjectRoot = (Get-Location).Path,
    [string]$PatchRoot = $ProjectRoot
)
$ErrorActionPreference = "Stop"
$PSNativeCommandUseErrorActionPreference = $false
$root = (Resolve-Path -LiteralPath $ProjectRoot).Path
$patchRoot = (Resolve-Path -LiteralPath $PatchRoot).Path
$relative = "tests/common/Shell"
$fixtureRel = "$relative/fixtures/redis-backup-acl"
$fixtureHashes = @{
    "prod.acl" = "13A1D2485952DC00426BE3B0FBAF8F36DB7850DC2E814D473A2884E46D5FF711"
    "dev.acl" = "B65E751E2D9C16A33EAECB350B3A6AE92385D5C2F7610D5E35B41EB3E312A7FC"
    "redis.conf" = "35CA679BBF755D8ED548F8A12B35D952B4DF41506C8AD55554125B4E2F47693A"
}
Write-Host "===== PROJECT AND FIXTURE CHECK ====="
foreach ($file in @(
    "artisan", "composer.lock", "vendor/autoload.php",
    "vendor/laravel/framework/src/Illuminate/Queue/RedisQueue.php",
    "vendor/laravel/horizon/src/Horizon.php",
    "vendor/laravel/pulse/src/Ingests/RedisIngest.php",
    "$relative/docker-redis-backup-acl-test.php",
    "$relative/docker-redis-backup-acl-test.ps1"
)) {
    if (!(Test-Path -LiteralPath (Join-Path $root $file) -PathType Leaf)) {
        throw "REQUIRED_FILE_MISSING: $file"
    }
}
foreach ($name in $fixtureHashes.Keys) {
    $path = Join-Path $root "$fixtureRel/$name"
    if (!(Test-Path -LiteralPath $path -PathType Leaf) -or
        (Get-FileHash -LiteralPath $path).Hash -ne $fixtureHashes[$name]) {
        throw "FIXTURE_BASELINE_MISMATCH: $name"
    }
}
$runnerPath = Join-Path $root "$relative/docker-redis-backup-acl-test.ps1"
if ((Get-FileHash -LiteralPath $runnerPath).Hash -ne "69F8C6DD40B5581F2F377F9CEDB8C0B54FC826FF6BCC1CBC192DCBF0A716AAA1") {
    throw "REGRESSION_RUNNER_BASELINE_MISMATCH"
}
$lock = Get-Content -LiteralPath "$root\composer.lock" -Raw | ConvertFrom-Json
foreach ($name in @("laravel/framework","laravel/horizon","laravel/pulse")) {
    $package = @($lock.packages | Where-Object { $_.name -ceq $name })
    if ($package.Count -ne 1) { throw "PACKAGE_LOCK_ENTRY_MISSING: $name" }
    if ($name -eq "laravel/framework" -and $package[0].version -notmatch '^v?13\.') {
        throw "LARAVEL_13_REQUIRED"
    }
    Write-Host "LOCKED_PACKAGE: $name $($package[0].version)"
}
$versions = @{
    "laravel/framework" = "v13.49.0"
    "laravel/horizon" = "v5.52.0"
    "laravel/pulse" = "v1.12.0"
}
foreach ($name in $versions.Keys) {
    $package = @($lock.packages | Where-Object { $_.name -ceq $name })
    if ($package.Count -ne 1 -or $package[0].version -cne $versions[$name]) {
        throw "DEPENDENCY_BASELINE_MISMATCH: $name"
    }
}
Write-Host "DEPENDENCY_BASELINE_OK"

$images = @{}
foreach ($service in @("php","redis")) {
    $image = (& docker inspect --type container --format '{{.Image}}' $service | Out-String).Trim()
    if ($LASTEXITCODE -ne 0 -or $image -cnotmatch '^sha256:[a-f0-9]{64}$') {
        throw "IMAGE_UNAVAILABLE: $service"
    }
    $images[$service] = $image
}
$user = (& docker image inspect --format '{{.Config.User}}' $images["php"] | Out-String).Trim()
if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace($user) -or $user -match '^(root|0+)(:|$)') {
    throw "NON_ROOT_PHP_USER_REQUIRED"
}

$token = [guid]::NewGuid().ToString("N")
$temp = Join-Path ([IO.Path]::GetTempPath()) "heji-queue-aggregate-$token"
$fixtures = Join-Path $temp $fixtureRel
$phpPath = Join-Path $patchRoot "$relative/docker-site-queue-aggregate-test.php"
$owned = @()
try {
    New-Item -ItemType Directory -Path $fixtures -Force | Out-Null
    $minimal = Join-Path $temp "source"
    foreach ($file in @(
        "app/common/Foundation/SiteProfile.php",
        "app/common/Foundation/SiteDatabaseGuard.php",
        "app/common/Foundation/SiteQueueGuard.php",
        "config/horizon.php"
    )) {
        $dest = Join-Path $minimal $file
        New-Item -ItemType Directory -Path (Split-Path -Parent $dest) -Force | Out-Null
        Copy-Item -LiteralPath (Join-Path $root $file) -Destination $dest
    }
    foreach ($file in @(
        "app/common/Queue/SiteRedisQueue.php",
        "app/common/Queue/SiteRedisConnector.php",
        "app/common/Providers/SiteRedisQueueServiceProvider.php",
        "bootstrap/common/providers.php"
    )) {
        $dest = Join-Path $minimal $file
        New-Item -ItemType Directory -Path (Split-Path -Parent $dest) -Force | Out-Null
        Copy-Item -LiteralPath (Join-Path $patchRoot $file) -Destination $dest
    }
    Write-Host "`n===== READ-ONLY PHP MOUNT PREFLIGHT ====="
    $mounts = @(
        @{ Source = (Join-Path $minimal "app"); Target = "/source/app"; Directory = $true }
        @{ Source = (Join-Path $minimal "bootstrap"); Target = "/source/bootstrap"; Directory = $true }
        @{ Source = (Join-Path $minimal "config"); Target = "/source/config"; Directory = $true }
        @{ Source = (Join-Path $root "vendor"); Target = "/source/vendor"; Directory = $true }
        @{ Source = $phpPath; Target = "/test.php"; Directory = $false }
    )
    $mountArgs = @()
    $seenTargets = @()
    foreach ($mount in $mounts) {
        $kind = if ($mount.Directory) { "Container" } else { "Leaf" }
        if (!(Test-Path -LiteralPath $mount.Source -PathType $kind)) {
            throw "MOUNT_SOURCE_MISSING: $($mount.Target)"
        }
        if ($mount.Source -match '[,\r\n]') {
            throw "UNSUPPORTED_BIND_SOURCE_PATH: $($mount.Target)"
        }
        foreach ($seen in $seenTargets) {
            if ($mount.Target -ceq $seen -or
                $mount.Target.StartsWith("$seen/", [StringComparison]::Ordinal) -or
                $seen.StartsWith("$($mount.Target)/", [StringComparison]::Ordinal)) {
                throw "OVERLAPPING_MOUNT_TARGET: $($mount.Target)"
            }
        }
        $seenTargets += $mount.Target
        $mountArgs += @("--mount", "type=bind,source=$($mount.Source),target=$($mount.Target),readonly")
    }
    Write-Host "NON_OVERLAPPING_READONLY_MOUNTS_OK"

    $phpBaseArgs = @(
        "run","--rm","--pull","never",
        "--label","heji.test=queue-aggregates",
        "--read-only","--cap-drop","ALL","--security-opt","no-new-privileges",
        "--user",$user,"--workdir","/",
        "--tmpfs","/tmp:rw,nosuid,nodev,noexec,mode=1777"
    ) + $mountArgs

    $probePath = Join-Path $temp "mount-preflight.php"
    $probe = @'
<?php

declare(strict_types=1);

try {
    if (! function_exists('posix_geteuid') || posix_geteuid() === 0
        || ! extension_loaded('redis')) {
        throw new RuntimeException('PHP runtime requirements not met');
    }

    foreach ([
        '/source/vendor/autoload.php',
        '/source/app/common/Foundation/SiteProfile.php',
        '/source/app/common/Foundation/SiteDatabaseGuard.php',
        '/source/app/common/Foundation/SiteQueueGuard.php',
        '/source/app/common/Queue/SiteRedisQueue.php',
        '/source/app/common/Queue/SiteRedisConnector.php',
        '/source/app/common/Providers/SiteRedisQueueServiceProvider.php',
        '/source/bootstrap/common/providers.php',
        '/source/config/horizon.php',
        '/test.php',
    ] as $path) {
        if (! is_file($path) || ! is_readable($path) || is_writable($path)) {
            throw new RuntimeException('Missing or writable mounted file: '.$path);
        }
    }

    require '/source/vendor/autoload.php';

    foreach ([
        App\common\Foundation\SiteProfile::class,
        App\common\Foundation\SiteDatabaseGuard::class,
        App\common\Foundation\SiteQueueGuard::class,
        App\common\Queue\SiteRedisQueue::class,
        App\common\Queue\SiteRedisConnector::class,
        App\common\Providers\SiteRedisQueueServiceProvider::class,
        Illuminate\Foundation\Application::class,
        Laravel\Horizon\HorizonServiceProvider::class,
    ] as $class) {
        if (! class_exists($class)) {
            throw new RuntimeException('Autoload failed: '.$class);
        }
    }

    echo "PHP_READONLY_MOUNT_PREFLIGHT_OK\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'MOUNT_PREFLIGHT_FAILED: '.get_class($e).' '.$e->getMessage()."\n");
    exit(1);
}
'@
    [IO.File]::WriteAllText($probePath, $probe.Replace("`r`n","`n"), [Text.UTF8Encoding]::new($false))
    if ($probePath -match '[,\r\n]') { throw "UNSUPPORTED_PREFLIGHT_PATH" }

    $probeName = "heji-aggregate-preflight-$token"
    $owned += $probeName
    $probeArgs = $phpBaseArgs + @(
        "--name",$probeName,"--network","none",
        "--mount","type=bind,source=$probePath,target=/mount-preflight.php,readonly",
        "--entrypoint","php",$images["php"],
        "-d","display_errors=stderr","-d","log_errors=0","-d","zend.exception_ignore_args=1",
        "/mount-preflight.php"
    )
    $previous = $ErrorActionPreference
    try {
        $ErrorActionPreference = "Continue"
        $probeResult = @(& docker @probeArgs 2>&1)
        $probeCode = $LASTEXITCODE
    }
    finally { $ErrorActionPreference = $previous }
    if ($probeCode -ne 0 -or
        @($probeResult | ForEach-Object { [string]$_ }) -cnotcontains "PHP_READONLY_MOUNT_PREFLIGHT_OK") {
        Write-Host "===== MOUNT PREFLIGHT ERROR DETAIL ====="
        $probeResult | Select-Object -First 20 | ForEach-Object {
            $line = ([string]$_) -replace '[\x00-\x1f\x7f]', ' '
            Write-Host ($line.Substring(0, [Math]::Min(2000, $line.Length)))
        }
        throw "PHP_MOUNT_PREFLIGHT_FAILED: exit=$probeCode"
    }
    Write-Host "PHP_READONLY_MOUNT_PREFLIGHT_OK"

    Copy-Item -LiteralPath (Join-Path $root "$fixtureRel/redis.conf") -Destination $fixtures
    Copy-Item -LiteralPath (Join-Path $root "$relative/docker-redis-backup-acl-test.php") `
        -Destination (Join-Path $temp $relative)

    # Narrow candidate for the exercised APIs only. No category grants.
    # Do not grant KEYS, SCAN, FLUSHDB, FLUSHALL, CONFIG, ACL, INFO, or PUBLISH.
    $extra = "+rpush +lpop +llen +lindex +blpop +zadd +zcard +zrem +zrangebyscore +zremrangebyrank +zrevrangebyscore +zremrangebyscore +hmget +hmset +incr +xadd +xrange +xdel +xtrim +lrange +zrange"
    foreach ($group in @("prod","dev")) {
        $count = 0
        $lines = foreach ($line in (Get-Content -LiteralPath (Join-Path $root "$fixtureRel/$group.acl"))) {
            if ($line -cmatch '^user heji_(shop|stock|recipe)(_dev)? on ') {
                $count++
                "$line $extra"
            }
            else { $line }
        }
        if ($count -ne 3) { throw "CANDIDATE_USER_COUNT_MISMATCH: $group" }
        [IO.File]::WriteAllText((Join-Path $fixtures "$group.acl"),
            (($lines -join "`n") + "`n"), [Text.UTF8Encoding]::new($false))
    }
    Write-Host "CANDIDATE_FIXTURE_CREATED"

    Write-Host "`n===== EXISTING 290-CHECK SECURITY REGRESSION ====="
    $oldRunner = [ScriptBlock]::Create([IO.File]::ReadAllText($runnerPath))
    & $oldRunner -TestRoot $temp
    Write-Host "CANDIDATE_BACKUP_ACL_REGRESSION_OK"

    Write-Host "`n===== ACTUAL INSTALLED QUEUE AGGREGATE TEST ====="
    $groups = @{
        prod = @("shop","stock","recipe")
        dev = @("shop.dev","stock.dev","recipe.dev")
    }
    foreach ($group in @("prod","dev")) {
        $redisName = "heji-aggregate-redis-$group-$token"
        $owned += $redisName
        $argsRedis = @(
            "run","--detach","--rm","--pull","never","--name",$redisName,
            "--label","heji.test=queue-aggregates","--network","none","--read-only",
            "--cap-drop","ALL","--security-opt","no-new-privileges",
            "--user","redis","--workdir","/data",
            "--tmpfs","/data:rw,nosuid,nodev,noexec,mode=1777",
            "--mount","type=bind,source=$fixtures,target=/fixture,readonly",
            "--entrypoint","redis-server",$images["redis"],
            "/fixture/redis.conf","--aclfile","/fixture/$group.acl"
        )
        $id = (& docker @argsRedis | Out-String).Trim()
        if ($LASTEXITCODE -ne 0 -or $id -cnotmatch '^[a-f0-9]{64}$') {
            throw "DISPOSABLE_REDIS_START_FAILED: $group"
        }
        foreach ($profile in $groups[$group]) {
            $phpName = "heji-aggregate-php-" + [guid]::NewGuid().ToString("N")
            $owned += $phpName
            $argsPhp = $phpBaseArgs + @(
                "--name",$phpName,"--network","container:$id",
                "--env","HEJI_ISOLATED_REDIS_TEST=1","--entrypoint","php",$images["php"],
                "-d","display_errors=0","-d","log_errors=0","-d","zend.exception_ignore_args=1",
                "/test.php",$profile
            )
            $previous = $ErrorActionPreference
            try {
                $ErrorActionPreference = "Continue"
                $result = @(& docker @argsPhp 2>&1)
                $code = $LASTEXITCODE
            }
            finally { $ErrorActionPreference = $previous }
            $safe = @($result | ForEach-Object { [string]$_ } | Where-Object {
                $_ -match '^(REAL_QUEUE_CONNECTOR_OK|HORIZON_SUPERVISOR_QUEUE_OK|QUEUE_NAME_POLICY_OK|SEVEN_QUEUE_AGGREGATES_OK|LEGACY_QUEUE_EXCLUDED_NOT_DELETED|HORIZON_LIFECYCLE_EVENTS_OK|AGGREGATE_ACL_ISOLATION_OK|AGGREGATE_PROFILE_OK|AGGREGATE_TEST_FAILED): [A-Za-z0-9 ._\\-]+$'
            })
            $safe | ForEach-Object { Write-Host $_ }
            if ($code -ne 0) {
                if ($code -in @(125,126,127)) {
                    Write-Host "===== DOCKER STARTUP ERROR DETAIL: $profile ====="
                    $result | Select-Object -First 20 | ForEach-Object {
                        $line = ([string]$_) -replace '[\x00-\x1f\x7f]', ' '
                        Write-Host ($line.Substring(0, [Math]::Min(2000, $line.Length)))
                    }
                }
                throw "AGGREGATE_RUNTIME_FAILED: $profile (exit=$code)"
            }
            foreach ($marker in @("REAL_QUEUE_CONNECTOR_OK","HORIZON_SUPERVISOR_QUEUE_OK","QUEUE_NAME_POLICY_OK","SEVEN_QUEUE_AGGREGATES_OK",
                "LEGACY_QUEUE_EXCLUDED_NOT_DELETED","HORIZON_LIFECYCLE_EVENTS_OK",
                "AGGREGATE_ACL_ISOLATION_OK","AGGREGATE_PROFILE_OK")) {
                if ($safe -cnotcontains "${marker}: $profile") {
                    throw "AGGREGATE_RESULT_MISSING: $marker $profile"
                }
            }
        }
        Write-Host "AGGREGATE_GROUP_OK: $group"
    }
    Write-Host "ALL_SITE_QUEUE_INTEGRATION_TESTS_PASSED"
}
finally {
    Write-Host "`n===== AUTOMATIC CLEANUP ====="
    $previous = $ErrorActionPreference
    $cleanupFailed = $false
    try {
        $ErrorActionPreference = "Continue"
        # Reverse order: remove PHP clients before their Redis namespace.
        for ($i = $owned.Count-1; $i -ge 0; $i--) {
            $name = $owned[$i]
            $null = & docker rm -f -v $name 2>$null
            $remaining = @(& docker ps -a --filter "name=^/$name$" --quiet 2>$null)
            if ($LASTEXITCODE -ne 0 -or $remaining.Count -ne 0) {
                $cleanupFailed = $true
            }
        }
    }
    finally {
        $ErrorActionPreference = $previous
        if (Test-Path -LiteralPath $temp) {
            Remove-Item -LiteralPath $temp -Recurse -Force
        }
    }
    if ($cleanupFailed) { throw "DISPOSABLE_CONTAINER_CLEANUP_FAILED" }
    if (Test-Path -LiteralPath $temp) { throw "TEMP_CLEANUP_FAILED" }
    Write-Host "DISPOSABLE_REDIS_CLEANUP_OK"
    Write-Host "TEMP_CLEANUP_SUCCESS"
}
Write-Host "SITE_QUEUE_INTEGRATION_REGRESSION_SUCCESS" -ForegroundColor Green
