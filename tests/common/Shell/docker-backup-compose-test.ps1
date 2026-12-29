param(
    [Parameter(Mandatory = $true)]
    [string]$ComposeFile,
    [Parameter(Mandatory = $true)]
    [string]$ProbeFile
)

$ErrorActionPreference = "Stop"
$PSNativeCommandUseErrorActionPreference = $false
$root = (Get-Location).Path
$dockerRoot = (Get-Item -LiteralPath $root).Parent.FullName
$script:checks = 0

function Assert-Check {
    param([bool]$Condition, [string]$Label)
    if (!$Condition) {
        throw "CHECK_FAILED: $Label"
    }
    $script:checks++
}

function Invoke-DockerCapture {
    param([string[]]$Arguments, [string]$Label)
    $previous = $ErrorActionPreference
    try {
        $ErrorActionPreference = "Continue"
        $result = @(& docker @Arguments 2>$null)
        $exitCode = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $previous
    }
    if ($exitCode -ne 0) {
        throw "DOCKER_CHECK_FAILED: $Label (exit=$exitCode)"
    }
    return $result
}


function Convert-InspectRecord {
    param([string[]]$Lines, [string]$Label)
    try {
        $json = $Lines -join "`n"
        $wrapper = ('{"records":' + $json + '}') | ConvertFrom-Json -ErrorAction Stop
        $records = $wrapper.records
        if ($records -isnot [array] -or $records.Count -ne 1 -or
            $null -eq $records[0] -or $records[0] -isnot [pscustomobject]) {
            throw "Invalid record."
        }
        return $records[0]
    }
    catch {
        throw "INSPECT_JSON_INVALID: $Label"
    }
}

function Get-InspectEnvValue {
    param([object]$Record, [string]$Key)
    $prefix = "$Key="
    $values = @($Record.Config.Env | Where-Object {
        $_ -is [string] -and $_.StartsWith($prefix, [StringComparison]::Ordinal)
    })
    if ($values.Count -ne 1) {
        throw "INSPECT_ENV_INVALID: $Key"
    }
    return $values[0].Substring($prefix.Length)
}

# Synthetic, non-secret fixtures exercise both parser helpers before Docker.
$fixture = Convert-InspectRecord -Lines @(
    '[{"Config":{"Env":["PG_MAJOR=19","PG_MAJOR_OTHER=99","SAMPLE=a=b","EMPTY="]}}]'
) -Label "fixture"
Assert-Check ((Get-InspectEnvValue -Record $fixture -Key "PG_MAJOR") -ceq "19") "Exact environment key"
Assert-Check ((Get-InspectEnvValue -Record $fixture -Key "SAMPLE") -ceq "a=b") "Embedded equals preserved"
Assert-Check ((Get-InspectEnvValue -Record $fixture -Key "EMPTY") -ceq "") "Empty value preserved"
$rejected = $false
try {
    $null = Get-InspectEnvValue -Record $fixture -Key "MISSING"
}
catch {
    $rejected = $_.Exception.Message -ceq "INSPECT_ENV_INVALID: MISSING"
}
Assert-Check $rejected "Missing environment key rejected"
$duplicate = Convert-InspectRecord -Lines @(
    '[{"Config":{"Env":["PG_MAJOR=19","PG_MAJOR=18"]}}]'
) -Label "duplicate fixture"
$rejected = $false
try {
    $null = Get-InspectEnvValue -Record $duplicate -Key "PG_MAJOR"
}
catch {
    $rejected = $_.Exception.Message -ceq "INSPECT_ENV_INVALID: PG_MAJOR"
}
Assert-Check $rejected "Duplicate environment key rejected"
foreach ($invalid in @("not-json", "[]", "[null]", "[{},{}]", '"text"', '{}')) {
    $rejected = $false
    try {
        $null = Convert-InspectRecord -Lines @($invalid) -Label "invalid fixture"
    }
    catch {
        $rejected = $_.Exception.Message -ceq "INSPECT_JSON_INVALID: invalid fixture"
    }
    Assert-Check $rejected "Invalid inspection record rejected"
}
Write-Host "PASS: Docker JSON parser fixtures (11 checks)"

$probe = $ProbeFile
foreach ($file in @(
    "$root\artisan"
    "$root\vendor\autoload.php"
    "$root\docker\backup\database-backup.sh"
    "$dockerRoot\dockerfiles\php\custom.ini"
    $ComposeFile
    $probe
)) {
    Assert-Check (Test-Path -LiteralPath $file -PathType Leaf) "Required file: $file"
}

