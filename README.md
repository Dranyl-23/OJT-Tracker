# OJT Duty Hours Tracker

A personal On-the-Job Training duty hours tracker: configure your internship requirement, record
duty sessions (Time In / Time Out and breaks), monitor rendered hours against the target, log daily
activities, review history and a monthly calendar, request and self-review corrections with a full
audit trail, and export CSV/PDF reports.

The repository is split into two independently runnable applications that communicate over HTTP:

| Directory | What it is |
|---|---|
| `backend/` | API-only **Laravel 13** application (PHP ≥ 8.3, MySQL 8). Serves JSON under `/api/*` only, plus the Blade template used to render PDF reports. |
| `frontend/` | Standalone **Vue 3 + Vite 8** single-page app (Pinia, Vue Router, Tailwind CSS 4, GSAP, axios) with its own `package.json`, fonts and env files. |
| `docs/` | Requirements, architecture, schema, API reference, security review, deployment/backup, user guide, test report. |
| `scripts/` | Local dev launchers (`dev-backend.*`, `dev-frontend.*`) and production backup/restore helpers (`backup.sh`, `restore.sh`). |
| root | `docker-compose.yml` for the full stack, `.env.example` (Compose only), CI workflow, agent guide (`AGENTS.md`). |

Authentication uses Laravel's session guard (cookies + CSRF). The SPA primes `XSRF-TOKEN` via
`GET /api/csrf-cookie` and sends `withCredentials`; local dev uses credentialed CORS from
`FRONTEND_URL`, and Docker Compose serves the SPA and `/api` from one nginx origin.

## Highlights

- **Authoritative server-side math** — every duration is integer minutes computed in
  `backend/app/Services`; the frontend only formats and previews.
- **Immutable, versioned policies** — saving Settings inserts a new `ojt_policies` version; each
  attendance session keeps the policy it was recorded under. Defaults: 486 h (29,160 min),
  `Asia/Manila`, Mon–Fri, fixed 60-min deductible break, 480-min daily regular, no overtime/rounding.
- **Ownership-scoped records** — every row carries `user_id`; policies and scoped queries enforce it.
- **Corrections & Zero-Login Supervisor DTR Verification** — the owner proposes corrections on completed sessions; applying recomputes with the original policy, sets `is_self_corrected`, resets `verification_status` to `unverified`, and keeps both the original snapshot and audit rows. From **Reports**, interns can generate revocable, expiring, snapshot-locked verification links (`/verify/:token`) so host supervisors or OJT advisers can review AM/PM DTR logs and daily activities without logging in, click **Approve & Sign Off** (or return with remarks), flip covered sessions to `Verified`, log the sign-off in `audit_logs`, and print a digital verification stamp + reference ID onto exported PH DTR / Combined / Standard PDFs.
- **Reports** — on-screen summary, CSV (UTF-8 BOM, quoted headers, totals row), 15-day cutoff presets, and PDF export templates (Standard landscape session ledger, **PH DTR** with AM/PM columns + trainee/supervisor signatures, **Weekly Narrative Journal** from `ActivityLog`, and **Combined** DTR + narrative packet).
- **Multi-term tracking & calendar overrides** — organize practicums into separate OJT terms
  (switching terms scopes policies, sessions, activities, calendar, reports, and projections; archived
  terms stay read-only), and mark holidays, suspended workdays, or leaves so completion projections
  skip non-duty dates.
- **Open-session reminders** — optional email reminders (via Laravel `scheduler` + `queue` workers)
  and live browser/dashboard overdue notices if an intern stays clocked in past `shift_end`.
- **Public-ready hardening & auth** — optional Google Sign-In (`laravel/socialite` OAuth2 onboarding & account linking), optional TOTP two-factor authentication with offline SVG QR codes and 8 single-use recovery codes, optional Cloudflare Turnstile bot protection on registration and password-reset routes, DB + private storage checks on `/api/health`, deduplicated Sentry/GlitchTip, webhook, and email error alerting (`/api/client-errors`), and a strict Content Security Policy without `'unsafe-inline'`.
- **UX, Onboarding, Reviews & Admin Console** — responsive Swiss-grid light/dark installable PWA shell (pure `#ffffff` light canvas with dark charcoal `#171717` sidebar, charcoal `#141414` dark mode, `1px` architectural hairlines, emerald/mint accents, self-hosted `Geist`, `manifest.webmanifest` + `/sw.js` excluding `/api/*` so attendance timestamps remain server-authoritative) with a skippable 3-step first-time onboarding wizard, quick daily activity logging inside the Time Out modal (with local reusable template chips), verified user reviews (`Profile` + interactive `<canvas>` confetti thank-you modal → moderated via the dedicated privacy-scoped **Admin Console (`/admin/*`)**, 1-click signed email links, or `php artisan ojt:reviews` → public `LandingPage` testimonials with featured pinning, hidden when none exist), dismissible global announcements, interactive weekly rendered-vs-target, regular/overtime split, and punctuality charts (`Dashboard` & `Reports`), skeleton loaders, saved filter presets/search (`History` & `Activities`), full self-service ZIP archive downloads and permanent account deletion (`Profile`), and loading, empty, error, success and conflict states on every data page. The dedicated **Admin Console (`/admin/*`)** provides operator-only growth charts, review moderation/pinning/notes, searchable user support actions, live system health & failed-job queue recovery, global announcement management, and a privacy-redacted cross-account audit log. No demo or mock data is seeded in production (`DatabaseSeeder` is empty).

