# Database Schema (MySQL 8, utf8mb4)

All timestamps are stored in UTC. Business dates and display times are derived in the policy's IANA timezone. Durations are unsigned integer **minutes** — no floating-point hours.

## users
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(255) | validation caps at 120 characters |
| email | varchar(255) unique | lowercase; validation caps at 190 characters |
| email_verified_at | timestamp null | framework column, unused (no email verification flow) |
| password | varchar(255) | bcrypt |
| role | varchar(20) default `student` | reserved for future supervisor role |
| avatar_path | varchar(255) null | private `local` disk path (`avatars/{user_id}/{uuid}.{ext}`); never exposed or fillable |
| avatar_updated_at | timestamp null | timestamp of latest avatar upload |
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

## ojt_policies (immutable, versioned)
| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, cascade | |
| version | unsigned int | unique `(user_id, version)` |
| required_minutes | unsigned int | default 29160 (486 h) |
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
| remarks | text null | |
| created_at / updated_at | timestamp | |

Indexes: `(user_id, attendance_date)`, `(user_id, status)`, `(ojt_policy_id)`.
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
| attendance_record_id | FK null, nullOnDelete | optional link |
| log_date | date | business date |
| title | varchar(160) | |
| description | text null | |
| duration_minutes | unsigned int null | informational only, never counted as duty |
| created_at / updated_at | timestamp | |

Index `(user_id, log_date)`.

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
users 1─N ojt_policies
users 1─N attendance_records 1─N attendance_breaks
attendance_records 1─N attendance_corrections
users 1─N activity_logs N─1 attendance_records (nullable)
users 1─N audit_logs (actor + owner context)
```

## Data lifecycle rules
- Attendance records are never hard-deleted from the UI in this pass; corrections preserve originals.
- Audit rows survive user/record deletion (`nullOnDelete`).
- Migrations are additive; existing migrations are never edited after release.
- Seeders are intentionally empty (`DatabaseSeeder::run()` does nothing). No demo, test, or known-password accounts are created by deployment steps; tests build their own fixtures with factories.
