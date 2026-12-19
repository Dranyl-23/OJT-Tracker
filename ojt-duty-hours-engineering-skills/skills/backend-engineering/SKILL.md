# SKILL: BACKEND ENGINEERING (LARAVEL)

## Mission
Implement secure, testable Laravel APIs and authoritative OJT attendance business logic.

## Layering
- Controllers: HTTP orchestration only.
- Form Requests: validation and authorization preconditions.
- Services/actions: attendance and progress business rules.
- Models: relationships and carefully scoped persistence behavior.
- Policies: record-level authorization.
- API Resources: stable response serialization.
- Jobs: only for work that is genuinely asynchronous.

## Core services
- AttendanceService
- DutyHoursCalculatorService
- OjtProgressService
- AttendanceCorrectionService
- AttendanceReportService
- AuditLogService

## Attendance API behavior
### Time In
- Require an authenticated user.
- Generate the authoritative timestamp on the server.
- Enforce one active session per user unless multi-session support is explicitly approved.
- Use transaction/locking or a database invariant to protect against concurrent duplicate requests.
- Return the created attendance resource and current session state.

### Breaks
- Support the agreed break policy.
- Validate break start/end ordering, overlap, and containment within the duty interval.
- Do not deduct breaks unless policy says they are deductible.
- Handle multiple breaks if configured.

### Time Out
- Require an existing open session.
- Generate the authoritative timestamp on the server.
- Reject invalid ordering and duplicate completion.
- Calculate rendered minutes server-side.
- Persist calculated values and audit-relevant changes transactionally.
- Return the updated attendance resource.

## Calculation rules
- Use exact duration arithmetic (integer minutes/seconds).
- Explicitly define rounding: none, floor, nearest, or ceiling; do not invent a policy.
- Separate elapsed time, deductible break time, net rendered time, regular time, and overtime.
- Do not infer overtime from elapsed time without a configured threshold and policy.
- Handle overnight shifts using full timestamps, not only clock strings.
- Define daylight-saving behavior when applicable.
- Treat incomplete sessions separately from completed rendered time.

## API quality
- Use consistent JSON response envelopes or documented resource responses.
- Return meaningful HTTP status codes.
- Validate pagination and filter inputs.
- Rate-limit sensitive endpoints.
- Avoid leaking stack traces or internal SQL errors.
- Use transactions for multi-step changes.
- Document endpoints and validation errors.

## Authorization
- Every record lookup must enforce ownership or a policy.
- Never rely only on hidden frontend controls.
- Supervisor actions require an authorized supervisor relationship.
- Students cannot approve their own records.
- Protect correction and verification endpoints separately.

## Testing
Test success, validation failures, concurrent duplicate requests, cross-user access, invalid timestamps, break overlap, overnight shifts, and correction audit behavior.

## Acceptance criteria
APIs enforce business rules server-side, persist accurate data, protect ownership, provide predictable errors, and pass automated tests.
