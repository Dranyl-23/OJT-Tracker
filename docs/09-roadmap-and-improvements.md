# Future Improvements & Implementation Tracker

Last updated: **2026-12-29**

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
| 2. Backend Optimization | 3 | 1 | 0 | PHP-FPM + OPcache, async queues, avatar compression/EXIF strip, **dashboard summary caching** |
| 3. Scalability & Load Balancing | 0 | 2 | 1 | RAM vertical scale, external storage/Redis/MySQL, nginx & Cloudflare load balancing |
| 4. Product & Domain Features | 5 | 0 | 1 | Supervisor portal, **custom PH DTR & narrative PDFs**, **reminders/holidays/terms**, **Google OAuth + 2FA**, **verified user reviews**, **quick Time Out activity log** |
| 5. UI/UX Enhancements | 4 | 0 | 0 | **PWA**, **interactive analytics charts**, **saved filters & self-service account/data export**, **guided first-time onboarding wizard** |
| 6. Security & Observability | 1 | 2 | 0 | **Cloudflare Turnstile**, **uptime + error monitoring**, **strict CSP without `'unsafe-inline'`** |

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
  - **Done:** `backend/Dockerfile` now builds on `php:8.4-fpm-alpine` with an internal `nginx` server (`backend/docker/nginx.conf` listening on `:8000`) and signal-forwarding supervisor (`backend/docker/start-web.sh`). `backend/docker/php-fpm.conf` uses `pm = dynamic` (`max_children = 5`, `start_servers = 1`, `min_spare_servers = 1`, `max_spare_servers = 2`, `max_requests = 500`), `backend/docker/php.ini` enables OPcache (`48M`, `validate_timestamps = 0`), and `docker-compose.yml` uses `start_interval: 5s` with relaxed `30s`/`45s` steady-state healthchecks (probing `/up` on `backend` to avoid recurring external R2 calls) plus low-RAM MySQL 8.4 flags (`--performance-schema=OFF`, `--mysqlx=0`, `--innodb-buffer-pool-size=${MYSQL_BUFFER_POOL_SIZE:-64M}`, `--max-connections=${MYSQL_MAX_CONNECTIONS:-50}`). Verified via `docker compose config -q`.
- `[~]` **Move email & PDF exports to a queue worker**
  - **Done (Auth Emails):** `docker-compose.yml` and `.env.example` default to `QUEUE_CONNECTION=database` alongside a dedicated `queue` worker service (`php artisan queue:work database --sleep=3 --tries=3 --backoff=10 --max-time=3600`, `ENTRYPOINT_ROLE=queue` in `backend/docker/entrypoint.sh` to skip migration races). `App\Notifications\QueuedVerifyEmail` and `App\Notifications\QueuedResetPassword` (`ShouldQueue`, `$afterCommit = true`) are dispatched by `User` and verified by `AuthTest::test_auth_notifications_queue_onto_database_driver_and_deliver_via_worker`. (`backend/.env.example` stays `sync` for two-terminal local dev.)
  - **Remaining (PDF Exports):** `ReportController::export()` currently generates and streams DomPDF downloads synchronously inside the HTTP request. Moving heavy PDF generation to a queued job + ready-download flow remains future work.
- `[x]` **Server-side avatar compression & resizing**
  - **Done:** `App\Services\AvatarImageService` (wired into `ProfileController::updateAvatar()`) reads EXIF orientation on JPEGs before re-encoding, clamps oversized dimensions down to `768×768` px while preserving aspect ratio and PNG/WebP transparency, and re-encodes via GD (`jpeg`/`png`/`webp`) to strip EXIF/GPS metadata and extraneous chunks. `gd` and `exif` extensions are enabled in `backend/Dockerfile` and `.github/workflows/tests.yml` (with clean pass-through fallback on dev machines without `ext-gd`). `ProfileController::showAvatar()` also sets `Cache-Control: private, max-age=604800, immutable` on `?v=`-busted requests (`private, no-cache` without `?v=`). Covered by `AvatarImageServiceTest` and `AuthTest`.
