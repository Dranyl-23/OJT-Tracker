# SKILL: DATABASE ENGINEERING

## Mission
Design and maintain a normalized, reliable MySQL schema for OJT profiles, schedules, attendance sessions, activity logs, corrections, verification, and audit history.

## Core entities
- users
- student_profiles
- ojt_settings or versioned schedule/policy records
- attendance_records
- attendance_breaks (preferred when multiple breaks are supported)
- activity_logs
- attendance_corrections
- attendance_verifications (optional)
- audit_logs

## Design requirements
- Use migrations as the source of schema changes.
- Define foreign keys, unique constraints, indexes, nullability, and deletion behavior intentionally.
- Scope personal records to their owner.
- Store timestamps consistently, preferably UTC, and retain the configured IANA timezone for display and schedule interpretation.
- Store durations as integer minutes/seconds or another exact representation; avoid floating-point hour storage.
- Use decimal types only where genuinely required and define precision.
- Preserve original attendance values when corrections are requested or approved.
- Consider policy/schedule versioning so historical records retain the rules under which they were calculated.
- Avoid storing redundant derived totals unless there is a clear performance reason and a reliable recalculation strategy.
- Never cascade-delete audit history when a user or attendance record is archived or removed.

## Suggested attendance fields
- id
- user_id
- attendance_date (local business date)
- time_in_at
- time_out_at
- rendered_minutes
- regular_minutes
- overtime_minutes
- status
- policy_version_id or policy snapshot reference
- remarks
- created_at / updated_at

Use a separate attendance_breaks table for zero or more break intervals:
- id
- attendance_record_id
- break_start_at
- break_end_at
- created_at / updated_at

## Integrity rules
- Prevent more than one open session per user unless multi-session support is explicitly designed.
- Validate that time-out follows time-in.
- Validate that break intervals are within the duty interval and do not overlap.
- Prevent duplicate attendance for the same user and business date when the policy is one record per day.
- Add indexes for owner/date queries and reporting filters.
- Use transactions for related writes.
- Decide whether records are soft-deleted, archived, or immutable; preserve auditability.

## Migration and data safety
- Never edit an already-applied production migration to change history; create a new migration.
- Back up before destructive schema changes.
- Use explicit data migrations for transformations.
- Test migrations against realistic data and rollback behavior where safe.
- Do not seed fake attendance into production.

## Acceptance criteria
Schema supports the agreed business rules, constraints protect key invariants, migrations run cleanly, indexes support expected queries, and historical records remain traceable.
