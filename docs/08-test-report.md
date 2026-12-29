# Test Report

Date of final run: **2026-12-30** (Asia/Manila). This report covers the final `backend/` + `frontend/` split.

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
| Docker | **Validated** with Docker Engine 29.1.3 + Compose 2.40.3 in WSL2 Ubuntu 26.04 (Docker Desktop not installed on the Windows host). Compose containers: `mysql:8.4` (8.4.13), `php:8.4-cli-alpine` (PHP 8.4.29), `nginx:1.27-alpine` (nginx 1.27.5); frontend built on `node:22-alpine` |

## 2. Automated backend suite

Command:

```powershell
cd backend
php artisan test
```

Result:

```
Tests:    230 passed (2873 assertions)
Duration: ~16.3s
```

All tests use in-memory SQLite and `RefreshDatabase`; no MySQL state is touched. `vendor/bin/pint` reports no style violations.

Test files and focus:

| File | Area |
|---|---|
| `tests/Unit/AvatarImageServiceTest.php` | Aspect-preserving avatar bounds (`≤ 768×768`) and GD/non-GD optimization behavior |
| `tests/Unit/DutyHoursCalculatorServiceTest.php` | Integer-minute math: fixed/manual/none breaks, deductible flag, rounding modes/increments, overtime on/off and daily threshold, late flag, overnight/UTC handling, edge cases |
| `tests/Unit/OjtAnalyticsServiceTest.php` | Integer-minute scheduled daily targets and late-minute computations for punctuality trends |
| `tests/Unit/OjtProgressServiceTest.php` | Required/rendered/remaining/excess, percentages, completion estimate availability, assumptions, holiday/suspension date skipping (`calendar_overrides`), already-met case |
| `tests/Unit/TwoFactorServiceTest.php` | TOTP Base32 secret generation, `otpauth://` URI + Base64 SVG QR payload, and 8 single-use `XXXX-XXXX` recovery code generation |
| `tests/Feature/AuthTest.php` | Register/login/logout/me, validation, password change, forgot/reset password (SPA URL, anti-enumeration, DB session revocation), toggleable email verification (`signed:relative`), queued database notifications + `queue:work --once` delivery, profile/student profile, private avatar upload (5 MB max, MIME/magic-byte/dimensions validation, `?v=` cache headers, ownership/non-fillable checks, delete + audit), rate-limit and unauthenticated behaviour, backend no longer serves an SPA shell |
| `tests/Feature/SettingsTest.php` | Default policy, version creation, no-op saves, history, validation bounds, policy snapshot isolation |
| `tests/Feature/AttendanceTest.php` | Time in/out, duplicate/open-session protection, breaks, remarks, history filters, detail payload, cross-user access (403), pagination |
| `tests/Feature/CorrectionTest.php` | Request/apply/reject, original snapshots, self-correction flags, recomputation with the original policy, conflict states, ownership |
| `tests/Feature/ActivityLogTest.php` | CRUD, ownership, date filters, linked record scoping, audit snapshots (`log_date` as `Y-m-d`) |
| `tests/Feature/DashboardReportCalendarTest.php` | Dashboard totals/today/estimate, report summary, CSV headers/totals, PDF generation, calendar day aggregation |
| `tests/Feature/AuditLogTest.php` | Audit actions, before/after payloads, ordering, owner scoping, immutability |
| `tests/Feature/CrossOriginAuthTest.php` | Credentialed CORS preflight/response headers, untrusted origins, multi-origin matching, `/api/csrf-cookie`, stateful cross-origin login with `HttpOnly`/`SameSite=Lax` session cookie, trusted-proxy client IP (and untrusted peer ignored) |
| `tests/Feature/TermsAndHolidaysTest.php` | Term creation, switching, archiving/reopening, read-only `409 term_archived` / `term_has_open_session` enforcement, per-term data isolation, and `calendar_overrides` projection shifting |
| `tests/Feature/OpenSessionReminderTest.php` | Scheduled `ojt:send-open-session-reminders` command queuing (`QueuedOpenSessionReminder`), once-per-session deduplication, and `PUT /api/profile/reminders` preferences |
| `tests/Feature/SecurityAndMonitoringTest.php` | `/api/config` & `/api/health` (DB + private storage checks), Turnstile fail-closed `siteverify` on register/forgot/reset-password, and `POST /api/client-errors` → `ReportExceptionJob` Sentry/webhook/email dispatch |
| `tests/Feature/AnalyticsFiltersAndAccountDataTest.php` | Dashboard/report analytics payloads (weekly rendered-vs-target skipping calendar overrides, regular/OT split, punctuality rate/streak/avg delay), SQL LIKE wildcard-safe search & flag filters (`/api/attendance`, `/api/activities`), complete personal ZIP export (`GET /api/profile/export` with CSV formula neutralization + audit), and password/confirmation-gated permanent account erasure (`DELETE /api/profile`) |
| `tests/Feature/GoogleOAuthAndTwoFactorTest.php` | `/api/config` `oauth.google` secret-safe exposure, Socialite Google OAuth onboarding (`password = null`, verified email, initial policy) & verified email account linking, `InvalidStateException` in-app WebView vs session-expired guidance & Google Workspace `admin_policy_enforced` / `/profile` link error routing, TOTP setup/confirm/recovery-codes/disable lifecycle, `/api/login` → `/api/two-factor-challenge` (TOTP & single-use recovery code replay prevention), Google OAuth + 2FA challenge gating, and passwordless account deletion |
| `tests/Feature/ScaleAndExternalStorageTest.php` | Private S3/R2 avatar lifecycle (`Storage::fake('s3')` upload, private stream headers, replacement, ZIP export, account erasure), `ojt:sync-avatars` (`--dry-run`, copy, skip existing, `--delete-source`), stateless `/api/health` (`Set-Cookie` omitted), and Redis/storage failure `503` probes |
| `tests/Feature/ReportTemplatesTest.php` | Validates PDF `template` parameter, verifies `AttendanceReportService::documentPacket()` AM/PM splitting (multi-session days, recorded manual breaks, fixed-break non-fabrication, calendar overrides) + weekly `ActivityLog` narrative grouping scoped per term, and confirms `ph_dtr`, `narrative`, and `combined` PDF rendering + `reports.exported` audit metadata |
| `tests/Feature/ProgressCachingTest.php` | Verifies `ProgressCacheService` caches `OjtProgressService::summary()` attendance aggregates and calendar overrides without repeat `SUM(...)` queries, invalidates after commit across Time In/Out, breaks, correction apply/reject, policy updates, and overrides, keeps `estimate()` live across midnights (`Asia/Manila`), and falls back cleanly to SQL when cache errors |
| `tests/Feature/UserReviewTest.php` | Verifies stateless cached `GET /api/reviews` (hiding pending/rejected reviews and PII), owner `GET/PUT/DELETE /api/profile/review` (non-fillable `status`, `can_prompt`, queued `QueuedReviewSubmittedAlert` with 1-click Approve/Hide buttons, edit resets to pending + cache invalidation), `signed:relative` moderation links (JSON & browser redirect to `/?review_moderated=...`, 403 on tampered signatures), `php artisan ojt:reviews` CLI, and ZIP export + account deletion cache cleanup |
| `tests/Feature/AdminDashboardTest.php` | Verifies `EnsureUserIsAdmin` (`401` guests, `403` students, non-fillable `role`), `php artisan ojt:make-admin` (`--revoke`), `ADMIN_EMAILS` allowlist (requiring verified email when verification is enforced), privacy-scoped aggregate `GET /api/admin/overview` (zero private remarks leaked), searchable `GET /api/admin/reviews` with `completed_sessions` counts, and Approve/Reject/Delete moderation + public cache invalidation + `admin.*` audit logs |
| `tests/Feature/AdminUserManagementTest.php` | Verifies `GET /api/admin/users` (search/role/status filters, batch-aggregated active-term rendered/required progress, auth badges, zero private remarks or secrets), manual email verify, resend verification (`QueuedVerifyEmail` / `409 email_already_verified`), 2FA reset (`409 two_factor_not_enabled`), account suspension (`409 cannot_suspend_self`, session table purge, `EnsureUserIsNotSuspended` `403 account_suspended`, login & Google OAuth blocking, reactivate), role toggle (`409 cannot_demote_self`), and permanent account deletion (`409 cannot_delete_self`, `AccountDataService` erasure + public review cache flush) |
| `tests/Feature/AdminConsoleTest.php` | Verifies dedicated Admin Console endpoints (`401`/`403` gating), `GET /api/admin/overview` 8-week signup/active-intern + 14-day daily session growth series & system summary, `PATCH /api/admin/reviews/{review}/meta` featured pinning order on `GET /api/reviews` + cache flush + private `admin_notes` isolation, `GET /api/admin/system` live probes/runtime metadata + `failed_jobs` retry/retry-all/delete/flush + `admin.failed_job_*` audits, global announcements CRUD + stateless cached `GET /api/announcements/active` audience/schedule filtering & cache invalidation, and `GET /api/admin/audit-logs` cross-account filtering with automatic redaction of private student payloads |
| `tests/Feature/DtrVerificationTest.php` | Verifies zero-login Supervisor DTR Verification links: creation guards (`409 no_completed_sessions_in_range`, `409 term_archived`), SHA-256 `token_hash` storage, queued invite email (`QueuedSupervisorVerificationInvite`), owner-only revocation (`403`/`409`), zero-PII public inspection (`GET /api/verify-dtr/{token}`), anti-tamper snapshot invalidation (`409 verification_records_modified`), expiry (`409 verification_expired`), zero-login approval flipping covered rows to `verified` + `audit_logs` (`actor_id = null`) + queued completion copies + PH DTR PDF digital sign-off stamp, post-approval self-correction auto-reset to `unverified`, and supervisor return-with-remarks flow |

