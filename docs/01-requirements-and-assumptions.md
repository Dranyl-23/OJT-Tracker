# Requirements, Assumptions, and Decisions

## 1. Product objective

A personal OJT Duty Hours Tracker for one student: configure internship requirements, record duty sessions (Time In / Time Out and breaks), monitor rendered hours, log daily activities, review history/calendar, request record corrections with a full audit trail, and export reports.

The data model is ownership-scoped (`user_id` on every record) so supervisor verification and multi-student use can be added later without rewriting the attendance domain.

## 2. Confirmed configuration (answered by owner)

| Setting | Value |
|---|---|
| Default required hours | 486 hours (editable in Settings) |
| Supervisor verification | Not required now; schema-ready, clearly labelled as `unverified` |
| Local database | MySQL via XAMPP (`ojt_tracker`), tests on in-memory SQLite |
| Scope this pass | Core modules + reports (CSV and PDF). Supervisor review screens deferred. |
| Architecture (post-review split) | `backend/` API-only Laravel 13 + `frontend/` standalone Vue 3 SPA | Two independently runnable apps in one repository. Auth stays Laravel's session guard: credentialed CORS in local dev, same-origin `/api` proxy in Docker Compose. |
| Dev & deploy tooling | Local dev scripts (PowerShell + POSIX sh) and Docker Compose | Separate `backend/` and `frontend/` processes; Compose runs mysql + backend + nginx-served frontend at `http://localhost:8080`. Compose was built and run in WSL2 with Docker Engine 29.1.3 + Compose 2.40.3 (Docker Desktop was unavailable on the host); 41/41 smoke checks passed through nginx and a backup/restore drill succeeded. |

## 3. Assumptions made where a policy was not supplied

All of these are **configurable in Settings** and never hardcoded. They are only the starting defaults for a new account.

| Policy | Default | Notes |
|---|---|---|
| Timezone | `Asia/Manila` | Stored as IANA name on the policy. Timestamps stored in UTC. |
| Working days | Monday–Friday | ISO weekdays `[1,2,3,4,5]`. |
| Shift start/end | Not set | Required only for late detection and completion estimates; the app works without them. |
| Break policy | `fixed`, 60 minutes, deductible | Deducted as `min(60, gross)` from each completed session, capped so rendered time never goes negative. |
| Grace period | 0 minutes | Late flag only; never subtracted from rendered time. |
| Daily regular threshold | 480 minutes | Used to split regular vs overtime **only** when overtime is enabled. |
| Overtime | Disabled | When disabled, all rendered minutes count as regular. |
| Rounding | None | Options: none, floor, nearest, ceiling with configurable increment. |
| Records per day | Multiple allowed | Only one **open** session per user is permitted at a time. |
| Edit model | Correction requests | Records are never silently overwritten. The owner can request a correction, which snapshots the original values first. |
| Correction approval | Owner-applied, self-approved | No supervisor exists yet. Applying a correction marks the record `is_self_corrected = true`, resets verification to `unverified`, and writes audit entries. This is clearly labelled in the UI as **not** supervisor-verified. |
| Report templates | Generic | No school-specific template was supplied. |

## 4. Functional requirements

### Authentication & profile
- FR-1 Register, log in, log out with session-based auth (rate-limited), plus self-service forgot-password / email reset links (`/forgot-password`, `/reset-password`) and env-toggleable email verification (`AUTH_REQUIRE_EMAIL_VERIFICATION`, `/verify-email`).
- FR-2 Update account name/email (changing email clears verification when active), change password (current password required).
- FR-3 Maintain student profile (student number, school, course, company, supervisor name, contact number).

### OJT settings
- FR-4 View current policy and its version history.
- FR-5 Save settings by creating a **new policy version**. Existing attendance keeps its original `ojt_policy_id`, so changing settings never rewrites historical calculations.

### Attendance
- FR-6 Time In creates a session with a server-generated UTC timestamp. One open session per user enforced under a row lock plus a database invariant.
- FR-7 Breaks: manual break start/end only when policy is `manual`; validated for ordering, containment in the duty interval, and non-overlap. Time Out is rejected while a break is open.
- FR-8 Time Out requires an open session, rejects duplicates, computes and stores exact integer minutes (gross, break, net, rendered, regular, overtime, late flag) transactionally with an audit log.
- FR-9 Incomplete (open) sessions are never counted in rendered totals.

### Dashboard & progress
- FR-10 Dashboard shows active session state, required / rendered / remaining / excess hours, regular vs overtime, progress, recent attendance, recent activity, and completion estimate with stated assumptions.
- FR-11 Remaining hours never display below zero; excess is shown separately.
- FR-12 Completion estimate is only provided when schedule data (workdays + shift duration) is sufficient, and always lists its assumptions.

### History, calendar, activities
- FR-13 Paginated attendance history with date/status filters and a detail view (breaks, calculation breakdown, corrections, audit trail).
- FR-14 Monthly calendar showing rendered minutes and status per day.
- FR-15 Daily activity logs (title, description, optional informative duration, optional linked attendance record). Activity logs never change attendance hours.

### Corrections & audit
- FR-16 Request a correction on a completed record (proposed time in/out and/or breaks, with a required reason). The original values are snapshotted.
- FR-17 Owner can apply or reject a pending correction. Applied corrections recompute durations using the record's original policy, keep the original snapshot, flag the record as self-corrected, and write audit entries.
- FR-18 Audit trail records actor, action, timestamp, IP, user agent, and before/after values. Audit rows are never deleted when records are removed.

### Reports
- FR-19 Filterable report summary (totals, regular, overtime, break, late count, activity count).
- FR-20 Export the same eligible completed records as CSV or PDF. Exports skip open sessions.

### Settings & privacy
- FR-21 Theme preference (light/dark) stored locally.
- FR-22 Account deletion is out of scope for this pass; retention/deletion behavior is documented in the deployment and security docs.

## 5. Non-functional requirements

- **Authoritative backend calculations** in integer minutes; the frontend only previews elapsed clock time.
- **Security**: bcrypt password hashing, session auth with CSRF, per-record ownership policies, validation on every input, rate limits on auth and attendance actions, no secrets in the repo, no stack traces in API errors.
- **Usability**: responsive mobile-first layout, keyboard-operable controls, visible focus, light/dark themes, loading / empty / error / success states on every data page.
- **Quality**: PHPUnit 12 unit + feature tests (171 tests / 1812 assertions across 10 files) covering the calculation matrix, duplicate protection, cross-user access, correction audit behavior, exports, avatar uploads, password reset, and toggleable email verification, plus cross-origin CORS/CSRF/session and trusted-proxy behaviour; 41/41 Docker Compose end-to-end smoke checks through nginx.
- **Operations**: `.env.example` files documented for backend, frontend and Docker Compose; debug off in production; `php artisan optimize` verified (no closure routes); migrations only; Docker Compose stack built, run healthy and exercised end-to-end; backups and restore documented and a dump→scratch restore drill completed; seeders intentionally empty so no fake attendance or known-password accounts exist in production.

## 6. Unresolved questions / deferred

1. School-specific report template — not supplied; exports are generic.
2. Whether the school requires a supervisor signature/verification — deferred by owner decision.
3. Real GPS/photo verification or biometric checks — explicitly out of scope; the app does not claim to prove physical presence.
4. Account deletion / data retention period — to be agreed before public deployment.
5. MySQL is the development and production target; tests run on SQLite in-memory for speed, so the MySQL-specific behavior (row locks under load) was verified by code review rather than a concurrency load test.
