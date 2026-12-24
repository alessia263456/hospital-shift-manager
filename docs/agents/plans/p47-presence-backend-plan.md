# Plan — Prezență backend (DS-011)

- **Status:** Approved by the project owner on 2026-12-23.
- **Branch:** `feat/presence-backend`
- **Base:** local `main` at `742d1225c3db1a88490234ac66e14f53e386b841`
- **Implementation worktree:** `/home/elena/Work/worktrees/presence-backend`

## Size

**L** — Attendance includes employee clock-in/out, shared numeric-code administration, Head Nurse verification and correction, audit history, and durable links to published roster assignments. The resulting data must support later Pontaj aggregation, but this plan does not implement Pontaj.

## Approach

Add attendance persistence tied to the employee and published shift assignment, with immutable correction history and stable roster provenance. Reuse existing Sanctum authentication, fixed role checks, employee records, published schedules, validation, and isolated PostgreSQL testing conventions.

Implement the project-approved numeric-code prototype, including automatic daily rotation and Admin management. Implement the agreed missing-clock-out behavior. Keep hospital confirmation pending under Q-013 and do not implement Pontaj or frontend changes.

## Phases

### Phase 1 — Attendance schema and assignment provenance

**Work**

- Add attendance records related to the employee and published shift assignment.
- Store clock-in/out timestamps, estimated clock-out state, completion and verification state, and timestamps needed for later aggregation.
- Add append-only correction history preserving previous and replacement values, actor, and time. Manual correction does not require a reason.
- Retain stable assignment and roster-revision provenance so later roster edits or revisions cannot erase or reassign historical attendance.
- Preserve attendance when an employee is logically removed.

**Expected files**

- New migrations in `backend/database/migrations/`
- New attendance and correction-history models in `backend/app/Models/`
- Schema coverage in `backend/tests/Feature/DatabaseSchemaTest.php` or focused tests
- New `backend/tests/Feature/AttendanceTest.php`

**Acceptance criteria**

- Attendance remains attached to the assignment and employee identity that existed when recorded.
- Roster revisions and later edits cannot silently move or delete attendance.
- Corrections preserve original values and identity.
- Fresh and legacy migration paths work.

### Phase 2 — Daily shared-code rotation and Admin management

**Work**

- Add secure shared attendance-code storage and automatic daily rotation.
- Allow Admin to view and manage the current code. Do not expose it to other roles or include it in employee API responses or logs.
- Define rotation boundary using existing application timezone conventions; if none apply, use Europe/Bucharest as the application-local attendance timezone.
- Ensure code rollover cannot invalidate a clock request halfway through processing.
- Apply existing server-side validation and rate-limiting conventions.

**Expected files**

- Attendance code configuration/service and any required model or migration under `backend/app/` and `backend/database/`
- Scheduler registration in the existing Laravel scheduling mechanism
- Admin-only controller/request/routes under `backend/app/Http/` and `backend/routes/api.php`
- `backend/tests/Feature/AttendanceTest.php`
- `docs/API.md`
- Relevant decision ledger entry documenting Admin ownership, daily rotation, and Admin visibility

**Acceptance criteria**

- Rotation produces a new valid shared code once per day and is safe across retries/restarts.
- Admin can read/manage the code; employees, Head Nurse, Head Doctor, and unauthenticated callers cannot.
- Employee clock endpoints validate against the active code.
- Code values are never logged or returned outside the Admin-only management response.
- Existing four application roles remain unchanged.

### Phase 3 — Employee clock-in/out

**Work**

- Implement signed-in employee clock-in and clock-out for their own eligible published assignment using the active shared numeric code.
- Enforce assignment ownership, duplicate and out-of-order action rules, and server-side code validation.
- Store actual timestamps and preserve the assignment/revision provenance captured in Phase 1.

**Expected files**

- Attendance controller/request/service files under `backend/app/`
- `backend/routes/api.php`
- `backend/tests/Feature/AttendanceTest.php`
- `docs/API.md`

**Acceptance criteria**

- Employees can record their own clock-in and clock-out only.
- Invalid code, wrong assignment, duplicate action, and invalid ordering fail without partial mutation.
- Concurrent duplicate requests cannot create conflicting records.
- API and staff-facing validation responses follow existing conventions, including Romanian staff-facing text where applicable.
- Numeric-code capture is documented as project-approved prototype behavior; Q-013 remains open for hospital confirmation.

### Phase 4 — Missing clock-out, verification, correction, and absence

**Work**

