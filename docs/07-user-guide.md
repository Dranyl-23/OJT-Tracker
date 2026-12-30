# User Guide

This guide is for the student using the OJT Duty Hours Tracker. The app is a web SPA: open the URL provided by your administrator (for local development, `http://localhost:5173`; for the bundled Docker stack, `http://localhost:8080`).

## 1. Create an account and sign in

1. Open the app (`/` displays the landing page, including a 56-second captioned product walkthrough that autoplays in view with chapter jump links) and choose **Create account** (or **Log in** if you already have an account; sign-in/registration pages also include a **Back to home** link to return to `/`, and footer links open the public **Privacy Policy** at `/privacy-policy` and **Terms of Service** at `/terms`). You can register with email/password or click **Continue with Google** when Google OAuth is enabled by the host.
2. Enter your name, email, and a password of at least 8 characters containing letters and numbers. Confirm the password (Google Sign-In accounts start passwordless and can optionally set a local password later in **Profile**).
3. After registering you are signed in automatically. New accounts start with the default policy: **486 required hours**, timezone **Asia/Manila**, **Monday–Friday** workdays, a **fixed 60-minute deductible break**, no overtime, no rounding, and a skippable **3-step Quick Start wizard** on the Dashboard starting with **Hours & prior log** (so interns switching mid-term can enter hours already logged in a spreadsheet or paper logbook right away), followed by school/host details and Time Out reminders.
4. Use **Sign in** with your email/password (or Google) on later visits. If two-factor authentication (2FA) is enabled on your account, you will complete the 6-digit authenticator or single-use recovery code step at `/two-factor`. If you forget your password, click **Forgot password?** on Sign in (`/forgot-password`) to receive a password reset link pointing to `/reset-password`. If your deployment requires email verification (`AUTH_REQUIRE_EMAIL_VERIFICATION=true`), confirm the link sent to your inbox at `/verify-email` before using the dashboard. **Log out** is in the sidebar/profile menu; it ends the server session.

If you see “Your session expired” (HTTP 419), refresh the page and try again. Sessions last 120 minutes by default.

## 2. Profile and student details

Open **Profile**:

- **Profile photo**: upload, replace (via file picker or drag-and-drop; JPEG, PNG, or WebP up to 5 MB and at least 32×32 px), preview larger (click any avatar image in Profile or the sidebar to open the full preview modal), or remove your avatar. Saving shows a confirmation animation and notification toast, and uploaded photos are stored privately on the server; removing a photo reverts your avatar to your account initials.
- **Account & password**: update your name and email; change your password (or set an optional initial local password if you registered via Google Sign-In).
- **Two-factor authentication (2FA) & Google Sign-In**: scan the setup QR code in an authenticator app (Google Authenticator, Authy, 1Password, Apple Passwords), confirm a 6-digit TOTP code, save or regenerate your 8 single-use recovery codes, disable 2FA anytime, and connect a Google account for one-click sign-in.
- **Open-session Time Out reminders**: enable/disable automated email reminders and choose how many minutes after your scheduled `shift_end` they trigger, or toggle on-device browser alerts when your shift ends while the app is open.
- **Share your review (`#review`)**: leave, update, or delete one verified experience review (1–5 stars, optional headline, up to 600 characters), choose your public attribution (e.g. `First L.` or `OJT Intern`, plus optional course/school), and optionally opt in to display your profile photo alongside the review (otherwise styled initials appear). Submitting opens an interactive thank-you celebration modal with a live homepage preview card. Approved reviews appear on the public homepage without ever showing your email or private logs; edits return to pending until re-approved.
- **Operator Admin Dashboard (`/admin`)**: visible only to operator accounts granted admin access (`php artisan ojt:make-admin <email>` or `ADMIN_EMAILS`), providing aggregate platform counts, a Pending / Published / Hidden review moderation queue (Approve, Hide, Delete), and a searchable **Users Directory** with audited support & safety actions (manual email verification, resend verification link, 2FA reset, suspend/reactivate with immediate session invalidation, admin role toggle with self-lockout protection, and permanent spam-account deletion — without accessing private student attendance or activity records).
- **Personal archive download & account deletion**: download a `.zip` bundle containing JSON + UTF-8 CSV exports of every term, policy, calendar override, attendance session, activity diary entry, correction, review, audit log, and your profile photo; or permanently delete your account (requires confirming your current password and typing `DELETE`).
- **Student profile**: student number, school, course, company, supervisor name, contact number. These are display/report details only — the supervisor name does **not** grant approval rights in this version.

