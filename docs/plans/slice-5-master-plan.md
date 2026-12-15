# Master plan — Slice 5: Complete roster scheduling with OR-Tools CP-SAT

**Status:** Approved by the project owner on 2026-12-15. This master plan records the full scope and approval gates. It does not authorize implementation. Slices 5A, 5B, 5C and 5D each require a separate `/plan`, explicit approval and `/build` in a fresh conversation.

**Repository baseline:** `main`, clean, ahead 4 of `origin/main` after fetch and fast-forward pull reported “Already up to date.”

## Size

**XL.** The work spans the complete scheduling rule set, an independently deployed optimization service, persistence and concurrency, roster ownership/cutoff lifecycle, a new DS-008 generation flow, real-API E2E and CI/deployment changes.

## Approach

Laravel remains the authoritative backend for authentication, authorization, business data, persistence, lifecycle and the independent whole-roster validator. A private, pinned, containerized OR-Tools CP-SAT sidecar performs complete month-wide scheduling optimization; only Laravel may call it. Laravel validates every solver result before persistence and rejects the result as a whole if any approved hard constraint is violated.

Solve the full target month with all relevant available historical assignments. Maximize filled staffing places subject to every approved hard constraint; never relax a constraint to fill a place. Return valid partial coverage with Romanian vacancy explanations when necessary. Use deterministic configuration and deterministic preference tie-breaks only; report whether coverage is proven maximum or merely the best valid result found within the search limit. The 10-second p95 goal is subordinate to correctness.

