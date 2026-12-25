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
| Edit | `docs/agents/DECISIONS.md` | Record the approved amendments to D-066, D-068, D-012 and D-100 covering eligibility and display lifecycle. |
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
| D-100 | Premium eligibility and current roster attainment. | Governs the Head Nurse eligibility flag and the generation-to-current-roster display lifecycle. | Confirm; unchanged. |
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

## Accepted actual-roster benchmark — 2026-12-24

The project owner accepted the final diagnostic using the December 2026 roster’s employee distribution, source `C`/`L`/`E` marks, shift calendar and 8-/12-hour definitions, together with the approved project staffing demands. Asistent 1 was the designated Head Nurse; Asistenți 2–7 and all three infirmieri and three îngrijitori were Spor de tură eligible (12 employees).

| Measure | Result | Proof |
|---|---:|---|
| Completed eligible premium patterns | 12/12 | OPTIMAL; all employees attained their target. |
| Designated Head Nurse morning places | 18/21 | OPTIMAL; Asistent 1’s `E`, `L`, `L` marks make Dec 28–30 unavailable. |
| Total staffing coverage | 246/267 | FEASIBLE; best bound 252, so overall optimality was not proven. |
| Solver / end-to-end generation | 9.544s / 9.547s | Within the 10-second configured budget for this run. |

The coverage bound requires at least 15 of 267 places to remain unfilled, but does not identify which 15. The known directly forced vacancies are `p-28-weekday_morning-asistenta-sefa-1`, `p-29-weekday_morning-asistenta-sefa-1`, and `p-30-weekday_morning-asistenta-sefa-1` (Head Nurse hard marks); `p-2-weekday_morning-brancardier-1` (brancardier `C`); `p-11-weekday_morning-registrator-1`, `p-21-weekday_morning-registrator-1`, `p-22-weekday_morning-registrator-1`, `p-23-weekday_morning-registrator-1`, and `p-24-weekday_morning-registrator-1` (registrator `C`); and `p-31-weekday_morning-asistent-medical-1` plus `p-31-weekday_morning-asistent-medical-2` (only one ordinary assistant is available for three required places). The solver returned these 21 unfilled places:

```text
p-10-weekday_afternoon-asistent-medical-1
p-11-weekday_morning-registrator-1
p-14-weekday_afternoon-asistent-medical-1
p-14-weekday_night-asistent-medical-1
p-16-weekday_afternoon-asistent-medical-1
p-17-weekday_morning-ingrijitor-1
p-17-weekday_night-asistent-medical-1
p-2-weekday_morning-brancardier-1
p-21-weekday_morning-registrator-1
p-21-weekday_night-asistent-medical-1
p-22-weekday_morning-registrator-1
p-23-weekday_morning-registrator-1
p-24-weekday_afternoon-ingrijitor-1
p-24-weekday_morning-registrator-1
p-28-weekday_morning-asistenta-sefa-1
p-29-weekday_morning-asistenta-sefa-1
p-30-weekday_morning-asistent-medical-3
p-30-weekday_morning-asistenta-sefa-1
p-31-weekday_morning-asistent-medical-1
p-31-weekday_morning-asistent-medical-2
p-7-weekday_afternoon-asistent-medical-1
```

The other vacancies are not individually classified as infeasible or searchable. The bound leaves a six-place gap from the current 246-place incumbent; additional search may close some or all of it, but the current proof does not establish that 252 is reachable.

## Future improvement opportunity

Broader eligible cohorts, especially nine eligible nurses, can exhaust the 10-second search budget before establishing useful premium or coverage incumbents. Earlier diagnostics returned FEASIBLE results with widely varying coverage and did not prove the premium maximum. Future solver work may improve feasible-start construction and search/bound progress for larger cohorts while preserving the approved objective order, all hard constraints and honest proof reporting. This is a future opportunity, not a change to the accepted production behavior.

## Verification closeout — 2026-12-24

