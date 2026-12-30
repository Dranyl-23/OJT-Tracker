# API Reference

Base URL:

- Local dev: `http://localhost:8000/api` (the SPA config sets this in `frontend/.env.development`)
- Same-origin deployment (Docker Compose / nginx): `/api` (see `frontend/.env.production`)
- Split-origin deployment: `https://api.example.com/api` (add the SPA origin to `FRONTEND_URL`)

All requests and responses are JSON unless noted (reports export and `204` responses). Send `Accept: application/json`; the SPA also sends `X-Requested-With: XMLHttpRequest`.

## Authentication, cookies and CSRF

- **Session cookie auth** uses Laravel's `web` guard. The session cookie is `HttpOnly`, `SameSite=Lax` by default.
- **CSRF**: every mutating request (`POST`, `PUT`, `PATCH`, `DELETE`) must include the `X-XSRF-TOKEN` header whose value is the URL-decoded `XSRF-TOKEN` cookie. Get the cookie by calling `GET /api/csrf-cookie` first.
- **Browser clients** must use `withCredentials: true`. In local dev, requests from `http://localhost:5173` to `http://localhost:8000` are cross-origin: the server answers `OPTIONS` preflights for origins listed in `FRONTEND_URL` with `Access-Control-Allow-Credentials: true`. Same-origin deployments behind nginx need no CORS.
- Missing/expired CSRF token → `419`; missing/expired session on a protected route → `401`.

### Standard response shapes

Single resource:

```json
{ "data": { "...": "..." } }
```

Paginated collection (Laravel resource collection):

```json
{
  "data": [],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 10, "total": 0 }
}
```

Validation error (`422`):

```json
{ "message": "The given data was invalid.", "errors": { "field": ["First error message."] } }
```

State conflict (`409`) thrown by domain services:

```json
{ "message": "You already have an active duty session...", "code": "already_timed_in" }
```

Known conflict codes: `already_timed_in`, `no_open_session`, `open_break`, `breaks_not_enabled`, `session_not_open`, `break_already_open`, `break_already_ended`, `invalid_clock`, `correction_requires_completed`, `correction_not_applicable`, `correction_already_reviewed`, `invalid_correction`, `term_archived`, `term_not_archived`, `term_already_archived`, `term_has_open_session`, `no_active_term`, `email_already_verified`, `two_factor_not_enabled`, `cannot_suspend_self`, `cannot_demote_self`, `cannot_delete_self`, `no_completed_sessions_in_range`, `verification_already_finalized`, `verification_expired`, `verification_records_modified`.

**Term scoping:** Authenticated endpoints accept optional `?term_id=<id>` query or `X-OJT-Term: <id>` header to inspect or act on a specific OJT term owned by the caller (omitting it targets the active term). Write endpoints reject archived terms with `409 term_archived`.

Other statuses: `403` not the record owner; `404` record not found; `429` rate limit exceeded (auth/attendance throttles).

Timestamps are ISO-8601 UTC (e.g. `2026-12-19T03:51:11Z`); business dates are `YYYY-MM-DD` in the policy timezone (`Asia/Manila` by default). All durations are integer **minutes**.

## Rate limits

| Scope | Limit |
|---|---|
| `POST /api/register` | `throttle:6,1` (6 requests/minute per client) |
| `POST /api/forgot-password`, `POST /api/reset-password`, `POST /api/email/verification-notification` | `throttle:6,1` |
| `GET /api/email/verify/{id}/{hash}` | `throttle:10,1` + `signed:relative` |
| `POST /api/login` | 5 failed attempts per minute per email + IP (cleared on success); `429`/validation lockout message after that |
| `POST /api/attendance/time-in`, `POST /api/attendance/time-out` | `throttle:30,1` |
| `POST /api/attendance/{attendance}/breaks`, `PATCH /api/attendance/breaks/{break}/end` | `throttle:60,1` |
| `POST /api/attendance/{attendance}/corrections` | `throttle:20,1` |
| `POST /api/profile/avatar`, `DELETE /api/profile/avatar` | `throttle:20,1` |
| `PUT /api/profile/review`, `DELETE /api/profile/review` | `throttle:10,1` |
| `GET /api/reviews/moderate/{review}/{decision}` | `throttle:20,1` + `signed:relative` |
| `POST /api/admin/reviews/{review}/moderate` | `throttle:60,1` (`admin` role / `ADMIN_EMAILS`) |
| `DELETE /api/admin/reviews/{review}` | `throttle:30,1` (`admin` role / `ADMIN_EMAILS`) |
| `POST /api/client-errors` | `throttle:15,1` |

Authenticated throttles are keyed per user.