Earlier in the project (pre-split monolith) the suite stood at **156 tests / 1612 assertions**, all passing after fixing the issues listed in section 5. The split added `CrossOriginAuthTest` (9 tests / 52 assertions), replaced the obsolete SPA-shell test with `test_backend_no_longer_serves_the_spa_shell`, Compose validation added a registration-response `role` assertion in `AuthTest`, profile avatar support added 4 tests (`169 / 1747`), public auth lifecycle flows added 2 feature tests (`171 / 1812`), the production hardening pass added `AvatarImageServiceTest` (2 unit tests) + database-queued notification delivery (`1` feature test) + avatar cache-header/optimization assertions (`174 / 1832`), the multi-term / calendar-override / open-session-reminder / Turnstile / error-monitoring release added 7 tests (`181 / 1959`), the analytics charts, filtering presets, ZIP archive, and account deletion release added 5 tests (`186 / 2071`), Google OAuth + TOTP 2FA added `TwoFactorServiceTest` (1 unit test) + `GoogleOAuthAndTwoFactorTest` (6 feature tests) (`193 / 2185`), external object storage / Redis health / avatar sync readiness added `ScaleAndExternalStorageTest` (3 feature tests) (`196 / 2243`), customizable PH DTR / weekly narrative journal PDF templates added `ReportTemplatesTest` (3 feature tests) (`199 / 2291`), per-user progress aggregate caching added `ProgressCachingTest` (4 feature tests) (`203 / 2357`), Google OAuth `InvalidStateException` / Workspace error handling added 1 feature test (`204 / 2367`), verified user reviews + quick Time Out activity logging + guided first-time onboarding added `UserReviewTest` (6 feature tests) plus 2 feature tests in `AttendanceTest` and `AuthTest` (`212 / 2511`), the operator Admin Dashboard added `AdminDashboardTest` (3 feature tests) (`215 / 2580`), Admin Users Directory + Support & Safety Actions added `AdminUserManagementTest` (5 feature tests) (`220 / 2685`), the Dedicated Admin Console added `AdminConsoleTest` (6 feature tests) (`226 / 2785`), and Zero-Login Supervisor DTR Verification Links added `DtrVerificationTest` (4 feature tests) for a final total of **230 / 2873**.