- `[x]` **Cache aggregated progress summaries**
  - **Done:** Added `App\Services\ProgressCacheService` (6 h TTL with graceful fallback to SQL if cache reads/writes fail) wired into `OjtProgressService::summary()`, caching per-user/term `attendance_records` completed aggregates and `calendar_overrides` maps while computing `required/remaining/excess`, timezone filtering, and `estimate()` live across midnights. Invalidated strictly post-commit in `AttendanceService` (Time In/Out, break start/end), `AttendanceCorrectionService` (apply/reject), `OjtPolicyService` (save/initial), `OjtTermService` (create/activate/archive/reopen), `CalendarOverrideController` (upsert/destroy), and `AccountDataService` (account deletion). Covered by `ProgressCachingTest`.

---

## 3. Scalability & Load Balancing

- `[ ]` **Vertical scale RAM first**
  - When concurrent traffic across `Library-Management` and `OJT-Tracker` strains `server-vps` (`836 MiB` physical RAM / `4.0 GiB` swap), upgrade the VM tier (`2–4 GB` RAM) before adding distributed infrastructure.
- `[~]` **Externalize stateful storage before scaling out**
  - **Done in repo (Avatars → Object Storage):** Installed `league/flysystem-aws-s3-v3`, wired `AWS_*` (R2/S3) variables across `docker-compose.yml` and `.env.example`, defaulted `AWS_DEFAULT_REGION=auto`, added S3-compatible `ojt:sync-avatars` migration command (`SyncAvatarsCommand`) with tests (`ScaleAndExternalStorageTest`), and verified private `/api/profile/avatar` streaming + ZIP exports via `Storage::fake('s3')`. *Remaining operator step:* create R2/S3 bucket & access keys, copy avatars via `ojt:sync-avatars`, and switch `AVATAR_DISK=s3`.
  - **Done in repo (Sessions, Cache & Queue → Redis):** Installed `predis/predis` + compiled `phpredis` in `backend/Dockerfile`, added `REDIS_SCHEME` TLS support, added a memory-capped `redis:7-alpine` service + Redis-capable `queue:work` command to `docker-compose.yml`, updated `/api/health` to verify active Redis connections (`503` on failure, `skipped` when unused), and documented managed Redis cutover. *Remaining operator step:* rebuild Compose on `server-vps` (or point `.env` to external Managed Redis).
  - **Done in repo (Managed MySQL readiness):** Added `ca-certificates` to `backend/Dockerfile`, TLS `MYSQL_ATTR_SSL_CA` support in `backend/docker/entrypoint.sh` and `.env.example`, external-DB support in `scripts/backup.sh` and `scripts/restore.sh`, and `docker-compose.scale.yml` to disable bundled `mysql`/`redis` containers cleanly. *Remaining operator step:* provision Managed MySQL 8 (e.g. Azure Database for MySQL) and migrate the database dump when moving off single-node Compose.
- `[~]` **Load Balancing**
  - **Done (Container-level):** Updated `frontend/Dockerfile` and `frontend/nginx.conf.template` with dynamic Docker DNS resolution (`resolver 127.0.0.11 valid=10s`) and `proxy_next_upstream` failover across stateless `--scale backend=N` replicas, plus added `docker-compose.scale.yml`.
  - **Ready in docs/Compose (Multi-VM / Edge-level):** Documented multi-VM `cloudflared` tunnel replicas (`--profile tunnel` in `docker-compose.scale.yml`) and Cloudflare Load Balancing health-check integration in `docs/06-deployment-and-backup.md`. *Remaining operator step:* provision additional VM(s) and Cloudflare Load Balancer when scaling beyond a single node.

---

## 4. Product & Domain Features (Public Interns & Schools)

- `[ ]` **Supervisor / Coordinator Verification Portal**
  - Expand `users.role` (already defaults to `'student'`), `attendance_records.verification_status`, and `attendance_corrections.reviewed_by` into supervisor/adviser accounts or scoped review links so coordinators can verify DTR logs, sign off corrections, and inspect cohort progress.
- `[x]` **Customizable DTR & Narrative PDF Templates**
  - **Done:** Extended `AttendanceReportService::documentPacket()` and `ReportController::export()` with `template=standard | ph_dtr | narrative | combined` (stored in `reports.exported` audit logs), added A4 portrait Blade PDF templates (`ph_dtr_pdf`, `narrative_pdf`, `combined_pdf` + shared header/signature partials) with AM/PM columns derived honestly from multi-session days or recorded manual breaks (preserving dashes instead of inventing fixed-break timestamps), calendar overrides, trainee/supervisor sign-off blocks, and weekly Mon–Sun `ActivityLog` narrative grouping; wired `buildCutoffPresets()` (`1st–15th`, `16th–End`, `Previous cutoff`) and the PDF template picker into `ReportsPage.vue`. Covered by `ReportTemplatesTest`.
