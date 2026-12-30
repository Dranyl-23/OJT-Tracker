# Database Schema (MySQL 8, utf8mb4)

All timestamps are stored in UTC. Business dates and display times are derived in the policy's IANA timezone. Durations are unsigned integer **minutes** — no floating-point hours.

## users
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(255) | validation caps at 120 characters |
| email | varchar(255) unique | lowercase; validation caps at 190 characters |
| email_verified_at | timestamp null | verified timestamp (auto-populated for verified Google OAuth users or verification links) |
| google_id | varchar(191) unique null | Google OpenID subject identifier (`laravel/socialite`); hidden on API JSON |
| password | varchar(255) null | bcrypt; nullable for Google-only accounts until user sets a local password |
| two_factor_secret | text null | encrypted TOTP secret (`pragmarx/google2fa`); hidden on API JSON |
| two_factor_recovery_codes | text null | encrypted JSON array of 8 single-use backup codes; hidden on API JSON |
| two_factor_confirmed_at | timestamp null | set once initial 6-digit TOTP confirmation succeeds |
| role | varchar(20) default `student` | reserved for future supervisor role |
| avatar_path | varchar(255) null | private `local` disk path (`avatars/{user_id}/{uuid}.{ext}`); never exposed or fillable |
| avatar_updated_at | timestamp null | timestamp of latest avatar upload |
| open_session_reminder_enabled | boolean default true | email reminder toggle when still clocked in past shift_end |
| open_session_reminder_minutes | unsigned smallint default 30 | delay minutes after shift_end before sending reminder |
| onboarding_completed_at | timestamp null | set when the first-time onboarding wizard is completed/skipped or auto-stamped on first Time In / policy update |
| suspended_at | timestamp null | non-null = account suspended by admin (blocks login/OAuth and terminates active sessions); indexed, non-fillable |
| suspended_reason | varchar(255) null | optional internal operator note recorded when suspending an account |
| remember_token | varchar(100) null | |
| created_at / updated_at | timestamp | |

## student_profiles
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, unique, cascade | 1:1 |
| student_no | varchar(60) null | |
| school | varchar(160) null | |
| course | varchar(160) null | |
| company | varchar(160) null | |
| supervisor_name | varchar(160) null | display only; no approval power |
| contact_number | varchar(40) null | |
| created_at / updated_at | timestamp | |

## ojt_terms
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, cascade | owner |
| name | varchar(120) | e.g. `OJT Term 1`, `Practicum 2` |
| code | varchar(40) null | optional term code (`TERM-1`, `OJT-2`) |
| company | varchar(160) null | optional placement override |
| supervisor_name | varchar(160) null | display only |
| is_active | boolean default true | default term used when `term_id`/`X-OJT-Term` is omitted |
| archived_at | timestamp null | non-null = archived, read-only |
| created_at / updated_at | timestamp | |

Indexes: `(user_id, archived_at)`, `(user_id, is_active)`.

## ojt_policies (immutable, versioned)
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, cascade | |
| ojt_term_id | FK ojt_terms null, cascade | isolates settings versions per term |
| version | unsigned int | monotonically numbered per user (`(ojt_term_id, version)` indexed) |
| required_minutes | unsigned int | default 29160 (486 h) |
| prior_rendered_minutes | unsigned int | default 0; optional carried-over balance logged before using this tracker (counted in term progress & completion estimates; kept separate from server-timestamped DTR records) |
| start_date | date | |
| target_end_date | date null | informational |
| workdays | json | ISO weekdays, default `[1,2,3,4,5]` |
| shift_start | time null | local time |
| shift_end | time null | local; end < start means overnight |
| timezone | varchar(64) | IANA, default `Asia/Manila` |
| break_policy | varchar(10) | `none` \| `fixed` \| `manual` |
| fixed_break_minutes | unsigned int | default 60 |
| breaks_deductible | boolean | default true |
| grace_minutes | unsigned int | default 0 |
| rounding_mode | varchar(10) | `none` \| `floor` \| `nearest` \| `ceiling` |
| rounding_increment_minutes | unsigned int | default 15 |
| daily_regular_minutes | unsigned int | default 480 |
| overtime_enabled | boolean | default false |
| created_at / updated_at | timestamp | |

Index: `(user_id, version desc)`. Active policy = highest version for the user.