## 3. End-to-end smoke tests

Four scripted smoke runs exercised the real HTTP stack (not mocked), with a disposable account per run. All smoke users and their records were deleted afterwards; the database was verified back to **0 users / 0 attendance records / 0 audit rows**. (The final Compose run ran against a disposable Compose volume that was removed entirely with `docker compose down -v`.)

| Run | Topology | Checks | Result |
|---|---|---|---|
| Monolith (pre-split baseline) | Laravel served API + SPA on one origin | 31 | **31/31 passed** |
| Split dev | Vite `:5173` ↔ Laravel `:8000` cross-origin, credentialed CORS + CSRF | 25 | **25/25 passed** |
| Split production-build preview | Vite preview `:4173` serving `frontend/dist`, `/api` proxied to `:8000` (mirrors nginx) | 15 | **15/15 passed** |
| Docker Compose full stack | nginx `:8080` → Laravel API → MySQL 8.4 (`docker compose up --build`) | 41 | **41/41 passed** |

Total: **112/112 smoke checks passed**.

What the split runs covered:

- Vite serves `index.html`, SPA history fallback (`/login`), transformed entry module, and the API module targeting `http://localhost:8000/api` with `withCredentials`.
- CORS preflight from `http://localhost:5173`: `Access-Control-Allow-Origin`, `Allow-Credentials: true`, `Allow-Headers: content-type,x-xsrf-token`, `Allow-Methods` includes `POST`.
- Credentialed CORS headers on real API responses; an untrusted `Origin` is never echoed back.
- `GET /api/csrf-cookie` → `204` + readable `XSRF-TOKEN`; a POST without `X-XSRF-TOKEN` → `419`.
- Register → session → `/api/me` across origins (session cookie works across `localhost` ports).
- Settings v2 creation, time in/out, correction request/apply (420 rendered minutes, 60 break, self-corrected, unverified), activity log, dashboard (420 rendered / 18000 required after the v2 policy), calendar (2026-12-14 = 420), CSV (headers, row, totals), PDF (`%PDF-` magic, >1 KB), audit actions, logout, post-logout 401.
- Production build served by preview: hashed JS/CSS, self-hosted webfont `@font-face` (Instrument Sans at the time of that run; replaced by Geist in the UI redesign), Tailwind components, `/api` proxy health/CSRF/register/session/time-in/time-out/dashboard/PDF/logout all working on one origin.

### Docker Compose run (2026-12-19)

