param(
    [Parameter(Mandatory = $true)]
    [string]$TestRoot
)
$ErrorActionPreference = "Stop"
$PSNativeCommandUseErrorActionPreference = $false
$root = (Get-Location).Path
$runner = Join-Path $TestRoot "tests\common\Shell\docker-real-backup-restore-run.sh"
$probe = Join-Path $TestRoot "tests\common\Shell\docker-real-backup-restore-test.php"
foreach ($file in @(
    "$root\artisan", "$root\vendor\autoload.php", "$root\vendor\bin\pest",
    "$root\phpunit.xml", "$root\tests\common\Feature\DatabaseBackupTest.php",
    $runner, $probe
)) {
    if (!(Test-Path -LiteralPath $file -PathType Leaf)) {
        throw "REQUIRED_TEST_FILE_MISSING: $file"
    }
}

$images = @{}
foreach ($service in @("php", "postgresql")) {
    $image = (& docker inspect --type container --format '{{.Image}}' $service | Out-String).Trim()
    if ($LASTEXITCODE -ne 0 -or $image -cnotmatch '^sha256:[a-f0-9]{64}$') {
        throw "EXISTING_IMAGE_UNAVAILABLE: $service"
    }
    $images[$service] = $image
}
$user = (& docker image inspect --format '{{.Config.User}}' $images["php"] | Out-String).Trim()
if ($LASTEXITCODE -ne 0 -or [string]::IsNullOrWhiteSpace($user) -or $user -match '^(root|0+)(:|$)') {
    throw "NON_ROOT_PHP_USER_REQUIRED"
}

$name = "heji-backup-restore-test-" + [guid]::NewGuid().ToString("N")
$admin = [guid]::NewGuid().ToString("N")
$password = [guid]::NewGuid().ToString("N")
$token = [guid]::NewGuid().ToString("N")
$id = $null

try {
    Write-Host "===== DISPOSABLE POSTGRESQL 19 ====="
    $pgArgs = @(
        "run", "--detach", "--rm", "--pull", "never",
        "--name", $name, "--label", "heji.test=backup-restore",
        "--network", "none", "--security-opt", "no-new-privileges",
        "--tmpfs", "/var/lib/postgresql:rw,nosuid,nodev,mode=1777",
        "--env", "PGDATA=/var/lib/postgresql/data",
        "--env", "POSTGRES_PASSWORD=$admin",
        "--env", "POSTGRES_HOST_AUTH_METHOD=scram-sha-256",
        $images["postgresql"]
    )
    $id = (& docker @pgArgs | Out-String).Trim()
    if ($LASTEXITCODE -ne 0 -or $id -cnotmatch '^[a-f0-9]{64}$') {
        throw "DISPOSABLE_POSTGRESQL_START_FAILED"
    }

    $ready = $false
    $previous = $ErrorActionPreference
    try {
        $ErrorActionPreference = "Continue"
        for ($i = 0; $i -lt 90; $i++) {
            $null = & docker exec $id pg_isready -h 127.0.0.1 -U postgres -d postgres 2>$null
            if ($LASTEXITCODE -eq 0) {
                $ready = $true
                break
            }
            Start-Sleep -Seconds 1
        }
    }
    finally {
        $ErrorActionPreference = $previous
    }
    if (!$ready) { throw "DISPOSABLE_POSTGRESQL_NOT_READY" }

    $version = (& docker exec $id postgres --version | Out-String).Trim()
    if ($LASTEXITCODE -ne 0 -or $version -notmatch '^postgres \(PostgreSQL\) 19([. ]|$)') {
        throw "DISPOSABLE_POSTGRESQL_MAJOR_MISMATCH"
    }
    Write-Host "PASS: $version"

    # Only generated hexadecimal fixture values are interpolated into SQL.
    # The temporary server has no published port, external network or existing volume.
    $sql = @"
CREATE ROLE heji_testing LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE PASSWORD '$password';
CREATE DATABASE heji_testing OWNER heji_testing;
CREATE DATABASE heji_restore OWNER heji_testing;
COMMENT ON DATABASE heji_testing IS 'heji-disposable-backup-$token';
COMMENT ON DATABASE heji_restore IS 'heji-disposable-backup-$token';
"@
    $sql | & docker exec -i --env "PGPASSWORD=$admin" $id psql `
        -X -h 127.0.0.1 -U postgres -d postgres --set=ON_ERROR_STOP=1
    if ($LASTEXITCODE -ne 0) { throw "DISPOSABLE_DATABASE_SETUP_FAILED" }

    $phpArgs = @(
        "run", "--rm", "--pull", "never",
        "--network", "container:$id",
        "--cap-drop", "ALL", "--security-opt", "no-new-privileges",
        "--user", $user,
        "--mount", "type=bind,source=$root,target=/source,readonly",
        "--mount", "type=bind,source=$TestRoot,target=/incoming,readonly",
        "--env", "DB_PASSWORD=$password",
        "--env", "HEJI_DISPOSABLE_BACKUP_TOKEN=$token",
        "--entrypoint", "/bin/sh", $images["php"],
        "/incoming/tests/common/Shell/docker-real-backup-restore-run.sh"
    )
    & docker @phpArgs
    if ($LASTEXITCODE -ne 0) { throw "REAL_BACKUP_RESTORE_TEST_FAILED" }
}
finally {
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
    Remove-Variable admin, password, token, sql, pgArgs, phpArgs -ErrorAction SilentlyContinue
    if ($cleanupCode -ne 0 -or $remaining.Count -ne 0) {
        throw "DISPOSABLE_CONTAINER_CLEANUP_FAILED"
    }
    Write-Host "DISPOSABLE_POSTGRESQL_CLEANUP_OK"
}
Write-Host "ALL_REAL_BACKUP_RESTORE_TESTS_PASSED"
