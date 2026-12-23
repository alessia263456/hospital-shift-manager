# Plan — Premium-aware roster generation and roster refinements

## Size

**L** — The work crosses account storage and authorization, generation inputs, the versioned solver contract, CP-SAT objectives, roster result semantics, frontend profile and roster screens, ledger entries, and automated coverage.

## Approach

Add a persisted, unchecked-by-default employee eligibility flag that only the Head Nurse can change from employee details. Include it and qualifying `Concediu` marks in the canonical generation input, then use the existing CP-SAT service and Laravel whole-roster validation to generate premium-aware rosters without weakening hard constraints.

Use this objective order: maximize total filled places; among those solutions, maximize coverage of designated Head Nurse morning places when the Head Nurse is unavailable; then maximize the count of eligible employees who meet their full premium pattern; then use PD/PA/PN as deterministic tie-breaks. **Ture** and **Ore** stay hidden during initial mark entry and saving. After generation, show both and refresh them after each roster modification; **Ture** reflects the current assignments and saved marks.

## Files

| Action | Path | What |
|---|---|---|
| Edit | `backend/database/migrations/` (new migration) | Add employee premium eligibility with an unchecked default. |
| Edit | `backend/app/Models/Employee.php` | Cast and expose the eligibility property. |
| Edit | `backend/app/Http/Controllers/EmployeeController.php`, `backend/routes/api.php` | Return the property in profiles and add Head Nurse-only mutation behavior, separate from Admin profile editing. |
| Edit | `frontend/src/StaffDirectory.tsx`, `frontend/src/types.ts` | Add the Romanian **Spor de tură** checkbox to employee details, defaulting to unchecked for new employees. |
| Edit | `backend/app/Services/RosterSnapshotBuilder.php` | Add employee eligibility and saved planning marks to the generation snapshot. |
| Edit | `backend/app/Services/SolverRequestFactory.php` | Canonicalize and fingerprint premium inputs and rules; update solver contract version. |
| Edit | `solver/app/solver.py` | Implement the ordered objectives, premium target calculation, 12-hour accounting, and honest result semantics. |
| Edit | `backend/app/Services/RosterOptimizationService.php`, `backend/app/Services/RosterLifecycleService.php` | Independently validate solver output; expose/persist result information and refresh current attainment and hours after roster edits. |
| Edit | `frontend/src/RosterPlanning.tsx`, `frontend/src/types.ts`, `frontend/src/index.css` | Narrow **Personal**, rename **Ore repartizate** to **Ore**, and add **Ture** with `DA`/`NU`. Hide both columns during initial mark entry and save; show after generation and update them after each roster edit. Employees not eligible show `NU`. |
| Edit | `docs/API.md` | Document eligibility behavior, permission, and response. |
| Edit | `docs/agents/DECISIONS.md` | Record the approved amendments to D-066, D-068, D-012 and a new decision covering eligibility and display lifecycle. |
| Edit | `docs/agents/CONTRACTS.md` | Add a versioned solver/generation contract for inputs, priorities, accounting, and result semantics; amend the employee-account contract for the new property and permission. |
| Edit | `docs/agents/PATTERNS.md` | Add a candidate practice if implementation establishes a reusable pattern for hierarchical objectives and current-roster attainment. |
| Edit | `backend/tests/Feature/AccountManagementTest.php` or focused employee profile feature test | Cover default, persistence, profile response, and authorization. |
| Edit | `backend/tests/Integration/RosterSolverIntegrationTest.php`, `backend/tests/Feature/RosterLifecycleTest.php`, `backend/tests/Unit/RosterOptimizationServiceTest.php` | Cover contract, objective order, infeasible targets, independent validation, and current-roster results. |
| Edit | `solver/tests/test_solver.py` | Cover thresholds, 12-hour accounting, priorities, determinism, and infeasible targets. |
| Edit | `frontend/tests/staff-management.spec.ts`, `frontend/tests/roster-lifecycle-real-api.spec.ts` | Cover checkbox flow, role permissions, hidden pre-generation columns, rendered labels, and updates after edits. |

## Tests

| # | Behaviour | Test (file · kind) | Not automated? why |
|---|---|---|---|
| 1 | New employees default to unchecked; profile responses include persisted eligibility. | Account-management feature test | — |
| 2 | Head Nurse can change eligibility; Employee, Head Doctor, and Admin cannot. | Account-management feature test | — |
| 3 | Updating eligibility leaves already generated/published rosters unchanged; later generation uses the new value. | Roster lifecycle/integration test | — |
| 4 | Four qualifying `Concediu` marks yield a 5/5/5 target; five yield 4/4/4. `L`, `E`, and absent marks do not count. | Solver unit/integration tests | — |
| 5 | 12-hour day/night shifts count as the matching morning/night shift plus four afternoon hours; two such shifts contribute one afternoon shift. | Solver unit tests | — |
| 6 | Eligible groups can be empty, below six, six, or above six. | Solver unit tests | — |
| 7 | Total coverage wins first; designated Head Nurse morning coverage wins among equal-coverage solutions; premium completion follows; preferences are last. | Solver unit/integration tests | — |
| 8 | Infeasible premium targets do not relax hard constraints or lower-priority coverage; completion reporting remains truthful. | Solver integration/lifecycle tests | — |
| 9 | Identical canonical input and solver configuration produce stable assignments and result fields. | Solver unit/integration tests | — |
| 10 | Invalid solver results fail independent Laravel validation and are not persisted. | Roster optimization integration test | — |
| 11 | **Ture** and **Ore** are hidden during initial mark entry and save; after generation they appear and refresh after every roster modification. | Lifecycle and Playwright real-API tests | — |
| 12 | **Ture** is `DA` only when the current roster meets the eligible employee’s pattern; otherwise it is `NU`, including for non-eligible employees. | Solver/lifecycle and Playwright tests | — |
| 13 | Changed layout and labels remain accessible and legible across supported sizes and themes. | Playwright and visual review | Visual review required by repository setup checks. |