## attendance_records
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, cascade | owner |
| ojt_term_id | FK ojt_terms null, cascade | scopes attendance to a practicum term |
| ojt_policy_id | FK ojt_policies, restrict | calculation snapshot |
| attendance_date | date | business date at Time In (policy timezone) |
| time_in_at | timestamp | server generated (UTC) |
| time_out_at | timestamp null | server generated (UTC) |
| status | varchar(12) | `open` \| `completed` |
| gross_minutes | unsigned int null | elapsed |
| break_minutes | unsigned int default 0 | deducted break time |
| net_minutes | unsigned int null | gross − break |
| rendered_minutes | unsigned int null | after rounding; authoritative total |
| regular_minutes | unsigned int null | |
| overtime_minutes | unsigned int null | |
| is_late | boolean default false | shift start + grace |
| is_self_corrected | boolean default false | owner-applied correction |
| verification_status | varchar(12) default `unverified` | `unverified` \| `pending` \| `verified` \| `rejected` |
| verified_at | timestamp null | stamped when a supervisor signs off via `dtr_verification_requests` (cleared if later self-corrected) |
| dtr_verification_request_id | FK dtr_verification_requests null, nullOnDelete | links verified rows to the sign-off certificate (cleared if later self-corrected) |
| remarks | text null | |
| reminder_sent_at | timestamp null | stamped atomically when open-session reminder is queued |
| created_at / updated_at | timestamp | |

Indexes: `(user_id, attendance_date)`, `(user_id, status)`, `(user_id, ojt_term_id, attendance_date)`, `(status, reminder_sent_at)`, `(ojt_policy_id)`.
Invariant: at most one `status = open` row per user, enforced by a `SELECT … FOR UPDATE` lock on the user row inside a transaction (portable across MySQL and the SQLite test driver) plus the service-level check.

## attendance_breaks
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| attendance_record_id | FK cascade | |
| break_start_at | timestamp | UTC |
| break_end_at | timestamp null | null while break is open |
| created_at / updated_at | timestamp | |

Index `(attendance_record_id)`. Service validates ordering, containment, and non-overlap.

## activity_logs
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK cascade | |
| ojt_term_id | FK ojt_terms null, cascade | scopes logs per term |
| attendance_record_id | FK null, nullOnDelete | optional link |
| log_date | date | business date |
| title | varchar(160) | |
| description | text null | |
| duration_minutes | unsigned int null | informational only, never counted as duty |
| created_at / updated_at | timestamp | |

Index `(user_id, log_date)` and `(user_id, ojt_term_id, log_date)`.

## calendar_overrides
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, cascade | owner |
| ojt_term_id | FK ojt_terms, cascade | term scope |
| override_date | date | unique per `(ojt_term_id, override_date)` |
| type | varchar(20) | `holiday` \| `suspended` \| `leave` |
| label | varchar(120) | shown on calendar cell & audit trail |
| notes | varchar(500) null | optional detail |
| created_at / updated_at | timestamp | |

Index `(user_id, ojt_term_id, override_date)`. Skipped by `OjtProgressService` when projecting completion dates.

## attendance_corrections
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| attendance_record_id | FK cascade | |
| user_id | FK users, cascade | owner context |
| requested_by | FK users, nullOnDelete | |
| reason | text | required |
| proposed_time_in_at | timestamp | |
| proposed_time_out_at | timestamp | |
| proposed_breaks | json null | manual-break proposals |
| original_snapshot | json | record + breaks before correction |
| status | varchar(10) | `pending` \| `applied` \| `rejected` |
| reviewed_by | FK users null, nullOnDelete | owner today; supervisor later |
| reviewed_at | timestamp null | |
| review_notes | text null | |
| applied_at | timestamp null | |
| created_at / updated_at | timestamp | |

Index `(attendance_record_id, status)`.

## user_reviews
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, unique, cascade | 1:1 — one review per account |
| rating | unsigned tinyint | 1–5 stars |
| headline | varchar(120) null | optional short summary |
| body | text | plain-text review body (12–600 chars) |
| display_name | varchar(80) | public attribution chosen by user (e.g. `Alfie P.` or `OJT Intern`) |
| display_context | varchar(120) null | optional public course/school label |
| show_avatar | boolean default `false` | opt-in flag controlling whether the reviewer's profile photo is streamed on `/api/reviews/{review}/avatar` once approved |
| status | varchar(16) default `pending` | `pending` \| `approved` \| `rejected` (not mass-assignable; edits reset to `pending`) |
| is_featured | boolean default `false` | operator-only pin flag; featured reviews display first on `/` (not mass-assignable) |
| admin_notes | varchar(500) null | operator-only internal moderation notes; never returned on public `/api/reviews` |
| moderated_at | timestamp null | timestamp of latest approval/rejection |
| created_at / updated_at | timestamp | |

