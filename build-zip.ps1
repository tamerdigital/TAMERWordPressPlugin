# Packages this folder into tamer-publisher-<version>.zip ready to upload
# to wordpress.org OR drop into tamer.marketing as a direct download.
#
# Usage:
#   pwsh ./build-zip.ps1                  # auto-detect version from plugin header
#   pwsh ./build-zip.ps1 -Version 1.0.1   # override
#
# The ZIP contains ONLY the files WordPress needs at runtime — no .git,
# no docs, no this script. Layout matches what wp-admin's "Upload Plugin"
# expects:
#   tamer-publisher/
#     tamer-publisher.php
#     uninstall.php
#     readme.txt
#     README.md
#     includes/*.php

param(
    [string]$Version = $null
)

$ErrorActionPreference = "Stop"

$root = $PSScriptRoot
$slug = "tamer-publisher"

# ── Resolve version ──────────────────────────────────────────────────────
if (-not $Version) {
    $bootstrap = Get-Content (Join-Path $root "tamer-publisher.php") -Raw
    if ($bootstrap -match "Version:\s*([0-9]+\.[0-9]+\.[0-9]+)") {
        $Version = $Matches[1]
    } else {
        throw "Could not read Version from tamer-publisher.php header - pass -Version explicitly."
    }
}

Write-Host "Building $slug v$Version..." -ForegroundColor Cyan

# ── Stage files into build/<slug>/ ──────────────────────────────────────
$buildDir = Join-Path $root "build"
$stageDir = Join-Path $buildDir $slug
if (Test-Path $buildDir) { Remove-Item $buildDir -Recurse -Force }
New-Item -ItemType Directory -Path $stageDir -Force | Out-Null

# Files / dirs that ship in the ZIP. Anything not in this list is excluded
# (build-zip.ps1, .git, .gitignore, build/, etc.).
$include = @(
    "tamer-publisher.php",
    "uninstall.php",
    "readme.txt",
    "README.md",
    "includes"
)

foreach ($item in $include) {
    $src = Join-Path $root $item
    if (-not (Test-Path $src)) {
        Write-Warning "Skipping missing: $item"
        continue
    }
    Copy-Item -Path $src -Destination $stageDir -Recurse -Force
}

# ── Zip it ──────────────────────────────────────────────────────────────
$zipPath = Join-Path $buildDir "$slug-$Version.zip"
if (Test-Path $zipPath) { Remove-Item $zipPath -Force }

# Compress-Archive zips the staged folder (so the ZIP unzips into
# `tamer-publisher/...` rather than dumping files at the root — required
# by WordPress upload).
Compress-Archive -Path $stageDir -DestinationPath $zipPath

$sizeKb = [Math]::Round((Get-Item $zipPath).Length / 1KB, 1)
Write-Host ""
Write-Host "Built: $zipPath ($sizeKb KB)" -ForegroundColor Green
Write-Host ""
Write-Host "Next steps:"
Write-Host "  - Upload to wordpress.org/plugins/developers (initial review or update)"
Write-Host "  - Drop into the tamer.marketing static download path"
Write-Host "  - Optionally tag the matching git release"