Changes are saved to the server and confirmed with a toast. Empty optional fields are allowed.

## 3. OJT settings, terms & archiving

Open **Settings** (or use the **OJT Term** selector in the sidebar):

- **OJT terms & archiving**: keep separate internships (e.g., *OJT Term 1*, *Practicum 2*) isolated with their own policies, attendance sessions, calendar overrides, activities, and reports. Archiving a finished term preserves everything permanently in **read-only** mode, and you can inspect archived terms or reopen them anytime.
- **Policy versions**: saving rule changes **never rewrites past attendance** — the backend stores an immutable policy version and every duty session keeps the version it was recorded under.

Fields:

| Field | What it means |
|---|---|
| Required hours | Total internship hours (shown in minutes on the API). Default 486 h. |
| Prior rendered hours | Optional carried-over hours already completed before using this tracker (e.g., from a spreadsheet or paper logbook). Counted toward Dashboard term progress, completion estimates, and the PH DTR cumulative progress note, while kept clearly separate from server-timestamped DTR sessions and supervisor sign-off. Default 0 h. |
| Start date / target end date | Internship start and optional target finish date (informational). |
| Workdays | Days you are scheduled to work (Mon–Sun). Used for the completion estimate. |
| Shift start / shift end | Optional scheduled shift in your timezone. End earlier than start means an overnight shift. Used for the late flag and completion estimate. |
| Timezone | IANA timezone for business dates, late detection, and displayed report times. |
| Break policy | `fixed` (deduct a fixed break), `manual` (start/end breaks yourself), or `none` (no break deduction). |
| Fixed break minutes | Minutes deducted per completed session when policy is `fixed` (default 60). |
| Breaks deductible | If off, breaks are recorded but not subtracted from rendered time. |
| Grace minutes | Allowed lateness before a session is flagged late. Never subtracted from hours. |
| Rounding | `none`, `floor`, `nearest`, or `ceiling`, with an increment in minutes. Applied to net minutes after break deduction. |
| Daily regular minutes | Threshold used to split regular vs overtime (default 480). |
| Overtime enabled | If off, all rendered minutes count as regular. |

When you press **Save**:

- If nothing changed, the active version is kept.
- If anything changed, a new version (v2, v3, …) is created and becomes active. The **History** area lists all versions. Existing sessions continue to calculate with their original version.

## 4. Dashboard

The Dashboard summarises your progress:

- **Active session**: if you are timed in, shows the start time and a live elapsed clock (display only; the server decides final minutes). Use **Time out** from Attendance or here.
- **Progress**: required, rendered, remaining, and excess minutes; regular vs overtime; completed session count, late sessions, self-corrected sessions; progress percentage. Remaining never goes below zero; over-target time appears as excess.
- **Today**: rendered minutes and sessions completed today.
- **Analytics charts**: interactive weekly **Rendered vs target** (automatically skipping calendar holidays/non-duty overrides) and **Regular / OT split** visualizations, plus **Punctuality trends** (on-time percentage, current streak, average lateness, and recent session breakdown).
- **Completion estimate**: available only when workdays and a shift duration (minus the fixed deductible break) are set. It lists its assumptions (policy version, scheduled minutes per day, no absences/overtime). If the target is already met, it says so.
- **Recent records / recent activities**: quick links into History and Activities.

Open sessions are **not** counted in rendered totals until you time out.

## 5. Attendance (Time In / Time Out / breaks)

Open **Attendance**:

