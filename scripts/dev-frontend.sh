#!/usr/bin/env sh
# Starts the Vue SPA for local development on http://localhost:5173.
# Usage (from the repository root):  ./scripts/dev-frontend.sh
set -eu

frontend="$(CDPATH= cd -- "$(dirname -- "$0")/../frontend" && pwd)"
cd "$frontend"

if [ ! -d node_modules ]; then
    echo "Installing npm dependencies..."
    npm ci
fi

echo "Frontend SPA: http://localhost:5173  (expects the API on http://localhost:8000)"
exec npm run dev
