# Membuat ZIP ringan Cortex PST (tanpa node_modules, vendor, session WA, log)
# Jalankan dari root proyek: powershell -ExecutionPolicy Bypass -File scripts\package-release.ps1

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
Set-Location $root

$staging = Join-Path $root 'dist\cortex-pst-staging'
$zipPath = Join-Path $root 'dist\cortex-pst-v3.zip'

if (Test-Path $staging) { Remove-Item $staging -Recurse -Force }
New-Item -ItemType Directory -Path $staging -Force | Out-Null
New-Item -ItemType Directory -Path (Split-Path $zipPath) -Force | Out-Null

# Nama folder (di semua level) yang tidak ikut ZIP
$excludeDirs = @(
    'node_modules', 'vendor', '.git', 'dist',
    'sessions', 'logs', '.wwebjs_cache', '.puppeteer-cache',
    'bootstrap\cache'
)

$excludeFiles = @('.env', 'wa-sidecar\.env', 'Thumbs.db', 'desktop.ini')

Write-Host "Menyalin file ke staging (ringan)..."

robocopy $root $staging /E /NFL /NDL /NJH /NJS /NC /NS /NP `
    /XD $excludeDirs `
    /XF @excludeFiles | Out-Null

# Pastikan folder kosong ada
@(
    'wa-sidecar\sessions\.gitkeep',
    'wa-sidecar\logs\.gitkeep',
    'storage\logs\.gitkeep'
) | ForEach-Object {
    $p = Join-Path $staging $_
    $dir = Split-Path $p -Parent
    if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    if (-not (Test-Path $p)) { Set-Content -Path $p -Value '' -Encoding UTF8 }
}

Get-ChildItem (Join-Path $staging 'storage\framework\views\*.php') -ErrorAction SilentlyContinue |
    Remove-Item -Force
Get-ChildItem (Join-Path $staging 'storage\logs\*.log') -ErrorAction SilentlyContinue |
    Remove-Item -Force

if (Test-Path $zipPath) { Remove-Item $zipPath -Force }
Compress-Archive -Path (Join-Path $staging '*') -DestinationPath $zipPath -CompressionLevel Optimal

if (Test-Path $staging) { Remove-Item $staging -Recurse -Force }

$sizeMb = [math]::Round((Get-Item $zipPath).Length / 1MB, 2)
Write-Host ""
Write-Host "Selesai: $zipPath ($sizeMb MB)"
Write-Host "Ekstrak ZIP lalu ikuti INSTALL.md dari langkah 0."