1. **Time In** creates a session with the server's current UTC time. You can only have one open session at a time; a second attempt returns a conflict message.
2. If your policy uses **manual** breaks, use **Start break** / **End break** while the session is open. Time Out is blocked while a break is open. Breaks must be inside the session interval.
3. **Time Out** opens a quick modal where you can optionally log today's activity title/notes (with saved quick-fill template chips stored locally in your browser) and an optional shift remark before closing the session. The server calculates gross, break, net, rendered, regular, and overtime minutes using the session's policy, saves the optional linked activity atomically (without affecting duty hours), and marks the session completed.
4. You may add **remarks** to a session.
5. If you forgot to time in/out or the times are wrong, use **Request correction** on a completed session (see below).

With the default `fixed` break policy, 60 minutes (or the whole session if shorter) are deducted automatically from each completed session; there are no break buttons.

Buttons disable while a request is in flight to avoid duplicates. A conflict (409) means the server state changed (for example, you already timed in in another tab) — refresh to see the latest state.

## 6. Corrections (self-review)

Records are never silently edited. On a **completed** session:

1. Choose **Request correction**.
2. Enter the corrected time in, time out, and a required reason (at least 5 characters). For `manual` break policies you can also propose break intervals.
3. The request is saved as **pending** and the original values are snapshotted.
4. Open **Corrections** (or the session detail) and **Apply** or **Reject** the pending request. You can add optional review notes.
5. Applying recomputes the session using its **original policy**, marks it **self-corrected**, resets verification to **unverified**, and writes audit entries. The original snapshot is kept.

> **Important:** this version has no supervisor account. You are applying your own correction, and the UI labels it as **not supervisor-verified**. Do not treat self-corrected records as independently verified.

## 7. History

Open **History** to see all sessions, newest first. Search by remark keyword or `YYYY-MM-DD`, filter by date range, status (`open` / `completed`), or flag (`late`, `self_corrected`, `verified`, `unverified`), apply quick date presets (`Today`, `This week`, `Last 7 days`, `This month`, `Last 30 days`, `Since start`), or save custom filter views in your browser. Select a session to see:

- the full calculation breakdown (gross, break, net, rendered, regular, overtime, late flag),
- break intervals,
- the policy version used,
- correction requests and their status,
- the audit trail for that record.

## 8. Calendar

Open **Calendar** to see a month view of rendered minutes, session counts, and non-duty overrides per day. Select any day to mark it as a **Holiday**, **Work suspended** closure, or **Excused / leave** day (or remove an override) — upcoming marked non-duty days are automatically skipped in your completion date projection. Change months with the navigation controls.

## 9. Daily activities

Open **Activities** to log what you did each day (and filter/search your diary using keywords, date pickers, quick date ranges, or saved filter presets):

- Date, title (required), description (optional), and an optional duration in minutes (informational only — it never changes duty hours).
- Optionally link the entry to one of your attendance sessions.
- Edit or delete entries; each change is audited.

Activities appear on the Dashboard and in the report's `activities_logged` count.

## 10. Reports and exports

Open **Reports**:

1. Choose a **from** and **to** date (inclusive) or click a quick date preset, **15-day cutoff** (`1st–15th`, `16th–End`, `Previous cutoff`), or saved range.
2. Review the summary: sessions, gross/break/rendered/regular/overtime minutes, late and self-corrected counts, activities logged, interactive weekly/split/punctuality charts, and the per-session table (times shown in your policy timezone).
3. **Export CSV** downloads a spreadsheet-friendly file (UTF-8 with BOM, quoted headers, totals row). **Export PDF** lets you choose between **PH DTR (AM/PM)**, **Weekly Narrative Journal** (activity entries grouped by training week), **Combined DTR + Journal**, or the **Standard Session Ledger** landscape table.
4. **Zero-Login Supervisor Verification:** click **Request supervisor sign-off** on **Reports** for the selected 15-day cutoff or date range to generate a revocable, expiring link (3 / 7 / 14 days) — copy and share it via Messenger/Viber or optionally email it directly. Your host supervisor or OJT adviser opens `/verify/<token>` without logging in, reviews the AM/PM DTR, self-correction flags, and logged activities, and clicks **Approve & Sign Off** (or **Return for revision** with remarks). Approved records switch to **Verified** across **Reports** and **History**, and exporting a **PH DTR**, **Combined**, or **Standard** PDF prints the digital verification stamp (reviewer name, title, timestamp, reference code, and remarks). If you edit a verified session later via a correction, that row automatically resets to **Unverified** until re-verified.
5. Only **completed** sessions are included; open sessions are skipped. Exports record an audit entry with the range and row count.