## Health, runtime config, telemetry and CSRF

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/health` | Public | Checks database (`select 1`), private avatar storage disk, and Redis (when `session.driver`, `cache.default`, or `queue.default` is `redis`, else `"skipped"`). `200` → `{ "status": "ok", "database": "ok", "storage": "ok", "redis": "ok"|"skipped", "timestamp": "..." }`; `503` → `{ "status": "error", "database": "...", "storage": "...", "redis": "..." }`. |
| GET | `/api/config` | Public | Exposes non-secret SPA runtime configuration: `{ "data": { "turnstile": { "enabled": bool, "site_key": string\|null }, "oauth": { "google": bool }, "client_error_reporting": bool } }`. |
| GET | `/api/reviews` | Public (stateless) | Cached (10 min) list of `approved` user reviews (ordered `is_featured DESC, moderated_at DESC`) for the landing page without setting session cookies or exposing emails/`user_id`/`admin_notes`: `{ "data": [PublicReview (includes nullable `avatar_url` when opted in)], "meta": { "count": int, "average_rating": float\|null } }`. |
| GET | `/api/reviews/{review}/avatar` | Public (stateless, `throttle:120,1`) | Streams the reviewer's profile image inline (`nosniff`, restrictive CSP) **only** when `status = approved`, `show_avatar = true`, and the author is not suspended; returns `404` otherwise without leaking `user_id` or storage paths. |
| GET | `/api/announcements/active` | Public (stateless) | Cached (2 min) list of currently live global announcements (`?scope=public` returns `audience=all`; `?scope=app` returns `audience in [all, authenticated]`) without setting session cookies: `{ "data": [Announcement] }`. |
| GET | `/api/verify-dtr/{token}` | Public (stateless, `throttle:30,1`) | Resolves a SHA-256 hashed verification token into a supervisor-safe DTR review packet (trainee report header, frozen AM/PM DTR rows, weekly activities, `effective_status`, `is_stale`, and completed review certificate if finalized; zero student email/PII). **`200`** / **`404`** |
| POST | `/api/verify-dtr/{token}/decision` | Public (CSRF, `throttle:10,1`) | Zero-login supervisor sign-off (`decision`: `approve` \| `reject`, `reviewer_name`, `reviewer_title`, optional `reviewer_email`, `reviewer_remarks` required on `reject`, `attested: true`, optional Turnstile). Rejects finalized (`409 verification_already_finalized`), expired (`409 verification_expired`), or modified-record (`409 verification_records_modified`) links. Approval flips covered rows to `verified`, audits `verification.approved`, and queues confirmation emails. **`200`** |
| GET | `/api/reviews/moderate/{review}/{decision}` | Signed URL (`signed:relative`) | One-click operator link emailed on review submit/update (`decision`: `approve` \| `reject`). Updates status, flushes public review cache, and returns JSON (`Accept: application/json`) or redirects browser to `{FRONTEND_URL}/?review_moderated={status}`. |
| POST | `/api/client-errors` | Public (`throttle:15,1`) | Accepts validated frontend runtime errors (`message` ≤1000, optional `source`, `stack`, `route`, `component`, `level`), logs warning, and forwards deduplicated alerts when `SENTRY_DSN` / `ERROR_ALERT_EMAIL` / `ERROR_ALERT_WEBHOOK_URL` is configured (`202`). |
| GET | `/api/csrf-cookie` | Public (`web` middleware) | `204 No Content`. Starts the session and queues the readable `XSRF-TOKEN` cookie. Call before the first guest mutation (login/register). |

## Authentication

| Method | Path | Auth | Body / notes |
|---|---|---|---|
| POST | `/api/register` | Guest | `name` (required, ≤120), `email` (required, email, ≤190, unique, normalized lowercase), `password` (required, confirmed, ≥8 with letters + numbers). Creates the user, initial policy version 1 (`required_minutes = 29160`, `Asia/Manila`, Mon–Fri, fixed 60-min deductible break, no overtime), logs `auth.registered`, logs the user in and regenerates the session. If `AUTH_REQUIRE_EMAIL_VERIFICATION=true`, also sends a signed verification link (`auth.verification_sent`). **`201`** `{ "data": User }`. |
| POST | `/api/login` | Guest | `email` (required, email), `password` (required). Optional `remember` boolean. When 2FA is active, stages a 10-minute session challenge without logging in and returns **`200`** `{ "two_factor": true }`. Otherwise logs in, regenerates the session, and logs `auth.login` (**`200`** `{ "data": User }`). Invalid credentials `422` on `email`; throttling message included when locked out. |
| POST | `/api/two-factor-challenge` | Guest | Throttled (`10/min` route, 5 wrong tries per user+IP lockout). Completes pending session login (`two_factor` challenge) via 6-digit TOTP `code` (with 90s replay protection) or single-use `recovery_code`. Logs `auth.login` (`two_factor: true`). **`200`** `{ "data": User, "redirect": string\|null }`. |
| GET | `/api/auth/google/redirect` | Public | Starts Google OAuth redirect via Socialite (`?redirect=` optional relative target; `?mode=link` links Google to an authenticated user). Redirects to `{FRONTEND_URL}/login?oauth_error=...` if OAuth is disabled. |
| GET | `/api/auth/google/callback` | Public | Handles Google OAuth callback, distinguishes Google Workspace `error` codes and `InvalidStateException` in-app WebView session loss with targeted Chrome/Safari or email guidance, enforces `email_verified`, creates/links user & initial policy cleanly (`password = null` for new Google users), routes through `/two-factor` if 2FA is enabled, or signs in and redirects to `{FRONTEND_URL}/dashboard` (or `/profile?google_linked=1` when linking). |
| POST | `/api/forgot-password` | Guest | `email` (required, email, ≤190). When a matching account exists, emails a reset link targeting `{FRONTEND_URL}/reset-password?token=...&email=...` and logs `auth.password_reset_requested`. Always returns a generic **`200`** `{ "message": "..." }` to prevent email enumeration. |
| POST | `/api/reset-password` | Guest | `token` (required), `email` (required, email, ≤190), `password` (required, confirmed, ≥8 with letters + numbers). Updates password, rotates `remember_token`, invalidates active DB sessions, logs `auth.password_reset`. **`200`** `{ "message": "..." }`; invalid/expired token → `422`. |
| POST | `/api/logout` | Required | Logs `auth.logout`, logs out the `web` guard, invalidates the session and regenerates the CSRF token. **`200`** `{ "message": "Logged out." }`. |
| GET | `/api/me` | Required | **`200`** `{ "data": User }` with `student_profile` loaded. |
| POST | `/api/email/verification-notification` | Required | Resends verification email targeting `{FRONTEND_URL}/verify-email?...` and logs `auth.verification_sent`. **`200`** `{ "message": "..." }`. |
| GET | `/api/email/verify/{id}/{hash}` | Signed URL | `signed:relative` query params (`expires`, `signature`). Marks user verified, fires `Verified`, logs `auth.email_verified`. **`200`** `{ "message": "...", "verified": true }`; invalid signature/hash → `403`. |

When `AUTH_REQUIRE_EMAIL_VERIFICATION=true`, unverified authenticated users still access `GET /api/me`, `POST /api/logout`, `PUT /api/profile`, and `POST /api/email/verification-notification`, while domain routes return `403` (`{ "code": "email_not_verified" }`).

`User` resource: `id`, `name`, `email`, `role` (`student` \| `admin`), `is_admin` (`bool`), `is_suspended` (`bool`), `suspended_at`, `email_verified` (`bool`), `email_verified_at`, `verification_required` (`bool`), `has_password` (`bool`), `google_connected` (`bool`), `two_factor_enabled` (`bool`), `two_factor_confirmed_at`, `onboarding_completed` (`bool`), `avatar_url` (`null` or `/api/profile/avatar?v=<hash>`), `open_session_reminder_enabled` (`bool`), `open_session_reminder_minutes` (`int`), `student_profile` (`null` or `{ student_no, school, course, company, supervisor_name, contact_number, id }`), `created_at`.

Public signup/recovery endpoints (`POST /api/register`, `POST /api/forgot-password`, `POST /api/reset-password`) also validate optional `turnstile_token` server-side via Cloudflare `siteverify` (enforcing action + allowed hostname) whenever `TURNSTILE_ENABLED=true`.

## Profile

| Method | Path | Body | Response |
|---|---|---|---|
| PUT | `/api/profile` | `name` required ≤120; `email` required email ≤190 unique (ignoring self). Resets `email_verified_at` when email changes (and sends a new verification link if verification is enabled). Logs `profile.updated` when changed. | `200` `{ "data": User }` |
| DELETE | `/api/profile` | `confirmation` required (`"DELETE"`), `current_password` required when `has_password` is true (or `two_factor_code` required for passwordless 2FA accounts). Throttled `5/min`. Permanently deletes the owner's terms, policies, attendance sessions, breaks, corrections, calendar overrides, activity diary, student profile, audit rows, private avatar directory, sessions, and `users` record, then logs out the session. | `200` `{ "message": "..." }` |
| PUT | `/api/profile/password` | `password` required, confirmed, ≥8 with letters + numbers. When `has_password` is true, also requires matching `current_password` + `different:current_password`; Google-only users may set an initial local password without `current_password`. Logs `auth.password_changed` / `auth.password_set`. | `200` `{ "message": "...", "data": User }` |
| POST | `/api/profile/two-factor/setup` | Generates an encrypted pending TOTP secret (until confirmed) and offline Base64 SVG QR image (`data:image/svg+xml;base64,...`). | `200` `{ "data": { secret, otpauth_uri, qr_data_uri } }` |
| POST | `/api/profile/two-factor/confirm` | `code` required (6 digits). Verifies pending secret, generates 8 single-use recovery codes, activates 2FA (`two_factor_confirmed_at`), logs `auth.two_factor_enabled`. | `200` `{ "data": User, "recovery_codes": [...] }` |
| POST | `/api/profile/two-factor/recovery-codes` | Requires matching `current_password` (or TOTP/recovery `code` if passwordless). Replaces recovery codes cleanly (`auth.two_factor_recovery_regenerated`). | `200` `{ "recovery_codes": [...] }` |
| DELETE | `/api/profile/two-factor` | Requires matching `current_password` (or TOTP/recovery `code` if passwordless). Clears secret + recovery codes, disables 2FA (`auth.two_factor_disabled`). | `200` `{ "data": User }` |
| PUT | `/api/profile/student` | All optional/nullable strings: `student_no` ≤60, `school` ≤160, `course` ≤160, `company` ≤160, `supervisor_name` ≤160, `contact_number` ≤40. Creates or updates the 1:1 profile, logs `profile.student_updated`. | `200` `{ "data": StudentProfile }` |
| PUT | `/api/profile/reminders` | `open_session_reminder_enabled` (bool), `open_session_reminder_minutes` (int 5–480). Controls automated email reminders when an open session runs past `shift_end`. Logs `profile.reminders_updated`. | `200` `{ "data": User }` |
| POST | `/api/profile/onboarding/complete` | Empty body. Idempotently stamps `onboarding_completed_at` and logs `profile.onboarding_completed` (also auto-stamped on first Time In or policy update). | `200` `{ "data": User }` |
| GET | `/api/profile/review` | — | `200` `{ "data": UserReview \| null, "meta": { "completed_sessions": int, "can_prompt": bool } }` |
| PUT | `/api/profile/review` | `rating` required int 1–5; `headline` optional ≤120; `body` required 12–600; `display_name` required 2–80; `display_context` optional ≤120; `show_avatar` optional bool (default `false`). Creates/updates the user's single review with `status = pending`, logs `review.submitted` / `review.updated`, invalidates public cache if previously approved, and queues a moderation email when `REVIEW_MODERATION_EMAIL` (or `ERROR_ALERT_EMAIL`) is set. | `201` / `200` `{ "data": UserReview, "message": "..." }` |
| DELETE | `/api/profile/review` | Removes the user's review immediately, logs `review.deleted`, and invalidates the public review cache if previously approved. | `200` `{ "message": "..." }` |
| GET | `/api/profile/export` | Throttled `6/min`. Builds a temporary ZIP archive containing `manifest.json`, `account.json`, `student_profile.json`, `review.json`, `terms.json`, `policies.json`, `calendar_overrides.json`, `attendance_records.json`/`.csv`, `activity_logs.json`/`.csv`, `corrections.json`, `audit_logs.json`, and `avatar.<ext>` (if uploaded), logs `profile.data_exported`, and streams the archive with `Cache-Control: private, no-store`. | `200` ZIP download |
| GET | `/api/profile/avatar` | — | `200` private inline image stream (`image/jpeg`, `image/png`, or `image/webp`) with `X-Content-Type-Options: nosniff`, `Cache-Control: private, max-age=604800, immutable` when `?v=` is present (`private, no-cache` otherwise), and restrictive CSP; `404` when no photo is set. |
| POST | `/api/profile/avatar` | `multipart/form-data` with `avatar` file (`jpeg`/`jpg`/`png`/`webp`, ≤ 5 MB, `32×32` to `4096×4096` px). Auto-orients JPEGs, downscales to ≤768×768 px & strips EXIF metadata when GD is active, replaces previous private file cleanly, and logs `profile.avatar_updated`. | `200` `{ "data": User }` |
| DELETE | `/api/profile/avatar` | Removes the stored profile photo and clears `avatar_url` (idempotent; logs `profile.avatar_removed` when removed). | `200` `{ "data": User }` |

## OJT Terms & Archiving

| Method | Path | Description |
|---|---|---|
| GET | `/api/terms` | **`200`** `{ "data": [OjtTerm (with rendered_minutes, prior_rendered_minutes, logged_rendered_minutes, required_minutes, sessions_count), ...], "meta": { "active_term_id": int\|null } }`. Creates default `OJT Term 1` lazily if none exist. |
| POST | `/api/terms` | Create a new OJT term (`name` required ≤120, optional `code`, `company`, `supervisor_name`, `required_minutes`, `prior_rendered_minutes`, `start_date`, `target_end_date`, `make_active` bool). Resets `prior_rendered_minutes` to `0` unless explicitly provided. Rejects switching while an open session exists (`409 term_has_open_session`). Logs `term.created`. **`201`** `{ "data": OjtTerm }`. |
| PUT | `/api/terms/{term}` | Owner only. Update metadata (`name`, `code`, `company`, `supervisor_name`). Logs `term.updated`. **`200`** |
| POST | `/api/terms/{term}/activate` | Owner only, non-archived terms. Sets active term (`term.activated`). **`200`** |
| POST | `/api/terms/{term}/archive` | Owner only. Blocks if an open session exists in that term (`409 term_has_open_session`). Marks read-only (`archived_at`) and switches active term if needed. Logs `term.archived`. **`200`** |
| POST | `/api/terms/{term}/reopen` | Owner only. Reopens an archived term (`term.reopened`). **`200`** |

## Settings (versioned OJT policy)

| Method | Path | Description |
|---|---|---|
| GET | `/api/settings` | **`200`** `{ "data": { "active": Policy, "history": [Policy, ...] } }` (history newest version first). |
| PUT | `/api/settings` | Full policy payload (below). Compares with the active policy; if identical, keeps it and returns `meta.created = false`; otherwise inserts version `N+1`, logs `settings.policy_version_created`, returns `meta.created = true`. Existing attendance keeps its original `ojt_policy_id`. **`200`** `{ "data": { active, history }, "meta": { "created": bool, "message": "..." } }`. |
| GET | `/api/settings/history` | **`200`** `{ "data": [Policy, ...] }` newest first. |

`PUT /api/settings` payload (all fields required unless nullable):

| Field | Rules | Default on registration |
|---|---|---|
| `required_minutes` | integer 1–600000 | `29160` (486 h) |
| `prior_rendered_minutes` | optional integer 0–600000 (preserved when omitted) | `0` |
| `start_date` | `date_format:Y-m-d` | registration date in policy timezone |
| `target_end_date` | nullable `date_format:Y-m-d`, after_or_equal:start_date | `null` |
| `workdays` | required array, 1–7 items, each integer 1–7 distinct (ISO: 1=Mon … 7=Sun) | `[1,2,3,4,5]` |
| `shift_start`, `shift_end` | nullable `date_format:H:i`, each `required_with` the other; end earlier than start means overnight | `null` |
| `timezone` | valid IANA timezone | `Asia/Manila` |
| `break_policy` | `none` \| `fixed` \| `manual` | `fixed` |
| `fixed_break_minutes` | integer 0–720 | `60` |
| `breaks_deductible` | boolean | `true` |
| `grace_minutes` | integer 0–240 | `0` |
| `rounding_mode` | `none` \| `floor` \| `nearest` \| `ceiling` | `none` |
| `rounding_increment_minutes` | integer 1–120 | `15` |
| `daily_regular_minutes` | integer 1–1440 | `480` |
| `overtime_enabled` | boolean | `false` |

`Policy` resource: `id`, `version`, `required_minutes`, `prior_rendered_minutes`, `start_date`, `target_end_date`, `workdays`, `shift_start` (`HH:MM` or null), `shift_end`, `timezone`, `break_policy`, `fixed_break_minutes`, `breaks_deductible`, `grace_minutes`, `rounding_mode`, `rounding_increment_minutes`, `daily_regular_minutes`, `overtime_enabled`, `created_at`.

## Attendance and breaks

| Method | Path | Description |
|---|---|---|
| GET | `/api/attendance/active` | **`200`** `{ "data": Attendance \| null }` — the currently open session, if any. |
| POST | `/api/attendance/time-in` | No body. Creates an open session with server UTC `time_in_at`, `attendance_date` in the policy timezone, `ojt_policy_id` = active policy, late flag computed from shift start + grace. Logs `attendance.time_in`. **`201`** `{ "data": Attendance }`. `409 already_timed_in` if an open session exists. |
| POST | `/api/attendance/time-out` | Optional body: `activity_title` (≤160, required when `activity_description` is provided), `activity_description` (≤2000), `remarks` (≤500). Requires an open session with no open break (`409 no_open_session` / `open_break`). Computes minutes from the session's own policy, atomically saves optional shift remarks and a linked `ActivityLog` (`duration_minutes = null`, `activity.created`) in the same transaction without altering duty math, and marks the session `completed`. Logs `attendance.time_out`. **`200`** `{ "data": Attendance, "activity": ActivityLog \| null }`. |
| GET | `/api/attendance` | Paginated history, newest first. Query: `from` (Y-m-d), `to` (Y-m-d, after_or_equal:from), `status` (`open` \| `completed`), `flag` (`late` \| `self_corrected` \| `verified` \| `unverified`), `q` (search remarks or date, ≤100), `per_page` (5–50, default 10). **`200`** paginated `Attendance`. |
| GET | `/api/attendance/{attendance}` | Owner only. **`200`** `{ "data": Attendance, "meta": { "corrections": [Correction], "audit_logs": [AuditLog] } }` (up to 50 audit rows for this record). |
| PATCH | `/api/attendance/{attendance}/remarks` | Owner only. Body: `remarks` nullable string ≤1000. Logs `attendance.remarks_updated`. **`200`** `{ "data": Attendance }`. |
| POST | `/api/attendance/{attendance}/breaks` | Owner only. Only for an open session whose policy uses `manual` breaks. Starts a break with server UTC `break_start_at`. Logs `attendance.break_started`. **`201`** `{ "data": Attendance }`. `409 session_not_open`, `breaks_not_enabled`, `break_already_open`. |
| PATCH | `/api/attendance/breaks/{break}/end` | Ends the owner's open break with server UTC `break_end_at`. Logs `attendance.break_ended`. **`200`** `{ "data": Attendance }`. `409 break_already_ended`. |
| POST | `/api/attendance/{attendance}/corrections` | Owner only, completed sessions only. Body: `time_in_at` (required date), `time_out_at` (required date, after `time_in_at`), `reason` (required string 5–2000), `breaks` (optional array ≤10 of `{ start_at, end_at }` required dates, `end_at` after `start_at`; used for `manual` break policies). Snapshots the record and logs `correction.requested`. **`201`** `{ "data": Correction }`. `409 correction_requires_completed`, `invalid_correction`. |

`Attendance` resource: `id`, `attendance_date`, `status` (`open` \| `completed`), `time_in_at`, `time_out_at`, `gross_minutes`, `break_minutes`, `net_minutes`, `rendered_minutes`, `regular_minutes`, `overtime_minutes`, `is_late`, `is_self_corrected`, `verification_status` (`unverified` default; `verified`/`pending`/`rejected` reserved for supervisor workflow), `remarks`, and when loaded: `policy_version`, `policy`, `breaks` (each `{ id, break_start_at, break_end_at, minutes, is_open }`), `has_open_break`, `created_at`, `updated_at`.

Calculation rules are in [02-architecture.md](02-architecture.md#5-attendance-domain-flow). Open sessions have `null` minute fields and are excluded from dashboard totals and reports.

## Corrections (owner self-review)

| Method | Path | Description |
|---|---|---|
| GET | `/api/corrections` | **`200`** paginated `Correction` (10 per page, newest first) for the authenticated owner, including `attendance_record` and `reviewer_name`. |
| POST | `/api/corrections/{correction}/apply` | Owner only. Body: `review_notes` nullable string ≤1000. Recomputes the record from the proposed times/breaks using the record's original policy, sets `is_self_corrected = true`, resets `verification_status = unverified`, stores the original snapshot, logs `correction.applied`. **`200`** `{ "data": Attendance }`. `409 correction_already_reviewed`, `correction_not_applicable`, `invalid_correction`. |
| POST | `/api/corrections/{correction}/reject` | Owner only. Body: `review_notes` nullable string ≤1000. Marks `rejected`, logs `correction.rejected`. **`200`** `{ "data": Correction }`. |

`Correction` resource: `id`, `attendance_record_id`, `status` (`pending` \| `applied` \| `rejected`), `reason`, `proposed_time_in_at`, `proposed_time_out_at`, `proposed_breaks`, `original_snapshot`, `review_notes`, `reviewed_by`, `reviewer_name`, `reviewed_at`, `applied_at`, `created_at`.

> Self-applied corrections are explicitly labelled **not supervisor-verified**. There is no supervisor role yet; `reviewed_by` is the owner.

## Daily activities

| Method | Path | Description |
|---|---|---|
| GET | `/api/activities` | Paginated (newest `log_date`, then `id` desc). Query: `from`, `to` (Y-m-d, `to` after_or_equal:from), `q` (search title, description, or date, ≤100), `per_page` (5–50, default 10). **`200`** paginated `ActivityLog`. |
| POST | `/api/activities` | Body: `log_date` required Y-m-d; `title` required string ≤160; `description` nullable string ≤5000; `duration_minutes` nullable integer 0–1440 (informational only); `attendance_record_id` nullable integer that must exist and belong to the caller. Logs `activity.created`. **`201`** `{ "data": ActivityLog }`. |
| PUT | `/api/activities/{activity}` | Owner only; same body as create. Logs `activity.updated`. **`200`** `{ "data": ActivityLog }`. |
| DELETE | `/api/activities/{activity}` | Owner only. Logs `activity.deleted`, then deletes. **`204 No Content`**. |

`ActivityLog` resource: `id`, `attendance_record_id`, `log_date`, `title`, `description`, `duration_minutes`, `created_at`, `updated_at`. Activity logs never alter attendance minutes.

## Dashboard

`GET /api/dashboard` → **`200`**:

```json
{
  "data": {
    "policy": { "...": "active Policy" },
    "active_session": null,
    "progress": {
      "required_minutes": 29160,
      "prior_rendered_minutes": 0,
      "logged_rendered_minutes": 0,
      "rendered_minutes": 0,
      "remaining_minutes": 29160,
      "excess_minutes": 0,
      "progress_percent": 0,
      "regular_minutes": 0,
      "overtime_minutes": 0,
      "gross_minutes": 0,
      "break_minutes": 0,
      "net_minutes": 0,
      "sessions": 0,
      "late_sessions": 0,
      "self_corrected_sessions": 0
    },
    "estimate": {
      "available": false,
      "already_met": false,
      "projected_date": null,
      "minutes_per_day": null,
      "workdays_needed": null,
      "reason": "Add your shift start, shift end, and working days in Settings to project a completion date.",
      "assumptions": []
    },
    "today": { "date": "2026-12-19", "rendered_minutes": 0, "sessions": 0 },
    "analytics": { "scheduled_daily_minutes": 0, "has_target_schedule": false, "weeks": [], "split": { "...": "regular/overtime totals" }, "punctuality": { "...": "on-time rate, streak, recent sessions" } },
    "recent_records": [],
    "recent_activities": [],
    "has_review": false
  }
}
```

`progress.logged_rendered_minutes` sums only `completed` sessions, while `progress.rendered_minutes` adds `prior_rendered_minutes + logged_rendered_minutes`. Period report totals and supervisor DTR sign-offs strictly count logged completed sessions only. `remaining` never goes below zero; over-target minutes appear in `excess_minutes` and `progress_percent` may exceed 100. `estimate.assumptions` always lists its basis when a projection is available; if `already_met` is true, `available` is true with no projection.

## Calendar & Non-Duty Overrides

- `GET /api/calendar?month=YYYY-MM` (month optional, defaults to current UTC month; regex `^\d{4}-(0[1-9]|1[0-2])$`) returns `days` (keyed by date) plus `overrides` (keyed by date: `{ id, ojt_term_id, override_date, type, label, notes }`) scoped to the selected term.
- `PUT /api/calendar/overrides` upserts a `holiday`, `suspended`, or `leave` override for the active/writable term (`override_date`, `type`, `label` ≤120, optional `notes` ≤500; logs `calendar.override_saved`). **`200`/`201`**
- `DELETE /api/calendar/overrides/{override}` owner-only removal (`calendar.override_deleted`). **`204 No Content`**

Non-duty overrides in the active term are automatically skipped by `OjtProgressService` completion projections.

## Reports

| Method | Path | Description |
|---|---|---|
| GET | `/api/reports/summary` | Query: `from` required Y-m-d, `to` required Y-m-d after_or_equal:from. **`200`** `{ "data": { from, to, timezone, generated_at, totals: { sessions, gross_minutes, break_minutes, rendered_minutes, regular_minutes, overtime_minutes, late_sessions, self_corrected_sessions, activities_logged }, verification: { state, verified_sessions, total_sessions, certificates }, analytics: { scheduled_daily_minutes, has_target_schedule, weeks, split, punctuality }, rows: [ { id, date, time_in, time_out, gross_minutes, break_minutes, rendered_minutes, regular_minutes, overtime_minutes, is_late, is_self_corrected, verification_status, verified_at, verification_reference, policy_version } ] } }`. Completed sessions only; times rendered in the policy timezone (`Y-m-d H:i`). `activities_logged` counts activity logs in the same date range. |
| GET | `/api/reports/export` | Query: `format` required (`csv` \| `pdf`), optional `template` (`standard` \| `ph_dtr` \| `narrative` \| `combined`, default `standard`), `from`, `to` as above. Logs `reports.exported` (term, format, template, range, session count). **`200`** binary download: `text/csv; charset=UTF-8` or `application/pdf`, filename `ojt-attendance-report-{from}-to-{to}.csv`, `.pdf`, `ojt-ph-dtr-...pdf`, `ojt-weekly-narrative-...pdf`, or `ojt-dtr-and-narrative-...pdf`. Open sessions are excluded. Verified sessions print the supervisor digital sign-off stamp and reference code. |

## Supervisor DTR verification links

| Method | Path | Description |
|---|---|---|
| GET | `/api/verifications` | Lists the caller's verification requests for the selected term (newest first, with `effective_status` and live `is_stale` snapshot check; never exposes `token_hash`). **`200`** |
| POST | `/api/verifications` | Body: `from`, `to` (`Y-m-d`), optional `expires_in_days` (1–30, default 7), `expected_supervisor_name`, `expected_supervisor_email`, `send_email` (`bool`). Requires writable term (`409 term_archived`) and ≥1 completed session (`409 no_completed_sessions_in_range`). Stores SHA-256 `token_hash` + frozen `record_ids` & `snapshot_hash`, logs `verification.link_created`, optionally queues invite email, and returns raw `verification_url` **once**. **`201`** |
| POST | `/api/verifications/{verification}/revoke` | Owner-only (`403` otherwise). Revokes a `pending` link immediately (`409 verification_already_finalized` if already completed/revoked) and logs `verification.link_revoked`. **`200`** |

CSV format: UTF-8 BOM, 11 quoted headers (`Date`, `Time In`, `Time Out`, `Gross (min)`, `Break (min)`, `Rendered (min)`, `Regular (min)`, `Overtime (min)`, `Late`, `Self-corrected`, `Verification`), one row per completed session, a blank line, then the totals row:

```
Totals,,,<gross>,<break>,<rendered>,<regular>,<overtime>,"<n> late","<n> self-corrected",
```

PDF format: A4 landscape rendered from `backend/resources/views/reports/attendance_pdf.blade.php`, including the student profile header and the same rows/totals.

## Admin Console (`EnsureUserIsAdmin`)

Requires an authenticated user whose `role === 'admin'` (via `php artisan ojt:make-admin <email>`) or whose verified email matches `ADMIN_EMAILS`. Returns `403` for non-admin accounts. Strictly exposes aggregate platform counts, growth series, submitted reviews, account status/support actions, live system health & failed jobs, global announcements, and privacy-redacted global audit logs — never private student attendance punches, remarks, or activity diaries.

| Method | Path | Description |
|---|---|---|
| GET | `/api/admin/overview` | **`200`** `{ "data": { "users": { total, verified, suspended, active_last_7_days, active_last_30_days }, "sessions": { total_completed, open_now }, "reviews": { pending, approved, rejected, total, average_approved_rating }, "system": { failed_jobs, active_announcements }, "growth": { weekly_signups[8], weekly_active_users[8], daily_sessions[14] } } }` |
| GET | `/api/admin/reviews` | Paginated review queue (`status`: `pending` \| `approved` \| `rejected` \| `all`; optional `q` search ≤100; `per_page` 5–50). Includes `is_featured`, `admin_notes`, `author` (`id`, `name`, `email`, `email_verified`, `completed_sessions`, `joined_at`) and `meta.counts`. **`200`** |
| POST | `/api/admin/reviews/{review}/moderate` | Body: `decision` required (`approve` \| `reject`). Updates review status, flushes public review cache, logs `admin.review_approved` / `admin.review_rejected`. **`200`** `{ "data": AdminReview, "meta": { "counts": ... }, "message": "..." }` |
| PATCH | `/api/admin/reviews/{review}/meta` | Body: optional `is_featured` (`bool`), optional `admin_notes` (`string\|null` ≤500). Pins/unpins reviews on `/` (flushing public cache if approved) and stores private operator notes. Logs `admin.review_updated`. **`200`** |
| DELETE | `/api/admin/reviews/{review}` | Permanently deletes a review, flushes public cache if published, logs `admin.review_deleted`. **`200`** `{ "message": "...", "meta": { "counts": ... } }` |
| GET | `/api/admin/users` | Paginated users directory (`q` search name/email ≤100, `role`: `all` \| `student` \| `admin`, `status`: `all` \| `active` \| `suspended` \| `unverified`, `per_page` 5–50). Includes auth badges, aggregate `active_term` (`rendered_minutes`, `required_minutes`, `progress_percent`), `completed_sessions`, `last_active_at`, and `meta.counts`. **`200`** |
| POST | `/api/admin/users/{user}/verify-email` | Marks an unverified account verified and logs `admin.user_email_verified`. **`200`** |
| POST | `/api/admin/users/{user}/resend-verification` | Queues a fresh verification email (`409 email_already_verified` if already verified) and logs `admin.user_verification_resent`. **`200`** |
| POST | `/api/admin/users/{user}/reset-two-factor` | Clears TOTP secret + recovery codes (`409 two_factor_not_enabled` if off) and logs `admin.user_two_factor_reset`. **`200`** |
| POST | `/api/admin/users/{user}/suspend` | Optional `reason` ≤255. Blocks self (`409 cannot_suspend_self`). Sets `suspended_at`, rotates `remember_token`, purges DB `sessions`, logs `admin.user_suspended`. **`200`** |
| POST | `/api/admin/users/{user}/reactivate` | Clears `suspended_at` / `suspended_reason` and logs `admin.user_reactivated`. **`200`** |
| POST | `/api/admin/users/{user}/role` | Body: `role` (`student` \| `admin`). Blocks self-demotion (`409 cannot_demote_self`). Logs `admin.role_updated`. **`200`** |
| DELETE | `/api/admin/users/{user}` | Blocks self-deletion (`409 cannot_delete_self`). Permanently erases user + all owned records/avatars via `AccountDataService`, flushes public review cache, and logs `admin.user_deleted`. **`200`** |
| GET | `/api/admin/system` | Live DB/storage/Redis probes, safe read-only runtime drivers/versions (zero secrets), open-session/queue/banner counts, and paginated `failed_jobs` (`per_page` 5–50). **`200`** |
| POST | `/api/admin/failed-jobs/{uuid}/retry` | Re-queues a single failed job via `queue:retry` (`404` if missing) and logs `admin.failed_job_retried`. **`200`** |
| POST | `/api/admin/failed-jobs/retry-all` | Re-queues all rows in `failed_jobs` and logs `admin.failed_jobs_retried_all`. **`200`** |
| DELETE | `/api/admin/failed-jobs/{uuid}` | Deletes a single failed job (`404` if missing) and logs `admin.failed_job_deleted`. **`200`** |
| DELETE | `/api/admin/failed-jobs` | Flushes `failed_jobs` via `queue:flush` and logs `admin.failed_jobs_flushed`. **`200`** |
| GET | `/api/admin/announcements` | Lists all announcements with creator details and live `is_live_now` status. **`200`** |
| POST | `/api/admin/announcements` | Body: `title` ≤120, `body` ≤600, `tone` (`info`\|`warning`\|`success`), `audience` (`authenticated`\|`all`), optional `is_active`, `starts_at`, `ends_at`. Flushes announcement cache and logs `admin.announcement_created`. **`201`** |
| PUT | `/api/admin/announcements/{announcement}` | Updates an announcement, flushes cache, logs `admin.announcement_updated`. **`200`** |
| DELETE | `/api/admin/announcements/{announcement}` | Deletes an announcement, flushes cache, logs `admin.announcement_deleted`. **`200`** |
| GET | `/api/admin/audit-logs` | Cross-account paginated audit trail (`category`: `all`\|`admin`\|`auth`\|`review`\|`profile`\|`attendance`\|`correction`\|`activity`\|`reports`\|`settings`\|`term`\|`calendar`, optional `q` search on action/IP/actor/subject ≤100, `per_page` 5–50). `before`/`after` snapshots are exposed only for `admin.*`, `auth.*`, and `review.*`; student-private payloads return `details_redacted: true` with `null` snapshots. **`200`** |

## Audit trail

`GET /api/audit-logs` — newest first, paginated. Query: `per_page` (5–50, default 15). **`200`** paginated `AuditLog`:

```json
{
  "id": 1,
  "action": "settings.policy_version_created",
  "auditable_type": "OjtPolicy",
  "auditable_id": 2,
  "actor_id": 1,
  "before": { "...": "..." },
  "after": { "...": "..." },
  "ip": "203.0.113.9",
  "created_at": "2026-12-19T03:49:27Z"
}
```

`auditable_type` is stored as the full class name and returned as the short class name. Logged actions: `auth.registered`, `auth.login`, `auth.logout`, `auth.password_changed`, `auth.password_reset_requested`, `auth.password_reset`, `auth.verification_sent`, `auth.email_verified`, `profile.updated`, `profile.avatar_updated`, `profile.avatar_removed`, `profile.student_updated`, `profile.onboarding_completed`, `review.submitted`, `review.updated`, `review.deleted`, `admin.role_updated`, `admin.review_approved`, `admin.review_rejected`, `admin.review_updated`, `admin.review_deleted`, `admin.user_email_verified`, `admin.user_verification_resent`, `admin.user_two_factor_reset`, `admin.user_suspended`, `admin.user_reactivated`, `admin.user_deleted`, `admin.failed_job_retried`, `admin.failed_jobs_retried_all`, `admin.failed_job_deleted`, `admin.failed_jobs_flushed`, `admin.announcement_created`, `admin.announcement_updated`, `admin.announcement_deleted`, `settings.policy_version_created`, `attendance.time_in`, `attendance.time_out`, `attendance.break_started`, `attendance.break_ended`, `attendance.remarks_updated`, `correction.requested`, `correction.applied`, `correction.rejected`, `activity.created`, `activity.updated`, `activity.deleted`, `reports.exported`, `verification.link_created`, `verification.link_revoked`, `verification.approved`, `verification.rejected`. Only the authenticated owner's entries are returned on `/api/audit-logs`.