- `[x]` **Open-Session Reminders, Holidays & Term Archiving**
  - **Done (Open-Session Reminders):** Added `open_session_reminder_enabled` and `open_session_reminder_minutes` preferences on `users` (`PUT /api/profile/reminders`) plus `reminder_sent_at` on `attendance_records`. `SendOpenSessionReminders` (`php artisan ojt:send-open-session-reminders`) runs every 5 minutes via `backend/routes/console.php` and a dedicated Compose `scheduler` container (`php artisan schedule:work`), queuing `QueuedOpenSessionReminder` emails once per overdue open session without blocking HTTP requests. On the SPA, `DashboardPage.vue` and `AttendancePage.vue` surface a live overdue-session warning banner and optional Browser `Notification` alerts (`frontend/src/services/reminders.js`) alongside Profile toggles (`ProfilePage.vue`). Covered by `OpenSessionReminderTest`.
  - **Done (Holidays & Suspended-Workday Overrides):** Added `calendar_overrides` (`holiday`, `suspended`, `leave`) per term (`PUT /api/calendar/overrides`, `DELETE /api/calendar/overrides/{override}`), surfaced interactive override pills and editing controls in `CalendarPage.vue`, and updated `OjtProgressService` so completion date projections automatically skip scheduled workdays covered by an excluded override (`holiday`, `suspended`, `leave`). Covered by `OjtProgressServiceTest` and `TermsAndHolidaysTest`.
  - **Done (OJT Term Archiving):** Added `ojt_terms` scoping `ojt_policies`, `attendance_records`, `activity_logs`, and `calendar_overrides` (`GET/POST /api/terms`, `PUT /api/terms/{term}`, `POST /api/terms/{term}/{activate,archive,reopen}`), with automatic backfill into `OJT Term 1`. Switching terms via `AppLayout.vue` or managing/archiving terms on `SettingsPage.vue` (`#terms`) isolates data per practicum, stamps `term_name` onto PDF reports, blocks archiving when an open session exists (`409 term_has_open_session`), and keeps archived terms strictly read-only (`409 term_archived`). Covered by `TermsAndHolidaysTest`.
- `[x]` **Google Sign-In (OAuth) & Optional 2FA**
  - **Done (Google OAuth via Laravel Socialite):** Added `laravel/socialite`, nullable `password` + `google_id` migration (`2026_12_20_000012_add_oauth_and_two_factor_to_users_table`), `GoogleAuthController` (`GET /api/auth/google/redirect`, `GET /api/auth/google/callback` with verified-email enforcement, passwordless onboarding + initial term/policy creation, existing account linking via `?mode=link`, and 2FA challenge handoff), `/api/config` `oauth.google` flag, `GoogleSignInButton.vue` on `LoginPage.vue` / `RegisterPage.vue`, and linked-account controls + optional local password setup on `ProfilePage.vue`.
  - **Done (Optional TOTP 2FA):** Added `pragmarx/google2fa` + `bacon/bacon-qr-code` in `TwoFactorService` & `TwoFactorController` (`/api/profile/two-factor/{setup,confirm,recovery-codes}` and `DELETE /api/profile/two-factor`) with encrypted secrets, offline Base64 SVG QR images (strict-CSP compatible), 90s TOTP replay cache, 8 single-use `XXXX-XXXX` recovery codes, `POST /api/two-factor-challenge` + `TwoFactorChallengePage.vue` (`/two-factor`), and full management/recovery UI in `ProfilePage.vue`. Covered by `TwoFactorServiceTest` and `GoogleOAuthAndTwoFactorTest`.
