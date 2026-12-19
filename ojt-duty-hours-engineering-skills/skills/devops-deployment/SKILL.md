# SKILL: DEVOPS AND DEPLOYMENT

## Mission
Deploy and operate the OJT Duty Hours Tracker safely with reproducible configuration, reliable database handling, monitoring, and recovery procedures.

## Environment separation
Maintain separate local/development, staging, and production environments.

- Never use production credentials locally.
- Never commit `.env` files or secrets.
- Keep environment variables documented in an example file without real secrets.
- Disable debug mode in production.
- Configure allowed hosts/origins and CORS narrowly.

## Deployment checklist
- Provision supported PHP/runtime and database versions.
- Configure web server and HTTPS.
- Configure environment variables and secret storage.
- Install dependencies using production-safe options.
- Build the Vue frontend.
- Run reviewed database migrations.
- Configure storage permissions.
- Configure queues/scheduler only when needed.
- Configure logs and error reporting.
- Verify health endpoints and database connectivity.
- Run smoke tests after deployment.

## Database safety
- Back up before migrations that may affect data.
- Test restore procedures, not just backup creation.
- Use least-privilege database accounts.
- Define retention and backup schedules.
- Monitor storage and backup failures.
- Do not run destructive seeders in production.

## Monitoring
Monitor:
- Application errors.
- API latency and failure rates.
- Database availability and slow queries.
- Queue failures if queues are used.
- Disk/storage capacity.
- Backup success.
- Authentication anomalies where practical.

Avoid logging passwords, tokens, full sensitive payloads, or unnecessary personal data.

## Rollback and incident readiness
Document:
- Application rollback procedure.
- Database migration recovery strategy.
- Backup restore steps.
- Secret rotation process.
- Incident triage and communication steps.

Do not assume database rollback is always safe after user data has been written. Prefer forward-fix or tested restore strategies based on the migration.

## Acceptance criteria
A clean production deployment succeeds, HTTPS is active, migrations are verified, backups are restorable, secrets are protected, and smoke tests pass.