This changes D-005's PHP generation implementation. The owner explicitly approved D-005 → D-066 on 2026-12-15; D-005's React roster grid remains in force. The earlier rejection is reopened on this new explicit owner decision. No new preference weights, workload balancing formulas, policy rules, or public solver access are introduced. OR-Tools CP-SAT is appropriate to constraint-heavy employee scheduling; the service boundary avoids making PHP responsible for implementing an optimizer. Its practical runtime and proof time depend on eligibility density and rule interactions, so the realistic full-month benchmark is part of 5B, not a presumed outcome. See [OR-Tools employee scheduling](https://developers.google.com/optimization/scheduling/employee_scheduling), [CP-SAT](https://developers.google.com/optimization/cp/), and [installation](https://developers.google.com/optimization/install).

## Approved scope and rules

- Use actual staff, versioned shift occurrences, staffing requirements/places, qualifications, availability, planning marks and persisted assignments.
- Enforce professional-role and qualification matching, conditional substitute eligibility, C/L/E hard restrictions, availability, one shift per roster date, place exclusivity, approved staffing fallbacks, coverage, rest, consecutive workdays, night limits, weekly caps and monthly caps.
- Apply all relevant constraints continuously across month boundaries. Evaluate actual shift start/end instants. A 12-hour shift requires 24 hours from its actual end. Regression example: Dec 31 19:00–Jan 1 07:00 prohibits a following start before Jan 2 07:00; test a start immediately before, exactly at, and immediately after Jan 2 07:00.
- Weekly scheduled hours are capped at 48 Monday–Sunday in `Europe/Bucharest`. The monthly scheduled-hours cap is eight hours times workdays, excluding weekends and legal holidays. For an overnight shift crossing local month midnight, count only the hours falling within each month. This does not resolve payroll accounting.
- Scheduled-hour caps use configured shift duration, unaffected by daylight-saving changes. Split configured hours at local Europe/Bucharest week/month boundaries according to the local scheduled interval; the portions must sum exactly to 8 or 12 hours. Actual timestamps and elapsed time govern rest and overlap (D-069).
- Night limits count assignments on roster start date as D-017 specifies. Five consecutive workdays require 48 hours after the last shift's end; rest and streaks do not reset at week/month boundaries.
- `PD`, `PA`, and `PN` are soft preferences and may break ties only among otherwise equally eligible and equally ranked candidates, after any approved rules. Do not assign preference points, numeric weights, guarantees or a workload-balancing formula.
- Keep full and partial results valid. Every vacancy has a stable finding and a clear Romanian explanation. A solver timeout/unknown result does not imply proof of maximum coverage. Missing prior-month history is disclosed; generation may use stored history, but must disclose that cross-month rules could not be fully checked.
- The generator's post-publication unexpected absence workflow remains D-065's emergency replacement chain and is outside this slice. Pre-generation substitute eligibility continues to follow D-056/D-060 and recorded unavailability.

## Roster lifecycle

- A shift belongs to the roster month containing its start date, even if it ends in the next month. That roster month's cutoff controls edits. This resolves the roster ownership part of Q-003 only; payroll and other accounting questions remain separate.
- A month is editable until 00:00 on the first day of the following month, `Europe/Bucharest`; then all roster mutations for that month are permanently read-only. Historical data remains readable by the generator and validator.
- The Head Nurse may manually correct assignments in the current month, including published rosters, before cutoff. A manual correction changes the assignment-to-place relationship only and retains audit history; it does not edit shift definitions or staffing places.
- Automatic regeneration preserves assignments for shifts that have already started and all manual assignment corrections. It must not silently overwrite protected assignments.
- If a current-month correction changes context used by a downstream generated draft, mark that draft stale and prevent publication until it is regenerated.
- Never silently alter a published subsequent month. Show an explicit conflict preview and proposed assignment-only corrections, validate both months together, and commit explicitly/atomically only when valid. If there is no valid resolution, leave both months unchanged and report the conflict.
- Apply cutoff and authorization consistently across every mutation API, backend service and frontend control; reads continue after cutoff. Protect competing generation/input/correction operations with version/fingerprint checks and transaction/locking.

## Slice breakdown and independent gates

### 5A — Complete scheduling rules and PHP validator

Implement one shared PHP whole-roster validator with stable rule/finding identifiers. It is the independent acceptance boundary for solver output and the reusable validator for roster changes. Cover all approved hard rules, qualifications/substitution and staffing fallback, hard planning marks, coverage, cross-month context, actual-time rest/overlap, consecutive-day limits, night limits, configured weekly/monthly scheduled-hour limits, local boundary allocation and DST-aware calendar boundaries. Distinguish hard violations, valid staffing shortages, soft preferences, and incomplete validation when boundary context is unavailable. The validator checks every supplied occurrence normally, including manually created closure-date occurrences; closure filtering for automatic occurrence creation is in 5B (D-070). Make no solver or API lifecycle implementation part of this slice unless required to expose the validator contract. Tests are hand-built PHPUnit cases for each rule, interactions and exact boundaries.

### 5B — OR-Tools integration and complete scheduling optimization

Add the private solver service and versioned backend-to-solver contract. Skip automatic occurrence creation on closure dates (D-070). Build assignment variables for all eligible employee/place pairs across the entire month, constrain them with all applicable hard rules and maximize filled places. Use configured shift durations for caps and local week/month allocation; actual timestamps govern rest and overlap. Use stable canonical ordering, pinned runtime/dependencies, deterministic solver configuration and tie-break-only preferences. Return vacancies and proof status; test model correctness, full/partial cases, determinism, previous-month boundaries, timeout/feasible/proven outcomes and a realistic full month for approximately 20 employees. Measure p95 against 10 seconds; never drop correctness to meet it.

### 5C — Persistence, API and roster lifecycle

Persist suggested assignments, vacancies/findings, run provenance, solver identity/version, input fingerprint, timing, proof/optimality status, missing-context disclosure and assignment history/source. Expose a stable month-generation request/response through Laravel. Validate solver output independently before saving. Implement transaction safety, concurrent request protection, monthly cutoff, assignment-only manual correction, regeneration preservation, downstream draft staleness and the explicit published-next-month conflict workflow. Test exact cutoff times, authorization, month boundaries, rollback and concurrency.

### 5D — Frontend integration and end-to-end testing

The current approved DS-008 mock covers planning inputs and existing roster workspace behavior; it is not approval for generation/result UI. The owner must extend and approve DS-008 before frontend implementation. New states must include generation/loading/error, full and partial result, Romanian vacancies, proven vs unproven optimality, missing history context, started/manual assignment preservation during regeneration, current-month published editing, cutoff read-only state, stale downstream draft, blocked publication, and published-month conflict preview/resolution. Use Romanian staff-facing text, approved design tokens, accessibility and compact/wide light/dark coverage. Add a real-API Playwright scenario.

## Solver and service contract

- Laravel sends a canonical, versioned request containing month/timezone, staff roles and qualifications, roster places, availability/planning marks, applicable stored history, preserved/manual assignment locks, approved rules, deterministic configuration and an input fingerprint. Do not send secrets or unrelated personal data.
- The private solver returns versioned assignments/vacancies, stable rule findings, proof status, solver identity/version, elapsed time and the input fingerprint. It cannot authenticate users, read business storage, or persist roster state.
- Map solver statuses truthfully. Only a proven optimum may be called maximum coverage; a feasible time-limited incumbent is the best valid result found, not a proven maximum. No valid incumbent means no roster mutation.
- Laravel independently validates the complete solver result against the same authoritative inputs and refuses persistence on any mismatch.
- Canonical input ordering, pinned solver/runtime/dependencies, fixed seed and one search worker are the deterministic baseline. Verify repeat generation produces identical assignments for identical inputs/configuration.
- The solver has no public port. Compose, CI and production deployment include a pinned container, private network placement, health checks and dependency auditing. Laravel is the only client.

## Files and documentation

Exact application paths are confirmed in each slice plan after inspecting the nearest existing code; likely code targets include:

| Area | Planned files/responsibility |
|---|---|
| Rules | `backend/app/Services/WholeRosterValidator.php` and stable rule/finding types; hand-built PHPUnit fixtures and tests |
| Solver | `solver/Dockerfile`, pinned lock/dependency files, CP-SAT service/model and solver tests |
| Integration/lifecycle | Laravel solver client, generation service, cutoff service, persistence/models/migrations, generation/correction controllers/routes and feature tests |
| Runtime/CI | `compose.yaml`, `docker-compose.prod.yml`, `.github/workflows/ci.yml`, production image/deployment and service health checks |
| Frontend | `frontend/src/RosterPlanning.tsx`, handwritten API/types and Romanian result/lifecycle states; real-API Playwright acceptance test |
| Knowledge/docs | `docs/agents/DECISIONS.md`, `DECISIONS-SUPERSEDED.md`, `OPEN-QUESTIONS.md`, `CONTRACTS.md`, `PATTERNS.md`, `ARCHITECTURE.md`, `DATABASE.md`, `docs/API.md`, roadmap and `docs/REQUIREMENTS.md` |
| Design | Owner-approved DS-008 additions and subsequent implementation screenshots/registry evidence |

## Tests and verification

1. **5A:** Hand-built PHPUnit test per hard rule; combinations and edge cases; the Dec 31/Jan 1 12-hour shift with next starts before/at/after Jan 2 07:00; cross-month rest/streak/week/night/month limits; local month-hour split; DST; missing history disclosure semantics.
2. **5B:** Solver model tests for each rule, role/qualification filtering, substitution, hard marks, coverage maximization, no hard-rule relaxation, vacancies, deterministic preferences without scores, repeatability, proven optimum versus feasible/unproven/unknown/infeasible. Full-month realistic performance data for ~20 employees and current staffing counts, with p95 ≤10 seconds as the target and all hard-constraint assertions mandatory.
3. **5C:** PHPUnit/API tests for stable request/response and Romanian findings; independent validator rejection; provenance; Head Nurse authorization; cutoff immediately before/at/after local midnight across all relevant mutation endpoints; reads after lock; started/manual assignments preserved; manual correction changes assignments only; stale draft/publish block; published downstream preview and atomic both-month result; unavailable/failed solver rollback; input fingerprint and concurrent generation/correction protection.
4. **5D:** Playwright Chromium with disposable real API/database: Head Nurse generates; sees assignments, proof status and any Romanian vacancies; updates marks and regenerates; manual correction and started assignments remain; dependent draft becomes stale; published-next-month conflict is previewed and explicitly resolved or safely left unchanged; cutoff UI matches API. Other roles cannot generate/correct. Visual review compares approved DS-008 additions in compact/wide light/dark.
5. **CI/release verification:** solver build and tests, pinned dependency audit, PHPUnit through isolated `backend-test`, sequential PostgreSQL suites under D-064, real-API E2E, TypeScript/lint/build, ledger-lint, Compose health/private-network checks, production image build and solver deployment wiring. Do not expose the solver service publicly. No test suite may weaken a hard-rule assertion for performance.

## Risks and mitigations

| Risk | Mitigation |
|---|---|
| Solver and PHP rule semantics diverge | Stable rule IDs and shared hand-built fixtures; PHP validator is final acceptance authority and rejects mismatches. |
| Search limit prevents proof | Expose best-valid versus proven status; keep every hard rule; report the 10-second target honestly. |
| Solver nondeterminism/version drift | Pin runtime/dependencies, canonical ordering, deterministic configuration and repeatability tests. |
| Missing historical assignments | Use available stored history and disclose incomplete cross-month checking; do not claim full validation. |
| Inputs change during solve | Fingerprint and version input; recheck under lock/transaction before commit; discard stale result. |
| Month-cutoff race | Shared Europe/Bucharest cutoff policy in every write path; exact before/at/after tests. |
| Downstream published conflict | Explicit proposal, two-month validation, atomic commit; otherwise preserve both months. |
| Solver outage/invalid output | Fail closed; persist nothing; retain existing roster and return Romanian actionable error. |
| Scope mistaken for payroll rules | Keep roster ownership/hour caps separate from payroll; Q-014 remains open. |
| Mock mistaken for approval | 5D is gated on owner-approved DS-008 generation/lifecycle states. |

## Out of scope

- D-065 unexpected post-publication absence replacement chains; retain the existing workflow.
- Payroll accounting, overtime, contract-hours reconciliation and compensatory-time decisions under Q-014.
- Preference weights, preference guarantees, workload formulas or any unapproved business rules.
- Public solver endpoints, frontend-to-solver requests, or solver persistence/authentication responsibilities.
- UI implementation before the DS-008 extension is approved.
- Implementation in this master-plan approval cycle. Each 5A–5D phase has a separate fresh-conversation plan/approval/build gate.

## Requirements traceability

Carry the roadmap links into slice plans and named test cases: **FUN-06/07/14; TECH-01/02/04; TW-02/03/05/06/07; DOD-05; HOSP-04; COM-07/08/14/15/22/23.** The 5D browser path must exercise the real API. Requirements status remains unchanged until implementation, named tests and applicable evidence pass.

## Knowledge used

| Entry | Application to this plan | Call |
|---|---|---|
| D-001–D-004 | React/Laravel/PostgreSQL boundaries, session REST API, handwritten types, PHPUnit/Playwright | Confirm unchanged |
| D-005 | React employees-by-days roster grid is retained; PHP generation is replaced | Superseded only by approved D-066 |
| D-007–D-008 | Existing CI, image publication and restricted deployment path | Confirm unchanged; architecture updated for solver container |
| D-013–D-017 | Authorization/publication, leave/availability and night limits | Confirm unchanged |
| D-023–D-025, D-033–D-037 | Exchange/replacement approval, employee/qualification responsibilities | Confirm unchanged; solver consumes approved data |
| D-041–D-044 | Existing request cutoff and all rest, streak and scheduled-hour caps | Confirm; D-044 clarification records actual-time continuity and local-month hour splitting |
| D-056–D-057, D-060 | Fixed qualifications, component foundation and shared-care staffing | Confirm unchanged |
| D-058–D-059 | Superseded staffing/substitution history | Consider for awareness only; follow current D-060 and related active entries |
| D-061–D-064 | Monthly marks, hard restrictions, partial coverage and isolated test databases | Confirm unchanged; preference tie-break semantics recorded in D-068 |
| D-065 | Unexpected post-publication absence replacement chain | Confirm unchanged; out of generator scope |
| D-066 | Private CP-SAT solver; Laravel independent validation | Approved owner change 2026-12-15 |
| D-067 | Roster start-month ownership, cutoff, corrections, regeneration and downstream conflict lifecycle | Approved owner decisions 2026-12-15 |
| D-068 | Deterministic preference tie-break, honest optimality and 10-second p95 target | Approved owner decisions 2026-12-15 |
| C-014, C-015 | Shared care staffing and monthly planning-input contracts | Confirm unchanged; consumers extended by C-016/C-017 |
| C-016, C-017 | Private solver protocol and stable generation/lifecycle API | Approved owner plan 2026-12-15 |
| PATTERN-008 | Transactional matching of versioned staffing places | Candidate only; considered for awareness, not an approved dependency |
| PATTERN-009 | Independent validation of an optimization proposal | Added as candidate practice |
| Q-003 | Shift roster ownership across month boundary | Answered for roster ownership only; payroll/accounting remains separate |
| Q-008 | Approved prototype scheduling rules and weekly boundary | Confirm answered; D-061–D-063 refine marks |
| Q-014 | Payroll/contract/overtime and 12-hour accounting | Confirm open; out of scope |
| Q-016 | Publication-notification recipients/content | Confirm open; out of scope |

### Considered, not applied

- **D-005:** Its PHP-generation clause is superseded by approved D-066; retain its React roster-grid requirement.
- **D-010, D-031, D-032, D-048–D-050, D-055:** Superseded historical decisions; rely on their active successors for current staffing and qualification behavior.
- **PATTERN-008:** Candidate pattern, not an approved practice dependency. The implementation slice plan must verify whether the existing place-reconciliation implementation applies.
- **D-065:** Confirmed replacement-chain workflow remains separate from generation.

## Approval gates

- This master plan and its documentation are approved; implementation is not authorized by it.
- Every 5A/5B/5C/5D slice begins with its own `/plan`, owner approval, then `/build` in a fresh conversation.
- 5D requires approval of the new DS-008 generation/result/lifecycle mock states.
- No push, merge, or deploy is included in this documentation task.
