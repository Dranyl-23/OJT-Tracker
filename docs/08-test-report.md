# Test Report

Date of final run: **2026-12-19** (Asia/Manila). This report covers the final `backend/` + `frontend/` split.

## 1. Environment

| Component | Version / configuration |
|---|---|
| OS | Windows 11 (win32), PowerShell 5.1 |
| PHP | 8.5.13 (CLI, XAMPP) |
| Laravel | 13.48.0 (framework), PHPUnit 12.5 |
| Composer | 2.9.5 |
| Node.js / npm | 25.8.0 / 11.11.0 |
| Vite | 8.4.4 (with `@vitejs/plugin-vue`, `@tailwindcss/vite`) |
| Database (app) | MySQL 8 (`ojt_tracker`), root/no password locally |
| Database (tests) | SQLite `:memory:` via `phpunit.xml` |
| Backend URL | `http://localhost:8000` |
| Frontend dev URL | `http://localhost:5173` |
| Frontend preview URL | `http://localhost:4173` (same-origin `/api` proxy) |
| Docker | **Not installed** — Compose stack not executed (see gaps) |

## 2. Automated backend suite

Command:

```powershell
cd backend
php artisan test
```

Result:

```
Tests:    165 passed (1664 assertions)
Duration: ~7.7s
```

All tests use in-memory SQLite and `RefreshDatabase`; no MySQL state is touched. `vendor/bin/pint` reports no style violations.

Test files and focus:

| File | Area |
|---|---|
| `tests/Unit/DutyHoursCalculatorServiceTest.php` | Integer-minute math: fixed/manual/none breaks, deductible flag, rounding modes/increments, overtime on/off and daily threshold, late flag, overnight/UTC handling, edge cases |
| `tests/Unit/OjtProgressServiceTest.php` | Required/rendered/remaining/excess, percentages, completion estimate availability, assumptions, already-met case |
| `tests/Feature/AuthTest.php` | Register/login/logout/me, validation, password change, profile/student profile, rate-limit and unauthenticated behaviour, backend no longer serves an SPA shell |
| `tests/Feature/SettingsTest.php` | Default policy, version creation, no-op saves, history, validation bounds, policy snapshot isolation |
| `tests/Feature/AttendanceTest.php` | Time in/out, duplicate/open-session protection, breaks, remarks, history filters, detail payload, cross-user access (403), pagination |
| `tests/Feature/CorrectionTest.php` | Request/apply/reject, original snapshots, self-correction flags, recomputation with the original policy, conflict states, ownership |
| `tests/Feature/ActivityLogTest.php` | CRUD, ownership, date filters, linked record scoping, audit snapshots (`log_date` as `Y-m-d`) |
| `tests/Feature/DashboardReportCalendarTest.php` | Dashboard totals/today/estimate, report summary, CSV headers/totals, PDF generation, calendar day aggregation |
| `tests/Feature/AuditLogTest.php` | Audit actions, before/after payloads, ordering, owner scoping, immutability |
| `tests/Feature/CrossOriginAuthTest.php` | Credentialed CORS preflight/response headers, untrusted origins, multi-origin matching, `/api/csrf-cookie`, stateful cross-origin login with `HttpOnly`/`SameSite=Lax` session cookie, trusted-proxy client IP (and untrusted peer ignored) |

Earlier in the project (pre-split monolith) the suite stood at **156 tests / 1612 assertions**, all passing after fixing the issues listed in section 5. The split added `CrossOriginAuthTest` (9 tests / 52 assertions), replaced the obsolete SPA-shell test with `test_backend_no_longer_serves_the_spa_shell`, and the final total is **165 / 1664**.

## 3. End-to-end smoke tests

Three scripted smoke runs exercised the real HTTP stack (not mocked), with a disposable account per run. All smoke users and their records were deleted afterwards; the database was verified back to **0 users / 0 attendance records / 0 audit rows**.

| Run | Topology | Checks | Result |
|---|---|---|---|
| Monolith (pre-split baseline) | Laravel served API + SPA on one origin | 31 | **31/31 passed** |
| Split dev | Vite `:5173` ↔ Laravel `:8000` cross-origin, credentialed CORS + CSRF | 25 | **25/25 passed** |
| Split production-build preview | Vite preview `:4173` serving `frontend/dist`, `/api` proxied to `:8000` (mirrors nginx) | 15 | **15/15 passed** |

Total: **71/71 smoke checks passed**.

What the split runs covered:

- Vite serves `index.html`, SPA history fallback (`/login`), transformed entry module, and the API module targeting `http://localhost:8000/api` with `withCredentials`.
- CORS preflight from `http://localhost:5173`: `Access-Control-Allow-Origin`, `Allow-Credentials: true`, `Allow-Headers: content-type,x-xsrf-token`, `Allow-Methods` includes `POST`.
- Credentialed CORS headers on real API responses; an untrusted `Origin` is never echoed back.
- `GET /api/csrf-cookie` → `204` + readable `XSRF-TOKEN`; a POST without `X-XSRF-TOKEN` → `419`.
- Register → session → `/api/me` across origins (session cookie works across `localhost` ports).
- Settings v2 creation, time in/out, correction request/apply (420 rendered minutes, 60 break, self-corrected, unverified), activity log, dashboard (420 rendered / 18000 required after the v2 policy), calendar (2026-12-14 = 420), CSV (headers, row, totals), PDF (`%PDF-` magic, >1 KB), audit actions, logout, post-logout 401.
- Production build served by preview: hashed JS/CSS, self-hosted Instrument Sans `@font-face`, Tailwind components, `/api` proxy health/CSRF/register/session/time-in/time-out/dashboard/PDF/logout all working on one origin.