Indexes: `(status, moderated_at)`, `(status, is_featured, moderated_at)`. Public landing-page queries read only `status = approved` rows and never expose `user_id`, `email`, or `admin_notes`.

## announcements
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| created_by | FK users null, nullOnDelete | operator who created the announcement |
| title | varchar(120) | short banner headline |
| body | varchar(600) | plain-text banner body |
| tone | varchar(16) default `info` | `info` \| `warning` \| `success` |
| audience | varchar(16) default `authenticated` | `authenticated` (signed-in app) \| `all` (app + public landing page) |
| is_active | boolean default `true` | pause/activate toggle |
| starts_at | timestamp null | optional start of display window |
| ends_at | timestamp null | optional end of display window |
| created_at / updated_at | timestamp | |

Index: `(is_active, starts_at, ends_at)`. Active banners are served statelessly and briefly cached via `GET /api/announcements/active`.

## dtr_verification_requests
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, cascade | intern who generated the link |
| ojt_term_id | FK ojt_terms null, nullOnDelete | term scope |
| reference_code | varchar(24) unique | human-readable ID printed on PDFs & receipts (e.g. `VER-2026-8F3A2B`) |
| token_hash | varchar(64) unique | SHA-256 hash of 256-bit random hex token (raw token never stored) |
| from_date / to_date | date | covered period |
| expected_supervisor_name / email | varchar(120/190) null | optional prefill / email invite target |
| record_ids | json | frozen sorted list of covered completed `attendance_records.id` |
| snapshot_hash | varchar(64) | SHA-256 digest of covered record timestamps/breaks/rendered minutes for tamper detection |
| sessions_count / rendered_minutes | unsigned int | frozen summary totals |
| status | varchar(16) default `pending` | `pending` \| `approved` \| `rejected` \| `revoked` |
| expires_at | timestamp | link expiry (1–30 days, default 7) |
| revoked_at / reviewed_at | timestamp null | lifecycle timestamps |
| reviewer_name / reviewer_title / reviewer_email | varchar(120/120/190) null | supervisor sign-off identity |
| reviewer_remarks | varchar(1000) null | optional approval feedback or required return remarks |
| reviewer_ip / reviewer_user_agent | varchar(45/255) null | audit metadata (hidden from JSON) |
| created_at / updated_at | timestamp | |

Indexes: `(user_id, ojt_term_id, status)`, `(user_id, from_date, to_date)`, `(status, expires_at)`.

## audit_logs
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| actor_id | FK users null, nullOnDelete | who performed it |
| user_id | FK users null, nullOnDelete | whose data it concerns |
| action | varchar(60) | e.g. `attendance.time_in`, `settings.policy_version_created` |
| auditable_type | varchar(120) null | full model class, e.g. `App\Models\AttendanceRecord` (the API returns the short class name, `AttendanceRecord`) |
| auditable_id | bigint null | |
| before | json null | |
| after | json null | |
| ip | varchar(45) null | |
| user_agent | varchar(255) null | |
| created_at | timestamp | append-only |

Indexes: `(user_id, created_at)`, `(auditable_type, auditable_id)`. No cascading deletes from users or attendance.

## Framework tables (not domain data)
The default Laravel migrations also create `sessions` (database session driver), `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` and `password_reset_tokens`. Sessions are required by session-cookie auth; the queue/batch tables exist for future background work. They are not exposed through the API.

## Relationships summary

```
users 1─1 student_profiles
users 1─1 user_reviews
users 1─N announcements (created_by, nullOnDelete)
users 1─N ojt_terms ─┬─ 1─N ojt_policies
                     ├─ 1─N attendance_records 1─N attendance_breaks
                     ├─ 1─N activity_logs N─1 attendance_records (nullable)
                     ├─ 1─N calendar_overrides
                     └─ 1─N dtr_verification_requests (1─N verified attendance_records)
attendance_records 1─N attendance_corrections
users 1─N audit_logs (actor + owner context)
```

## Data lifecycle rules
- Attendance records are never hard-deleted from the UI in this pass; corrections preserve originals.
- Audit rows survive user/record deletion (`nullOnDelete`).
- Migrations are additive; existing migrations are never edited after release.
- Seeders are intentionally empty (`DatabaseSeeder::run()` does nothing). No demo, test, or known-password accounts are created by deployment steps; tests build their own fixtures with factories.
