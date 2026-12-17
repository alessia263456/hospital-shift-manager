# Plan — Slice 5C: Persistence, API and roster lifecycle

## Size

**L.** This slice adds durable monthly generation results and provenance, a stable Laravel API, and transaction-safe editing, regeneration, publication and downstream-month conflict handling. It spans migrations, services, controllers, documentation and database-backed tests.

## Approach

Extend the existing `RosterGenerationService` / `RosterOptimizationService` path so Laravel constructs the snapshot, calls the private solver, independently validates its complete response, and only then commits a generated draft with assignments, vacancies/findings, input fingerprint, solver identity/version, timing, proof status, missing-context disclosure and run history. Add a month-level lifecycle record because the current per-occurrence `draft`/`published` status cannot represent stale state, generation provenance or atomic month-level operations. Keep stable place identities and the 5A fallback-place representation in persistence.

Add Head Nurse-only generation/regeneration, assignment correction, publication and published-next-month conflict endpoints under C-017. Centralize Europe/Bucharest cutoff and assignment validation in services used by every mutation path. Lock the target month and relevant occurrences in database transactions; recheck the input fingerprint before commit. Preserve started and manually corrected assignments during regeneration, mark dependent drafts stale after context-changing corrections, and require explicit preview approval plus joint validation before atomically changing a published following month. Reuse `WholeRosterValidator`, `RosterSnapshotBuilder`, current Sanctum/role conventions and handwritten API types. Do not change C-017 or any approved rule.

## Files

| Action | Path | What |
|---|---|---|
| Add | `backend/database/migrations/<timestamp>_create_monthly_roster_lifecycle_tables.php` | Persist month lifecycle/version state, generation runs and provenance, vacancies/findings, and assignment history/source; add assignment linkage to stable occurrence places as required. Preserve referential integrity and uniqueness for one active roster month and each place assignment. Exact table split follows existing migration conventions. |
| Add/update | `backend/app/Models/MonthlyRoster.php`, `RosterGenerationRun.php`, assignment/history models | Represent month state, immutable generation-run evidence, place assignments and auditable manual/source changes. |
| Add | `backend/app/Services/RosterCutoff.php`, `RosterLifecycleService.php`, `RosterAssignmentService.php` | Shared local cutoff, snapshot/result persistence, mutation validation, regeneration preservation, stale-draft handling and published-month conflict preview/commit. |
| Update | `backend/app/Services/RosterGenerationService.php`, `RosterOptimizationService.php`, `RosterSnapshotBuilder.php` | Add persisted assignment/history/boundary context inputs and return the validated, persistable result; keep validator acceptance before writes. |
| Add | `backend/app/Http/Controllers/RosterGenerationController.php`, `RosterAssignmentController.php`, `RosterPublicationController.php` | Stable month generation/read, correction, publication and conflict-preview/resolution API actions. |
| Update | `backend/routes/api.php` | Register C-017 routes behind existing Sanctum middleware; enforce Head Nurse authorization at controller/service boundaries. |
| Update | `backend/app/Http/Controllers/ShiftOccurrenceController.php`, `RosterInputController.php`, and any other roster mutation endpoint identified by route review | Apply shared month cutoff and transaction/version checks consistently to occurrence or planning-input mutations that affect generated rosters. |
| Update | `docs/API.md` | Document C-017 request/response shapes, authorization, Romanian errors, status codes, cutoff and conflict behavior. |
| Add/update | `backend/tests/Feature/RosterGenerationTest.php`, `RosterLifecycleTest.php`, `RosterApiTest.php`; focused service/unit tests | Verify persistence, API contract, authorization, validation-before-save, concurrency and lifecycle boundaries. |
| Update | `docs/agents/ARCHITECTURE.md`, `docs/agents/DATABASE.md` | Record the implemented lifecycle persistence and transaction ownership, consistent with approved D-066/D-067. |

## Tests

| # | Behaviour | Test (file · kind) | Not automated? why |
|---|---|---|---|
| 1 | Stable month-generation request/response exposes assignments, vacancies with Romanian explanations, validator findings, proof status, provenance and context completeness | `RosterApiTest.php` · PHPUnit feature/response contract | — |
| 2 | Head Nurse can generate; other roles cannot; unauthenticated and forbidden requests return C-017 statuses | `RosterApiTest.php` · PHPUnit feature | — |
| 3 | Solver unavailable, malformed output, fingerprint mismatch, or independent-validator violation persists no run/result mutation | `RosterGenerationTest.php` · PHPUnit feature/service | — |
| 4 | Run provenance and stable requirement/place identities, including replaced Brancardier and fallback place references, survive persistence and readback | `RosterGenerationTest.php` · PHPUnit feature | — |
| 5 | Cutoff is open immediately before and closed at/after 00:00 on the next month’s first day in Europe/Bucharest; reads still work afterward | `RosterLifecycleTest.php` · PHPUnit feature with frozen time | — |
| 6 | All relevant mutation endpoints enforce cutoff, authorization and current month ownership, including shifts whose end falls in the next month | `RosterLifecycleTest.php` · PHPUnit feature | — |
| 7 | Manual correction changes only place assignment, validates the whole affected roster, and records previous/current holder and reason/source | `RosterLifecycleTest.php` · PHPUnit feature | — |
| 8 | Regeneration preserves started assignments and manual corrections, rejects stale input fingerprints, and persists no invalid solver output | `RosterLifecycleTest.php` · PHPUnit feature with solver fakes | — |
| 9 | Current-month correction marks a dependent downstream draft stale and blocks publication until regeneration | `RosterLifecycleTest.php` · PHPUnit feature | — |
| 10 | Published-next-month conflict returns assignment-only preview; explicit resolution validates both months and commits atomically; failure leaves both unchanged | `RosterLifecycleTest.php` · PHPUnit feature | — |
| 11 | Concurrent generation, correction, publication and conflict resolution serialize or return 409 without partial writes | `RosterLifecycleTest.php` · PostgreSQL feature/concurrency cases | — |
| 12 | Database schema upgrades and rollbacks are safe in the isolated test database | Canonical migration-cycle command and backend test suite | — |

