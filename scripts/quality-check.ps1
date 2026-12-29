param([switch]$EnvironmentOnly)
$ErrorActionPreference = 'Stop'
Set-Location (Split-Path -Parent $PSScriptRoot)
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
    $report = & composer check-platform-reqs --format=json
    $code = $LASTEXITCODE
    $report | & php scripts/check-platform-requirements.php $code
    if ($LASTEXITCODE -ne 0) { throw 'Platform requirements failed.' }
    if (!$EnvironmentOnly) {
        & composer quality:check:local
        if ($LASTEXITCODE -ne 0) { throw 'Quality checks failed.' }
    }
} finally {
    [Environment]::SetEnvironmentVariable('PHP_INI_SCAN_DIR', $old, 'Process')
    if (Test-Path -LiteralPath $temp) {
        Remove-Item -LiteralPath $temp -Recurse -Force
    }
}