If a download is blocked, allow downloads for the site and try again; the file is generated by the API on the same origin (or the configured API origin).

## 11. Audit trail & Operator Admin Console

Open **Audit** to see your account's history: registrations/logins/logouts, profile photo uploads/removals, account and password changes, policy version creation, time in/out, breaks, remarks, corrections requested/applied/rejected, activity changes, and report exports. Each row shows the action, related record type/ID, before/after snapshots where applicable, IP, and timestamp. Audit rows are read-only and are retained even if related records are removed.

Accounts with admin access (`php artisan ojt:make-admin <email>` or `ADMIN_EMAILS`) sign in directly to the dedicated **Admin Console (`/admin/*`)** and can switch between **Admin Console** and **Student app (`/dashboard`)** anytime from the sidebar:

- **Overview (`/admin`)** — aggregate KPIs, 8-week signup/active-intern growth charts, 14-day daily completed session chart, and quick operational shortcuts.
- **Reviews (`/admin/reviews`)** — approve, hide, delete, pin standout reviews to the top of the landing page, and attach admin-only internal notes.
- **Users (`/admin/users`)** — search accounts by name/email/role/status, verify blocked school emails, resend verification links, reset lost 2FA, suspend/reactivate accounts, manage admin roles, or delete spam accounts.
- **System & announcements (`/admin/system`)** — view live DB/storage/Redis health probes, read-only runtime configuration, inspect/retry/delete/flush failed queue jobs, and create/schedule/pause dismissible global announcement banners for signed-in interns or public landing visitors.
- **Global audit (`/admin/audit`)** — filter cross-account security and operator events by category or search term (student-private attendance, remark, and diary snapshots remain automatically redacted).

## 12. Appearance and mobile use

- Use the theme control in the header/sidebar to switch **light/dark**. The choice is stored in your browser and applied before the page paints.
- The layout is responsive: on desktop you can collapse or expand the sidebar between full labels and an icon-only rail using the sidebar toggle button (and your preference is remembered in the browser), while on mobile screens the sidebar collapses into a slide-over drawer, tables become scrollable, and forms stack cleanly.
- Keyboard focus is visible; use Tab/Enter to operate controls. Charts and progress rings are decorative summaries — the numeric values are always shown.
- **Install as an app (PWA):** on supported mobile or desktop browsers, use **Install app** in the landing header or sidebar (or your browser's **Add to Home Screen** menu) to open OJT Duty Hours Tracker in standalone app mode.
- **Offline safety:** static screens remain viewable while offline with a global offline notice banner (and a **Retry** check button across landing, auth, legal, and dashboard pages — even when Wi-Fi loses internet silently), while attendance punches (Time In, Break, Time Out) require a live server connection so timestamps stay server-authoritative.

## 13. Common messages and what to do

| Message / status | Meaning | Action |
|---|---|---|
| “Your session expired…” (419) | CSRF token/session expired or cookies blocked | Refresh, ensure cookies are allowed, sign in again |
| “You already have an active duty session…” (409) | A session is already open (possibly another tab) | Time out the open session or refresh |
| “There is no active duty session to time out.” (409) | Time Out pressed with no open session | Refresh the Attendance page |
| “End your current break before timing out.” (409) | Break still open | End the break, then time out |
| “Manual break tracking is not enabled…” (409) | Policy is `fixed`/`none` | No break buttons are needed; Time Out deducts the fixed break |
| “This correction has already been reviewed.” (409) | Another tab applied/rejected it | Refresh the corrections list |
| “Too many attempts…” (429/validation) | Login/registration or attendance rate limit | Wait about a minute and retry |
| Validation error on a field (422) | Input outside allowed range/format | Correct the highlighted field |
| Empty dashboard/report | No completed sessions in range | Time in/out or widen the date range |

Data is real server data — the app never inserts demo attendance. If totals look wrong, check the session detail (policy version and calculation breakdown) and the audit trail before requesting a correction.
