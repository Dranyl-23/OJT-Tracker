# SKILL: SECURITY ENGINEERING

## Mission
Protect student identity, attendance records, authentication sessions, and supervisor workflows through secure-by-design implementation.

## Threat model
Consider:
- Unauthorized access to another student's records.
- Account takeover and credential stuffing.
- Cross-site scripting and SQL injection.
- CSRF where cookie-based authentication is used.
- Privilege escalation.
- Forged timestamps and client-side hour manipulation.
- Duplicate or replayed attendance requests.
- Unauthorized attendance edits.
- Malicious or oversized file uploads.
- Sensitive data exposure through logs, exports, or errors.

## Mandatory controls
- Use Laravel's secure password hashing.
- Apply authentication and authorization to every protected endpoint.
- Enforce ownership server-side.
- Validate all inputs with allowlisted formats and limits.
- Use parameterized ORM/query patterns.
- Escape untrusted content on output.
- Apply rate limits to login, password reset, and sensitive operations.
- Configure secure cookies, HTTPS, and appropriate session settings.
- Protect secrets through environment configuration and secret management.
- Restrict uploaded file types, size, storage location, and access.
- Avoid exposing personal data in logs and error responses.
- Use least privilege for database and deployment accounts.

## Attendance integrity
- Use server-generated timestamps for official attendance events.
- Treat browser timestamps and calculated hours as untrusted.
- Protect Time In/Out against concurrent duplicate submissions.
- Preserve original values when corrections occur.
- Record actor, action, time, and relevant before/after values in audit history.
- Prevent students from approving their own records.
- Make manual adjustments explicit and traceable.
- Do not claim GPS or IP checks prove physical presence.

## Privacy
- Collect only data necessary for the product.
- Explain optional GPS/photo verification before enabling it.
- Restrict report and attachment access.
- Define retention and deletion behavior.
- Avoid exposing student details in public URLs or logs.

## Security testing
Test cross-user access, unauthenticated access, privilege escalation, injection, XSS, CSRF where applicable, rate limiting, file upload validation, replay/duplicate requests, and export authorization.

## Acceptance criteria
No known critical/high security issue remains; authorization is verified at the API layer; secrets are not committed; and audit history is protected.
