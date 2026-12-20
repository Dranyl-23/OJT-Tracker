# Architecture Overview

## 1. Context

Two independently runnable applications live in one repository and communicate over HTTP:

- **`backend/`** — an API-only Laravel 13 application. It owns the database, session authentication, CSRF, validation, authorization policies, domain services, reports and the audit trail. Blade is used only for the DomPDF report template. It no longer serves a SPA shell.
- **`frontend/`** — a standalone Vue 3 single-page application (Vite 8, Pinia, Vue Router, Tailwind CSS 4, axios) with its own `package.json`, build config, fonts and environment files.

```
Local development (two processes, two origins)
┌──────────────────────────────┐        credentialed XHR + cookies        ┌──────────────────────────────┐
│ Vite dev server  :5173       │  ─────────────────────────────────────▶  │ Laravel API  :8000           │
│ frontend/ (Vue 3 SPA)        │  ◀─────────────────────────────────────  │ /api/* (session + CSRF)      │
└──────────────────────────────┘   CORS allowlist from FRONTEND_URL       └──────────────┬───────────────┘
                                                                                          │ Eloquent
                                                                                          ▼
                                                                                     MySQL (InnoDB)

Docker Compose / production-style (one public origin)
┌──────────────────────────────────────────────┐        ┌────────────────────────────────┐       ┌─────────┐
│ nginx  :8080                                 │        │ backend  :8000                 │       │ mysql   │
│  /assets/*, /  → built SPA (frontend/dist)   │  /api  │ nginx → php-fpm 8.4 + OPcache  │──────▶│  8.4    │
│  /api/*        → proxy_pass backend:8000     │ ─────▶ │ + GD (avatar optimization)     │       └────▲────┘
└──────────────────────────────────────────────┘        └────────────────────────────────┘            │
                                                        ┌────────────────────────────────┐            │
                                                        │ queue worker (artisan queue)   │────────────┘
                                                        │ async auth email delivery      │
                                                        └────────────────────────────────┘
```

## 2. ADR-001: Separate `backend/` and `frontend/` apps, keeping session-cookie auth

**Decision (owner-confirmed):** split the former monolith into `backend/` (Laravel API only) and `frontend/` (Vue SPA). Keep Laravel's session guard instead of switching to bearer tokens. Local dev runs two processes on `localhost:8000` and `localhost:5173` with CORS allowed to carry credentials; Docker Compose serves both behind one nginx origin so the browser only sees `http://localhost:8080`.

**Why:**

- Clear ownership and independent toolchains: PHP/Composer dependencies and tests live only in `backend/`; npm/Vite dependencies and build live only in `frontend/`. Either can be deployed or scaled on its own.
- Session cookies stay `HttpOnly`, so no bearer token is stored in JavaScript-readable storage.
- The backend test suite and route behaviour stay unchanged in substance: API routes still live in `routes/web.php` under `/api` so they keep the `web` middleware group (StartSession + CSRF).
- Same-origin proxying in deployment avoids third-party cookie restrictions; CORS exists for local dev and split-origin deployments.

**How auth crosses origins:**

- `GET /api/csrf-cookie` returns `204` and starts the session, causing Laravel to queue the readable `XSRF-TOKEN` cookie. The SPA calls this before login/register/logout (`ensureCsrfCookie()` in `frontend/src/services/api.js`).
- axios uses `withCredentials: true` and `withXSRFToken: true`; it echoes `XSRF-TOKEN` back as `X-XSRF-TOKEN`, which Laravel's `VerifyCsrfToken` checks. Missing/invalid token → `419`.
- `config/cors.php` reads `FRONTEND_URL` (comma-separated exact origins) and scopes CORS to `api/*` with `supports_credentials => true`.
- In local dev both apps use hostname `localhost` on different ports, so cookies are same-site and shared across ports. Use `localhost` for both — never mix `localhost` and `127.0.0.1`.
- In Compose, nginx proxies `/api/*` to `backend:8000` on the same origin as the SPA, so no CORS preflight is needed; `TRUSTED_PROXIES` (see `config/trustedproxy.php`) lets Laravel read the real client IP from `X-Forwarded-For`.
- Production HTTPS options for cookies (`SESSION_DOMAIN`, `SESSION_SECURE_COOKIE`, `SESSION_SAME_SITE`) are documented in [05-security-review.md](05-security-review.md) and [06-deployment-and-backup.md](06-deployment-and-backup.md).