foreach ($profile in @("shop", "stock", "recipe", "shop.dev", "stock.dev", "recipe.dev")) {
    Assert-Check (Test-Path -LiteralPath "$root\.env.$profile" -PathType Leaf) "Required profile: $profile"
}
Assert-Check (Test-Path -LiteralPath "$root\storage" -PathType Container) "Existing storage directory"
Write-Host "===== EXISTING LOCAL IMAGES AND VOLUMES ====="
$running = @(Invoke-DockerCapture -Arguments @(
    "ps", "--filter", "label=com.docker.compose.project=docker", "--format", "{{.Names}}"
) -Label "running containers")
Assert-Check ($running.Count -eq 0) "Existing project must be stopped"
$runningBackup = @(Invoke-DockerCapture -Arguments @(
    "ps", "--filter", "label=com.docker.compose.project=heji-backup", "--quiet"
) -Label "running backup containers")
Assert-Check ($runningBackup.Count -eq 0) "Backup project must be stopped"

$images = @{}
$inspections = @{}
$imageRecords = @{}

foreach ($name in @("php", "postgresql", "redis")) {
    $record = Convert-InspectRecord -Lines @(Invoke-DockerCapture -Arguments @(
        "inspect", "--type", "container", $name
    ) -Label "$name container") -Label "$name container"
    $image = [string]$record.Image
    Assert-Check ($image -cmatch '^sha256:[a-f0-9]{64}$') "$name local image ID"

    $imageRecord = Convert-InspectRecord -Lines @(Invoke-DockerCapture -Arguments @(
        "image", "inspect", $image
    ) -Label "$name image availability") -Label "$name image"
    Assert-Check ([string]$imageRecord.Id -ceq $image) "$name image present"
    $images[$name] = $image
    $inspections[$name] = $record
    $imageRecords[$name] = $imageRecord
    Write-Host "PASS: $name existing image"
}

$pgMajor = Get-InspectEnvValue -Record $inspections["postgresql"] -Key "PG_MAJOR"
Assert-Check ($pgMajor -ceq "19") "Existing PostgreSQL major 19"
Write-Host "PASS: PostgreSQL major 19"

$user = ([string]$imageRecords["php"].Config.User).Trim()
Assert-Check (![string]::IsNullOrWhiteSpace($user) -and
    $user -notmatch '^(root|0+)(:|$)') "Non-root PHP image user"
Write-Host "PASS: PHP non-root user"

foreach ($name in @("postgresql", "redis")) {
    $expectedVolume = "docker_$name"
    $expectedTarget = if ($name -eq "postgresql") { "/data/postgres" } else { "/data" }
    $mounts = @($inspections[$name].Mounts | Where-Object {
        $_.Type -ceq "volume" -and $_.Name -ceq $expectedVolume -and
        $_.Destination -ceq $expectedTarget
    })
    Assert-Check ($mounts.Count -eq 1) "$name existing data mount"
    $volume = Convert-InspectRecord -Lines @(Invoke-DockerCapture -Arguments @(
        "volume", "inspect", $expectedVolume
    ) -Label "$name volume") -Label "$name volume"
    Assert-Check ([string]$volume.Name -ceq $expectedVolume) "$name data volume exists"
    Write-Host "PASS: $name existing data volume"
}
$network = Convert-InspectRecord -Lines @(Invoke-DockerCapture -Arguments @(
    "network", "inspect", "docker_laravel"
) -Label "existing network") -Label "existing network"
Assert-Check ([string]$network.Name -ceq "docker_laravel") "Existing Docker network"
Write-Host "PASS: existing Docker network"