## Design (UI only)

- **DS-007 Staff management:** extend the existing employee details/profile editor with the checkbox.
- **DS-008 Roster planning:** narrow **Personal**, rename the hours column, and add **Ture**. Hide both **Ore** and **Ture** during initial mark entry and saving; show them after generation.
- Per the project owner’s instruction, these small refinements do **not** require a mock update.
- Reuse current tokens and table styles. Keep `DA`/`NU` text visible so color does not carry meaning alone.
- Verify loading/error/empty states, long names, one and many employees, keyboard access, responsive sizes, and light/dark screenshots.

## Sequencing

**One builder.** Update the approved ledgers and contract first, then implement the account field and permission, solver input and optimization, lifecycle result behavior, and frontend. Keep solver contract changes and both consumers in the same delivery. Run database-dependent checks sequentially because they share the isolated test database.

## Risks

- **Time-limited solves:** The solver may return a feasible roster without proving every objective tier. Preserve higher-priority incumbent values and report proof status honestly; never claim lexicographic optimality without proof.
- **12-hour arithmetic:** Afternoon contributions must accumulate in eight-hour units and be tested around the threshold.
- **Manual edits:** **Ture** and **Ore** must be refreshed from the current roster after edits, not treated as frozen generation-only values.
- **Protected assignments:** Regeneration must retain existing manual/imported/protected assignments and their approved exceptions.
- **Schema mismatch:** Reject incompatible or malformed solver responses before persistence.

## Out of scope

- Employee leave-request or leave-approval workflows.
- Rewriting existing generated/published rosters when eligibility changes.
- New staffing roles, configurable permissions, or a fixed eligible cohort.
- Changing existing hard scheduling constraints or preference semantics.
- Payroll calculation.
- DS-007/DS-008 mock updates.

## Knowledge used

The repository `/plan` workflow was followed. Required ledger/context files, business rules, architecture/contract entries, design guidance, and relevant account/generation code were inspected. The checkout was clean on `main`, 32 commits ahead of `origin/main`; fetch/pull was attempted but blocked because `.git/FETCH_HEAD` is read-only in this environment.

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-066 | CP-SAT sidecar, strict hard constraints, maximum coverage, valid partial results. | Establishes solver architecture and coverage-first behavior. | **Approved amendment:** designated Head Nurse morning-place coverage becomes the next objective after total coverage. |
| D-068 | Deterministic preference tie-breaks and honest solver optimality. | Premium and Head Nurse-place objectives extend its ordering. | **Approved amendment:** coverage → designated Head Nurse morning coverage → complete premium patterns → PD/PA/PN. |
| D-012 | Monthly 5/5/5, reduced to 4/4/4 after five leave days. | Defines premium targets. | **Approved clarification:** only explicit Head Nurse-entered `Concediu` marks qualify; include agreed 12-hour accounting. |
| D-072 | Head Nurse regular assistant eligibility for specified shifts. | Must preserve existing coverage/substitution behavior. | Confirm; unchanged. |
| D-061/D-062 | One monthly mark per employee/date; C/L/E restrictions and PD/PA/PN mappings. | Define qualifying marks and existing preference semantics. | Confirm; unchanged except the approved D-012 clarification. |
| D-063 | Hard planning restrictions and partial roster generation. | Governs infeasible coverage and regeneration. | Confirm; unchanged. |
| D-089/D-093 | Fixed application roles and role derivation. | Eligibility must not introduce roles or alter role behavior. | Confirm; unchanged. |
| C-016 | Versioned solver boundary, canonical inputs, strict validation, determinism, truthful proof status. | Must evolve for the new input and objective/result semantics. | Add a successor version; retain existing protections. |
| C-020/C-021 | Preparation and lifecycle behavior, protected assignments, manual edits and publication/revision rules. | New status and columns must follow roster lifecycle behavior. | Confirm; preserve. |
| C-022 | Employee account management API and lifecycle. | Employee profile response and mutation permission are affected. | Amend or supersede with the new property and Head Nurse permission. |
| PATTERN-009 | Independently validate every optimization result. | Keeps solver results subordinate to Laravel validation. | Confirm; preserve as candidate. |
| PATTERN-010 | Canonicalize and fingerprint solver inputs. | Binds eligibility and marks to the exact solve. | Confirm; preserve as candidate. |
| PATTERN-011 | Serialize roster mutations through month locks/versioning. | Supports consistent current-roster status and hour refresh. | Confirm; preserve as candidate. |
| Q-019 | Do not infer unlisted role permissions. | Eligibility permission is expressly Head Nurse-only. | This feature’s permission is answered by confirmed policy; retain unrelated open scope. |

### Considered, not applied

- D-073 same-date substitution activation remains unchanged.
- D-074 temporary manual overages remain governed by existing draft rules.
- Q-014 payroll reconciliation is unrelated; **Ture** is roster-pattern status, not salary calculation.

### Assumptions

None for the behavior specified above. The project owner has answered checkbox default, ineligible display, current-roster status, and visibility timing for **Ore** and **Ture**.

## Gate

The D-066, D-068, and D-012 amendments and display behavior are approved by the project owner. No blocking questions remain. The plan was approved before this document was saved. During `/build`, record the confirmed ledger changes (using the date of the ledger edit), run `python3 docs/agents/tools/ledger-lint.py --fix`, then implement and verify.
