# saves the database and both upload folders into .notes/backups/<date-time>/
# run from the repo root while the app is running: powershell -ExecutionPolicy Bypass -File scripts\backup.ps1
$ErrorActionPreference = 'Stop'

function Invoke-Step([string]$what, [scriptblock]$step) {
    & $step
    if ($LASTEXITCODE -ne 0) { throw "Backup stopped: $what failed." }
}

$folder = Join-Path '.notes/backups' (Get-Date -Format 'yyyy-MM-dd-HHmm')
New-Item -ItemType Directory -Force $folder | Out-Null

# each file is made inside its container and copied out, so PowerShell never re-encodes it
Invoke-Step 'database dump' { docker compose exec -T database sh -c 'MYSQL_PWD=$MYSQL_PASSWORD mysqldump -u$MYSQL_USER --single-transaction --no-tablespaces $MYSQL_DATABASE > /tmp/database.sql' }
Invoke-Step 'database copy' { docker compose cp database:/tmp/database.sql "$folder/database.sql" }
Invoke-Step 'student uploads' { docker compose exec -T student-php tar czf /tmp/student-uploads.tgz -C /var/www/uploads . }
Invoke-Step 'student uploads copy' { docker compose cp student-php:/tmp/student-uploads.tgz "$folder/student-uploads.tgz" }
Invoke-Step 'announcement files' { docker compose exec -T adviser-node tar czf /tmp/announcement-files.tgz -C /var/www/announcement-files . }
Invoke-Step 'announcement files copy' { docker compose cp adviser-node:/tmp/announcement-files.tgz "$folder/announcement-files.tgz" }

docker compose exec -T database rm -f /tmp/database.sql
docker compose exec -T student-php rm -f /tmp/student-uploads.tgz
docker compose exec -T adviser-node rm -f /tmp/announcement-files.tgz

Get-ChildItem $folder | Select-Object Name, @{ Name = 'KB'; Expression = { [math]::Round($_.Length / 1KB) } }
Write-Host "Saved in $folder"
