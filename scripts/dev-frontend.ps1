# Starts the Vue SPA for local development on http://localhost:5173.
# Usage (from the repository root):  powershell -ExecutionPolicy Bypass -File scripts/dev-frontend.ps1
$ErrorActionPreference = 'Stop'

$frontend = Join-Path (Split-Path -Parent $PSScriptRoot) 'frontend'
Set-Location $frontend

if (-not (Test-Path 'node_modules')) {
    Write-Host 'Installing npm dependencies...'
    npm ci
}

Write-Host 'Frontend SPA: http://localhost:5173  (expects the API on http://localhost:8000)' -ForegroundColor Cyan
npm run dev