- Backend PHPUnit suite completed inside the isolated `backend-test` service: 181 tests and 1,752 assertions (6 passed, 175 warnings). The canonical Composer wrapper timed out twice at its 300-second limit; running `php artisan test` directly in the same isolated service completed successfully in 378.93 seconds.
- Solver integration test passed: 2 tests, 9 assertions.
- Full Chromium E2E passed: 78 passed, 4 skipped, 9.1 minutes. The skipped cases are production-only.
- Frontend typecheck, lint, and Vite build to `/tmp/premium-aware-roster-generation-dist` passed.
- Ledger lint passed with informational suggestions to split long ledger indexes; `git diff --check` passed.
- Initial standalone solver verification ran 35 tests; 34 passed and the realistic 20-employee benchmark failed its exact vacancy-ID assertion. After the approved clarification, the final full run passed all 35 tests. The repeated benchmark now checks every run for complete place accounting, unique and disjoint assignment/vacancy IDs covering all known places, unique employee/date assignments, 20/20 Head Nurse mornings, 6/6 premium attainment, at least 258/264 coverage, and honest FEASIBLE coverage status/bounds. The final five-run check returned 258/264, 20/20 and 6/6 on every run, with 9.640s p95. A preceding run measured 10.337s; the configured budget remains unchanged at 10 seconds. The accepted actual-roster diagnostic remained 9.544s solver / 9.547s end-to-end. The exact-repeatability assertion remains in the controlled fixture.

The accepted actual-roster result above remains a separate final diagnostic under the 10-second production configuration. Version 5 is synchronized between `SolverRequestFactory`, `PrivateSolverClient`, and the solver. Laravel rejects a v4 response, the solver rejects a valid v4 request, and the real v5 integration path passed. The focused Laravel request/client tests passed (9 tests, 20 assertions; emitted existing test warnings); the lifecycle suite completed with 16 warnings and 216 assertions. One benchmark attempt before stabilizing its coverage-only baseline returned no incumbent in that diagnostic phase; the comparison now starts from a valid, non-locking hint from the production run, and the repeated benchmark passed. Independent whole-roster validation remains exercised by the backend unit and integration suites.

## Intermittent February coverage follow-up — 2026-12-24

The owner later manually retested generation on `main` and reported satisfactory roster results. The production solver and timeout remain unchanged. The manual result was not captured as a solver request/response artifact, so it cannot be compared byte-for-byte with the saved February request used by diagnostics.

The saved February request was replayed three times at each direct solver budget. All repetitions returned 251/252 places, 10/11 completed premium patterns and 20/20 designated Head Nurse mornings at 15, 20 and 30 seconds. The earlier saved manual run recorded 194/252 and 10/11 at approximately 10 seconds, confirming a large intermittent coverage difference for the same input fingerprint. These results assign shifts to non-premium-eligible employees as well. A separate synthetic February fixture without boundary assignments returned 197/252 and 10/11 at all three budgets; its 250-place assertion therefore remained failing on the unchanged solver. That fixture does not establish that its own input can attain 250, and it was not merged into `main`.

An attempted coverage warm-start experiment did not reliably improve coverage and was stopped at the owner's direction. Its solver changes were reverted. No alternative initialization strategy was pursued. The approved objective order, hard constraints, premium accounting and independent validation were left intact.

The local application-path profile separated these stages: planning-mark save 3.32 s; snapshot build 244 ms; request canonicalization 6.6 ms; solver HTTP roundtrip 8.51 s (solver-reported 8.34 s); independent Laravel validation 14 ms; and persistence 1.65 s. The complete generation service took 10.63 s. A planning save is awaited before generation and does not subtract from CP-SAT's solve budget. Laravel's solver client uses a 2 s connect timeout and 12 s response timeout; the direct 15/20/30-second budget runs bypassed that client. No explicit solver container CPU or memory quota was configured. Serial benchmark samples did not show persistent contention, while the original manual run's CPU conditions are unknown, so contention remains possible but unproven.

The repeat benchmarks supported 15 seconds as the shortest tested budget for the saved February input and prior synthetic benchmark, with no improvement at 20 or 30 seconds. Because the separate synthetic February fixture stayed at 197/252, and the December replay used inputs that differed from the accepted December benchmark, these results do not establish a universal timeout recommendation. No production timeout change was made. The owner subsequently reported satisfactory manual results on `main` and asked to stop the investigation; the experimental branch and failing fixture remain unmerged.