$envMap = @{
    HEJI_BACKUP_PHP_IMAGE = $images["php"]
    HEJI_BACKUP_ACTIVATE = "0"
    HEJI_BACKUP_RUN_USER = $user
}
$oldEnv = @{}
$emptyEnv = $null
try {
    foreach ($key in $envMap.Keys) {
        $oldEnv[$key] = [Environment]::GetEnvironmentVariable($key, "Process")
        [Environment]::SetEnvironmentVariable($key, $envMap[$key], "Process")
    }

    # The scheduler-only Compose must not read the legacy database credentials.
    $emptyEnv = (New-TemporaryFile).FullName
    Write-Host "`n===== COMPOSE CONFIGURATION TEST ====="
    $raw = @(Invoke-DockerCapture -Arguments @(
        "compose", "--project-directory", $dockerRoot,
        "--project-name", "heji-backup", "--env-file", $emptyEnv,
        "-f", $ComposeFile,
        "--profile", "heji-backup-prod", "--profile", "heji-backup-dev",
        "config", "--format", "json"
    ) -Label "backup Compose config")
    try {
        $config = ($raw -join "`n") | ConvertFrom-Json
    }
    catch {
        throw "COMPOSE_JSON_PARSE_FAILED"
    }
    finally {
        Remove-Variable raw -ErrorAction SilentlyContinue
    }

    Assert-Check ($config.name -ceq "heji-backup") "Separate backup project identity"
    Assert-Check (@($config.services.PSObject.Properties).Count -eq 6) "Exactly six scheduler services"
    Assert-Check ($null -eq $config.services.postgresql -and
        $null -eq $config.services.redis -and $null -eq $config.services.'redis-dev') "No managed database or Redis services"
    Assert-Check (@($config.volumes.PSObject.Properties | Where-Object { $_ }).Count -eq 0) "No managed data volumes"
    Assert-Check (@($config.networks.PSObject.Properties).Count -eq 1 -and
        $config.networks.laravel.external -eq $true -and
        $config.networks.laravel.name -ceq "docker_laravel") "Existing external network only"
    Write-Host "PASS: PostgreSQL and Redis are external; no initialization variables or data volumes managed"

    $mapping = [ordered]@{
        "scheduler-shop" = "shop"
        "scheduler-stock" = "stock"
        "scheduler-recipe" = "recipe"
        "scheduler-shop-dev" = "shop.dev"
        "scheduler-stock-dev" = "stock.dev"
        "scheduler-recipe-dev" = "recipe.dev"
    }
    $failedProfiles = @()
    foreach ($name in $mapping.Keys) {
        $profile = $mapping[$name]
        $s = $config.services.$name
        $redisHost = if ($profile.EndsWith(".dev")) { "redis-dev" } else { "redis" }
        $composeProfile = if ($profile.EndsWith(".dev")) { "heji-backup-dev" } else { "heji-backup-prod" }

        Assert-Check ($s.environment.HEJI_SITE_PROFILE -ceq $profile) "$name profile"
        Assert-Check ($s.environment.HEJI_DOCKER_NETWORK -ceq "1") "$name Docker mode"
        Assert-Check ($s.environment.HEJI_BACKUP_ACTIVATE -ceq "0") "$name activation disabled"
        Assert-Check ($s.environment.DB_HOST -ceq "postgresql" -and
            [string]$s.environment.DB_PORT -ceq "5432") "$name PostgreSQL endpoint"
        Assert-Check ($s.environment.REDIS_HOST -ceq $redisHost -and
            [string]$s.environment.REDIS_PORT -ceq "6379") "$name Redis endpoint"
        Assert-Check (@($s.profiles).Count -eq 1 -and $s.profiles[0] -ceq $composeProfile) "$name activation profile"
        Assert-Check ($s.image -ceq $images["php"] -and $s.pull_policy -ceq "never" -and !$s.build) "$name existing image only"
        Assert-Check ($s.user -ceq $user -and $s.read_only -eq $true -and !$s.privileged -and
            $s.cap_drop -contains "ALL") "$name process security"
        Assert-Check ($s.restart -ceq "unless-stopped") "$name restart policy"
        Assert-Check (@($s.depends_on.PSObject.Properties | Where-Object { $_ }).Count -eq 0) "$name no managed service dependencies"
        Assert-Check (!$s.container_name -and $s.init -eq $true) "$name separate container identity"
        Assert-Check (@($s.networks.PSObject.Properties).Count -eq 1 -and
            $null -ne $s.networks.PSObject.Properties["laravel"]) "$name external network"
        $command = ($s.command -join " ") + " " + ($s.entrypoint -join " ")
        Assert-Check ($command -match 'database-backup\.sh --check' -and
            $command -match 'artisan schedule:work' -and
            $command -match 'HEJI_BACKUP_ACTIVATE' -and $command -match 'exit 78' -and
            $command -notmatch 'ln\s+-|\.env|docker\.sock') "$name safe scheduling command"
        $projectMount = @($s.volumes | Where-Object { $_.target -ceq "/var/www/html" })
        Assert-Check ($projectMount.Count -eq 1 -and $projectMount[0].type -ceq "bind" -and
            $projectMount[0].read_only -eq $true -and
            $projectMount[0].bind.create_host_path -eq $false) "$name read-only application source"
        $storageMount = @($s.volumes | Where-Object { $_.target -ceq "/var/www/html/storage" })
        Assert-Check ($storageMount.Count -eq 1 -and $storageMount[0].type -ceq "bind" -and
            !$storageMount[0].read_only -and $storageMount[0].bind.create_host_path -eq $false) "$name writable shared backup storage"
        Assert-Check ([IO.Path]::GetFullPath([string]$projectMount[0].source) -eq [IO.Path]::GetFullPath($root)) "$name correct project path"
        Assert-Check ([IO.Path]::GetFullPath([string]$storageMount[0].source) -eq [IO.Path]::GetFullPath("$root\storage")) "$name correct storage path"
        $iniMount = @($s.volumes | Where-Object { $_.target -ceq "/usr/local/etc/php/conf.d/custom.ini" })
        Assert-Check (@($s.volumes).Count -eq 3 -and $iniMount.Count -eq 1 -and
            $iniMount[0].type -ceq "bind" -and $iniMount[0].read_only -eq $true -and
            $iniMount[0].bind.create_host_path -eq $false) "$name exact safe mounts"
        Assert-Check ([IO.Path]::GetFullPath([string]$iniMount[0].source) -eq
            [IO.Path]::GetFullPath("$dockerRoot\dockerfiles\php\custom.ini")) "$name correct PHP config path"
        Assert-Check (@($s.volumes | Where-Object { $_.target -match 'docker\.sock' }).Count -eq 0) "$name no Docker socket"
        Assert-Check (@($s.ports | Where-Object { $_ }).Count -eq 0) "$name no published ports"
        $allowedEnv = @("HEJI_BACKUP_ACTIVATE", "HEJI_DOCKER_NETWORK", "HEJI_APP_ROOT",
            "DB_HOST", "DB_PORT", "REDIS_HOST", "REDIS_PORT", "HEJI_SITE_PROFILE")
        $actualEnv = @($s.environment.PSObject.Properties.Name)
        Assert-Check ($actualEnv.Count -eq $allowedEnv.Count -and
            @($actualEnv | Where-Object { $_ -cnotin $allowedEnv }).Count -eq 0) "$name only allowed process variables"
        Write-Host "PASS: $name Compose configuration"

        Write-Host "TEST: $profile offline Laravel bootstrap"
        $runArgs = @(
            "run", "--rm", "--pull", "never", "--network", "none",
            "--read-only", "--cap-drop", "ALL",
            "--tmpfs", "/tmp:rw,nosuid,nodev,noexec,mode=1777",
            "--security-opt", "no-new-privileges",
            "--user", $user,
            "--mount", "type=bind,source=$root,target=/var/www/html,readonly",
            "--mount", "type=bind,source=$probe,target=/probe.php,readonly",
            "--mount", "type=bind,source=$dockerRoot\dockerfiles\php\custom.ini,target=/usr/local/etc/php/conf.d/custom.ini,readonly",
            "--workdir", "/var/www/html"
        )
        foreach ($key in $s.environment.PSObject.Properties.Name) {
            $runArgs += @("--env", "$key=$($s.environment.$key)")
        }
        $runArgs += @("--entrypoint", "php", $images["php"], "-d", "display_errors=0", "-d", "log_errors=0", "/probe.php")
        # The probe emits only a fixed result or failure stage.
        $previous = $ErrorActionPreference
        try {
            $ErrorActionPreference = "Continue"
            $result = @(& docker @runArgs 2>&1)
            $exitCode = $LASTEXITCODE
        }
        finally {
            $ErrorActionPreference = $previous
        }
        $safe = @($result | ForEach-Object { [string]$_ } | Where-Object {
            $_ -match '^PROFILE_CONFIGURATION_(OK: (shop|stock|recipe)(\.dev)?|FAILED: (RUNTIME|BOOTSTRAP|CONFIGURATION|DB_GUARD|REDIS_GUARD|CACHE_GUARD|SESSION_GUARD|PROFILE_GUARD|QUEUE_GUARD|COOKIE_GUARD)(_CACHE_PRESENT)?)$'
        })
        $safe | ForEach-Object { Write-Host $_ }
        if ($exitCode -eq 0 -and $safe -ccontains "PROFILE_CONFIGURATION_OK: $profile") {
            Assert-Check $true "$profile actual Laravel bootstrap"
        }
        else {
            $failedProfiles += $profile
            Write-Host "PROFILE_TEST_FAILED: $profile (exit=$exitCode)"
        }
    }
    Assert-Check ($failedProfiles.Count -eq 0) "All six offline Laravel profiles"

    Write-Host "`nALL_BACKUP_COMPOSE_CHECKS_PASSED ($script:checks checks)"
    Write-Host "ACTIVATION_BLOCKED_PENDING_ACL_AND_LIVE_TESTS"
}
finally {
    if ($emptyEnv -and (Test-Path -LiteralPath $emptyEnv -PathType Leaf)) {
        Remove-Item -LiteralPath $emptyEnv -Force
    }
    foreach ($key in $oldEnv.Keys) {
        [Environment]::SetEnvironmentVariable($key, $oldEnv[$key], "Process")
    }
    Remove-Variable config, s, inspections, imageRecords, record, imageRecord -ErrorAction SilentlyContinue
}