Run database-dependent tests sequentially through the isolated `backend-test` Compose service under D-064. Do not use the development `backend` service for PHPUnit or migration-cycle operations.

## Sequencing

One builder: first write focused persistence/API/lifecycle feature tests, then add schema and models; add a shared cutoff and transaction-safe lifecycle service; connect the existing validated generation seam; implement correction/regeneration/stale-draft behavior; add published-next-month preview and atomic resolution; expose/document the API; then run sequential isolated PostgreSQL suites and ledger lint. No parallel builders: the shared schema, service boundary and transaction behavior are tightly coupled.

## Risks

| Risk | Mitigation |
|---|---|
| Solver and persisted roster diverge | Persist only after the existing independent validator passes; compare vacancies/findings and fingerprint before commit. |
| Competing input edits or generation race a solve | Lock/version the monthly lifecycle and recheck canonical fingerprint immediately before persistence; return 409 on stale state. |
| Month cutoff differs between write paths | Centralize timezone-aware cutoff logic and test just before, at and after the instant on every mutation class. |
| Manual and started assignments are overwritten | Include protected assignments in solver locks and verify preservation again under the commit transaction. |
| Published following month is partially changed | Preview first; validate both months and update atomically only after explicit resolution. Roll back both on any failure. |
| Assignment history fails to explain holder changes | Persist append-only prior/current holder, source and reason for each correction or lifecycle assignment change; do not infer payroll accounting. |
| Slice 5B's realistic-month performance target remains unmet | Preserve the recorded FEASIBLE/proof status honestly; 5C does not relax constraints, claim optimality, or alter the benchmark. Report the existing 5B performance miss as a dependency limitation. |

## Out of scope

- Frontend generation/result/lifecycle UI and Playwright acceptance flow; that is 5D and requires the approved DS-008 extension first.
- Changes to solver model/protocol, staffing rules, hard constraints, preference semantics or 5B's performance threshold.
- Payroll accounting, overtime, contract-hours reconciliation and compensatory-time policy under Q-014.
- Publication notification recipients/content under Q-016.
- D-065 unexpected post-publication absence replacement chains and the separate marketplace swap/transfer workflows.
- New roles, configurable permissions, API code generation, or changes to approved contracts/decisions.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-001–D-004 | React/Laravel REST boundary, Sanctum sessions, PostgreSQL, handwritten API types and PHPUnit response checks | Establishes implementation/API/test conventions | confirm |
| D-066 | Laravel owns persistence, authorization and independent validation; private solver does not persist; invalid output is rejected | Defines the generation commit boundary and responsibilities | confirm |
| D-067 | Start-date month ownership; exact local cutoff; manual correction/history; preservation; stale drafts; explicit atomic published-month resolution; disclose missing history | Directly defines lifecycle behavior | confirm |
| D-068 | Deterministic generation and truthful proof status; correctness outranks the 10-second target | Persist/report solver result accurately | confirm |
| D-069–D-070 | Configured-hour DST semantics; closure and shared-validator boundary | Preserve the same validated snapshot semantics across persistence | confirm |
| D-013–D-017, D-024–D-025, D-044 | Head Nurse roster authority, publication and scheduling constraints | Authorization, validation and lifecycle consistency | confirm |
| D-056, D-060–D-063 | Qualification/substitute, shared-care place, monthly mark and partial-roster rules | Persistence must retain place identity and validator inputs | confirm |
| D-064 | Isolated test-database identity and sequential shared-DB suites | Governs migration and PostgreSQL test execution | confirm |
| C-014–C-017 | Place representation, planning inputs, private solver contract, and stable monthly generation/lifecycle API | API and persistence contract boundaries; no contract changes planned | confirm |
| PATTERN-009 | Independent validation of optimization output; candidate status | Relevant for awareness; validator is already required by approved D-066/C-016 | confirm as candidate / not an approved dependency |
| Q-003 | Shift month ownership resolved for roster only | Roster start-date ownership is now D-067; payroll remains separate | confirm answered for roster ownership only |
| Q-014 | Payroll and contract/overtime treatment remains open | Explicitly out of scope; no payroll inference | confirm remains open |
| Q-016 | Publication notification recipients/content remain open | Keep notification behavior outside this slice | confirm remains open |

### Considered, not applied

- **PATTERN-008** — Candidate place-reconciliation pattern; inspect current synchronization behavior during implementation, but it is not an approved dependency.
- **D-005** — PHP generation implementation was superseded by approved D-066; retain the roster-grid requirement for 5D only.

### Assumptions (no entry behind them)

- None. The exact table decomposition and endpoint paths are implementation details to settle against current migrations/routes while preserving C-017; no contract amendment is proposed.
