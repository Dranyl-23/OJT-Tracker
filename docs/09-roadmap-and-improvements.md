# Future Improvements & Implementation Tracker

Last updated: **2026-12-20**

This document tracks the six engineering, product, security, and scalability tracks identified for **OJT Duty Hours Tracker** as it scales from a single-VPS public deployment toward higher traffic and institutional OJT use.

Status legend:
- `[x]` **Done** — implemented in code/configuration and covered by repository checks (note VPS deploy steps where container rebuilds apply at pull).
- `[~]` **Partial** — core implementation is checked in, while sub-scope items or host/operator setup remain.
- `[ ]` **Planned** — not yet implemented.

---

## Summary Matrix

| Track | Done (`[x]`) | Partial (`[~]`) | Planned (`[ ]`) | Focus |
|---|---|---|---|---|
| 1. Automated Backups & Server Hygiene | 1 | 2 | 0 | Backup/restore scripts, off-site sync, secret separation, log rotation |
| 2. Backend Optimization | 2 | 1 | 1 | PHP-FPM + OPcache, async queues, avatar compression/EXIF strip, dashboard summary caching |
| 3. Scalability & Load Balancing | 0 | 0 | 3 | RAM vertical scale, external storage/Redis/MySQL, nginx & Cloudflare load balancing |
| 4. Product & Domain Features | 0 | 0 | 4 | Supervisor portal, custom PH DTR PDFs, reminders/holidays/terms, OAuth + 2FA |
| 5. UI/UX Enhancements | 0 | 0 | 3 | PWA, interactive analytics charts, saved filters & self-service account/data export |
| 6. Security & Observability | 0 | 0 | 3 | Cloudflare Turnstile, external uptime + error tracking, strict CSP |

---

## 1. Automated Backups & Server Hygiene *(Highest Priority)*

- `[~]` **Automated nightly off-site backups**
  - **Done in repo:**
    - `scripts/backup.sh` creates atomic compressed snapshots (`mysql.sql.gz` via `mysqldump --single-transaction --routines --triggers --quick --default-character-set=utf8mb4` verifying `-- Dump completed` + `backend-storage.tar.gz` of `storage/app/private` avatars), writes `MANIFEST.txt` + `SHA256SUMS`, enforces `700`/`600` permissions, prunes snapshots older than `BACKUP_RETENTION_DAYS` (default `14`), and runs `rclone sync` when `BACKUP_RCLONE_REMOTE` is configured.
    - `scripts/restore.sh` supports `--verify-only`, non-destructive scratch drills (`--target-db ojt_restore_drill`), and full restoration (`--yes`).
    - `.env.example` documents `BACKUP_DIR`, `BACKUP_RETENTION_DAYS`, and `BACKUP_RCLONE_REMOTE`; `/backups/` is gitignored; `docs/06-deployment-and-backup.md` documents usage.
  - **Remaining on host (`server-vps`):**
    - Schedule nightly execution via `crontab` or systemd timer on `server-vps`.
    - Configure an `rclone` remote (and optional `rclone crypt` wrapper / bucket encryption) for off-VPS object storage (e.g., Cloudflare R2, Backblaze B2, or Azure Blob) with a 7-day / 4-week retention policy.
- `[~]` **Keep `.env` / `APP_KEY` backed up separately**
  - **Done in repo:** `.env` files remain excluded in `.gitignore`; `scripts/backup.sh` intentionally excludes `.env` from database/storage archives and adds an explicit secret-manager reminder to `MANIFEST.txt`.
  - **Remaining operator habit:** Store production `APP_KEY`, DB credentials, and SMTP keys in a password manager or secret vault before rotating or migrating hosts.
- `[x]` **Docker log rotation**
  - **Done:** `docker-compose.yml` configures `x-logging` (`driver: json-file`, `max-size: "10m"`, `max-file: "3"`) on all services (`mysql`, `backend`, `queue`, `frontend`), capping container logs to at most `30 MB` per service.

---

## 2. Backend Optimization

