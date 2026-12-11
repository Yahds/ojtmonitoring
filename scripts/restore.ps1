# puts a backup from scripts\backup.ps1 back: replaces the database and both upload folders.
# run while the app is running:
#   powershell -ExecutionPolicy Bypass -File scripts\restore.ps1 .notes\backups\2026-12-10-093000
param([Parameter(Mandatory = $true)][string]$Folder)
$ErrorActionPreference = 'Stop'
$Folder = (Resolve-Path $Folder).Path
Set-Location (Join-Path $PSScriptRoot '..')

$deleting = $false
function Invoke-Step([string]$what, [scriptblock]$step) {
    & $step
    if ($LASTEXITCODE -ne 0) {
        if ($script:deleting) { throw "Restore stopped: $what failed. Put the old data back with: powershell -ExecutionPolicy Bypass -File scripts\restore.ps1 `"$script:safety`"" }
        throw "Restore stopped: $what failed. Nothing changed."
    }
}

foreach ($file in 'database.sql', 'student-uploads.tgz', 'announcement-files.tgz') {
    if (-not (Test-Path (Join-Path $Folder $file))) { throw "$file is missing in $Folder." }
}

$answer = Read-Host "This replaces the current database and uploads with $Folder. Type yes to go on"
if ($answer -ne 'yes') { Write-Host 'Nothing changed.'; exit }

# a copy of what is there now, so a bad restore can be undone
$safety = & (Join-Path $PSScriptRoot 'backup.ps1')

try {
    Invoke-Step 'database copy' { docker compose cp (Join-Path $Folder 'database.sql') database:/tmp/restore.sql }
    Invoke-Step 'student uploads copy' { docker compose cp (Join-Path $Folder 'student-uploads.tgz') student-php:/tmp/restore-uploads.tgz }
    Invoke-Step 'announcement files copy' { docker compose cp (Join-Path $Folder 'announcement-files.tgz') adviser-node:/tmp/restore-announcements.tgz }

    # check all three before anything is deleted: a cut-off dump has no "Dump completed" last line
    Invoke-Step 'database file check' { docker compose exec -T database sh -c 'tail -n 1 /tmp/restore.sql | grep -q Dump.completed' }
    Invoke-Step 'student uploads check' { docker compose exec -T student-php sh -c 'tar tzf /tmp/restore-uploads.tgz > /dev/null' }
    Invoke-Step 'announcement files check' { docker compose exec -T adviser-node sh -c 'tar tzf /tmp/restore-announcements.tgz > /dev/null' }

    # an empty database first, so tables made after the backup don't stay behind
    $deleting = $true
    Invoke-Step 'database restore' { docker compose exec -T database sh -c 'export MYSQL_PWD=$MYSQL_PASSWORD && { echo DROP DATABASE $MYSQL_DATABASE\;; echo CREATE DATABASE $MYSQL_DATABASE\;; echo USE $MYSQL_DATABASE\;; cat /tmp/restore.sql; } | mysql -u$MYSQL_USER' }
    Invoke-Step 'student uploads restore' { docker compose exec -T student-php sh -c 'find /var/www/uploads -mindepth 1 -delete && tar xzf /tmp/restore-uploads.tgz -C /var/www/uploads' }
    Invoke-Step 'announcement files restore' { docker compose exec -T adviser-node sh -c 'find /var/www/announcement-files -mindepth 1 -delete && tar xzf /tmp/restore-announcements.tgz -C /var/www/announcement-files' }
} finally {
    docker compose exec -T database rm -f /tmp/restore.sql
    docker compose exec -T student-php rm -f /tmp/restore-uploads.tgz
    docker compose exec -T adviser-node rm -f /tmp/restore-announcements.tgz
}
Write-Host "Restored from $Folder"