- If clock-in exists and clock-out is missing after scheduled shift end, estimate clock-out at the scheduled shift end and flag it for Head Nurse verification.
- If both timestamps are missing, do not assume attendance or create worked hours.
- Allow Head Nurse to verify an estimate or correct clock-in/out. Corrections do not require a reason and append audit history.
- Support overnight intervals and elapsed-time handling across midnight and daylight-saving transitions.
- Record reported absence against the assignment. Absence recording does not start a replacement chain.
- Ensure corrections cannot silently modify submitted or approved Pontaj. Pontaj is out of scope; preserve sufficient immutable history and source versioning for its later implementation.

**Expected files**

- Attendance service/controller/request/model files
- Correction-history migration if not included in Phase 1
- `backend/tests/Feature/AttendanceTest.php`
- `docs/API.md`

**Acceptance criteria**

- Estimated, incomplete, and verified records are distinguishable.
- No attendance is inferred when both timestamps are absent.
- Head Nurse can verify estimates and correct records; employees cannot.
- Corrections append history and do not alter original audit values.
- Absence recording does not start a replacement chain.
- A later Pontaj implementation can detect corrections after submission/approval instead of silently rewriting report data.

### Phase 5 — DS-011 review/read API and evidence

**Work**

- Provide Head Nurse monthly attendance data and chronological employee records needed for DS-011, including estimated/incomplete indicators and correction history.
- Provide employees only their own attendance read scope where needed.
- Document endpoints, authorization, payloads, errors, time semantics, code administration boundaries, and hospital-confirmation status.
- Update implementation evidence accurately. Do not implement the frontend or Pontaj.

**Expected files**

- Attendance controller/request/resource/service files
- `backend/routes/api.php`
- `backend/tests/Feature/AttendanceTest.php`
- `docs/API.md`
- Relevant status/evidence entries in `docs/REQUIREMENTS.md` and `docs/agents/plans/p47-implementation-roadmap.md`
- Relevant decision ledger entries, including the new code-management rule

**Acceptance criteria**

- Monthly reads and direct lookups enforce the same authorization.
- Responses are deterministic for the requested month and suitable for later Pontaj aggregation.
- Documentation matches actual behavior and marks Q-013 hospital confirmation as pending.
- Requirements and roadmap evidence reports only behavior verified by tests.

## Test coverage and isolation

Run tests only through the documented isolated `backend-test` Compose service, never through the development `backend` service. Keep database-dependent suites sequential because they share the isolated test database.

Cover:

- Schema constraints, relationships, and migration paths.
- Role access for employee, Head Nurse, Head Doctor, and Admin.
- Admin code viewing/management; denial for all other roles.
- Daily rotation, date/time boundary, retry/restart safety, and clock requests during rollover.
- Invalid codes, rate limits, duplicates, concurrent requests, and out-of-order actions.
- Missing clock-out estimated at scheduled end; no inference when both timestamps are absent.
- Head Nurse verification/correction and immutable correction history.
- Overnight shifts, month boundaries, Europe/Bucharest daylight-saving boundaries, and elapsed duration.
- Roster revision/edit cases confirming historical attendance remains assigned to its original source.
- Absence entry does not start replacement behavior.

Use the canonical isolated backend test and migration-cycle commands from `AGENTS.md`. Do not run database-reset operations against any development or shared database.

## Knowledge and decisions

- **D-001–004:** Laravel REST API, Sanctum, PostgreSQL, documented endpoints, and PHPUnit conventions.
- **D-024:** exactly four fixed application roles.
- **D-028:** Head Nurse may correct attendance.
- **D-029:** Head Nurse records absence; this alone does not start replacement.
- **D-042/D-043:** numeric attendance code, shared by department and used by signed-in employees.
- **D-064:** isolated PostgreSQL test boundary.
- **D-077:** roster revisions; attendance must retain historical assignment provenance.
- **D-081:** scheduled-end estimate, review flag, audit-preserving correction, overnight support; manual correction reason is not required.
- **D-082/D-083:** later Pontaj boundaries only; no Pontaj implementation here.
- **Q-013:** hospital confirmation of code-based attendance remains pending.
- **DS-011:** approved Prezență mock guides review data needs; frontend implementation is out of scope.

The daily rotation and Admin visibility rule is a new project decision to record in the ledger before implementation. Q-013 remains open and must not be marked hospital-confirmed.

## Unresolved business decisions

There are **no remaining business decisions that block this Prezență implementation** under the clarified scope. The code’s daily rotation and Admin management are specified. Existing Q-013 hospital confirmation remains pending but does not block the approved prototype.

Technical choices the implementer may make autonomously include migration/model names, route naming consistent with the API, transaction boundaries, locking/idempotency strategy, indexes, and secret storage mechanics, provided they satisfy the acceptance criteria and existing security conventions.

## Out of scope

- Pontaj aggregation, submission, review, approval, export, and PDF generation.
- Frontend routes, components, screens, mocks, or TypeScript types.
- New application roles.
- Wage, overtime, compensation, or deduction calculations.