## Prerequisites

- PHP ≥ 8.3 with `pdo_mysql`, `mbstring`, `dom`, `xml`, `openssl`, `curl` (XAMPP works) and Composer 2
- Node.js 20+ and npm
- MySQL 8.x for running the app (tests use in-memory SQLite and need no server)
- Docker Desktop/Engine + Compose plugin only if you want to use Docker Compose

## Quick start (local development)

Two processes, two origins: Vite on `http://localhost:5173`, API on `http://localhost:8000`.
**Use `localhost` for both** (never mix `localhost` and `127.0.0.1`) so cookies stay same-site.

```powershell
# One-time setup — create the database in MySQL/XAMPP:
#   CREATE DATABASE ojt_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

cd backend
composer install
Copy-Item .env.example .env     # bash: cp .env.example .env
php artisan key:generate        # set DB_USERNAME / DB_PASSWORD in .env if needed
php artisan migrate --force

cd ..\frontend
npm ci
```

Run (two terminals, from the repository root):

```powershell
# Terminal 1 — API on http://localhost:8000
powershell -ExecutionPolicy Bypass -File scripts/dev-backend.ps1
#   or POSIX: ./scripts/dev-backend.sh

# Terminal 2 — SPA on http://localhost:5173
powershell -ExecutionPolicy Bypass -File scripts/dev-frontend.ps1
#   or POSIX: ./scripts/dev-frontend.sh
```

Open **http://localhost:5173** and register an account (the seeders are intentionally empty).
`frontend/.env.development` points `VITE_API_BASE_URL` at `http://localhost:8000/api`; the backend
allows that origin via `FRONTEND_URL` in `backend/.env`.

## Tests, formatting and builds

Run each from the stated directory.

| Task | Command |
|---|---|
| Backend tests (PHPUnit on in-memory SQLite) | `cd backend && php artisan test` |
| Backend code style | `cd backend && vendor/bin/pint` |
| Backend route/config/view cache check | `cd backend && php artisan optimize` (then `php artisan optimize:clear` for dev) |
| Frontend production build | `cd frontend && npm run build` (output in `frontend/dist`) |
| Frontend preview with `/api` proxy | `cd frontend && npm run preview` → `http://localhost:4173` |

Last verified state (2026-12-30): **220 backend tests / 2,685 assertions passing**, Pint clean,
`php artisan optimize` succeeds, `docker compose config -q` and POSIX shell syntax checks pass,
headless Chrome strict-CSP E2E passes (`0` CSP violations, `0` runtime errors, `0` HTTP 500s),
plus **112/112 HTTP smoke checks** from the earlier split/Compose verification runs.
Details: [docs/08-test-report.md](docs/08-test-report.md).

## Docker Compose (local/demo full stack)

Runs MySQL 8.4, Redis 7 (`redis:7-alpine` for sessions, cache, and queue), the Laravel API (`php:8.4-fpm-alpine` + internal nginx + OPcache + GD + `phpredis` + `ca-certificates`, port not published), a lightweight `queue` worker (`QUEUE_CONNECTION=redis`), a `scheduler` container (`php artisan schedule:work` for overdue open-session reminders), and nginx serving the built SPA plus a dynamic DNS load-balanced `/api` proxy (strict CSP without `'unsafe-inline'`) on **http://localhost:8080** with `json-file` log rotation (`10m × 3`). The backend entrypoint waits for MySQL (with optional `MYSQL_ATTR_SSL_CA` TLS verification) before running migrations, while `queue` and `scheduler` wait for `backend` healthy. Use `./scripts/backup.sh` and `./scripts/restore.sh` for snapshot backups and scratch restore drills (local or external Managed MySQL), and see `docker-compose.scale.yml` when scaling out to external Managed MySQL/Redis + Cloudflare R2 (`AVATAR_DISK=s3`) + `--scale backend=N`.

