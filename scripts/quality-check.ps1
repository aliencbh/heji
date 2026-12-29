param([switch]$EnvironmentOnly)
$ErrorActionPreference = 'Stop'
Set-Location (Split-Path -Parent $PSScriptRoot)
$verbosity = [Environment]::GetEnvironmentVariable('SHELL_VERBOSITY', 'Process')
$debugEvents = [Environment]::GetEnvironmentVariable('COMPOSER_DEBUG_EVENTS', 'Process')
$old = [Environment]::GetEnvironmentVariable('PHP_INI_SCAN_DIR', 'Process')
$temp = Join-Path ([IO.Path]::GetTempPath()) ('heji-php-' + [Guid]::NewGuid().ToString('N'))
try {
    New-Item -ItemType Directory -Path $temp | Out-Null
    $extensions = @()
    foreach ($extension in @('mbstring', 'exif')) {
        & php -r "exit(extension_loaded('$extension') ? 0 : 1);"
        if ($LASTEXITCODE -eq 1) {
            $extensions += "extension=$extension"
        } elseif ($LASTEXITCODE -ne 0) {
            throw 'PHP extension probe failed.'
        }
    }
    if ($extensions.Count -gt 0) {
        $extensions | Set-Content -LiteralPath (Join-Path $temp '99-heji.ini') -Encoding ASCII
    }
    $env:PHP_INI_SCAN_DIR = "$old;$temp"
    & php -r "exit(extension_loaded('mbstring') && extension_loaded('exif') ? 0 : 1);"
    if ($LASTEXITCODE -ne 0) { throw 'PHP extension loading failed.' }
    [Environment]::SetEnvironmentVariable('SHELL_VERBOSITY', $null, 'Process')
    [Environment]::SetEnvironmentVariable('COMPOSER_DEBUG_EVENTS', $null, 'Process')
    Write-Host 'PHP extensions verified.'
    $stdout = Join-Path $temp 'platform.json'
    $stderr = Join-Path $temp 'platform.stderr'
    $command = 'composer --no-ansi check-platform-reqs --format=json 1>"{0}" 2>"{1}"' -f $stdout, $stderr
    & cmd.exe /d /c $command
    $code = $LASTEXITCODE
    Write-Host "Composer platform report exit code: $code"
    if (!(Test-Path -LiteralPath $stdout -PathType Leaf)) {
        throw 'Composer produced no platform report.'
    }
    if (Test-Path -LiteralPath $stderr -PathType Leaf) {
        Get-Content -LiteralPath $stderr | ForEach-Object { Write-Host $_ }
    }
    $probe = Join-Path $temp 'verify-report.php'
    $lines = @(
        '<?php',
        'require getcwd()."/scripts/check-platform-requirements.php";',
        '$json = file_get_contents($argv[1]);',
        'if ($json === false || !hejiPlatformReportPasses($json, (int)$argv[2], PHP_OS_FAMILY === "Windows")) { exit(1); }',
        'echo "Platform requirements passed.\n";'
    )
    $lines | Set-Content -LiteralPath $probe -Encoding ASCII
    $verified = & php $probe $stdout $code
    if ($LASTEXITCODE -ne 0 -or ($verified -join "`n") -ne "Platform requirements passed.") {
        throw 'Platform requirements failed.'
    }
    Write-Host $verified
    Write-Host 'Environment verification completed.'
    if (!$EnvironmentOnly) {
        & composer quality:check:local
        if ($LASTEXITCODE -ne 0) { throw 'Quality checks failed.' }
    }
} catch {
    [Console]::Error.WriteLine($_.Exception.Message)
    exit 1
} finally {
    [Environment]::SetEnvironmentVariable('SHELL_VERBOSITY', $verbosity, 'Process')
    [Environment]::SetEnvironmentVariable('COMPOSER_DEBUG_EVENTS', $debugEvents, 'Process')
    [Environment]::SetEnvironmentVariable('PHP_INI_SCAN_DIR', $old, 'Process')
    if (Test-Path -LiteralPath $temp) {
        Remove-Item -LiteralPath $temp -Recurse -Force
        if (Test-Path -LiteralPath $temp) { throw "Temporary file cleanup failed." }
        Write-Host "Temporary files removed."
    }
}

exit 0