### Note on the first preview run

The first preview smoke run passed the 9 API checks but failed the 6 static-asset checks with `404`. Cause: the smoke script sent `Accept: application/json` to HTML routes, and Vite preview's SPA fallback only serves `index.html` for HTML-accepting requests. The script was corrected to send JSON `Accept` only for `/api/*`; the re-run passed **15/15**. This was a test-script bug, not an application bug.

## 4. Build, static analysis and operations checks

- `cd frontend && npm run build` → success: 2331 modules transformed; `dist/index.html` + hashed assets; CSS **62.70 kB** (10.29 kB gzip) containing the four Instrument Sans `@font-face` rules, Tailwind component classes and dark-mode variant; four woff2 fonts emitted.
- `cd backend && php artisan optimize` → config, events, routes, views cached successfully, then `optimize:clear`. This proves there are no closure routes blocking `route:cache` (the `/api/csrf-cookie` closure was replaced with an invokable controller for this reason).
- PowerShell dev scripts parsed with the PowerShell language parser: 0 syntax errors. They were not executed end-to-end because the developer's own Vite/backend servers were already running on the target ports during verification (the same commands were run manually).
- `docker-compose.yml` parsed successfully with Symfony YAML (services: `mysql`, `backend`, `frontend`). Docker itself is unavailable here, so no image build or `docker compose up` was performed.
- POSIX shell scripts (`scripts/*.sh`) were reviewed but not executed (no `sh` available in this Windows environment).

## 5. Defects found and fixed during the project

| # | Defect | Fix / evidence |
|---|---|---|
| 1 | Overtime split used the wrong threshold unit, producing incorrect regular/overtime minutes | Corrected in `DutyHoursCalculatorService`; unit tests cover overtime on/off at the daily threshold |
| 2 | Activity audit snapshots serialized `log_date` as a full timestamp instead of `Y-m-d` | `ActivityLogController::auditSnapshot()` uses `toDateString()`; `ActivityLogTest` asserts the stored JSON shape |
| 3 | CSV export expectations mismatched actual output (headers/totals row) | Export uses quoted headers, a blank line, then the totals row; tests assert the exact content |
| 4 | The old SPA catch-all test failed after making the backend API-only | Replaced with `test_backend_no_longer_serves_the_spa_shell` (`/` and `/dashboard` return 404) |
| 5 | `/api/csrf-cookie` was a closure route, which would break `route:cache` / `artisan optimize` in production | Moved to invokable `CsrfCookieController`; `php artisan optimize` now succeeds |
| 6 | Stale Vite/Laravel `hot` artifacts (`backend/public/hot`, `frontend/dist/hot`, `frontend/public/hot`) appeared after the folder move | Deleted; `.gitignore` covers `public/hot` and `dist/` |
| 7 | Root `.gitignore` ignored `frontend/.env.production` (unanchored `.env.production` pattern) | Patterns anchored to the repository root; the frontend build profile is committed |
| 8 | Scaffold CI ran at the repository root, which no longer contains `artisan` | `.github/workflows/tests.yml` runs backend tests with `working-directory: backend` and adds a frontend `npm ci && npm run build` job |
| 9 | Scaffold `DatabaseSeeder` created a known-password `test@example.com` account | Seeder intentionally empty; no demo/test accounts can be created by deployment steps |

## 6. Coverage assessment

**Well covered:** duration math matrix, policy version immutability, duplicate time-in protection, break state machine, correction audit/self-correction semantics, ownership isolation, report totals/CSV/PDF, dashboard/calendar aggregation, auth/session/CSRF/CORS, trusted proxy IP handling.

**Partially covered / manual only:** browser rendering (responsive layout, dark theme, focus states) was exercised via the SPA pages and build, but no automated browser E2E (Playwright/Cypress) exists; Docker/nginx runtime is unverified; MySQL concurrency was exercised functionally but not load-tested; email flows (verification/reset) are out of scope; backup/restore procedures are documented but no restore drill was run.

## 7. Reproduce

```powershell
# Automated suite + style
cd backend
php artisan test
vendor/bin/pint

# Frontend production build
cd ..\frontend
npm ci
npm run build

# Local split smoke (manual)
# terminal 1: cd backend; php artisan serve --host=localhost --port=8000
# terminal 2: cd frontend; npm run dev
# then: register, time in/out, correct a session, export CSV/PDF, log out

# Same-origin preview (mirrors nginx)
# terminal 2: npm run preview   -> http://localhost:4173
```

See [06-deployment-and-backup.md](06-deployment-and-backup.md) for full setup and [05-security-review.md](05-security-review.md) for the residual-risk list.
