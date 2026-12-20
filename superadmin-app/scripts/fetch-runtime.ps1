# Populates .\runtime with a portable PHP and PostgreSQL build so the control
# centre installer works fully offline on the owner machine.
#
# Usage (from the superadmin-app folder):
#   powershell -ExecutionPolicy Bypass -File .\scripts\fetch-runtime.ps1
#
# By default it reuses the runtime already prepared for the school desktop app
# (..\desktop-app\runtime), and falls back to the runtime installed on THIS
# machine (PHP from C:\php, PostgreSQL from C:\Program Files\PostgreSQL\*).
# Pass -PhpSource / -PgSource to point somewhere else.

param(
    [string]$PhpSource = '',
    [string]$PgSource  = ''
)

$ErrorActionPreference = 'Stop'
$root    = Split-Path -Parent $PSScriptRoot
$runtime = Join-Path $root 'runtime'
$phpDest = Join-Path $runtime 'php'
$pgDest  = Join-Path $runtime 'pgsql'

# Prefer the runtime bundled for the sibling desktop app, when present.
$sibling = Join-Path (Split-Path -Parent $root) 'desktop-app\runtime'
if ([string]::IsNullOrWhiteSpace($PhpSource) -and (Test-Path (Join-Path $sibling 'php\php.exe'))) {
    Copy-Item (Join-Path $sibling 'php') $phpDest -Recurse -Force
    Write-Host "  copied $sibling\php -> $phpDest"
}
if ([string]::IsNullOrWhiteSpace($PgSource) -and (Test-Path (Join-Path $sibling 'pgsql\bin\pg_ctl.exe'))) {
    Copy-Item (Join-Path $sibling 'pgsql') $pgDest -Recurse -Force
    Write-Host "  copied $sibling\pgsql -> $pgDest"
}

# Never copy these: cluster data (holds live data), docs, headers and other
# build-time-only folders that would bloat the installer.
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

if (-not (Test-Path (Join-Path $phpDest 'php.exe'))) {
    Write-Host '== Bundling PHP ==' -ForegroundColor Cyan
    if ([string]::IsNullOrWhiteSpace($PhpSource)) { $PhpSource = 'C:\php' }
    Copy-Tree $PhpSource $phpDest
}

if (-not (Test-Path (Join-Path $pgDest 'bin\pg_ctl.exe'))) {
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
}

Write-Host 'Runtime ready under .\runtime' -ForegroundColor Green
