#!/usr/bin/env sh
# Starts the Laravel API for local development on http://localhost:8000.
# Usage (from the repository root):  ./scripts/dev-backend.sh
set -eu

backend="$(CDPATH= cd -- "$(dirname -- "$0")/../backend" && pwd)"
cd "$backend"

if [ ! -f .env ]; then
    cp .env.example .env
    echo "Created backend/.env from .env.example. Set your MySQL credentials, then re-run."
fi

if [ ! -f vendor/autoload.php ]; then
    echo "Installing Composer dependencies..."
    composer install --no-interaction
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --ansi
fi

php artisan migrate --force --ansi

echo "Backend API: http://localhost:8000  (start the frontend with scripts/dev-frontend.sh)"
exec php artisan serve --host=localhost --port=8000