- `[x]` **Verified User Reviews & Landing Page Testimonials**
  - **Done:** Added `user_reviews` table (`user_id` unique, 1–5 rating, optional headline, body, privacy-friendly `display_name`/`display_context`, non-fillable `status`), stateless cached `GET /api/reviews`, owner `GET/PUT/DELETE /api/profile/review` (`ReviewSectionCard.vue` in `ProfilePage.vue` + dismissible nudge on `DashboardPage.vue`), queued moderation alerts with 1-click `signed:relative` Approve/Hide email links (`REVIEW_MODERATION_EMAIL` → `ERROR_ALERT_EMAIL` fallback) + `php artisan ojt:reviews` CLI (no admin panel), ZIP export + account erasure cleanup, and zero-mock `#reviews` section on `LandingPage.vue` (hidden when 0 approved reviews exist). Covered by `UserReviewTest`.
- `[x]` **Quick Activity Log Inside Time Out**
  - **Done:** Extended `POST /api/attendance/time-out` (`TimeOutRequest`, `AttendanceService::timeOutWithActivity()`) to atomically persist optional shift `remarks` and a linked `ActivityLog` (`duration_minutes = null`, `activity.created`) inside the Time Out transaction without altering duty math, and replaced plain confirmation dialogs on `DashboardPage.vue` and `AttendancePage.vue` with `TimeOutModal.vue` featuring local quick-fill activity template chips (`activityTemplates.js`). Covered by `AttendanceTest`.

---

## 5. UI/UX Enhancements

- `[x]` **PWA (Installable Mobile App)**
  - **Done:** Added `frontend/public/manifest.webmanifest` (standalone `/dashboard` start URL, warm paper/ink theme colors, `192×192`, `512×512`, and maskable SVG/PNG icons plus `apple-touch-icon.png`), build-stamped `frontend/public/sw.js` via `pwaServiceWorkerPlugin()` in `frontend/vite.config.js` (strictly bypassing `/api/*` and cross-origin requests so timestamps and Google OAuth redirects stay server-authoritative while providing offline SPA shell navigation fallback), `frontend/src/services/pwa.js` (`Install app` CTA on `LandingPage.vue` and `AppLayout.vue`, plus a live offline notice in `AppLayout.vue`), and `manifest-src 'self'; worker-src 'self';` + `no-cache` headers on `/sw.js` and `/manifest.webmanifest` in `frontend/nginx.conf*`.
- `[x]` **Interactive Analytics Charts**
  - **Done:** Added server-authoritative `OjtAnalyticsService` (integer-minute weekly rendered-vs-target automatically skipping calendar overrides, regular/overtime stacked breakdown, and punctuality on-time percentage, streak, average late delay, and recent session timeline) exposed on `GET /api/dashboard` and `GET /api/reports/summary`, rendered via `AnalyticsCharts.vue` on `DashboardPage.vue` and `ReportsPage.vue` with accessible keyboard/hover/tap SVG inspections and strict CSP compliance. Covered by `OjtAnalyticsServiceTest` and `AnalyticsFiltersAndAccountDataTest`.
- `[x]` **Bulk / Quick Filtering, Skeleton States & Self-Service Data Export / Account Deletion**
  - **Done (Quick Filtering & Saved Presets):** Added SQL `LIKE` wildcard-safe (`SqlLike`) keyword search (`q`) + flag filters (`flag`: `late`, `self_corrected`, `verified`, `unverified`) on `GET /api/attendance`, keyword search (`q`) on `GET /api/activities`, timezone-aware date presets (`Today`, `This week`, `Last 7 days`, `This month`, `Last 30 days`, `Since start`, `All dates`), and per-user saved filter views (`SavedPresetsBar.vue` + `localStorage` in `datePresets.js`) across `HistoryPage.vue`, `ActivitiesPage.vue`, and `ReportsPage.vue`.
  - **Done (Skeleton Loaders):** Added content-matched shimmer `SkeletonLoader.vue` layouts across `DashboardPage.vue`, `ReportsPage.vue`, `HistoryPage.vue`, `ActivitiesPage.vue`, `AuditPage.vue`, and `ProfilePage.vue`.
  - **Done (Self-Service Archive Download & Account Deletion):** Added `AccountDataService` with `GET /api/profile/export` (streaming temporary ZIP containing `manifest.json`, `account.json`, `student_profile.json`, `review.json`, `terms.json`, `policies.json`, `calendar_overrides.json`, `attendance_records.json`/`.csv`, `activity_logs.json`/`.csv`, `corrections.json`, `audit_logs.json`, and `avatar.<ext>`, with CSV formula neutralization and audit logging; `zip` PHP extension enabled in `backend/Dockerfile`) and `DELETE /api/profile` (`DeleteAccountRequest`, requiring `current_password` + `DELETE` confirmation, foreign-key-safe erasure across all tables + private avatars + session invalidation), wired into `ProfilePage.vue`. Covered by `AnalyticsFiltersAndAccountDataTest`.
