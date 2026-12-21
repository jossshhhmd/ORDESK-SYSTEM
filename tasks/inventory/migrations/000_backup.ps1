# Local backup before Inventory v1 migrations/seed. Run: powershell -File tasks\inventory\migrations\000_backup.ps1
$out = Join-Path (Split-Path $PSScriptRoot -Parent) ("backup-" + (Get-Date -Format yyyyMMdd-HHmmss) + ".sql")
& "C:\xampp\mysql\bin\mysqldump.exe" -uroot --single-transaction --routines monitoring_system --result-file="$out"
if ($LASTEXITCODE -ne 0) { Write-Error "mysqldump failed"; exit 1 }
Write-Output "Backup: $out ($((Get-Item $out).Length) bytes)"
