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
    $binary = $env:COMPOSER_BINARY
    if ($binary -and (Test-Path -LiteralPath $binary -PathType Leaf) -and $binary.EndsWith('.phar', [StringComparison]::OrdinalIgnoreCase)) {
        $report = & php $binary --no-ansi check-platform-reqs --format=json
    } else {
        $report = & composer --no-ansi check-platform-reqs --format=json
    }
    $code = $LASTEXITCODE
    Write-Host "Composer platform report exit code: $code"
    if (!$report) { throw 'Composer produced no platform report.' }
    $verified = $report | & php scripts/check-platform-requirements.php --check $code
    if ($LASTEXITCODE -ne 0 -or ($verified -join "`n") -ne "Platform requirements passed.") { throw 'Platform requirements failed.' }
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
    }
}

exit 0