- `[x]` **Guided First-Time Onboarding Wizard**
  - **Done:** Added `users.onboarding_completed_at` (backfilled for existing active users), `POST /api/profile/onboarding/complete` (also auto-stamped on first Time In or Settings policy save), and a skippable 3-step `OnboardingWizard.vue` on `DashboardPage.vue` pre-populated live from `GET /api/settings` (zero hardcoded policy defaults in Vue). Covered by `AuthTest`.

---

## 6. Security & Observability

- `[~]` **Bot Protection on Public Auth Forms (Cloudflare Turnstile)**
  - **Done in repo:** Added `App\Services\TurnstileService` (fail-closed `https://challenges.cloudflare.com/turnstile/v0/siteverify` verification enforcing `success`, expected `action`, and optional `TURNSTILE_ALLOWED_HOSTNAMES`) wired into `/api/register`, `/api/forgot-password`, and `/api/reset-password`, exposed runtime config via `GET /api/config`, and integrated `TurnstileWidget.vue` into `RegisterPage.vue`, `ForgotPasswordPage.vue`, and `ResetPasswordPage.vue`. Covered by `SecurityAndMonitoringTest::test_turnstile_gates_register_forgot_password_and_reset_password`.
  - **Remaining on host (`server-vps`):** Create a Cloudflare Turnstile widget for `dutytracker.chainbudget.cc` and set `TURNSTILE_ENABLED=true`, `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`, and `TURNSTILE_ALLOWED_HOSTNAMES=dutytracker.chainbudget.cc` in root `.env`, then re-run `docker compose up -d --wait backend`.
- `[~]` **Uptime & Error Monitoring**
  - **Done in repo:** Enhanced `GET /api/health` (`HealthController`) to verify both MySQL connectivity and private avatar storage readability/writability. Added `App\Services\ErrorMonitorService`, `App\Jobs\ReportExceptionJob`, Laravel exception reporting hook (`bootstrap/app.php`), and `POST /api/client-errors` (`ClientErrorController`, throttled `15/min`, wired into `frontend/src/services/errorMonitor.js`) supporting Sentry / GlitchTip envelope DSNs (`SENTRY_DSN`), alert emails (`ERROR_ALERT_EMAIL`), and webhooks (`ERROR_ALERT_WEBHOOK_URL`) with 15-minute cache-based deduplication. Covered by `SecurityAndMonitoringTest`.
  - **Remaining on host / external:** Point an external uptime monitor (Cloudflare Health Checks or UptimeRobot) at `https://dutytracker.chainbudget.cc/api/health` and optionally configure `SENTRY_DSN` (Sentry cloud or GlitchTip), `ERROR_ALERT_EMAIL`, or `ERROR_ALERT_WEBHOOK_URL` in production `.env`.
- `[x]` **Strict CSP Without `'unsafe-inline'`**
  - **Done:** Extracted the pre-paint theme script from `frontend/index.html` into `frontend/public/theme-init.js`, replaced all static inline `style="..."` usages across Vue components/pages with CSS classes in `frontend/src/assets/css/app.css` and component styles, and tightened `Content-Security-Policy` in `frontend/nginx.conf` to `default-src 'self'; script-src 'self' https://challenges.cloudflare.com; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-src 'self' https://challenges.cloudflare.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'`. Verified in headless Chrome (CDP) across guest and authenticated views with `0` CSP violations and `0` runtime errors.

---

## Milestone Log

