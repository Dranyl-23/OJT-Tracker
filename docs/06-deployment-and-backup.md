# Deployment, Local Development and Backup Guide

## 1. Topology options

| Environment | Backend | Frontend | Database | Browser origin |
|---|---|---|---|---|
| Local dev | `php artisan serve --host=localhost --port=8000` | `npm run dev` (Vite `:5173`) | MySQL (XAMPP or similar) | `http://localhost:5173` → `http://localhost:8000/api` (CORS + credentials) |
| Local production build preview | `php artisan serve` on `:8000` | `npm run preview` (Vite `:4173`, proxies `/api`) | MySQL | `http://localhost:4173` (same-origin `/api`) |
| Docker Compose (local/demo) | `backend` container (`php-fpm` + internal `nginx :8000`, not published) + `queue` worker | `frontend` nginx container (`:8080`) serving `dist` + proxying `/api` | `mysql:8.4` container + volume | `http://localhost:8080` (same-origin) |
| Public production | php-fpm + nginx (or Laravel Cloud) | Static `dist` served by nginx/CDN with `/api` proxied to backend | Managed MySQL 8 | `https://app.example.com` (same origin strongly recommended) |

Use **`localhost`** for both apps in local dev. Cookies ignore ports, so `localhost:5173` ↔ `localhost:8000` is same-site; mixing `localhost` and `127.0.0.1` breaks the session cookie.

## 2. Prerequisites

- PHP ≥ 8.3 (local: 8.5.13) with `pdo_mysql`, `mbstring`, `dom`, `xml`, `openssl`, `curl` (standard in XAMPP and the official `php:8.4-cli-alpine` image).
- Composer 2.x.
- Node.js 20+ and npm (tested with Node 25 / npm 11; Docker image uses Node 22).
- MySQL 8.x (local: XAMPP MySQL) for running the app; tests run on in-memory SQLite and need no server.
- Docker Desktop/Engine + Compose plugin only if using Docker Compose. The bundled stack was validated with Docker Engine 29.1.3 + Compose 2.40.3 in WSL2 Ubuntu 26.04; Docker Desktop was not available on the authoring Windows host.

## 3. Local development (two processes)

### 3.1 Backend setup

```powershell
cd backend
composer install
Copy-Item .env.example .env        # bash: cp .env.example .env
php artisan key:generate
```

Create the database once (MySQL/XAMPP):

```sql
CREATE DATABASE ojt_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Edit `backend/.env`: `DB_HOST`, `DB_PORT`, `DB_DATABASE=ojt_tracker`, `DB_USERNAME`, `DB_PASSWORD`. Keep `FRONTEND_URL=http://localhost:5173` and `TRUSTED_PROXIES=` empty. Then:

```powershell
php artisan migrate --force
```

`backend/database/seeders/DatabaseSeeder.php` is intentionally empty — no demo users or fake attendance. Register a real account in the UI.

### 3.2 Frontend setup

```powershell
cd frontend
npm ci
```

`frontend/.env.development` is committed with `VITE_API_BASE_URL=http://localhost:8000/api`. Vite loads it automatically in dev mode; `.env.production` (`VITE_API_BASE_URL=/api`) is used by `npm run build`. No secrets belong in either file.

### 3.3 Run

Two terminals, from the repository root:

```powershell
# Terminal 1 — API
powershell -ExecutionPolicy Bypass -File scripts/dev-backend.ps1
# or: cd backend; php artisan serve --host=localhost --port=8000

# Terminal 2 — SPA
powershell -ExecutionPolicy Bypass -File scripts/dev-frontend.ps1
# or: cd frontend; npm run dev
```

POSIX shells: `./scripts/dev-backend.sh` and `./scripts/dev-frontend.sh` (both scripts install missing dependencies, copy `.env`, generate `APP_KEY` and run migrations as needed; the backend script assumes MySQL is running).

Open **http://localhost:5173**. The backend serves `/api/*` only (visiting `http://localhost:8000/` returns `404`, which is expected).

### 3.4 Verify

```powershell
# terminal 1 running backend, terminal 2 running Vite
cd backend; php artisan test        # 174 tests (in-memory SQLite; no MySQL needed)
cd backend; vendor/bin/pint         # style check/fix
cd frontend; npm run build          # production bundle in frontend/dist
cd frontend; npm run preview        # http://localhost:4173 with /api proxied to :8000
```