**Alternatives rejected:** Sanctum personal access tokens (token storage/rotation complexity, larger test rewrite); Laravel serving the built SPA from `public/` (single runtime like before, but not independently deployable).

## 3. Module boundaries

| Layer | Location | Responsibility |
|---|---|---|
| HTTP | `backend/app/Http/Controllers/Api` | Thin orchestration only |
| Validation | `backend/app/Http/Requests` | Allowlisted input rules |
| Authorization | `backend/app/Policies` | Record ownership checks |
| Domain | `backend/app/Services` | Business rules and all duration math |
| Models | `backend/app/Models` | Relationships, casts, scopes (no business calculations) |
| Serialization | `backend/app/Http/Resources` | Stable JSON shapes |
| Framework config | `backend/bootstrap/app.php`, `backend/config/*` | JSON error rendering, CORS, session, trusted proxies |
| Routes | `backend/routes/web.php` | JSON API under `/api` (session + CSRF group) |
| Report view | `backend/resources/views/reports/attendance_pdf.blade.php` | Blade used only for domPDF markup |
| SPA | `frontend/src` | Views, client state, API wrappers, formatting; no authoritative math |

Dependency direction: Controller → Request → Service → Model. Models never call services; the frontend never decides rendered minutes.

## 4. Request lifecycle and transport

### Local dev (`http://localhost:5173` → `http://localhost:8000`)

1. Browser loads `frontend/index.html` from Vite (dev server has SPA fallback for history routes).
2. Before a mutating request the SPA checks for an `XSRF-TOKEN` cookie; if missing it calls `GET /api/csrf-cookie` (204, sets `XSRF-TOKEN`; the session cookie is `HttpOnly`, `SameSite=Lax`, host-only).
3. Cross-origin JSON requests trigger a CORS preflight; Laravel's `HandleCors` middleware answers `OPTIONS` for the configured origin with `Access-Control-Allow-Origin`, `Access-Control-Allow-Credentials: true`, methods and headers.
4. axios sends cookies (`withCredentials`) and `X-XSRF-TOKEN`; Laravel authenticates the session and returns JSON with credentialed CORS headers.
5. `401` on any API response dispatches `ojt:unauthenticated`, which resets the Pinia auth store and routes to login. `419` is normalized to a session-expired message.

### Docker Compose / same-origin deployment

1. nginx serves static files from `frontend/dist` with SPA fallback to `/index.html`.
2. `/api/*` is reverse-proxied unchanged to `backend:8000`; the browser sees one origin, so cookies are first-party without CORS.
3. nginx sets `Host`, `X-Real-IP`, `X-Forwarded-For`, `X-Forwarded-Proto/Host/Port`; `TRUSTED_PROXIES="*"` is set in Compose because the backend port is not published outside the Compose network.

### Middleware and errors

`backend/bootstrap/app.php` renders JSON exceptions for `api/*` or JSON requests, and maps `ConflictException` to `409` with `{ "message", "code" }`. Validation failures return `422` with `message` + `errors`; unauthenticated requests `401`; unauthorized policy checks `403`; unmatched records `404`; rate limits `429`; missing CSRF `419`. With `APP_DEBUG=false` no stack traces or SQL details are exposed.

## 5. Attendance domain flow

### Time In (`AttendanceService::timeIn`)

1. Authorize the authenticated user.
2. Inside `DB::transaction`, lock the user row (`SELECT … FOR UPDATE`) to serialize concurrent attendance actions for that user.
3. Reject with `409` (`already_timed_in`) if an open session already exists.
4. Read the user's latest policy version (the active one).
5. Generate `time_in_at = now('UTC')`, derive `attendance_date` in the policy timezone.
6. Compute the late flag against shift start + grace minutes in the policy timezone.
7. Create the record (`status = open`) and an audit entry.

### Breaks (`manual` policy only)

- Break start → new `attendance_breaks` row with server `break_start_at`.
- Break end → set server `break_end_at` on the session's single open break.
- Validation: session must be open, policy must allow manual breaks, break end after start, no overlapping break intervals, break contained in `[time_in_at, now]`.

### Time Out (`AttendanceService::timeOut`)

