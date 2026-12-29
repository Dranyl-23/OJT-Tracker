# Security Review

Scope: the split `backend/` (Laravel 13 API) + `frontend/` (Vue 3 SPA) application as it exists after the separation. This is a point-in-time review based on code inspection, automated tests and local smoke runs — not a penetration test or formal audit.

## 1. Authentication and session management

| Control | Implementation |
|---|---|
| Password storage | Laravel `hashed` cast → bcrypt; `BCRYPT_ROUNDS=12` in `.env.example`. Passwords never serialized (`User::$hidden`) or returned in resources. |
| Password strength | Registration/change require ≥8 chars with letters and numbers (`Password::min(8)->letters()->numbers()`); change requires `current_password` and must differ from the old one. |
| Login | `Auth::attempt` via the `web` session guard; generic `auth.failed` error avoids distinguishing unknown email vs wrong password. |
| Password recovery | `POST /api/forgot-password` returns a generic response regardless of account existence (anti-enumeration); `POST /api/reset-password` revokes active DB sessions and rotates `remember_token`. |
| Email verification | Toggleable via `AUTH_REQUIRE_EMAIL_VERIFICATION` (`false` default before SMTP setup; `true` enforces signed verification links via `EnsureEmailIsVerifiedWhenRequired`). Changing account email clears `email_verified_at`. |
| Session fixation | `session()->regenerate()` after login and registration; `invalidate()` + `regenerateToken()` on logout. |
| Session storage | `SESSION_DRIVER=database` (Laravel creates the `sessions` table); optional `SESSION_ENCRYPT=true` (set in Docker Compose, recommended for production). |
| Cookies | Session cookie is `HttpOnly`, `SameSite=Lax`, host-only by default (`SESSION_DOMAIN=null`). `SESSION_PATH=/`; `SESSION_LIFETIME=120` minutes. |
| Transport in production | `SESSION_SECURE_COOKIE=true` is required under HTTPS. The bundled Compose stack is HTTP on `localhost` only and defaults to `false`; override for any real deployment. |
| Logout | Authenticated only; invalidates the session server-side and rotates the CSRF token. |
| CSRF | All API routes live in `routes/web.php` (session + CSRF middleware). Mutations require `X-XSRF-TOKEN` matching the `XSRF-TOKEN` cookie; `GET /api/csrf-cookie` primes the cookie. Missing/wrong token → `419`. |

### Session cookie matrix

| Deployment | `SESSION_DOMAIN` | `SESSION_SECURE_COOKIE` | `SESSION_SAME_SITE` | Notes |
|---|---|---|---|---|
| Local dev (`localhost:5173` → `localhost:8000`) | `null` | `false` | `lax` | Same hostname across ports → same-site cookies. Do not use `127.0.0.1` for one app and `localhost` for the other. |
| Same-origin behind nginx (Compose) | `null` | `false` (HTTP localhost) / `true` (HTTPS) | `lax` | Browser sees one origin; no CORS. |
| Separate subdomains (`app.example.com` + `api.example.com`) | `.example.com` | `true` | `lax` | Same-site (same registrable domain), cookies shared across subdomains. |
| Truly unrelated sites (`app.one.com` + `api.two.com`) | `null` | `true` | `none` | Requires HTTPS; all modern browsers block `SameSite=None` without `Secure`. Avoid this layout if possible. |

## 2. Cross-origin authentication (CORS + credentials)

The SPA sends cookies via axios `withCredentials: true` and echoes CSRF via `withXSRFToken: true` (`frontend/src/services/api.js`). The backend allows credentialed CORS only for `api/*` and only for exact origins from `FRONTEND_URL` (comma-separated; default `http://localhost:5173`).

Controls verified by `backend/tests/Feature/CrossOriginAuthTest.php` and the 25-check cross-origin smoke script:

- Preflight from the allowed origin returns `Access-Control-Allow-Origin`, `Access-Control-Allow-Credentials: true`, and allows `content-type`/`x-xsrf-token`.
- API responses include credentialed CORS headers for the allowed origin.
- `/api/csrf-cookie` returns `204` and sets a **readable** (`HttpOnly=false`) `XSRF-TOKEN` cookie; the session cookie remains `HttpOnly`.
- Stateful login from the SPA origin keeps CORS headers, sets the `HttpOnly`/`SameSite=Lax` session cookie and authenticates subsequent requests.
- Wildcard origins are never configured (CORS spec forbids `*` with credentials; Laravel's config only carries explicit origins).

**Library quirk (documented):** `fruitcake/php-cors` (via Laravel's `HandleCors`) with a **single** configured origin emits `Access-Control-Allow-Origin: <that origin>` unconditionally, even when the request's `Origin` differs. Browsers reject such responses for untrusted origins because the header does not match, and no credentials are leaked to the attacking page. When **two or more** origins are configured the library switches to per-request matching; the test suite verifies that untrusted origins receive no `Access-Control-Allow-Origin` in that mode. Keep `FRONTEND_URL` to origins you control; a wrong entry is equivalent to trusting that origin with credentialed API access (though the attacker still cannot read the victim's cookies or CSRF token cross-site).

## 3. Reverse proxies and client IPs

- `config/trustedproxy.php` reads `TRUSTED_PROXIES` (comma-separated IPs/CIDRs, or `*`), applied in `AppServiceProvider::boot()` via `TrustProxies::at()`. When set, Laravel reads the real client IP and scheme from `X-Forwarded-*` headers.
- Docker Compose sets `TRUSTED_PROXIES: "*"` because the `backend` port is **not published**; only nginx on the private Compose network can reach it. Tests confirm a forwarded IP is recorded in `audit_logs.ip` when the peer is trusted (`127.0.0.1`) and ignored when the peer is untrusted.
- If you ever publish the backend port publicly, do **not** leave `TRUSTED_PROXIES=*`; list the proxy addresses instead.
- In local dev `TRUSTED_PROXIES` is empty (no proxy). PHPUnit sets it to `127.0.0.1`.

## 4. Authorization and ownership

- Every domain table carries `user_id`; controllers scope list queries with `where('user_id', $request->user()->id)`.
- Record-level policies (`AttendanceRecordPolicy`, `AttendanceBreakPolicy`, `AttendanceCorrectionPolicy`, `ActivityLogPolicy`) enforce ownership on show/update/delete/apply/reject/break actions.
- Cross-user access is covered by feature tests (wrong owner gets `403`; foreign/unowned nested IDs are not resolvable).
- `attendance_record_id` on activity creation is validated with an `exists` rule scoped to the caller's records.
- Hidden UI buttons are never the security control; the API re-checks state and ownership on every call.
- `GET /api/audit-logs` returns only the caller's logs; there is no API to update or delete audit rows.
- `user_reviews`: each user can create/edit/delete only their own single review (`user_id` unique); `status` and `moderated_at` are non-fillable and cannot be self-approved; edits automatically reset `approved` reviews back to `pending` and flush the public cache. Public `GET /api/reviews` runs statelessly and exposes only `PublicReviewResource` fields (`id`, `rating`, `headline`, `body`, `display_name`, `display_context`, `published_at` — never `user_id`, email, or private profile fields).
- **Zero-Login Supervisor DTR Verification (`/verify/:token`, `/api/verifications`, `/api/verify-dtr/{token}`):** tokens are 256-bit cryptographically random hex strings (`random_bytes(32)`) returned once on creation and stored strictly as SHA-256 `token_hash` (never plaintext in DB or audit logs). Links expire automatically (`expires_at`, 1–30 days), are owner-revocable while pending, freeze covered `record_ids` plus a canonical SHA-256 `snapshot_hash` so any post-link edit blocks sign-off (`409 verification_records_modified`), and never leak the trainee's email or account internals. Applying a self-correction after approval automatically resets `verification_status` back to `unverified` and clears `verified_at` / `dtr_verification_request_id`. Public endpoints are throttled (`30/min` read, `10/min` decision), CSRF-protected on mutation, and support optional Cloudflare Turnstile verification (`verify_dtr`).
- **Dedicated Operator Admin Console (`/admin/*`, `/api/admin/*`):** served inside its own `AdminLayout` separate from the student app and guarded by `EnsureUserIsAdmin` middleware (`403` for non-admins; frontend `requiresAdmin` route guard redirects non-admins to `/dashboard`). Admin privilege cannot be self-assigned (`role`, `suspended_at`, `suspended_reason`, `is_featured`, and `admin_notes` are non-fillable) and is granted strictly via server-side `php artisan ojt:make-admin <email>` (reversible via `--revoke`), the optional `ADMIN_EMAILS` env allowlist (which also requires verified email whenever `AUTH_REQUIRE_EMAIL_VERIFICATION=true`), or an existing admin using `/api/admin/users/{user}/role` (self-demotion, self-suspension, and self-deletion are blocked with `409`). Suspending an account rotates `remember_token`, purges DB `sessions`, blocks password/2FA/Google logins, and logs out any active session via `EnsureUserIsNotSuspended` (`403 account_suspended`). Admin endpoints are strictly scoped to aggregate platform metrics/growth counts, review moderation (with private `admin_notes` never returned by `/api/reviews`), account status/support actions, live system health & failed-job queue recovery (zero secrets/credentials in runtime metadata), global announcements, and cross-account audit logs whose `before`/`after` JSON snapshots are automatically redacted for private student-domain events (`attendance.*`, `activity.*`, `correction.*`, `profile.*`, `settings.*`, `term.*`, `calendar.*`, `reports.*`) and excluded from keyword search. Every operator mutation writes an audit entry (`admin.*`). One-click 7-day `signed:relative` moderation email links (`GET /api/reviews/moderate/{review}/{decision}`) and `php artisan ojt:reviews` CLI remain available alongside `/admin/reviews`.

## 5. Input validation and output encoding

- Allowlisted validation lives in `app/Http/Requests/*`; controllers only read `$request->validated()` (or specific validated keys). Models use explicit `$fillable` (e.g. `User`: `name`, `email`, `password`), so `role`, `is_self_corrected`, `verification_status` cannot be mass-assigned from profile/activity payloads.
- All database access uses Eloquent/query builder bindings (no raw user-interpolated SQL); `selectRaw('COALESCE(SUM(...))')` uses constants only.
- XSS: Vue templates escape interpolation; a search for `v-html` / `innerHTML` in `frontend/src` found none. Blade is used only for the PDF report and uses `{{ }}` escaping. The nginx CSP enforces `default-src 'self'; script-src 'self' https://challenges.cloudflare.com; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-src 'self' https://challenges.cloudflare.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'` — completely removing `'unsafe-inline'` for both scripts and styles (pre-paint dark mode lives in `public/theme-init.js` and ambient gradients in CSS utility classes).
- Bot protection & error monitoring: `/api/register`, `/api/forgot-password`, and `/api/reset-password` verify `cf-turnstile-response` / `turnstile_token` server-side via Cloudflare `siteverify` (requiring `success === true`, matching `action`, and approved hostnames, failing closed) when `TURNSTILE_ENABLED=true`. Server exceptions and throttled frontend errors (`POST /api/client-errors`) forward deduplicated alerts to Sentry/GlitchTip DSNs, webhooks, or alert email without exposing stack traces to clients.
- CSV export contains only dates, numeric minutes, Yes/No flags and fixed status strings, so user-supplied text cannot trigger spreadsheet formula injection. PDF output escapes names/student profile fields via Blade.
- Strict date/number/timezone validation on all inputs (`date_format:Y-m-d`, `date_format:H:i`, `timezone:all`, bounded integers); duration math is server-side integer minutes. Strings are length-capped to match column sizes.
- Profile photo uploads (`POST /api/profile/avatar`): allowlisted strictly to raster formats (`jpeg`, `png`, `webp`) verified via MIME/extension rules plus `getimagesize()` image-type and dimension checks (`32×32` to `4096×4096` px, `≤ 5 MB`), rejecting SVG and non-image payloads. When GD is available, `AvatarImageService` auto-orients JPEGs, downscales oversized photos (`> 768×768`), preserves PNG/WebP transparency, and re-encodes cleanly to strip EXIF/GPS metadata before saving. Files are stored outside the webroot on Laravel's private `local` disk (`storage/app/private/avatars/{user_id}/{uuid}.{ext}`) or private S3-compatible bucket (`AVATAR_DISK=s3` for Cloudflare R2/S3) without using client filenames, `avatar_path` is non-fillable and hidden from JSON and audit entries, and `GET /api/profile/avatar` streams only the authenticated owner's image inline without exposing storage URLs, setting `X-Content-Type-Options: nosniff` and `Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'none'; script-src 'none'`.
- JSON error responses: validation errors are `422`; domain conflicts are `409` with machine-readable `code`; unexpected exceptions are generic when `APP_DEBUG=false`. `app/Http/Resources` shape all API output (no raw models).

## 6. Rate limiting and abuse resistance

| Surface | Control |
|---|---|
| `POST /api/profile/two-factor/*`, `DELETE /api/profile/two-factor`, `POST /api/two-factor-challenge` | Encrypted TOTP secrets + recovery codes (`encrypted`/`encrypted:array`), 6-digit window replay cache (`90s`), per-user+IP 5-attempt lockout on `/api/two-factor-challenge`, owner verification before recovery regeneration or 2FA disable |
| `GET /api/auth/google/*` | Socialite stateful CSRF `state`, `email_verified` enforcement before account matching/linking, routes 2FA-enabled accounts through `/two-factor` challenge before login |
| Registration / Forgot / Reset / Resend verify | `throttle:6,1` (6/min per client) |
| Signed email verification click | `throttle:10,1` + `signed:relative` (`APP_KEY` HMAC) |
| Login | 5 failed attempts per 60 seconds per lowercased email + IP, cleared on success; bcrypt cost 12 |
| Time in / Time out | `throttle:30,1` per user |
| Break start / end | `throttle:60,1` per user |
| Correction requests | `throttle:20,1` per user |
| Profile avatar upload / delete | `throttle:20,1` per user |
| Profile review save / delete | `throttle:10,1` per user |
| Signed review moderation click | `throttle:20,1` + `signed:relative` (`APP_KEY` HMAC, 7-day expiry) |
| Duplicate Time In | Row lock + invariant (`409 already_timed_in`), also protects against concurrent double-submits |
| Exports | Authenticated owner only; report queries scoped by `user_id` |

No public endpoint exposes another user's data, and the health endpoint reveals only `status`/`database` (no credentials or versions).

## 7. Secrets, configuration and dependencies

- `.env` files and `APP_KEY` are not committed; `.env.example` templates are committed without secrets (`APP_KEY=` blank, blank DB passwords). Root `.env.example` is for Compose only.
- `APP_DEBUG=false` and `APP_ENV=production` in Compose; Laravel Boost is a dev-only package excluded by `composer install --no-dev` in `backend/Dockerfile`, and its browser logger only activates in local/debug environments. `BOOST_ENABLED=false` is documented for extra safety.
- No demo/test accounts: `DatabaseSeeder::run()` is intentionally empty (removed the scaffold's `test@example.com` user). Tests create ephemeral fixtures with factories on in-memory SQLite.
- Dependency lockfiles (`backend/composer.lock`, `frontend/package-lock.json`) are committed; Docker builds use lockfiles (`composer install`, `npm ci`).
- Frontend build exposes only `VITE_API_BASE_URL` (a public URL), never secrets.

## 8. Infrastructure controls

- `frontend/nginx.conf` adds `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, and a strict CSP (`default-src 'self'; script-src 'self' https://challenges.cloudflare.com; style-src 'self'`, `object-src 'none'`, `frame-ancestors 'none'`, `form-action 'self'`, without `'unsafe-inline'`). Only `/assets/*` is long-cached/immutable; `index.html` is `no-cache`.
- nginx proxies only `/api/*` to `backend:8000`; `php-fpm` and internal `nginx` run request-handling worker pools unprivileged as `www-data`, while `queue` and `scheduler` drop upfront to `www-data` via `su-exec` with Docker `json-file` log rotation (`10m × 3`) and are not published to the host in Compose. MySQL is also internal-only with a named volume.
- In Compose, `SESSION_ENCRYPT=true` encrypts session payloads at rest in the `sessions` table.
- HTTPS/TLS must be terminated in front of nginx in production (or configured inside nginx); see [06-deployment-and-backup.md](06-deployment-and-backup.md).

## 9. Residual risks and unresolved items

1. **Docker Compose validated in WSL2 only.** Docker Engine 29.1.3 + Compose 2.40.3 in WSL2 Ubuntu 26.04 built and ran the full stack: all three services reached healthy, 41/41 smoke checks passed through nginx, a MySQL outage/restart drill recovered without a crash loop, and a dump→scratch restore drill matched non-session row counts. Docker Desktop was not available on the authoring Windows host, so Docker Desktop-specific networking/volumes and production traffic/load remain untested; treat the first run on the target host as a deployment check.
2. **Compose runtime upgraded to `php-fpm` + `nginx` + OPcache; `artisan serve` remains dev-only.** `backend/Dockerfile` now runs `php:8.4-fpm-alpine` behind internal `nginx` with OPcache enabled and a dedicated `queue` container for outbound mail. The updated Compose file passed `docker compose config -q` schema validation, while building and running the updated container images on the target host serves as deployment verification.
3. **No HTTPS in the bundled Compose file.** TLS is expected at a host/edge reverse proxy. When adding one, set `SESSION_SECURE_COOKIE=true`, `APP_URL=https://...`, `FRONTEND_URL=https://...`. (`frontend/nginx.conf` preserves incoming `X-Forwarded-Proto` when present, falling back to `$scheme`.)
4. **Strict CSP enforced without `'unsafe-inline'`.** Pre-paint theme initialization runs from `/theme-init.js` and ambient glows live in `app.css` utilities, allowing `script-src 'self' https://challenges.cloudflare.com` and `style-src 'self'` across the SPA. Verified in headless Chrome with zero `securitypolicyviolation` events across landing, auth, dashboard, calendar, settings, profile, and theme transitions.
5. **Self-approved corrections vs. supervisor-verified records.** The owner can still apply self-corrections; those records are explicitly marked `is_self_corrected = true` and `verification_status = unverified` in the UI, API, and PDFs (and any post-approval correction automatically clears `verified_at` / resets status to `unverified`). Host supervisors and OJT advisers can digitally verify and sign off any date range via zero-login, time-limited, snapshot-locked verification links (`/verify/:token`); dedicated institutional supervisor login portals with multi-student cohort dashboards remain optional future scope.
6. **Remaining account lifecycle gaps** (by scope): no active device/session list UI (Google OAuth onboarding/linking, TOTP 2FA with recovery codes, password reset, email verification, ZIP data export, and self-service permanent account deletion are implemented; registration's unique-email validation still reveals whether an email exists).
7. **Audit durability depends on database operators.** Audit rows are append-only through the API and survive user/record deletion via `nullOnDelete`, but a database administrator can still alter them; no hash-chaining or external log shipping is implemented.
8. **Cookie-related edge cases:** session lifetime is 120 minutes (sliding); there is no explicit remember-me hardening beyond Laravel defaults. Running dev with mixed `localhost`/`127.0.0.1` breaks cookies (documented).
9. **Rate limiting uses the database cache store** in production, so limits are per-database, not distributed; fine for a single-user tracker, revisit behind multiple app servers.
10. **Dependency vulnerability scans** (`composer audit`, `npm audit`) and a load/concurrency test on MySQL were not part of this pass; the row-lock invariant is covered by code review and functional tests only.
11. **Security headers are only applied by nginx**, not by Vite dev server or direct API access. Ensure the production edge uses the provided nginx config (or equivalent).
12. **Backup scripts added; host scheduling still operator-configured.** `scripts/backup.sh` and `scripts/restore.sh` automate verified compressed MySQL + `backend_storage` snapshots, SHA-256 checks, retention pruning, and optional `rclone` off-site sync, but enabling cron/systemd timers and configuring an off-VPS `rclone` remote still requires host setup.
