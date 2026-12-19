# SKILL: FRONTEND ENGINEERING (VUE 3)

## Mission
Build a maintainable Vue 3 application that provides clear OJT workflows and integrates with the Laravel API without duplicating authoritative business logic.

## Structure
Use feature-oriented organization where practical:
- components/
- layouts/
- pages/
- composables/
- services/
- stores/
- router/
- assets/

Use Composition API and reusable components. Keep API access in service modules and shared state in appropriate stores/composables.

## Required pages
1. Login / registration / password reset.
2. Dashboard.
3. Attendance and active duty session.
4. Attendance history and detail.
5. Calendar.
6. Daily activity logs.
7. Reports and exports.
8. OJT settings.
9. Profile.
10. Optional supervisor review screens.

## Attendance UX
- Display current attendance state clearly.
- Prevent accidental repeated clicks while requests are pending.
- Reflect server-confirmed timestamps and calculations.
- Handle network failure without falsely showing a successful Time In/Out.
- Refresh or reconcile state after uncertain network outcomes.
- Explain incomplete sessions and correction workflows.
- Never calculate and submit client-side rendered hours as authoritative values.

## API integration
- Centralize API client configuration.
- Handle authentication expiry.
- Handle validation errors and server errors consistently.
- Avoid duplicate requests.
- Use pagination for long histories.
- Keep server state synchronized after mutations.
- Do not use mock data outside clearly labeled development/demo modes.

## UI states
Every data-driven page must provide:
- Loading state.
- Empty state.
- Error state.
- Success/confirmation feedback.
- Disabled/pending state for actions.
- Useful retry behavior where appropriate.

## Accessibility and responsiveness
- Semantic HTML.
- Keyboard-operable controls.
- Visible focus states.
- Labels for form fields.
- Adequate contrast.
- Responsive navigation and tables.
- Touch-friendly controls.
- No horizontal overflow at common mobile widths.

## Acceptance criteria
All pages use real API data, core workflows work on desktop and mobile, errors are understandable, and UI state never claims a server action succeeded before confirmation.
