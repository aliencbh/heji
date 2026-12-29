param(
    [Parameter(Mandatory = $true)]
    [string]$TestRoot
)

$ErrorActionPreference = "Stop"
$PSNativeCommandUseErrorActionPreference = $false
$root = (Get-Location).Path
$test = Join-Path $TestRoot "tests\common\Shell\docker-redis-backup-acl-test.php"
$fixtures = Join-Path $TestRoot "tests\common\Shell\fixtures\redis-backup-acl"

foreach ($file in @(
    "$root\artisan",
    "$root\vendor\autoload.php",
    $test,
    "$fixtures\redis.conf",
    "$fixtures\prod.acl",
    "$fixtures\dev.acl"
)) {
    if (!(Test-Path -LiteralPath $file -PathType Leaf)) {
        throw "REQUIRED_TEST_FILE_MISSING: $file"
    }
}

$images = @{}
foreach ($name in @("php", "redis")) {
    $image = (& docker inspect --type container --format '{{.Image}}' $name | Out-String).Trim()
    if ($LASTEXITCODE -ne 0 -or $image -cnotmatch '^sha256:[a-f0-9]{64}$') {
        throw "EXISTING_IMAGE_UNAVAILABLE: $name"
    }
    $images[$name] = $image
}
$user = (& docker image inspect --format '{{.Config.User}}' $images["php"] | Out-String).Trim()
if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace($user) -or $user -match '^(root|0+)(:|$)') {
    throw "NON_ROOT_PHP_USER_REQUIRED"
}

Write-Host "===== ISOLATED REDIS ACL TEST ====="
$expected = @{
    prod = @("shop", "stock", "recipe")
    dev = @("shop.dev", "stock.dev", "recipe.dev")
}

foreach ($group in @("prod", "dev")) {
    $name = "heji-acl-test-" + [guid]::NewGuid().ToString("N")
    $id = $null
    try {
        $redisArgs = @(
            "run", "--detach", "--rm", "--pull", "never",
            "--name", $name, "--label", "heji.test=redis-backup-acl",
            "--network", "none", "--read-only",
            "--cap-drop", "ALL", "--security-opt", "no-new-privileges",
            "--user", "redis", "--workdir", "/data",
            "--tmpfs", "/data:rw,nosuid,nodev,noexec,mode=1777",
            "--mount", "type=bind,source=$fixtures,target=/fixture,readonly",
            "--entrypoint", "redis-server", $images["redis"],
            "/fixture/redis.conf", "--aclfile", "/fixture/$group.acl"
        )
        $id = (& docker @redisArgs | Out-String).Trim()
        if ($LASTEXITCODE -ne 0 -or $id -cnotmatch '^[a-f0-9]{64}$') {
            throw "ISOLATED_REDIS_START_FAILED: $group"
        }

        $phpArgs = @(
            "run", "--rm", "--pull", "never",
            "--network", "container:$id", "--read-only",
            "--cap-drop", "ALL", "--security-opt", "no-new-privileges",
            "--user", $user,
            "--tmpfs", "/tmp:rw,nosuid,nodev,noexec,mode=1777",
            "--mount", "type=bind,source=$root\vendor,target=/source/vendor,readonly",
            "--mount", "type=bind,source=$test,target=/test.php,readonly",
            "--env", "HEJI_ISOLATED_REDIS_TEST=1",
            "--entrypoint", "php", $images["php"],
            "-d", "display_errors=0", "-d", "log_errors=0",
            "-d", "zend.exception_ignore_args=1", "/test.php", $group
        )

        $previous = $ErrorActionPreference
        try {
            $ErrorActionPreference = "Continue"
            $result = @(& docker @phpArgs 2>&1)
            $code = $LASTEXITCODE
        }
        finally {
            $ErrorActionPreference = $previous
        }

        $safe = @($result | ForEach-Object { [string]$_ } | Where-Object {
            $_ -match '^REDIS_ACL_(PROFILE_OK: (shop|stock|recipe)(\.dev)?|GROUP_OK: (prod|dev) \([0-9]+ checks\)|TEST_FAILED: [A-Z_]+: [A-Za-z0-9 _-]+)$'
        })
        $safe | ForEach-Object { Write-Host $_ }
        if ($code -ne 0) {
            throw "REDIS_ACL_TEST_FAILED: $group (exit=$code)"
        }
        foreach ($profile in $expected[$group]) {
            if ($safe -cnotcontains "REDIS_ACL_PROFILE_OK: $profile") {
                throw "PROFILE_RESULT_MISSING: $profile"
            }
        }
        if (@($safe | Where-Object { $_ -match "^REDIS_ACL_GROUP_OK: $group \([0-9]+ checks\)$" }).Count -ne 1) {
            throw "GROUP_RESULT_MISSING: $group"
        }
    }
    finally {
        # The random name is owned by this invocation. No existing service is removed.
        $previous = $ErrorActionPreference
        try {
            $ErrorActionPreference = "Continue"
            $null = & docker rm -f -v $name 2>$null
            $remaining = @(& docker ps -a --filter "name=^/$name$" --quiet 2>$null)
            $cleanupCode = $LASTEXITCODE
        }
        finally {
            $ErrorActionPreference = $previous
        }
        if ($cleanupCode -ne 0 -or $remaining.Count -ne 0) {
            throw "ISOLATED_CONTAINER_CLEANUP_FAILED: $group"
        }
        Write-Host "TEST_CONTAINER_CLEANUP_OK: $group"
    }
}
Write-Host "ALL_REDIS_BACKUP_ACL_TESTS_PASSED"