Ran against the real stack built by `docker compose up --build`: `mysql:8.4` (8.4.13), `php:8.4-cli-alpine` (PHP 8.4.29) and `nginx:1.27-alpine` (nginx 1.27.5) at `http://localhost:8080`. An initial attempt hit 502s because Docker was still starting the containers; after waiting for all services healthy, the first full run scored **40/41**, exposing a real bug (`POST /api/register` returned `role: null`). After fixing `User` and rebuilding the backend image, the rerun passed **41/41**:

- **SPA through nginx:** `GET /` serves the built `index.html` with `no-cache` and all security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, CSP); `/login`, `/history`, `/reports` SPA fallbacks; hashed JS/CSS with immutable caching; self-hosted webfont woff2 (Instrument Sans at that run; now Geist); missing hashed asset → 404 (not the SPA shell).
- **Auth/session:** `GET /api/health` through the `/api` proxy; unauthenticated `/api/me` → 401 JSON; `/api/csrf-cookie` → 204 with readable `XSRF-TOKEN` and `HttpOnly` + `SameSite=Lax` session cookie; POST without `X-XSRF-TOKEN` → 419; register → 201 (password hidden, `role: student`) with session; session `/api/me`; logout → 200 then `/api/me` 401; login restores the session with new HttpOnly/CSRF cookies; final logout.
- **Domain flows:** settings default v1 (29160 min, `Asia/Manila`, Mon–Fri, fixed 60) → PUT creates immutable v2 (required 18000) and an identical repeat is a no-op; time-in/active/duplicate time-in 409/time-out; remarks; correction request snapshots the original and stays pending; apply recomputes 480 gross / 60 break / 420 net/rendered/regular, sets `is_self_corrected=true`, `verification_status=unverified`, `policy_version=2`; a second apply returns 409 `correction_already_reviewed`.
- **Reads/reports/audit:** activities create/update/date filter/delete; dashboard shows the v2 target (18000 required, 420 rendered, 17580 remaining, 1 self-corrected); calendar 420 min on 2026-12-14; attendance history and detail audit actions; report summary totals; CSV with UTF-8 BOM, 11 quoted headers, corrected row and 11-column totals; PDF `%PDF-` with the correct filename; audit log contains all mutation/export actions including `reports.exported` and latest `activity.deleted`.

### Note on the first preview run

The first preview smoke run passed the 9 API checks but failed the 6 static-asset checks with `404`. Cause: the smoke script sent `Accept: application/json` to HTML routes, and Vite preview's SPA fallback only serves `index.html` for HTML-accepting requests. The script was corrected to send JSON `Accept` only for `/api/*`; the re-run passed **15/15**. This was a test-script bug, not an application bug.

## 4. Build, static analysis and operations checks

