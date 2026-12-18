# Builds urrs-<version>.zip: the app with its production dependencies and built front end,
# without .env, tests, node_modules, logs, backups or any data. Run from the project folder:
#   powershell -ExecutionPolicy Bypass -File deploy\package.ps1
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root
$version = [regex]::Match((Get-Content config/urrs.php -Raw), "'version' => env\('URRS_VERSION', '([^']+)").Groups[1].Value
$out = Join-Path $root "deploy\urrs-$version.zip"
$stage = Join-Path ([IO.Path]::GetTempPath()) "urrs-release-$version"

npm run build
if ($LASTEXITCODE) { throw 'npm run build failed' }

if (Test-Path $stage) { Remove-Item $stage -Recurse -Force }
New-Item -ItemType Directory $stage | Out-Null

# Copy the app, leaving out what must not ship.
$skipDirs = @('node_modules', 'vendor', 'tests', '.git', '.idea', '.vscode', 'deploy')
robocopy $root $stage /E /XD $skipDirs /XF .env '.env.*' '*.log' '*.sql' '*.zip' '.phpunit.result.cache' /NFL /NDL /NJH /NJS | Out-Null
Copy-Item (Join-Path $root 'deploy\env.production.example') (Join-Path $stage '.env.production.example')
# The baseline migration loads its schema from database\schema\*.sql, which the *.sql rule above skipped.
Copy-Item (Join-Path $root 'database\schema\*.sql') (Join-Path $stage 'database\schema') -Force

# storage: keep the folders, drop what is in them (sessions, logs, backups, uploads).
foreach ($d in 'storage\logs', 'storage\framework\sessions', 'storage\framework\cache', 'storage\framework\views', 'storage\app\private', 'storage\app\public') {
    $p = Join-Path $stage $d
    if (Test-Path $p) { Get-ChildItem $p -Force | Where-Object Name -ne '.gitignore' | Remove-Item -Recurse -Force }
}
Get-ChildItem (Join-Path $stage 'bootstrap\cache') -Exclude '.gitignore' -Force | Remove-Item -Force

# Production dependencies only, installed into the copy.
Push-Location $stage
composer install --no-dev --optimize-autoloader --no-interaction
if ($LASTEXITCODE) { throw 'composer install failed' }
Pop-Location

if (Test-Path $out) { Remove-Item $out -Force }
tar -a -cf $out -C $stage .
if ($LASTEXITCODE) { throw "zip failed" }
Remove-Item $stage -Recurse -Force
"Built $out ({0:N1} MB)" -f ((Get-Item $out).Length / 1MB)