- `[x]` **Switch `artisan serve` → PHP-FPM + OPcache**
  - **Done:** `backend/Dockerfile` now builds on `php:8.4-fpm-alpine` with an internal `nginx` server (`backend/docker/nginx.conf` listening on `:8000`) and signal-forwarding supervisor (`backend/docker/start-web.sh`). `backend/docker/php-fpm.conf` uses `pm = dynamic` (`max_children = 6`, `start_servers = 2`, `min_spare_servers = 1`, `max_spare_servers = 3`, `max_requests = 500`), and `backend/docker/php.ini` enables OPcache (`64M`, `validate_timestamps = 0`). Verified via `docker compose config -q`; activates on `server-vps` upon `docker compose up -d --build`.
- `[~]` **Move email & PDF exports to a queue worker**
  - **Done (Auth Emails):** `docker-compose.yml` and `.env.example` default to `QUEUE_CONNECTION=database` alongside a dedicated `queue` worker service (`php artisan queue:work database --sleep=3 --tries=3 --backoff=10 --max-time=3600`, `ENTRYPOINT_ROLE=queue` in `backend/docker/entrypoint.sh` to skip migration races). `App\Notifications\QueuedVerifyEmail` and `App\Notifications\QueuedResetPassword` (`ShouldQueue`, `$afterCommit = true`) are dispatched by `User` and verified by `AuthTest::test_auth_notifications_queue_onto_database_driver_and_deliver_via_worker`. (`backend/.env.example` stays `sync` for two-terminal local dev.)
  - **Remaining (PDF Exports):** `ReportController::export()` currently generates and streams DomPDF downloads synchronously inside the HTTP request. Moving heavy PDF generation to a queued job + ready-download flow remains future work.
- `[x]` **Server-side avatar compression & resizing**
  - **Done:** `App\Services\AvatarImageService` (wired into `ProfileController::updateAvatar()`) reads EXIF orientation on JPEGs before re-encoding, clamps oversized dimensions down to `768×768` px while preserving aspect ratio and PNG/WebP transparency, and re-encodes via GD (`jpeg`/`png`/`webp`) to strip EXIF/GPS metadata and extraneous chunks. `gd` and `exif` extensions are enabled in `backend/Dockerfile` and `.github/workflows/tests.yml` (with clean pass-through fallback on dev machines without `ext-gd`). `ProfileController::showAvatar()` also sets `Cache-Control: private, max-age=604800, immutable` on `?v=`-busted requests (`private, no-cache` without `?v=`). Covered by `AvatarImageServiceTest` and `AuthTest`.
- `[ ]` **Cache aggregated progress summaries**
  - `OjtProgressService::summary()` runs an indexed `SUM(...)` aggregate on `attendance_records` `(user_id, status)` per dashboard load. Future enhancement: cache per-user rendered totals cleanly and invalidate on Time In/Out, break start/end, correction apply/reject, and policy updates (while keeping date-dependent `estimate` calculations live across timezones/midnights).

---

## 3. Scalability & Load Balancing

- `[ ]` **Vertical scale RAM first**
  - When concurrent traffic across `Library-Management` and `OJT-Tracker` strains `server-vps` (`836 MiB` physical RAM / `4.0 GiB` swap), upgrade the VM tier (`2–4 GB` RAM) before adding distributed infrastructure.
- `[ ]` **Externalize stateful storage before scaling out**
  - **Avatars → Object Storage:** `AVATAR_DISK` is already abstracted in `config/filesystems.php`, `ProfileController`, and `docker-compose.yml`; still needed: install `league/flysystem-aws-s3-v3` and configure S3/Cloudflare R2/Azure Blob (`AVATAR_DISK=s3`).
  - **Sessions & Cache → Redis:** Provision Redis and switch `SESSION_DRIVER=redis`, `CACHE_STORE=redis`, and optionally `QUEUE_CONNECTION=redis` to offload MySQL session churn and share sessions across nodes.
  - **Managed MySQL:** Migrate the bundled `mysql:8.4` container to managed MySQL 8 (e.g., Azure Database for MySQL) with automated point-in-time recovery.