- `cd frontend && npm run build` → success: 2331 modules transformed in ~1.2s; `dist/index.html` + hashed assets. After the UI redesign: main CSS **56.08 kB** (10.31 kB gzip) plus a lazy `UiModal` CSS chunk (0.46 kB / 0.19 kB gzip) containing the two Geist `@font-face` rules, semantic design tokens, components and dark-mode variant; two self-hosted variable Geist woff2 files emitted (latin 29.40 kB, latin-ext 16.51 kB); main JS 203.36 kB (75.56 kB gzip) plus route-lazy chunks.
- `cd backend && php artisan optimize` → config, events, routes, views cached successfully, then `optimize:clear`. This proves there are no closure routes blocking `route:cache` (the `/api/csrf-cookie` closure was replaced with an invokable controller for this reason).
- PowerShell dev scripts parsed with the PowerShell language parser: 0 syntax errors. They were not executed end-to-end because the developer's own Vite/backend servers were already running on the target ports during verification (the same commands were run manually).
- Browser routing check with headless Chrome against the Vite dev server: unauthenticated `/` and guarded paths (e.g. `/history`) render the login form, `/login` shows "Welcome back", and `/register` shows "Create your account"; `npm run build` succeeds after the fix (defect #16).
- `docker compose up -d --build --wait` built the backend and frontend images and brought all three services (`mysql`, `backend`, `frontend`) to healthy. The 41/41 end-to-end smoke run passed through nginx at `http://localhost:8080` (section 3).
- Worker/privilege check: `docker top` showed the `artisan serve` master plus 4 PHP built-in-server workers, all running as uid 82 (`www-data`); backend logs contained no `PHP_CLI_SERVER_WORKERS`/`pcntl` warning.
- MySQL outage/restart drill: stopped `mysql`, restarted `backend`; the entrypoint logged `Waiting for database (1/60)` … `(10/60)`, the container stayed `running` with `RestartCount=0`, and nginx returned 502 while the database was down. Starting `mysql` again let the entrypoint finish migrations and start the server; `backend` reached healthy and `/api/health` through nginx returned 200 without a manual restart.
- Backup/restore drill: the documented Compose `mysqldump` command produced a 66 KB, 553-line dump with `-- Dump completed`. Restoring into a scratch `ojt_restore_drill` database matched exact `COUNT(*)` for 15 of 16 tables (all application tables); `sessions` differed (47 in dump vs 55 live) only because sessions were created after the dump. The scratch database was dropped.
- POSIX shell scripts (`scripts/*.sh`) and container-related files are pinned to LF via the root `.gitattributes`; the dev helper scripts were not executed end-to-end because the developer's own servers were already using the target ports (the equivalent commands were exercised manually and in WSL2 Bash during Compose validation).

### UI redesign verification (2026-12-19)

The SPA was restyled toward a warm editorial reference (oversized medium-weight display type, `#F4F1EA` paper / `#161513` ink light palette, true-black `#000` dark palette with `#0E0E0E` cards, hairline borders, pill controls, quiet ambient glows) without changing backend logic, API usage or page workflows. Geist is self-hosted as variable `woff2` (latin + latin-ext), the old Instrument Sans files were removed, and an inline SVG favicon was added to avoid a `/favicon.ico` 404 under the CSP (`img-src 'self' data:`). `index.html` and `stores/ui.js` keep `color-scheme`, root background and `meta[name="theme-color"]` synchronized with light/dark.

Headless Chrome 159 (CDP) against the running Vite dev server (`:5173`) and Laravel API (`:8000`) verified the redesign with a disposable seeded account (policy v1→v2, five completed sessions across Dec 14–18 with late arrival, overtime, self-corrected records, applied/pending/rejected corrections and remarks, six activity logs, student profile, one active session; all created through real API calls):

- **Routes and themes:** 10 authenticated routes (dashboard, attendance, history, calendar, activities, reports, audit, settings, profile, 404) plus login/register and guest 404 captured and asserted at 1440×1000 desktop and 390×844 mobile in light and dark (auth pages in light/dark desktop and light mobile; core mobile pages in dark too). Every check confirmed matching dark class, root background (`rgb(244, 241, 234)` / `rgb(0, 0, 0)`), `color-scheme`, `theme-color` meta, rendered `h1`, no stuck loading indicator and **zero horizontal overflow**.
- **Interactions:** completed/pending/rejected correction detail modals (remarks, correction cards, audit snapshots), mobile navigation drawer, runtime light/dark toggle (class, meta, storage and background all updated), logout, and UI sign-in back to the account.
- **Empty and error states:** a second fresh disposable account rendered empty states on dashboard, attendance, history, calendar, activities, reports, settings and profile; blocking `/api/dashboard` produced the error state with "Try again", and unblocking + clicking recovered the dashboard. Diagnostics recorded 0 uncaught exceptions, 0 console errors and 0 failed requests (only expected guest `/api/me` 401s).
- **Cleanup:** both disposable accounts, their audit rows and all cascade-owned records were deleted explicitly; the pre-existing local user (`id` 7) and its data were left untouched.

### Landing page verification (2026-12-19)

Added a public GSAP-animated landing page at `/` (`LandingPage.vue`) and moved the protected dashboard to `/dashboard` (preserving `/attendance`, `/history`, `/calendar`, `/activities`, `/reports`, `/audit`, `/settings`, and `/profile` under `AppLayout`). Verified after the final edit:

- `cd frontend && npm run build` succeeded (`2347` modules transformed; `LandingPage` chunk `154.71 kB` / `55.87 kB` gzip; main CSS `81.45 kB` / `13.25 kB` gzip).
- Headless Chrome (CDP) served `frontend/dist` with stubbed `/api/me` (401 guest / 200 authenticated) and `/api/dashboard` endpoints:
  - Guest `/` rendered `"Every duty minute, accounted for."`, hero pill and primary CTAs (`opacity: 1`, `visibility: visible`), clean dashboard preview frame without overlapping floating chips, animated hero/stat counters (`68%`, `600h`, `408h`, `192h`; `3`, `100%`, `2`, `0`), top scroll-progress hairline, hero scroll parallax, velocity-reactive marquee, active nav section tracking (`Features`, `How it works`), per-card ScrollTrigger micro-animations (`8h 02m` attendance counter, calendar wave, break segments, activity checklist, report tiles, audit dots, policy version chain `v1-v2-v3`), scrubbed 3-step timeline (`Step 03 / 03`, `3` lit dots/cards), privacy architectural reveal, bottom CTA bloom, light (`rgb(244, 241, 234)`) and dark (`rgb(0, 0, 0)`) themes, zero hidden nodes (`0`), zero console/runtime errors, and zero horizontal overflow at `1440×1000` and `390×844` (plus verified `prefers-reduced-motion: reduce` keeps all content visible with progress bar at `scaleX(0)`).
  - Theme toggle View Transition: verified radial `clipPath` expansion (`1050ms`, `cubic-bezier(0.42, 0, 0.2, 1)`, `::view-transition-new(root)`) centered on the clicked toggle button across `/` (`1084.34px, 45px`), `/login` (`1396px, 44px`), and `/dashboard` (`72.75px, 967px`) in both light → dark and dark → light directions, rapid double-click interruption, clean removal of `theme-transitioning`, `0` console/runtime errors, and instant fallback under `prefers-reduced-motion: reduce`.
  - Collapsible desktop sidebar: verified `Collapse sidebar` (`PanelLeftClose`) and `Expand sidebar` (`PanelLeftOpen`) on `/dashboard` at `1440×1000` and `1024×768` (`268px` expanded ↔ `80px` icon-only rail; content `padding-left: 268px` ↔ `80px`; all 9 navigation icons, brand icon, user initials, theme toggle, and sign-out icon remain visible and interactive with `sr-only` labels and Teleported floating tooltips; `localStorage` persistence across reload; no nav overflow at `768px` height; mobile `390×844` drawer header unaffected; zero horizontal overflow; and `0` console/runtime errors).
  - Responsive layout expansion & compaction: expanded `AppLayout` container to `max-w-[1680px]` (and `LandingPage` to `max-w-[1440px]`), compacted `.card-pad`, `.display-title`, `.stat-value`, `.th`/`.td`, `PageHeader`, and per-page vertical rhythm across all 9 app views; verified in headless Chrome across `1366×768` (`main` `1083px`), `1920×1080` (`main` `1637px`–`1652px` across Dashboard, History, Calendar, Settings, Profile; `LandingPage` `1440px`), `2560×1440` (`main` `1680px`), and `390×844` (`390px`) with zero horizontal overflow and `0` runtime errors (`npm run build` passed: `2347` modules, main JS `218.74 kB` / `80.35 kB` gzip, main CSS `82.76 kB` / `13.44 kB` gzip).
  - Route guards and links: guest `/dashboard` → `/login`, guest `/history` → `/login?redirect=/history`, AuthLayout `"Back to home"` pill and logo → `/`, guest 404 → `/` ("Back to home"), authenticated `/` → `"Open your dashboard"` / `"Dashboard"` CTA, and authenticated `/login` → `/dashboard`.
  - Public release readiness flows (2026-12-19): `cd backend && php artisan test` (**171 passed / 1,812 assertions**), `vendor/bin/pint --test`, `php artisan optimize`, and `cd frontend && npm run build` (**2,354 modules**, main JS **225.61 kB** / **82.39 kB** gzip, main CSS **86.88 kB** / **14.04 kB** gzip) all passed after final edits. Headless Chrome (CDP) against built `frontend/dist` + live Laravel API (`AUTH_REQUIRE_EMAIL_VERIFICATION=true`, `MAIL_MAILER=log`) verified registration redirecting to `/verify-email` notice, guard redirect blocking `/dashboard` until verified, parsing & clicking the real signed verification URL (`VerifyEmail`), `"Verified"` pill in Profile, `"Forgot password?"` on `/login`, parsing & visiting the real reset URL (`/reset-password?token=...`), resetting the password, signing in with the new password, `Password reset` and `Email verified` audit entries, custom HTML/text auth emails (`emails.auth` / `emails.auth_text` with embedded `brand-mark.png`, matching `#f4f1ea` paper + `#161513` ink + `#b34e1f` accent), zero horizontal overflow, and zero console/network errors.
- Production hardening checks (2026-12-20): `cd backend && php artisan test` (**174 passed / 1,832 assertions**), `php vendor/bin/pint --test` passed, `php artisan optimize` + `config/route/view/event:clear` succeeded, `python -c "import yaml..."` validated `docker-compose.yml` and `.github/workflows/tests.yml`, `wsl docker compose config -q` validated the full Compose v2 schema (PHP-FPM + internal Nginx + OPcache + GD, `queue` worker, log rotation), and `wsl bash -n` passed syntax checks on `scripts/backup.sh`, `scripts/restore.sh`, `backend/docker/entrypoint.sh`, and `backend/docker/start-web.sh`. Live container image rebuild (`docker build`) was blocked locally in WSL2 by `docker.sock` group permissions, so the new PHP-FPM runtime and backup scripts run their first full live build on deploy.
- Multi-term archiving, calendar overrides, open-session reminders, Turnstile, monitoring, & strict CSP pass (2026-12-20): `cd backend && php artisan test` (**181 passed / 1,959 assertions**), `php vendor/bin/pint --test` passed, `php artisan optimize` + `config/route/view/event:clear` passed, `cd frontend && npm run build` succeeded (`2,358` modules transformed), `wsl docker compose config -q` validated the updated Compose schema (including the new `scheduler` service and optional `TURNSTILE_*` / `SENTRY_DSN` / `ERROR_ALERT_*` env pass-through), and headless Chrome (CDP) served `frontend/dist` under the strict production `Content-Security-Policy` (`default-src 'self'; script-src 'self' https://challenges.cloudflare.com; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-src 'self' https://challenges.cloudflare.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'`) against a live local API + SQLite database across `/`, `/register`, `/dashboard`, `/settings` (term create/archive), `/calendar` (holiday override), `/profile`, `/attendance`, `/history`, `/activities`, `/reports`, `/audit`, and light/dark theme toggling (`initialDark: true` → `false` → `true`) with **`cspViolationCount: 0`**, **`runtimeErrorCount: 0`**, **`http500Count: 0`**, and **`landingHScroll: false`**. (Turnstile challenge widget rendering against live Cloudflare challenges and external Sentry/UptimeRobot alerting remain gated by host keys when enabled in production `.env`.)
- Interactive analytics charts, saved presets/search, skeletons, ZIP export & account deletion pass (2026-12-20): `cd backend && php artisan test` (**186 passed / 2,071 assertions**), `php vendor/bin/pint --test` passed, `php artisan optimize` + cache clear passed, `cd frontend && npm run build` succeeded (`2,362` modules transformed), and strict-CSP headless Chrome (CDP) against built `frontend/dist` + live API verified `DashboardPage` weekly rendered-vs-target + regular/OT split + punctuality trends (`Weekly` & `Sessions` modes), `ReportsPage` quick presets + charts, `HistoryPage` keyword search + flag filtering + saving a custom filter preset, `ActivitiesPage` keyword search + quick presets, skeleton loading components, `GET /api/profile/export` returning `200` `application/zip`, and full password + `DELETE` confirmed account deletion redirecting cleanly to `/` with **`cspViolationCount: 0`**, **`runtimeErrorCount: 0`**, and **`http500Count: 0`**.
- Google OAuth & TOTP 2FA pass (2026-12-20): `cd backend && php artisan test` (**193 passed / 2,185 assertions**), `php vendor/bin/pint --test` passed, `php artisan optimize` + cache clear passed, `cd frontend && npm run build` succeeded (`2,364` modules transformed), and strict-CSP headless Chrome (CDP) against built `frontend/dist` + live API (`GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET` configured) verified Google Sign-In button rendering on `/login` & `/register` + `?mode=link` link on `/profile`, 2FA QR enrollment (`data:image/svg+xml;base64,...` rendered under strict CSP) confirmed with live RFC 6238 TOTP code generation, 8 recovery codes displayed, `/login` redirecting to `/two-factor` challenge and completing login via single-use recovery code, and password-verified 2FA disable on `/profile` with **`cspViolationCount: 0`**, **`runtimeErrorCount: 0`**, and **`http500Count: 0`**. (Live Google Cloud OAuth consent screen requires `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` in the host `.env`.)
- Progress caching & PWA shell verification pass (2026-12-20): `cd backend && php vendor/bin/pint --test` passed, `cd backend && php artisan test` passed (**203 passed / 2,357 assertions**), `cd frontend && npm run build` succeeded (`2,369` modules transformed in `1.95s`, build-stamping `dist/sw.js`), `wsl docker compose -f docker-compose.yml config -q` + `docker-compose.scale.yml config -q` passed (`exit 0`, with `frontend/nginx.conf` & `frontend/nginx.conf.template` LF-verified), and strict-CSP headless Chrome (CDP) against `frontend/dist` (`manifest-src 'self'; worker-src 'self';`, `/sw.js` `no-cache, no-store, must-revalidate`, `/manifest.webmanifest` `no-cache`) verified `/manifest.webmanifest` icons (`192x192:any`, `512x512:any`, `512x512:maskable`), active/controlling `ServiceWorker` precaching (`12` shell assets under `ojt-shell-13ca44e3fe`), native Chromium `beforeinstallprompt` + enabled `Install app` button, `/api/auth/google/redirect` bypassing the service worker, offline notice banner + cold `/attendance` offline fallback booting cleanly, `/api/me` remaining uncached while offline, zero horizontal overflow across `1440×960` and `390×844`, and **`cspViolationCount: 0`**, **`exceptionCount: 0`**, **`unexpectedConsoleErrorCount: 0`**.
- Google OAuth in-app browser & Workspace error pass (2026-12-21): `cd backend && php vendor/bin/pint --test` passed, `cd backend && php artisan test` passed (**204 passed / 2,367 assertions**), `cd frontend && npm run build` succeeded (`2,370` modules transformed), and strict-CSP headless Chrome (CDP) at `390×844` verified standard Chrome mobile hides the warning while a Messenger Android WebView `User-Agent` renders `"Opened inside Messenger"` + `"Copy page link"` + `/login?oauth_error=...` alert cleanly with zero horizontal overflow.
- Global offline reminder & lie-fi recovery pass (2026-12-21): `cd frontend && npm run build` succeeded (`2,371` modules transformed), and strict-CSP headless Chrome (CDP) at `390×844` verified `OfflineBanner` stays hidden when online across `/`, `/login`, `/privacy-policy`, and `/dashboard`, renders cleanly without overlapping the navbar on `/`, displays with **Retry** on offline `/login?redirect=%2Fdashboard` and automatically restores `/dashboard` when connectivity returns, triggers inside `AppLayout` when `/api/*` fails under simulated lie-fi (`navigator.onLine === true`), and clears cleanly on **Retry** (`0` overflow).
- Admin Users Directory & Support Actions pass (2026-12-30): `cd backend && php vendor/bin/pint --test` passed, `php artisan optimize` + cache clear passed, `php artisan test` passed (**220 passed / 2,685 assertions**), `cd frontend && npm run build` succeeded (`2,380` modules transformed in `1.73s`), and strict-CSP headless Chrome (CDP) verified the `/admin` **Users directory** tab (search/filters, manual email verification, suspend modal with reason + live badge, reactivate) across `1440×960`, `1024×768`, and `390×844` with **`cspCount: 0`**, **`runtimeErrors: 0`**, **`http500Count: 0`**, and zero horizontal overflow.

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
| 10 | `backend/.dockerignore` excluded `docker/`, so `COPY docker/entrypoint.sh` failed the first Compose image build | Removed the `docker` ignore entry; backend image builds successfully |
| 11 | `frontend/.dockerignore` excluded `nginx.conf`, so the nginx stage failed the first Compose image build | Removed the `nginx.conf` ignore entry; frontend image builds successfully |
| 12 | Backend image lacked `pcntl`/`posix`, so Compose's `PHP_CLI_SERVER_WORKERS=4` was ignored with a warning | Installed `pcntl` and `posix` in `backend/Dockerfile`; `docker top` confirms 1 master + 4 workers all as `www-data`, no warning |
| 13 | A Docker daemon restart started `backend` before MySQL was ready; the entrypoint crash-looped on migrations | Added `wait_for_database()` PDO retry loop (`DB_WAIT_ATTEMPTS`, default 60 × 2s) before migrations in `backend/docker/entrypoint.sh`; the MySQL-stop/backend-restart drill stayed up with 0 restarts and recovered healthy |
| 14 | With `core.autocrlf=true` on Windows, POSIX scripts, nginx config, Dockerfiles and Compose file checked out as CRLF | Added root `.gitattributes` forcing `eol=lf` for `*.sh`, `*.conf`, `Dockerfile`, `docker-compose.yml`; normalized working copies |
| 15 | `POST /api/register` returned `"role": null` because the DB default (`student`) was not hydrated onto the fresh model | Added `User::$attributes` default `role = student`; `AuthTest` asserts `data.role = student` (165 tests / 1665 assertions). Found by the Compose smoke test, which now passes |
| 16 | Visiting `/` unauthenticated showed only the AuthLayout sidebar/theme toggle with an empty `RouterView` (no login form): two top-level `/` route records conflicted and the guest layout matched `/` without a child | Moved auth layout routes to `/login` and `/register` with empty-path children, leaving `/` uniquely the protected dashboard so the guard redirects guests to login; verified with headless Chrome (`/`, `/login`, `/register`, `/history`; `npm run build` succeeds) |
| 17 | History correction cards displayed the proposed correction date using its UTC calendar date instead of the policy timezone (a 07:55 Asia/Manila correction on Dec 18 showed "Dec 17") | The proposed date now uses `formatTime(proposed_time_in_at, tz, { month: 'short', day: 'numeric' })`; verified in the history detail modal during the UI redesign browser pass |

## 6. Coverage assessment

**Well covered:** duration math matrix, policy version immutability, duplicate time-in protection, break state machine, correction audit/self-correction semantics, ownership isolation, report totals/CSV/PDF, dashboard/calendar aggregation, auth/session/CSRF/CORS, trusted proxy IP handling, and the Docker Compose stack (nginx SPA + `/api` proxy, MySQL 8.4, `www-data` workers, entrypoint DB-wait recovery, dump→scratch restore drill).

**Partially covered / manual only:** the redesigned UI and strict-CSP SPA flows were verified in headless Chrome across desktop/mobile, light/dark, empty/error states, terms/holidays, reminders, and key modals (section 4), but the CDP verification scripts were disposable and no automated browser E2E (Playwright/Cypress) is checked into the repository; keyboard focus-ring styling was reviewed via CSS/markup rather than exhaustively scripted; Compose was validated via `docker compose config -q` in WSL2 (`docker build` blocked locally by `docker.sock` group permissions) and was not load-tested; MySQL concurrency was exercised functionally but not load-tested; live SMTP delivery, live Cloudflare Turnstile widget challenges, and external Sentry/GlitchTip/webhook alerting depend on production provider credentials and external monitor setup; backup and restore scripts (`scripts/backup.sh`, `scripts/restore.sh`) are in place, while cron/systemd scheduling and `BACKUP_RCLONE_REMOTE` setup remain host-specific.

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

# Docker Compose full stack (requires Docker Engine/Desktop + Compose plugin)
# from repository root; create .env from .env.example and fill APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD
docker compose up --build -d --wait
docker compose ps                    # all healthy; open http://localhost:8080
docker compose logs -f backend
docker compose down -v --rmi local   # remove containers, network, DB volume, locally built images
```

See [06-deployment-and-backup.md](06-deployment-and-backup.md) for full setup and [05-security-review.md](05-security-review.md) for the residual-risk list.
