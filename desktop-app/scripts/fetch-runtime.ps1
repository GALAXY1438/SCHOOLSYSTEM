# Populates .\runtime with a portable PHP and PostgreSQL build so the desktop
# installer works fully offline on any school machine.
#
# Usage (from the desktop-app folder):
#   powershell -ExecutionPolicy Bypass -File .\scripts\fetch-runtime.ps1
#
# By default it copies the runtime that is already installed on THIS machine
# (PHP from C:\php, PostgreSQL from C:\Program Files\PostgreSQL\*). Pass
# -PhpSource / -PgSource to point somewhere else.

param(
    [string]$PhpSource = 'C:\php',
    [string]$PgSource  = ''
)

$ErrorActionPreference = 'Stop'
$root    = Split-Path -Parent $PSScriptRoot
$runtime = Join-Path $root 'runtime'
$phpDest = Join-Path $runtime 'php'
$pgDest  = Join-Path $runtime 'pgsql'

# Never copy these: cluster data (holds live school data), docs, headers and
# other build-time-only folders that would bloat the installer.
$pgSkip = @('data', 'doc', 'include', 'installer', 'pgAdmin 4', 'scripts', 'symbols')

function Copy-Tree($src, $dest, [string[]]$skip = @()) {
    if (-not (Test-Path $src)) { throw "Source not found: $src" }
    if (Test-Path $dest) { Remove-Item $dest -Recurse -Force }
    New-Item -ItemType Directory -Path $dest -Force | Out-Null
    Get-ChildItem -Path $src -Force | Where-Object { $skip -notcontains $_.Name } | ForEach-Object {
        Copy-Item -Path $_.FullName -Destination $dest -Recurse -Force
    }
    Write-Host "  copied $src -> $dest"
}

Write-Host '== Bundling PHP ==' -ForegroundColor Cyan
Copy-Tree $PhpSource $phpDest
$phpIni = Join-Path $phpDest 'php.ini'
$phpIniDev = Join-Path $phpDest 'php.ini-development'
if (-not (Test-Path $phpIni) -and (Test-Path $phpIniDev)) {
    Copy-Item $phpIniDev $phpIni
}

# OPcache must stay OFF in the bundled runtime. On Windows the shipped PHP build
# aborts at startup with "Opcode handlers are unusable due to ASLR" (and can
# take the built-in web server down with it). The last win: directives in an
# INI file override earlier ones, so appending here is enough.
if ((Test-Path $phpIni) -and -not (Select-String -Path $phpIni -Pattern 'SMS: disable opcache' -Quiet)) {
    Add-Content -Path $phpIni -Value "`r`n; SMS: disable opcache (avoids the ASLR 'Opcode handlers are unusable' startup crash)`r`nopcache.enable = 0`r`nopcache.enable_cli = 0"
    Write-Host '  disabled OPcache in php.ini'
}

# Required extensions. When the runtime is seeded from php.ini-development every
# extension is still commented out, so PHP would start WITHOUT pgsql/sodium and
# the app would then fail on a fresh install with a database or licence error.
# `extension=sodium` is what verifies the Ed25519 (asymmetric) licence keys.
if ((Test-Path $phpIni) -and -not (Select-String -Path $phpIni -Pattern 'SMS: required extensions' -Quiet)) {
    if (-not (Select-String -Path $phpIni -Pattern '^\s*extension_dir\s*=' -Quiet)) {
        Add-Content -Path $phpIni -Value 'extension_dir = "ext"'
        Write-Host '  set extension_dir in php.ini'
    }
    $needed = @('pdo_pgsql', 'pgsql', 'mbstring', 'curl', 'openssl', 'fileinfo', 'gd', 'zip', 'intl', 'sodium')
    $toAdd  = @()
    foreach ($ext in $needed) {
        if (-not (Select-String -Path $phpIni -Pattern "^\s*extension\s*=\s*$ext\s*$" -Quiet)) {
            $toAdd += "extension=$ext"
        }
    }
    if ($toAdd.Count -gt 0) {
        Add-Content -Path $phpIni -Value (("`r`n; SMS: required extensions`r`n") + ($toAdd -join "`r`n"))
        Write-Host ("  ensured required PHP extensions: " + ($toAdd -join ', '))
    }
}

Write-Host '== Bundling PostgreSQL ==' -ForegroundColor Cyan
if ([string]::IsNullOrWhiteSpace($PgSource)) {
    $PgSource = Get-ChildItem 'C:\Program Files\PostgreSQL' -Directory -ErrorAction SilentlyContinue |
                Sort-Object Name -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if ([string]::IsNullOrWhiteSpace($PgSource)) {
    Write-Warning 'No PostgreSQL installation found. Skipping. Install PostgreSQL or pass -PgSource.'
} else {
    Copy-Tree $PgSource $pgDest $pgSkip
}

Write-Host '== Bundling VC++ runtime ==' -ForegroundColor Cyan
# PHP and PostgreSQL are built with MSVC and need the Visual C++ runtime. A
# clean Windows machine may not have it, so ship the DLLs next to each
# executable (Windows searches the executable's own folder first).
$vcDlls = @('vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll', 'concrt140.dll')
foreach ($dest in @($phpDest, (Join-Path $pgDest 'bin'))) {
    if (-not (Test-Path $dest)) { continue }
    foreach ($dll in $vcDlls) {
        $src = Join-Path $env:WINDIR "System32\$dll"
        if (Test-Path $src) { Copy-Item $src (Join-Path $dest $dll) -Force }
    }
    Write-Host "  VC++ runtime -> $dest"
}

$phpMb = [math]::Round((Get-ChildItem $phpDest -Recurse -File | Measure-Object Length -Sum).Sum / 1MB, 1)
$pgMb  = if (Test-Path $pgDest) { [math]::Round((Get-ChildItem $pgDest -Recurse -File | Measure-Object Length -Sum).Sum / 1MB, 1) } else { 0 }
Write-Host ''
Write-Host "Runtime bundled (php ${phpMb} MB, pgsql ${pgMb} MB)." -ForegroundColor Green
Write-Host 'Next:  npm install  then  npm run dist' -ForegroundColor Green