1. Lock the user row, then lock the open record.
2. Reject `409` if no open session or if a break is still open.
3. `time_out_at = now('UTC')`.
4. Call `DutyHoursCalculatorService` with the record's **own policy snapshot**, time in/out, and breaks.
5. Persist gross, break, net, rendered, regular, overtime minutes and status `completed`; write audit entry.

### Duty hours calculation (authoritative, integer minutes)

```
gross      = floor((time_out - time_in) / 60s)
break      = none → 0
             fixed → deductible ? min(fixed_break_minutes, gross) : 0
             manual → deductible ? Σ floor(break_end - break_start) : 0
net        = max(0, gross - break)
rendered   = round_policy(net)            // none | floor | nearest | ceiling, increment
overtime   = overtime_enabled ? max(0, rendered - daily_regular_minutes) : 0
regular    = rendered - overtime
```

- Elapsed time uses full UTC timestamps, so overnight shifts are handled naturally.
- DST is handled by `CarbonImmutable` in the policy timezone for business dates and late flags.
- Incomplete (open) sessions have no rendered minutes and are never counted.

### Correction flow (`AttendanceCorrectionService`)

1. `request`: owner submits proposed time in/out (and proposed manual breaks when policy is manual) + required reason. The service snapshots the current record and breaks into `original_snapshot` (JSON). Status `pending`.
2. `apply`: owner (self-approved until supervisors exist) → recompute with the record's original policy, update the record, set `is_self_corrected = true`, reset `verification_status = unverified`, set `applied_at`, snapshot the new values into the audit log. Status `applied`.
3. `reject`: mark `rejected` with optional review note and audit entry.
4. Applied corrections never delete the original snapshot; the audit trail links both.

### Progress (`OjtProgressService` & `ProgressCacheService`)

- `required = active.required_minutes`; `rendered = Σ completed.rendered_minutes` for the owner.
- `remaining = max(0, required - rendered)`; `excess = max(0, rendered - required)`.
- Per-user/term completed aggregates (`sessions`, `gross/break/net/rendered/regular/overtime`, late/self-corrected counts) and calendar override maps are cached via `ProgressCacheService` (6 h TTL, falling back transparently to SQL if the cache store is unavailable) and invalidated after transaction commit on Time In/Out, break start/end, correction apply/reject, policy version save, term changes, calendar override edits/deletions, and account deletion. Date-dependent progress percentages and `estimate()` projections stay live across timezone boundaries and midnights.
- Completion estimate:
  - Requires `workdays` non-empty and a shift whose scheduled minutes (shift duration minus fixed deductible break) > 0.
  - Projects scheduled workdays forward from the next working day, skipping days already worked.
  - Returns `{ available, projected_date, minutes_per_day, workdays_needed, assumptions[] }` or `{ available: false, reason }`.
  - Always lists assumptions (policy version, scheduled minutes/day, no absences/overtime, current date).

## 6. Versioned policy (ADR-002)

`ojt_policies` rows are immutable snapshots. `PUT /api/settings` compares the requested values with the active version:

- no change → no new row (`meta.created = false`);
- any change → insert version `N+1` and make it active.

Every attendance record stores `ojt_policy_id`, and Time Out/Corrections recalculate with that record's policy. Changing settings therefore never rewrites historical attendance.

## 7. Database entity overview

```
users ─┬─ student_profiles (1:1)
       ├─ ojt_policies (1:N, versioned)
       ├─ attendance_records (1:N) ─┬─ attendance_breaks (1:N)
       │                            └─ attendance_corrections (1:N)
       ├─ activity_logs (1:N) ──(nullable)──▶ attendance_records
       └─ audit_logs (1:N as actor/owner, no cascade)
```

Full column-level schema: [03-database-schema.md](03-database-schema.md).

## 8. API conventions

- Base path `/api`, JSON only. Session auth (`web` guard) + CSRF for every mutating request.
- Success: single resource `{ "data": {...} }`; collections `{ "data": [...], "links": {...}, "meta": { current_page, last_page, per_page, total, ... } }` (Laravel resource collection pagination; controllers append pagination links/meta).
- Errors: `{ "message": "...", "errors": { "field": ["..."] } }` for validation, `{ "message": "...", "code": "..." }` for state conflicts, with 401, 403, 404, 409, 419, 422, 429 as applicable.
- Full inventory with payloads: [04-api-reference.md](04-api-reference.md).

## 9. Frontend architecture

