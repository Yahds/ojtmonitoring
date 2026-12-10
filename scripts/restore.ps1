# puts a backup from scripts\backup.ps1 back: replaces the database and both upload folders.
# run from the repo root while the app is running:
#   powershell -ExecutionPolicy Bypass -File scripts\restore.ps1 .notes\backups\2026-12-10-0930
param([Parameter(Mandatory = $true)][string]$Folder)
$ErrorActionPreference = 'Stop'

function Invoke-Step([string]$what, [scriptblock]$step) {
    & $step
    if ($LASTEXITCODE -ne 0) { throw "Restore stopped: $what failed." }
}

foreach ($file in 'database.sql', 'student-uploads.tgz', 'announcement-files.tgz') {
    if (-not (Test-Path (Join-Path $Folder $file))) { throw "$file is missing in $Folder." }
}

$answer = Read-Host "This replaces the current database and uploads with $Folder. Type yes to go on"
if ($answer -ne 'yes') { Write-Host 'Nothing changed.'; exit }

Invoke-Step 'database copy' { docker compose cp (Join-Path $Folder 'database.sql') database:/tmp/database.sql }
Invoke-Step 'database restore' { docker compose exec -T database sh -c 'MYSQL_PWD=$MYSQL_PASSWORD mysql -u$MYSQL_USER $MYSQL_DATABASE < /tmp/database.sql' }

Invoke-Step 'student uploads copy' { docker compose cp (Join-Path $Folder 'student-uploads.tgz') student-php:/tmp/student-uploads.tgz }
Invoke-Step 'student uploads restore' { docker compose exec -T student-php sh -c 'find /var/www/uploads -mindepth 1 -delete && tar xzf /tmp/student-uploads.tgz -C /var/www/uploads' }

Invoke-Step 'announcement files copy' { docker compose cp (Join-Path $Folder 'announcement-files.tgz') adviser-node:/tmp/announcement-files.tgz }
Invoke-Step 'announcement files restore' { docker compose exec -T adviser-node sh -c 'find /var/www/announcement-files -mindepth 1 -delete && tar xzf /tmp/announcement-files.tgz -C /var/www/announcement-files' }

docker compose exec -T database rm -f /tmp/database.sql
docker compose exec -T student-php rm -f /tmp/student-uploads.tgz
docker compose exec -T adviser-node rm -f /tmp/announcement-files.tgz
Write-Host "Restored from $Folder"
