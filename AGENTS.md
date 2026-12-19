# OJT Duty Hours Tracker — Agent Guide

## Repository layout

```
backend/    API-only Laravel 13 application (PHP >= 8.3; local PHP 8.5, MySQL 8)
frontend/   Standalone Vue 3 + Vite 8 SPA (Pinia, Vue Router, Tailwind CSS 4, axios)
docs/       Requirements, architecture, schema, API reference, security, deployment, user guide, test report
scripts/    Local dev launchers (PowerShell + POSIX shell) and Compose backup/restore helpers (backup.sh, restore.sh)
docker-compose.yml, backend/Dockerfile, backend/docker/entrypoint.sh, frontend/Dockerfile, frontend/nginx.conf
```

The backend serves JSON under `/api/*` only (no Blade SPA shell). The frontend is its own build and
talks to the backend via `VITE_API_BASE_URL`. Auth is Laravel's session guard with cookies + CSRF
(`GET /api/csrf-cookie` primes `XSRF-TOKEN`), credentialed CORS from `FRONTEND_URL` in local dev, and
same-origin proxying (`/api` → backend) behind nginx in Docker Compose.

## Commands

Run each from the stated directory.

| Task | Command |
|---|---|
| Backend tests | `cd backend && php artisan test` |
| Backend format | `cd backend && vendor/bin/pint` |
| Backend dev server | `cd backend && php artisan serve --host=localhost --port=8000` |
| Frontend dev server | `cd frontend && npm run dev` (`http://localhost:5173`) |
| Frontend build | `cd frontend && npm run build` |
| Frontend preview (proxies `/api`) | `cd frontend && npm run preview` (`http://localhost:4173`) |
| Local dev helpers | `powershell scripts/dev-backend.ps1`, `powershell scripts/dev-frontend.ps1` (or `scripts/*.sh`) |
| Full stack via Docker | `cp .env.example .env`, fill secrets, `docker compose up --build` (`http://localhost:8080`) — verified in WSL2 with Docker Engine 29.1.3 + Compose 2.40.3 (41/41 smoke checks; see `docs/08-test-report.md`) |

Use `localhost` for both apps in local dev (not `127.0.0.1`) so cookies stay same-site across ports.

## Conventions and constraints

- All authoritative duration math is integer minutes on the backend (`backend/app/Services`).
  The frontend only formats/previews; never add business calculations to Vue.
- Records are ownership-scoped (`user_id`); enforce with policies and scoped queries.
- Policies (`ojt_policies`) are immutable and versioned. Settings changes insert a new version;
  attendance keeps its original `ojt_policy_id`.
- Do not hardcode policy defaults outside `OjtPolicyService::defaultAttributes()`; surface them in
  Settings.
- No mock/demo data in production views. Every data page handles loading, empty, error, success.
- Tests are PHPUnit classes on in-memory SQLite. Add feature tests for API behaviour changes.
- Run tests and `vendor/bin/pint` after backend changes; `npm run build` after frontend changes.
- `backend/routes/web.php` uses closures nowhere — keep routes controller-based so
  `php artisan optimize` / `route:cache` keeps working.
- Laravel Boost (`backend/CLAUDE.md` holds its guidelines) is development-only and must stay out of
  production (`composer install --no-dev`).
- Docs under `docs/` are part of the deliverable; keep them in step with code and route changes.

## Docs map

- `docs/01-requirements-and-assumptions.md` — scope, policy defaults, FR/NFR
- `docs/02-architecture.md` — split architecture, flows, boundaries
- `docs/03-database-schema.md` — tables, indexes, lifecycle
- `docs/04-api-reference.md` — endpoints, payloads, status codes
- `docs/05-security-review.md` — auth, CORS/CSRF, ownership, risks
- `docs/06-deployment-and-backup.md` — local dev, Docker Compose, nginx/HTTPS, backup/restore
- `docs/07-user-guide.md` — how to use each page
- `docs/08-test-report.md` — automated + smoke test evidence and known gaps
- `docs/09-roadmap-and-improvements.md` — status tracker for backups, optimization, scaling, features, UX, and security
- `README.md` — quick start and overview
