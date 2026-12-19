# SKILL: QA AND TESTING

## Mission
Verify that the OJT system is functionally correct, secure, reliable, and usable. Do not equate successful compilation with product completion.

## Test layers
- Unit tests for calculations and domain rules.
- Feature/integration tests for Laravel endpoints and persistence.
- Frontend component tests for important interactions.
- End-to-end tests for full student workflows.
- Manual responsive and accessibility checks.
- Security and authorization tests.

## Calculation test matrix
Cover:
- Same-day shift.
- Multiple breaks.
- No break.
- Break deduction enabled/disabled.
- Partial shift.
- Late arrival.
- Early departure.
- Overtime with configured policy.
- Overnight shift.
- Invalid time ordering.
- Overlapping breaks.
- Break outside duty interval.
- Rounding boundaries.
- Timezone conversion.
- Daylight-saving transition where relevant.
- Incomplete session.
- Duplicate Time In/Out.

Use exact expected minute values in tests. Avoid approximate floating-point assertions.

## End-to-end workflow
1. Register and authenticate.
2. Complete student profile.
3. Configure required hours and schedule.
4. Record Time In.
5. Record break(s), if supported.
6. Record Time Out.
7. Verify calculated rendered time.
8. Verify dashboard totals and remaining hours.
9. Review attendance history and calendar.
10. Create activity log.
11. Submit a correction request if enabled.
12. Generate PDF/Excel/CSV report.
13. Verify mobile workflow.
14. Verify one user cannot access another user's records.

## Defect management
For each defect:
- Record reproduction steps.
- Capture expected and actual behavior.
- Identify root cause.
- Identify affected modules and data.
- Fix the underlying issue.
- Add a regression test.
- Retest related workflows.

## Release gate
Report:
- Tests executed.
- Pass/fail counts.
- Known defects by severity.
- Security findings.
- Browser/device coverage.
- Unverified areas.
- Release recommendation.

Never claim all tests pass unless the test commands actually ran and results were inspected.