| Date | Changes Completed | Verification Evidence |
|---|---|---|
| 2026-12-20 | Completed **#1 Docker log rotation** + backup/restore automation scripts (`scripts/backup.sh`, `scripts/restore.sh`), **#2 PHP-FPM + internal Nginx + OPcache** (`backend/Dockerfile`), **#2 async database mail queue** (`queue` container + `QueuedVerifyEmail` / `QueuedResetPassword`), and **#2 server-side avatar resizing/EXIF stripping** (`AvatarImageService` + GD/EXIF + immutable `?v=` caching). | `174` PHPUnit tests / `1,832` assertions passing; `pint --test` clean; `php artisan optimize` clean; `docker compose config -q` & `bash -n` passing. See [08-test-report.md](08-test-report.md). |
| 2026-12-20 | Completed **#4 Open-Session Reminders (`scheduler` + browser/banner alerts)**, **#4 Holiday/Suspended-Workday Overrides (`calendar_overrides`)**, **#4 Multi-Term Archiving (`ojt_terms`)**, **#6 Strict CSP without `'unsafe-inline'`** (`frontend/nginx.conf`, `theme-init.js`), and repo implementation for **#6 Cloudflare Turnstile** + **#6 Uptime (`/api/health`) & Error Monitoring (`SENTRY_DSN` / webhook / email via `/api/client-errors`)**. | `181` PHPUnit tests / `1,959` assertions passing; `pint --test` clean; `php artisan optimize` clean; `npm run build` clean (`2,358` modules); headless Chrome strict-CSP E2E (`0` CSP violations, `0` runtime errors, `0` HTTP 500s); `docker compose config -q` passing. See [08-test-report.md](08-test-report.md). |
| 2026-12-20 | Completed **#5 Interactive Analytics Charts** (`OjtAnalyticsService`, `AnalyticsCharts.vue` on `DashboardPage.vue` & `ReportsPage.vue`), **#5 Quick/Saved Filtering Presets & Keyword Search** (`HistoryPage.vue`, `ActivitiesPage.vue`, `ReportsPage.vue`, `SavedPresetsBar.vue`), **#5 Skeleton Loaders** (`SkeletonLoader.vue`), and **#5 Self-Service ZIP Data Export & Account Deletion** (`AccountDataService`, `GET /api/profile/export`, `DELETE /api/profile` on `ProfilePage.vue`). | `186` PHPUnit tests / `2,071` assertions passing; `pint --test` clean; `php artisan optimize` clean; `npm run build` clean (`2,362` modules); headless Chrome strict-CSP E2E (`0` CSP violations, `0` runtime errors, `0` HTTP 500s). See [08-test-report.md](08-test-report.md). |
| 2026-12-20 | Completed **#4 Google Sign-In (OAuth via Laravel Socialite)** (`GoogleAuthController`, `GoogleSignInButton.vue`, passwordless onboarding & linking) and **#4 Optional TOTP Two-Factor Authentication** (`pragmarx/google2fa`, offline SVG QR via `bacon/bacon-qr-code`, `TwoFactorController`, `TwoFactorChallengePage.vue`, recovery codes, management on `ProfilePage.vue`). | `193` PHPUnit tests / `2,185` assertions passing; `pint --test` clean; `php artisan optimize` clean; `npm run build` clean (`2,364` modules); headless Chrome strict-CSP E2E (`0` CSP violations, `0` runtime errors, `0` HTTP 500s). See [08-test-report.md](08-test-report.md). |
| 2026-12-29 | Completed **#4 Verified User Reviews & Landing Page Testimonials** (`user_reviews`, stateless cached `GET /api/reviews`, owner `GET/PUT/DELETE /api/profile/review`, 1-click `signed:relative` email moderation + `php artisan ojt:reviews` CLI, zero-mock `#reviews` landing section), **#4 Quick Activity Log Inside Time Out** (`TimeOutModal.vue`, local template chips, atomic `AttendanceService::timeOutWithActivity()`), and **#5 Guided First-Time Onboarding Wizard** (`users.onboarding_completed_at`, live-hydrated `OnboardingWizard.vue`, plus term-hydration remount fix in `AppLayout.vue`/`ojt.js`). | `212` PHPUnit tests / `2,511` assertions passing; `pint --test` clean; `php artisan optimize` clean; `npm run build` clean (`2,375` modules); Compose `config -q` clean; headless Chrome strict-CSP E2E across `1440×960`, `1024×768`, `390×844` (`0` CSP violations, `0` runtime errors, `0` HTTP 500s, `0` overflow). See [08-test-report.md](08-test-report.md). |
