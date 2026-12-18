# Starts the Laravel API for local development on http://localhost:8000.
# Usage (from the repository root):  powershell -ExecutionPolicy Bypass -File scripts/dev-backend.ps1
$ErrorActionPreference = 'Stop'

$backend = Join-Path (Split-Path -Parent $PSScriptRoot) 'backend'
Set-Location $backend

if (-not (Test-Path '.env')) {
    Copy-Item '.env.example' '.env'
    Write-Host 'Created backend/.env from .env.example. Set your MySQL credentials, then re-run.' -ForegroundColor Yellow
}

if (-not (Test-Path 'vendor\autoload.php')) {
    Write-Host 'Installing Composer dependencies...'
    composer install --no-interaction
}

if (-not (Select-String -Path '.env' -Pattern '^APP_KEY=base64:' -Quiet)) {
    php artisan key:generate --ansi
}

php artisan migrate --force --ansi

Write-Host 'Backend API: http://localhost:8000  (start the frontend with scripts/dev-frontend.ps1)' -ForegroundColor Cyan
php artisan serve --host=localhost --port=8000