```
frontend/
  index.html              app mount point + pre-paint dark-mode bootstrap + inline SVG favicon
  vite.config.js          Vue + Tailwind plugins, @ alias, dev :5173, preview :4173 with /api proxy
  .env.development        VITE_API_BASE_URL=http://localhost:8000/api
  .env.production         VITE_API_BASE_URL=/api
  nginx.conf              production SPA + /api reverse proxy
  src/
    app.js                imports app.css, createApp + Pinia + Router
    App.vue               RouterView + ToastHost + NotificationDialog
    assets/css/app.css    Tailwind 4 entry, self-hosted Geist @font-face, design tokens, components, dark theme
    assets/fonts/         Geist variable woff2 (latin + latin-ext)
    router/index.js       public landing (/), guestOnly (/login, /register), requiresAuth (/dashboard, ...)
    services/api.js       axios instance (base URL from env), CSRF cookie priming, 401 handling
    services/endpoints.js per-module API wrappers
    stores/auth.js        session user, login/register/logout, CSRF priming
    stores/ui.js          toasts + notification dialog + theme (light/dark) with radial View Transition and persisted desktop icon-rail sidebar collapse
    layouts/              AppLayout (collapsible 268px→80px icon-rail desktop sidebar + mobile nav), AuthLayout (editorial split panel)
    components/           PageHeader, NavMenu, UiModal, ConfirmDialog, NotificationDialog, EmptyState,
                          ErrorState, LoadingState, ProgressRing, Spinner, ToastHost,
                          UiDatePicker, UiTimePicker, UiSelect, UiRadioGroup
    pages/                Landing, Login, Register, Dashboard, Attendance, History,
                          Calendar, Activities, Reports, Settings, Profile, Audit, NotFound
    utils/format.js       minutes → "12h 30m", dates, labels
```

- Visual design: a warm editorial system driven by semantic CSS variables in `app.css` (paper `#F4F1EA` / ink `#161513` light; true-black `#000` with `#0E0E0E` cards dark; hairline borders; restrained warm accent `#B34E1F` / `#FF9A5C`) mapped through Tailwind 4 `@theme inline`. Typography is self-hosted **Geist** (variable 300–700, `woff2`) bundled by Vite, so there are no third-party font requests and the CSP stays `'self'`-only for fonts. `index.html` and `ui.js` keep `color-scheme`, root background and `meta[name="theme-color"]` in sync with the stored theme; the public landing page (`/`) uses GSAP + ScrollTrigger (wrapped in `gsap.matchMedia`) and all motion respects `prefers-reduced-motion`.
- No business calculations on the client. The active-session timer is a display-only elapsed clock derived from the server's `time_in_at`.
- Pending states disable Time In/Out buttons to prevent accidental double submits; the server remains the final guard (409 on duplicates).
- Server state is reconciled after every mutation by re-fetching the authoritative resource.
- The app is served as static files from `frontend/dist` after `npm run build`; Vite preview (`:4173`) proxies `/api` to `:8000` to mirror nginx locally.

## 10. Security boundaries

- All `/api/*` routes except health, CSRF cookie, login, and register require authentication.
- Ownership is enforced in policies and in every scoped query; hidden UI controls are never the control.
- Auth and attendance mutations are rate-limited.
- CORS is an exact-origin allowlist with credentials only for `api/*`; CSRF token required on mutations.
- Exports stream only the authenticated owner's eligible records.
- See [05-security-review.md](05-security-review.md).

## 11. Phased delivery mapping

| Phase | Status in this pass |
|---|---|
| 1 Discovery | Document set; owner answered blocking questions. |
| 2 Foundation | Auth, profile, student profile, versioned policy, policies, tests. |
| 3 Attendance domain | Time In/Out, breaks, calculator, duplicate protection, corrections, audit, tests. |
| 4 UX | All pages wired to the real API; loading/empty/error/success states. |
| 5 Verification | PHPUnit unit + feature suites (174 tests / 1832 assertions), pre-split monolith smoke (31 checks), cross-origin split dev smoke (25), same-origin preview smoke (15), Docker Compose smoke (41), production build, and headless-Chrome verification passes (light/dark, desktop/mobile, empty/error states, landing/auth navigation, avatar upload & preview, password reset & email verification, branded emails). |
| 6 Release | Split layout, CORS/CSRF config, trusted proxies, Docker Compose + nginx (validated in WSL2 Docker Engine), dev scripts, deployment/backup guide, security review, user guide, test report. |