Health check: `curl http://localhost:8000/api/health` → `{"status":"ok","database":"ok","timestamp":"..."}`.

### 3.5 Environment variables

**Backend (`backend/.env`)**

| Variable | Purpose |
|---|---|
| `APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL` | Core Laravel settings. `APP_DEBUG=false` in production (error details are hidden; JSON errors only). |
| `FRONTEND_URL` | Comma-separated exact SPA origins allowed to send credentialed CORS requests (`api/*`). Local dev: `http://localhost:5173`. Same-origin production: the public origin. |
| `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | MySQL connection. |
| `SESSION_DRIVER=database`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH=/`, `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE`, `SESSION_SAME_SITE` | Cookie/session behaviour; see the matrix in [05-security-review.md](05-security-review.md#session-cookie-matrix). |
| `TRUSTED_PROXIES` | Empty when the API is reached directly; comma-separated proxy IPs/CIDRs (or `*` only when the backend is unreachable except through the proxy) behind nginx/load balancers. Used for client IPs in audit logs and HTTPS detection. |
| `AUTH_REQUIRE_EMAIL_VERIFICATION` | `false` by default (instant signup before mail is configured). Set `true` once `MAIL_MAILER=smtp` is live so new public sign-ups must verify their inbox before accessing `/api/dashboard` and domain routes. |
| `AVATAR_DISK` | Private avatar disk (`local` default → `storage/app/private/avatars`; or `s3` for S3/Cloudflare R2 on ephemeral PaaS hosts when S3 driver + credentials are configured). |
| `CACHE_STORE`, `QUEUE_CONNECTION`, `LOG_CHANNEL`, `LOG_LEVEL`, `MAIL_*` | Framework runtime and outbound email (`log` + `QUEUE_CONNECTION=sync` for local two-terminal dev; Docker Compose defaults `QUEUE_CONNECTION=database` with a dedicated `queue` worker and supports `MAIL_MAILER=smtp` with blank `MAIL_SCHEME`). |
| `TURNSTILE_ENABLED`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, `TURNSTILE_ALLOWED_HOSTNAMES` | Optional Cloudflare Turnstile bot protection on `/api/register`, `/api/forgot-password`, and `/api/reset-password` (server verifies `action` + allowed hostnames). |
| `SENTRY_DSN`, `ERROR_ALERT_EMAIL`, `ERROR_ALERT_WEBHOOK_URL`, `CLIENT_ERROR_REPORTING_ENABLED` | Real-time PHP/Vue error forwarding (supports Sentry.io / GlitchTip DSN envelopes, webhook JSON, and alert email with 15-min deduplication). |
| `REVIEW_MODERATION_EMAIL` | Optional operator email address notified via queue with 1-click signed **Approve & publish** / **Hide review** links whenever an intern submits or edits a review. Falls back to `ERROR_ALERT_EMAIL` if blank; reviews can also be moderated in the **Admin Dashboard (`/admin`)** or via `php artisan ojt:reviews`. |
| `ADMIN_EMAILS` | Optional comma-separated list of operator emails granted **Admin Dashboard (`/admin`)** access (alongside accounts promoted via `php artisan ojt:make-admin <email>`). |
| `BACKUP_DIR`, `BACKUP_RETENTION_DAYS`, `BACKUP_RCLONE_REMOTE` | Compose backup settings used by `scripts/backup.sh` (`./backups`, `14` days retention, and optional `rclone` off-site remote). |
| `BOOST_ENABLED=false` | Optional extra guard in production (Boost is also absent after `composer install --no-dev`). |

**Frontend (build-time)**

| Variable | Local dev (`.env.development`) | Production (`.env.production`) | Split API origin |
|---|---|---|---|
| `VITE_API_BASE_URL` | `http://localhost:8000/api` | `/api` (same origin; nginx proxies `/api`) | `https://api.example.com/api` — also add the SPA origin to `FRONTEND_URL` |

Vite inlines `VITE_*` variables at build time. Changing them requires a dev-server restart or a rebuild; never put secrets in `VITE_*` variables.

## 4. Docker Compose (local/demo full stack)

> **Verification status (2026-12-19):** built and run successfully with Docker Engine 29.1.3 + Compose 2.40.3 in WSL2 Ubuntu 26.04 (Docker Desktop was unavailable on the Windows host). All services reached healthy and **41/41 end-to-end smoke checks** passed through nginx at `http://localhost:8080`. The entrypoint's DB-wait retry was proven with a MySQL-stop/backend-restart drill (backend stayed running and recovered healthy without a restart), and a MySQL dump→restore drill into a scratch database matched 15/16 table counts (only `sessions` drifted as live traffic added rows after the dump). The stack is disposable; test secrets were kept outside the repo and removed afterwards.

Files:

- `docker-compose.yml` — `mysql`, `backend`, `queue`, `scheduler`, and `frontend` services, named `mysql_data` and `backend_storage` volumes (`backend_storage` persists `storage/app/private` profile photos), `json-file` log rotation (`10m × 3` per container), private `ojt` network; only the frontend port is published.
- `backend/Dockerfile` + `backend/docker/*` — multi-stage Composer build (no dev packages), `php:8.4-fpm-alpine` + internal `nginx` (`ojt-start-web` on `:8000`), OPcache (`64M`, `validate_timestamps=0`), GD + EXIF extensions for server-side avatar resizing/re-encoding (`max 768×768` + metadata stripping), `zip` (`libzip`) for self-service ZIP archive downloads (`GET /api/profile/export`), `pdo_mysql`, `pcntl`, `posix`, PHP upload limits (`upload_max_filesize=6M`, `post_max_size=8M`), running request-handling workers and CLI workers unprivileged as `www-data`. `queue` runs `php artisan queue:work` and `scheduler` runs `php artisan schedule:work` (`ojt:send-open-session-reminders` every 5 minutes).
- `frontend/Dockerfile` + `frontend/nginx.conf` — `node:22-alpine` build (`npm ci`, `npm run build`), then `nginx:1.27-alpine` serving `dist` and proxying `/api/` (`client_max_body_size 6m`) to `backend:8000` with security headers.

### 4.1 First run

```powershell
Copy-Item .env.example .env     # bash: cp .env.example .env
# Generate a key and paste it as APP_KEY in the root .env:
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
# Fill DB_PASSWORD and DB_ROOT_PASSWORD in the root .env (strong values).
docker compose up --build -d
docker compose ps
```

Open **http://localhost:8080** (change `APP_PORT` in `.env` to publish a different port). No demo data exists; register an account.

Startup order and behaviour:

1. `mysql` initialises the `ojt_tracker` database/user and becomes healthy via `mysqladmin ping`.
2. `backend` starts once MySQL and Redis are healthy. Its entrypoint requires `APP_KEY`, prepares writable `storage`/`bootstrap/cache` for `www-data`, runs `php artisan package:discover`, waits for MySQL connectivity with a PDO retry loop (`DB_WAIT_ATTEMPTS`, default 60 attempts × 2s) before `php artisan migrate --force`, runs `php artisan optimize` (config/route/view/event caches), then starts `php-fpm` + internal `nginx` on `:8000` (`pm = dynamic`, `max_children = 5`, `start_servers = 1`, `48M` OPcache enabled). Composer is invoked with `--no-dev`, so Laravel Boost/Pint/PHPUnit are absent. `queue` and `scheduler` start once `backend` reports healthy (`ENTRYPOINT_ROLE=queue` skips migrations to avoid races).
3. `frontend` starts once `backend` reports healthy via Laravel's fast internal `/up` liveness probe (so Docker healthchecks avoid firing outbound R2/S3 probes every few seconds, while `GET /api/health` remains the deep DB/R2/Redis check). The SPA build uses `.env.production` (`VITE_API_BASE_URL=/api`) and nginx proxies `/api/` to the backend on the private network.

### 4.2 Operations

```powershell
docker compose logs -f backend       # structured app logs go to stderr (LOG_CHANNEL=stderr)
docker compose logs -f frontend
docker compose exec backend php artisan ojt:make-admin you@example.com  # grant Admin Dashboard (/admin) access (--revoke to remove)
docker compose exec backend php artisan ojt:reviews --status=pending   # review CLI moderation (--approve=ID, --reject=ID, --delete=ID)
docker compose restart backend       # re-runs the entrypoint (migrations are idempotent)
docker compose down                  # stop; keeps mysql_data
docker compose down -v               # DESTRUCTIVE: also deletes the database volume
```

Updating after pulling new code:

```powershell
# 1. Back up MySQL first (section 6)
docker compose up -d --build         # rebuilds images; backend entrypoint runs new migrations
```

### 4.3 HTTPS / public deployment with containers

The bundled compose file listens on plain HTTP and is meant for localhost/demo use. For a public deployment:

1. Put a TLS-terminating reverse proxy (Caddy, Traefik, nginx on the host, or a cloud load balancer) in front of the published frontend port and obtain certificates (e.g. Let's Encrypt). `frontend/nginx.conf` preserves an incoming `X-Forwarded-Proto` header when present and falls back to `$scheme`.
2. In root `.env`: set `APP_URL=https://app.example.com`, `FRONTEND_URL=https://app.example.com`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax` (same-site), and keep `SESSION_ENCRYPT=true`. If the SPA and API are on split subdomains (e.g. `ojt.example.com` + `api-ojt.example.com`), set `SESSION_DOMAIN=.example.com`, `APP_URL=https://api-ojt.example.com`, and `FRONTEND_URL=https://ojt.example.com`.
3. Configure outbound mail (`MAIL_MAILER=smtp`, leave `MAIL_SCHEME=` empty so Laravel picks `smtps` on `465` or STARTTLS on `587`, set `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`) so Forgot Password links work, then set `AUTH_REQUIRE_EMAIL_VERIFICATION=true` when you want public sign-ups to verify their email address.
4. Keep `APP_DEBUG=false`, `APP_ENV=production`, and a persistent `APP_KEY` stored in a secret manager. Losing/changing `APP_KEY` invalidates sessions (and encrypted session payloads).
5. Add HSTS at the TLS edge. Review the CSP in `frontend/nginx.conf` (`manifest-src 'self'; worker-src 'self';` and `no-cache` headers for `/sw.js` and `/manifest.webmanifest` are preconfigured for PWA installs without caching `/api/*`) if you add external assets. Optionally configure Google OAuth (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, with Authorized Redirect URI `{APP_URL}/api/auth/google/callback` in Google Cloud Console) to enable **"Continue with Google"** — public legal pages are built into `{FRONTEND_URL}/privacy-policy` and `{FRONTEND_URL}/terms` for OAuth Consent Screen branding links.
6. For horizontal scaling across multiple nodes, see **Section 8** below (`docker-compose.scale.yml`, Cloudflare R2 `AVATAR_DISK=s3`, Redis, Managed MySQL TLS, and Nginx/Cloudflare load balancing). Single-VPS deployments run PHP-FPM + OPcache + Redis + async mail queues out of the box.
7. Only expose the TLS edge; keep MySQL and the backend on the private network. `TRUSTED_PROXIES=*` in Compose is safe only while the backend is unpublished.

### 4.4 Non-Docker production sketch (php-fpm + nginx)

- Backend: deploy `backend/` to a PHP host with docroot `backend/public`; on the server run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, then `php artisan optimize`. Point php-fpm at `public/index.php`; block public access to `.env`, `storage`, `database`, `tests`, `vendor`. Set production env values in the server environment.
- Frontend: `cd frontend && npm ci && npm run build` with `VITE_API_BASE_URL=/api` (or your API URL). Serve `frontend/dist` with nginx using `try_files $uri /index.html`, `location = /sw.js` (`Cache-Control: no-cache, no-store, must-revalidate`), `location = /manifest.webmanifest` (`Cache-Control: no-cache`), `manifest-src 'self'; worker-src 'self';` in the CSP, and a `location /api/ { proxy_pass ...; }` block modelled on `frontend/nginx.conf` (replace `proxy_pass http://backend:8000;` with your backend upstream/php-fpm bridge).
- Set `TRUSTED_PROXIES` to the IP/CIDR of your nginx/load balancer, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `APP_DEBUG=false`.

## 5. Upgrades, migrations and rollback

- Migrations are additive and run automatically in the Compose entrypoint (and via `php artisan migrate --force` in manual deployments). Always take a database backup before deploying a release that includes migrations.
- Do not edit migrations that have already run in an environment. Add a new migration instead.
- Maintenance mode: `php artisan down --retry=60` before a manual upgrade and `php artisan up` afterwards (Compose users can stop the frontend service instead).
- Rollback: application rollback is safest as "deploy previous image/code and restore the pre-deploy database backup". `php artisan migrate:rollback --step=1` only reverses the latest batch and can destroy data (some `down()` methods drop columns/tables) — do not rely on it for production data recovery.
- If cached config/routes misbehave after changing env vars: `php artisan optimize:clear`, then `php artisan optimize` (the Compose entrypoint runs this on every start; rebuilding/restarting the backend container picks up new env values).
- Keep `APP_KEY` unchanged across deploys.

## 6. Backup and restore (MySQL)

### What to back up

- The MySQL database `ojt_tracker` — all application data lives in these tables (users, student profiles, versioned policies, attendance, breaks, corrections, activity logs, audit logs, sessions, cache/jobs tables).
- Secrets/configuration: the environment file (`backend/.env` or root `.env` for Compose) including `APP_KEY` and DB passwords. Store it in a password manager/secret store, not in the database backup archive.
- Uploaded profile photos live privately under `backend/storage/app/private/avatars` (in Compose, persisted on the `backend_storage` volume; back up this directory alongside MySQL). No public/symlinked `storage/app/public` directory is exposed.
- Source code is in version control; `vendor/` and `node_modules/` are reproducible and not backed up.

### Local/XAMPP MySQL dump (Windows)

```powershell
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
C:\xampp\mysql\bin\mysqldump.exe -h 127.0.0.1 -P 3306 -u root --single-transaction --routines --triggers --default-character-set=utf8mb4 --result-file="ojt-tracker-$stamp.sql" ojt_tracker
```

`--result-file` avoids PowerShell redirection encoding issues (PowerShell 5 `>` writes UTF-16). On Linux/macOS with a password:

```bash
mysqldump -u ojt -p --single-transaction --routines --triggers --default-character-set=utf8mb4 ojt_tracker > ojt-tracker-$(date +%Y%m%d-%H%M%S).sql
```

### Docker Compose MySQL dump

POSIX shell (Linux, macOS, WSL or Git Bash on Windows; raw bytes preserved):

```bash
docker compose exec -T mysql sh -c 'exec mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers --default-character-set=utf8mb4 ojt_tracker' > ojt-tracker-$(date +%Y%m%d-%H%M%S).sql
```

Windows without a POSIX shell — dump to a file inside the container, copy it out, then remove the temporary file. PowerShell (the backtick escapes `$` so the container shell expands the variable, not PowerShell):

```powershell
docker compose exec -T mysql sh -c "exec mysqldump -uroot -p`$MYSQL_ROOT_PASSWORD --single-transaction --routines --triggers --default-character-set=utf8mb4 --result-file=/tmp/ojt-backup.sql ojt_tracker"
docker compose cp mysql:/tmp/ojt-backup.sql .\ojt-tracker-backup.sql
docker compose exec -T mysql rm -f /tmp/ojt-backup.sql
```

In `cmd.exe`, run the same commands without the backtick (cmd does not expand `$`). Choose DB passwords containing only letters, digits, `-`, `_` so shell/Compose interpolation cannot mangle them (in Compose `.env`, `$` starts interpolation — escape it as `$$` or avoid it).

### Restore

Stop writes first (stop the frontend/backend services or put the app in maintenance mode), then restore into an existing empty `ojt_tracker` database (or recreate it):

```sql
CREATE DATABASE IF NOT EXISTS ojt_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Local MySQL (Windows):

```powershell
C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -P 3306 -u root ojt_tracker < backup.sql
```

If PowerShell rejects `<` redirection, run it from `cmd.exe` or use `Get-Content backup.sql -Raw | & C:\xampp\mysql\bin\mysql.exe ...` (the file is UTF-8; avoid re-encoding). Linux/macOS: `mysql -u ojt -p ojt_tracker < backup.sql`.

Compose (POSIX):

```bash
docker compose stop frontend backend
docker compose exec -T mysql sh -c 'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" ojt_tracker' < backup.sql
docker compose start backend frontend     # entrypoint runs migrate --force safely
```

Compose on Windows (no POSIX shell):

```powershell
docker compose stop frontend backend
docker compose cp .\ojt-tracker-backup.sql mysql:/tmp/restore.sql
docker compose exec -T mysql sh -c "exec mysql -uroot -p`$MYSQL_ROOT_PASSWORD ojt_tracker < /tmp/restore.sql"
docker compose exec -T mysql rm -f /tmp/restore.sql
docker compose start backend frontend
```

(In `cmd.exe` omit the backtick before `$MYSQL_ROOT_PASSWORD`.)

Verify after restore: log in, check Dashboard totals, History, Reports export, and `GET /api/audit-logs`. Spot-check row counts (`users`, `attendance_records`, `ojt_policies`, `audit_logs`) against the source.

**Restore drill evidence (2026-12-19, Compose):** the POSIX dump command above produced a 66 KB / 553-line dump ending in `-- Dump completed`. It was restored with the `mysql` client into a scratch `ojt_restore_drill` database. Exact `COUNT(*)` matched for 15 of 16 tables — all application tables matched (`users=1`, `ojt_policies=2`, `attendance_records=1`, `attendance_corrections=1`, `audit_logs=15`, `migrations=11`, and the empty tables); only `sessions` differed (47 in the dump vs 55 live) because new sessions were created after the dump. The scratch database was dropped afterwards.

### Automated backup & restore scripts (`scripts/backup.sh`, `scripts/restore.sh`)

For Linux / VPS Docker Compose hosts, run the bundled scripts from the repository root:

```bash
# Take a verified snapshot (MySQL gzip + backend_storage tar.gz + SHA256SUMS + retention pruning)
./scripts/backup.sh

# Verify archive checksums & readability without touching the DB
./scripts/restore.sh backups/20261220-020000 --verify-only

# Non-destructive restore drill into a scratch database
./scripts/restore.sh backups/20261220-020000 --target-db ojt_restore_drill

# Full live restore (stops frontend/queue/backend, restores DB + avatars, starts stack)
./scripts/restore.sh backups/20261220-020000 --yes
```

Configure `BACKUP_DIR`, `BACKUP_RETENTION_DAYS` (default `14`), and optionally `BACKUP_RCLONE_REMOTE` (e.g. an encrypted `rclone` remote targeting Cloudflare R2, Azure Blob, or Backblaze B2) in the root `.env`. Example nightly cron job (`0 2 * * *` at 02:00 UTC / 10:00 Asia/Manila):

```cron
0 2 * * * /home/azureuser/OJT-Tracker/scripts/backup.sh --project-dir /home/azureuser/OJT-Tracker >> /home/azureuser/ojt-backup.log 2>&1
```

Still back up `.env` (especially `APP_KEY` and DB passwords) separately in a password manager/secret store — backups intentionally omit secrets.

### Recommended routine

- Keep the automated daily dump enabled outside the web root with off-VPS sync (`BACKUP_RCLONE_REMOTE`).
- Run `./scripts/restore.sh <latest-snapshot> --target-db ojt_restore_drill` periodically and drop the scratch DB afterwards. A backup that has never been restored is unverified (a first Compose drill was completed on 2026-12-19; see above).
- Do not store backups in `backend/public` or any web-served directory (backups default to gitignored `./backups`).
- If the app grows to require point-in-time recovery, enable MySQL binary logs and ship them; not configured here.

## 7. Monitoring and health

- `GET /api/health` checks MySQL connectivity, private avatar storage (`local` or `s3`), and Redis (`ok` when active, `skipped` when unused) (`200 ok` / `503 error`). Wire Cloudflare Health Checks or UptimeRobot to `https://dutytracker.chainbudget.cc/api/health`.
- Error monitoring: set `SENTRY_DSN` (Sentry Free / GlitchTip), `ERROR_ALERT_EMAIL`, and/or `ERROR_ALERT_WEBHOOK_URL` in `.env` for deduplicated PHP/Vue error alerts (no heavy monitoring container needed on the 836 MiB VM).
- Laravel also registers `/up` (framework health route) on the backend, useful for php-fpm probes; it is not proxied by the bundled nginx.
- Compose logs: `LOG_CHANNEL=stderr`; non-Docker production logs go to `backend/storage/logs/laravel.log` unless `LOG_CHANNEL` is changed. Watch for 5xx responses, 419/429 spikes (expired CSRF / rate limits) and disk usage for the logs.
- CI: `.github/workflows/tests.yml` runs the backend suite on PHP 8.3/8.4/8.5 and the frontend production build on Node 22.

## 8. Horizontal scaling: Cloudflare R2, Redis, Managed MySQL, and Load Balancing

### 8.1 Offload avatars to Cloudflare R2 (`AVATAR_DISK=s3`)

1. Create a private Cloudflare R2 bucket (for example `ojt-tracker-avatars`) and generate an R2 API Token with **Object Read & Write** permissions scoped to that bucket.
2. Add the credentials to root `.env` (keep `AVATAR_DISK=local` during initial upload if migrating existing files):

```env
AVATAR_DISK=local
AWS_ACCESS_KEY_ID=<r2-access-key-id>
AWS_SECRET_ACCESS_KEY=<r2-secret-access-key>
AWS_DEFAULT_REGION=auto
AWS_BUCKET=ojt-tracker-avatars
AWS_ENDPOINT=https://<ACCOUNT_ID>.r2.cloudflarestorage.com
AWS_USE_PATH_STYLE_ENDPOINT=false
```

3. Test credentials and copy existing local photos cleanly to R2:

```bash
docker compose up -d --build --wait backend queue scheduler
docker compose exec backend php artisan ojt:sync-avatars --from=local --to=s3 --dry-run
docker compose exec backend php artisan ojt:sync-avatars --from=local --to=s3
```

4. Set `AVATAR_DISK=s3` in `.env`, apply with `docker compose up -d --wait`, verify `/api/health` returns `"storage":"ok"`, and test viewing/uploading an avatar on **Profile**. Keep the R2 bucket private — `/api/profile/avatar` streams objects privately after checking auth.

### 8.2 Sessions, cache, and queues on Redis

Compose includes a lightweight `redis:7-alpine` service (`64 MB` cap, `noeviction`, AOF persistence) and compiles `phpredis` into the backend image (`predis/predis` is also bundled for environments without `ext-redis`):

```env
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=
```

To point to an external Managed Redis (e.g., Upstash or Azure Cache for Redis) instead of the local container, set `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, and `REDIS_SCHEME=tls` (or `REDIS_URL=rediss://...`).

### 8.3 Managed MySQL 8 (e.g., Azure Database for MySQL Flexible Server)

1. Provision a MySQL 8 Flexible Server and create database `ojt_tracker` (`utf8mb4` / `utf8mb4_unicode_ci`).
2. Take a snapshot on the current host with `./scripts/backup.sh`, pause writes (`docker compose stop frontend backend queue scheduler`), import `mysql.sql.gz` into the Managed MySQL host, and verify row counts.
3. Update `.env`:

```env
DB_HOST=<server>.mysql.database.azure.com
DB_PORT=3306
DB_DATABASE=ojt_tracker
DB_USERNAME=<user>
DB_PASSWORD=<password>
MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt
```

4. Deploy without the local `mysql`/`redis` containers using `docker-compose.scale.yml` (once both DB and Redis are externalized; only one `scheduler` replica should run across the fleet). `./scripts/backup.sh` and `./scripts/restore.sh` automatically detect external `DB_HOST` and use TLS (`--no-tablespaces --set-gtid-purged=OFF`).

### 8.4 Container-level and multi-VM load balancing

- **Container pool (single host):** `frontend/nginx.conf.template` configures `resolver 127.0.0.11 valid=10s ipv6=off` and retries `backend` replicas automatically on connection/502/503/504 errors (`proxy_next_upstream`):

  ```bash
  # Requires AVATAR_DISK=s3 and shared Redis/MySQL so replicas are stateless
  docker compose up -d --scale backend=2 --wait
  ```

- **External-DB + Multi-replica + Cloudflare Tunnel HA:** run `docker-compose.scale.yml` on each app VM (`--profile tunnel` starts an outbound `cloudflared` replica connecting to your Cloudflare Tunnel via `CLOUDFLARE_TUNNEL_TOKEN`), or place multiple VMs behind **Cloudflare Load Balancing** targeting `/api/health`.

## 9. Production go-live checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, fresh persistent `APP_KEY` stored in a secret manager.
- [ ] Strong unique MySQL credentials; database not reachable from the internet.
- [ ] HTTPS with valid certificates and HSTS; HTTP redirects to HTTPS.
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `SESSION_SAME_SITE=lax` (or `none` only with HTTPS for cross-site deploys), correct `SESSION_DOMAIN`.
- [ ] `FRONTEND_URL` lists only the real SPA origin(s); no trailing slashes.
- [ ] `TRUSTED_PROXIES` set to the actual proxy addresses (not `*`) unless the backend network is private.
- [ ] Frontend built with the intended `VITE_API_BASE_URL`; `dist` served with SPA fallback and `/api` proxied (or API on its own origin added to `FRONTEND_URL`).
- [ ] `php artisan optimize` succeeds; `/api/health` returns 200; smoke-test register → time in/out → dashboard → report → logout.
- [ ] Automated backups scheduled and one restore drill completed; `APP_KEY` and env secrets stored separately.
- [ ] Default `DatabaseSeeder` left empty; no test accounts in production.
- [ ] Confirm CSRF/cookie flow through the real public URL (login, logout, correction request) in a browser.
