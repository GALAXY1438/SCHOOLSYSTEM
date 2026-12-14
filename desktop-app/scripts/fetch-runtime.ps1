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

function Copy-Tree($src, $dest) {
    if (-not (Test-Path $src)) { throw "Source not found: $src" }
    if (Test-Path $dest) { Remove-Item $dest -Recurse -Force }
    New-Item -ItemType Directory -Path $dest -Force | Out-Null
    Copy-Item -Path (Join-Path $src '*') -Destination $dest -Recurse -Force
    Write-Host "  copied $src -> $dest"
}

Write-Host '== Bundling PHP ==' -ForegroundColor Cyan
Copy-Tree $PhpSource $phpDest
$phpIni = Join-Path $phpDest 'php.ini'
$phpIniDev = Join-Path $phpDest 'php.ini-development'
if (-not (Test-Path $phpIni) -and (Test-Path $phpIniDev)) {
    Copy-Item $phpIniDev $phpIni
}

Write-Host '== Bundling PostgreSQL ==' -ForegroundColor Cyan
if ([string]::IsNullOrWhiteSpace($PgSource)) {
    $PgSource = Get-ChildItem 'C:\Program Files\PostgreSQL' -Directory -ErrorAction SilentlyContinue |
                Sort-Object Name -Descending | Select-Object -First 1 -ExpandProperty FullName
}
if ([string]::IsNullOrWhiteSpace($PgSource)) {
    Write-Warning 'No PostgreSQL installation found. Skipping. Install PostgreSQL or pass -PgSource.'
} else {
    Copy-Tree $PgSource $pgDest
}

Write-Host ''
Write-Host 'Runtime bundled. Now run:  npm install  then  npm run dist' -ForegroundColor Green
