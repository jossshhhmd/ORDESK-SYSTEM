param(
    [switch]$IncludeSql = $true
)

$ErrorActionPreference = "Stop"

$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$ProjectRoot = (Resolve-Path (Join-Path $ScriptDir "..")).ProviderPath
$ExportDir = Join-Path $ProjectRoot "deployment_exports"
$Timestamp = Get-Date -Format "yyyyMMdd_HHmmss"
$ZipPath = Join-Path $ExportDir "ordesk_code_package_$Timestamp.zip"
$StagingRoot = Join-Path $env:TEMP "ordesk_deployment_package_$Timestamp"

function New-Directory($Path) {
    if (!(Test-Path -LiteralPath $Path)) {
        New-Item -ItemType Directory -Path $Path -Force | Out-Null
    }
}

function Copy-DirectorySafe($Source, $Destination) {
    New-Directory $Destination

    Get-ChildItem -LiteralPath $Source -Force | ForEach-Object {
        $name = $_.Name
        $dest = Join-Path $Destination $name

        if ($_.PSIsContainer) {
            if ($name -in @(".git", ".agents", ".codex", "deployment_exports")) {
                return
            }

            if ($name -in @("uploads", "private_storage")) {
                return
            }

            Copy-DirectorySafe $_.FullName $dest
            return
        }

        if ($name -in @(".env", ".DS_Store", "Thumbs.db")) {
            return
        }

        if ($_.Extension -in @(".zip", ".sql")) {
            return
        }

        Copy-Item -LiteralPath $_.FullName -Destination $dest -Force
    }
}

function Copy-StorageShell($SourceName, $Directories) {
    $sourceRoot = Join-Path $ProjectRoot $SourceName
    $destRoot = Join-Path $StagingRoot $SourceName
    New-Directory $destRoot

    $htaccess = Join-Path $sourceRoot ".htaccess"
    if (Test-Path -LiteralPath $htaccess) {
        Copy-Item -LiteralPath $htaccess -Destination (Join-Path $destRoot ".htaccess") -Force
    }

    foreach ($dir in $Directories) {
        New-Directory (Join-Path $StagingRoot $dir)
    }
}

function Get-ZipRelativePath($RootPath, $FullName) {
    $rootFull = [System.IO.Path]::GetFullPath($RootPath).TrimEnd("\") + "\"
    $fileFull = [System.IO.Path]::GetFullPath($FullName)

    if (!$fileFull.StartsWith($rootFull, [System.StringComparison]::OrdinalIgnoreCase)) {
        throw "Cannot package file outside staging folder: $fileFull"
    }

    return $fileFull.Substring($rootFull.Length).Replace("\", "/")
}

New-Directory $ExportDir
if (Test-Path -LiteralPath $StagingRoot) {
    Remove-Item -LiteralPath $StagingRoot -Recurse -Force
}
New-Directory $StagingRoot
$StagingRoot = (Resolve-Path -LiteralPath $StagingRoot).ProviderPath

Copy-DirectorySafe $ProjectRoot $StagingRoot

Copy-StorageShell "uploads" @(
    "uploads",
    "uploads/pouch_attachments",
    "uploads/billing_attachments",
    "uploads/card_ticketing",
    "uploads/jobs",
    "uploads/hr_requests",
    "uploads/hr_inventory",
    "uploads/audit",
    "uploads/creatives"
)

Copy-StorageShell "private_storage" @(
    "private_storage",
    "private_storage/HR",
    "private_storage/CREATIVES",
    "private_storage/BILLING",
    "private_storage/AUDIT",
    "private_storage/ADMIN_OFFICE",
    "private_storage/STOCK_CONTROL",
    "private_storage/CREATIVE_MATERIALS"
)

if ($IncludeSql) {
    $latestSql = Get-ChildItem -LiteralPath $ExportDir -Filter "*.sql" -File -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending |
        Select-Object -First 1

    if ($latestSql) {
        $databaseDir = Join-Path $StagingRoot "_database"
        New-Directory $databaseDir
        Copy-Item -LiteralPath $latestSql.FullName -Destination (Join-Path $databaseDir $latestSql.Name) -Force
    }
}

if (Test-Path -LiteralPath $ZipPath) {
    Remove-Item -LiteralPath $ZipPath -Force
}

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::Open($ZipPath, [System.IO.Compression.ZipArchiveMode]::Create)

try {
    Get-ChildItem -LiteralPath $StagingRoot -Directory -Recurse -Force | ForEach-Object {
        $relative = (Get-ZipRelativePath $StagingRoot $_.FullName).TrimEnd("/") + "/"
        $zip.CreateEntry($relative) | Out-Null
    }

    Get-ChildItem -LiteralPath $StagingRoot -File -Recurse -Force | ForEach-Object {
        $relative = Get-ZipRelativePath $StagingRoot $_.FullName
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $zip,
            $_.FullName,
            $relative,
            [System.IO.Compression.CompressionLevel]::Optimal
        ) | Out-Null
    }
} finally {
    $zip.Dispose()
}

Remove-Item -LiteralPath $StagingRoot -Recurse -Force

Write-Output "Deployment package created: $ZipPath"