```powershell
Copy-Item .env.example .env     # bash: cp .env.example .env
# Fill APP_KEY (php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"),
# DB_PASSWORD and DB_ROOT_PASSWORD in the root .env.
docker compose up --build -d
docker compose ps
```

> **Verified (2026-12-19):** built and ran with Docker Engine 29.1.3 + Compose 2.40.3 in WSL2
> Ubuntu 26.04 (Docker Desktop was not available on the Windows host). All three services reached
> healthy, **41/41 end-to-end smoke checks** passed through nginx at `http://localhost:8080`, a
> MySQL outage/restart drill recovered without restarting the backend container, and a dump→scratch
> restore drill matched 15 of 16 table counts (only live `sessions` drifted after the dump). The
> Compose stack is plain HTTP on localhost; see
> [docs/06-deployment-and-backup.md](docs/06-deployment-and-backup.md) for HTTPS, production
> hardening and MySQL backup/restore. Test secrets and the disposable stack were removed after
> validation.

## Environment summary

| File | Used by | Key variables |
|---|---|---|
| `backend/.env` (from `backend/.env.example`) | Local API | `APP_KEY`, `DB_*`, `MYSQL_ATTR_SSL_CA`, `FRONTEND_URL` (allowed SPA origins, comma-separated), `TRUSTED_PROXIES`, `MAIL_*`, `AUTH_REQUIRE_EMAIL_VERIFICATION`, `AVATAR_DISK`, `AWS_*`, `REDIS_*`, `GOOGLE_*`, `TURNSTILE_*`, `SENTRY_DSN`, `ERROR_ALERT_*`, `REVIEW_MODERATION_EMAIL`, `ADMIN_EMAILS`, `CLIENT_ERROR_REPORTING_ENABLED`, session/cookie settings |
| `frontend/.env.development` (committed) | Vite dev server | `VITE_API_BASE_URL=http://localhost:8000/api` |
| `frontend/.env.production` (committed) | Production build | `VITE_API_BASE_URL=/api` (same-origin via nginx/preview proxy) |
| root `.env` (from root `.env.example`) | Docker Compose only | `APP_PORT`, `APP_KEY`, `DB_*` & `MYSQL_ATTR_SSL_CA`, `SESSION_*`, `CACHE_STORE`, `QUEUE_CONNECTION`, `REDIS_*`, `FRONTEND_URL`, `MAIL_*`, `AUTH_REQUIRE_EMAIL_VERIFICATION`, `AVATAR_DISK`, `AWS_*`, `API_UPSTREAM`, `BACKEND_REPLICAS`, `CLOUDFLARE_TUNNEL_TOKEN`, `GOOGLE_*`, `TURNSTILE_*`, `SENTRY_DSN`, `ERROR_ALERT_*`, `REVIEW_MODERATION_EMAIL`, `ADMIN_EMAILS`, `CLIENT_ERROR_REPORTING_ENABLED`, `BACKUP_*` |

Secrets and real `.env` files are git-ignored. `VITE_*` values are inlined at build time — never put
secrets there.

## Documentation

- [Requirements, assumptions and decisions](docs/01-requirements-and-assumptions.md)
- [Architecture overview](docs/02-architecture.md) — split topology, auth/CORS/CSRF flow, domain services, policy versioning
- [Database schema](docs/03-database-schema.md) — tables, indexes, lifecycle
- [API reference](docs/04-api-reference.md) — endpoints, payloads, status codes, rate limits
- [Security review](docs/05-security-review.md) — auth, cookies/CORS/CSRF, ownership, residual risks
- [Deployment and backup](docs/06-deployment-and-backup.md) — local dev, Docker Compose, HTTPS, production checklist, backup/restore
- [User guide](docs/07-user-guide.md) — how to use each page and common messages
- [Test report](docs/08-test-report.md) — automated + smoke evidence, defects fixed, known gaps
- [Roadmap & improvements tracker](docs/09-roadmap-and-improvements.md) — checklist tracking backups, backend optimization, scaling, features, UX, and security

## Repository notes

- CI (`.github/workflows/tests.yml`): `backend/` tests on PHP 8.3/8.4/8.5 plus a `frontend/` `npm ci && npm run build` job.
- Laravel Boost is development-only and excluded from production installs (`composer install --no-dev`); see `backend/CLAUDE.md` for its guidelines.
- Agent/contributor conventions are in [AGENTS.md](AGENTS.md).