- `[ ]` **Load Balancing**
  - **Container-level:** Add a multi-upstream pool in `frontend/nginx.conf` across stateless `backend` replicas.
  - **Multi-VM / Edge-level:** Run multiple `cloudflared` tunnel replicas or Cloudflare Load Balancing across app VMs once DB, Redis, and S3/R2 storage are externalized.

---

## 4. Product & Domain Features (Public Interns & Schools)

- `[ ]` **Supervisor / Coordinator Verification Portal**
  - Expand `users.role` (already defaults to `'student'`), `attendance_records.verification_status`, and `attendance_corrections.reviewed_by` into supervisor/adviser accounts or scoped review links so coordinators can verify DTR logs, sign off corrections, and inspect cohort progress.
- `[ ]` **Customizable DTR & Narrative PDF Templates**
  - Add Philippine university/company-friendly DTR formats in `ReportController::export()`: 15-day cutoffs, AM/PM columns, supervisor sign-off blocks, and weekly narrative journal exports from `ActivityLog`.
- `[ ]` **Open-Session Reminders, Holidays & Term Archiving**
  - Add scheduled reminder emails for interns still clocked in past `shift_end`, holiday/suspended-workday overrides on `CalendarPage.vue`, and multi-term archiving (e.g., Practicum 1 vs. Practicum 2).
- `[ ]` **Google Sign-In (OAuth) & Optional 2FA**
  - Add Google OAuth via Laravel Socialite for quick onboarding and optional TOTP two-factor authentication on `ProfilePage.vue`.

---

## 5. UI/UX Enhancements

- `[ ]` **PWA (Installable Mobile App)**
  - Add a web app manifest, icons, and service worker shell caching so students can install OJT Tracker to mobile home screens while keeping authoritative server timestamps.
- `[ ]` **Interactive Analytics Charts**
  - Add weekly rendered-vs-target visualizations, regular/overtime splits, and punctuality trends on `DashboardPage.vue` and `ReportsPage.vue`.
- `[ ]` **Bulk / Quick Filtering, Skeleton States & Self-Service Data Export / Account Deletion**
  - Add saved date presets/search in `HistoryPage.vue` and `ActivitiesPage.vue`, skeleton loaders, full self-service archive download, and account deletion on `ProfilePage.vue`.

---

## 6. Security & Observability

- `[ ]` **Bot Protection on Public Auth Forms**
  - Add **Cloudflare Turnstile** verification to `/api/register`, `/api/forgot-password`, and `/api/reset-password` (complementing existing Laravel `throttle:6,1` limits) to protect Resend SMTP quota.
- `[ ]` **Uptime & Error Monitoring**
  - Configure Cloudflare Health Checks or UptimeRobot against `https://dutytracker.chainbudget.cc/api/health` (`status: ok`, DB check) and wire Sentry or GlitchTip for PHP/Vue exception alerting.
- `[ ]` **Strict CSP Without `'unsafe-inline'`**
  - Replace inline theme bootstrap script and inline style dependencies so `frontend/nginx.conf` can enforce nonce/hash-based `Content-Security-Policy` without `'unsafe-inline'`.

---

## Milestone Log

| Date | Changes Completed | Verification Evidence |
|---|---|---|
| 2026-12-20 | Completed **#1 Docker log rotation** + backup/restore automation scripts (`scripts/backup.sh`, `scripts/restore.sh`), **#2 PHP-FPM + internal Nginx + OPcache** (`backend/Dockerfile`), **#2 async database mail queue** (`queue` container + `QueuedVerifyEmail` / `QueuedResetPassword`), and **#2 server-side avatar resizing/EXIF stripping** (`AvatarImageService` + GD/EXIF + immutable `?v=` caching). | `174` PHPUnit tests / `1,832` assertions passing; `pint --test` clean; `php artisan optimize` clean; `docker compose config -q` & `bash -n` passing. See [08-test-report.md](08-test-report.md). |
