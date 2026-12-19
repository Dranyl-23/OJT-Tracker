# OJT Duty Hours Tracker — Engineering Skills

A modular engineering skill pack for building a production-ready OJT Duty Hours Tracker using Laravel, Vue 3, and MySQL.

## Package structure

- `MASTER_SKILL.md` — project-wide instructions and engineering workflow.
- `skills/software-architecture/SKILL.md` — requirements, architecture, API contracts, and technical decisions.
- `skills/database-engineering/SKILL.md` — relational schema, migrations, integrity, and data lifecycle.
- `skills/backend-engineering/SKILL.md` — Laravel APIs, attendance domain logic, validation, and authorization.
- `skills/frontend-engineering/SKILL.md` — Vue application structure, API integration, and user workflows.
- `skills/ui-ux-engineering/SKILL.md` — visual system, responsive behavior, accessibility, and interaction states.
- `skills/security-engineering/SKILL.md` — threat modeling, privacy, authorization, and attendance integrity.
- `skills/qa-testing/SKILL.md` — test strategy, edge cases, regression, and acceptance criteria.
- `skills/devops-deployment/SKILL.md` — production configuration, deployment, monitoring, and backups.

## How to use

1. Extract this ZIP into your project or agent's skills directory.
2. Give your coding agent `MASTER_SKILL.md` as the top-level project instruction.
3. Load the relevant `skills/*/SKILL.md` before asking the agent to perform work in that area.
4. Ask the agent to inspect the existing repository before changing files.
5. Execute the project in phases; do not ask the agent to implement everything blindly in one pass.

## Important project defaults

- Frontend: Vue 3 + Composition API + Vite.
- Backend: Laravel REST API.
- Database: MySQL.
- Primary use: one student's personal OJT records, with architecture that can later support supervisors and multiple students.
- Attendance timestamps: server-generated and stored consistently in UTC; display in the user's configured timezone.
- Authoritative calculations: backend only.
- Verification: personal records and supervisor-approved records must be distinguishable.
- Sample data: development/testing only; never present seeded examples as real attendance.

## Customization before implementation

Confirm the school's required hours, company schedule, timezone, break policy, grace period, overtime rules, and whether supervisor verification is required. Do not assume these policies.
