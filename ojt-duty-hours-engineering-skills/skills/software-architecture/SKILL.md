# SKILL: SOFTWARE ARCHITECTURE

## Mission
Translate the OJT Duty Hours Tracker requirements into a coherent, maintainable system architecture and implementation plan.

## Responsibilities
- Inspect the repository and document its current stack, structure, conventions, dependencies, and deployment model.
- Identify actors: student, optional supervisor, and future school/company coordinator.
- Define system boundaries, modules, data ownership, API contracts, and trust boundaries.
- Produce architecture decision records for significant choices.
- Keep the initial product focused on a personal tracker while preserving a path to multi-user expansion.

## Required outputs
1. Requirements specification with functional and non-functional requirements.
2. Explicit assumptions and unresolved questions.
3. Context diagram and component architecture.
4. Module boundaries and dependency direction.
5. Database entity overview.
6. API endpoint inventory and response conventions.
7. Threat and risk overview.
8. Phased delivery plan with acceptance criteria.

## Architecture rules
- Prefer a modular monolith for the initial Laravel application unless repository scale justifies another approach.
- Keep attendance calculations in a domain/service layer.
- Keep persistence concerns out of UI components.
- Use stable identifiers and explicit ownership relationships.
- Design optional supervisor verification as an extension, not a requirement for personal tracking.
- Avoid microservices, event buses, and complex infrastructure without a demonstrated need.
- Define timezone, timestamp, rounding, break, overtime, and correction semantics before implementing calculations.

## Required discovery questions
Confirm:
- Required OJT hours.
- Internship start date.
- Working days and normal shift.
- Break duration and whether breaks are fixed or manually recorded.
- Grace period and late/undertime policy.
- Overtime policy.
- Timezone.
- Whether the student can edit records directly or must request corrections.
- Whether supervisor verification is required.
- Whether reports must follow a school/company template.

Do not block unrelated scaffolding while waiting for policy answers; mark unresolved rules and avoid hardcoding them.

## Acceptance criteria
Architecture is accepted when modules, ownership, data flow, calculation authority, security boundaries, and integration contracts are documented and consistent.
