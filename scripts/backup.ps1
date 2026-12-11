# saves the database and both upload folders into .notes/backups/<date-time>/ in the repo
# run while the app is running: powershell -ExecutionPolicy Bypass -File scripts\backup.ps1
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')

function Invoke-Step([string]$what, [scriptblock]$step) {
    & $step | Out-Host
    if ($LASTEXITCODE -ne 0) { throw "Backup stopped: $what failed." }
}

# the dump holds personal data, so git must never be able to commit it
git check-ignore -q .notes
if ($LASTEXITCODE -ne 0) { throw 'Backup stopped: git does not ignore .notes/. Add .notes/ to .git/info/exclude first.' }

$folder = Join-Path '.notes/backups' (Get-Date -Format 'yyyy-MM-dd-HHmmss')
if (Test-Path $folder) { throw "Backup stopped: $folder already exists." }
New-Item -ItemType Directory $folder | Out-Null

try {
    # each file is made inside its container and copied out, so PowerShell never re-encodes it
    Invoke-Step 'database dump' { docker compose exec -T database sh -c 'MYSQL_PWD=$MYSQL_PASSWORD mysqldump -u$MYSQL_USER --single-transaction --no-tablespaces $MYSQL_DATABASE > /tmp/database.sql' }
    Invoke-Step 'database copy' { docker compose cp database:/tmp/database.sql "$folder/database.sql" }
    Invoke-Step 'student uploads' { docker compose exec -T student-php tar czf /tmp/student-uploads.tgz -C /var/www/uploads . }
    Invoke-Step 'student uploads copy' { docker compose cp student-php:/tmp/student-uploads.tgz "$folder/student-uploads.tgz" }
    Invoke-Step 'announcement files' { docker compose exec -T adviser-node tar czf /tmp/announcement-files.tgz -C /var/www/announcement-files . }
    Invoke-Step 'announcement files copy' { docker compose cp adviser-node:/tmp/announcement-files.tgz "$folder/announcement-files.tgz" }
} finally {
    docker compose exec -T database rm -f /tmp/database.sql | Out-Host
    docker compose exec -T student-php rm -f /tmp/student-uploads.tgz | Out-Host
    docker compose exec -T adviser-node rm -f /tmp/announcement-files.tgz | Out-Host
}

Get-ChildItem $folder | Format-Table Name, @{ Name = 'KB'; Expression = { [math]::Round($_.Length / 1KB) } } | Out-Host
Write-Host "Saved in $folder"
# the folder is the script's output, so restore.ps1 can name its safety copy
(Resolve-Path $folder).Path
