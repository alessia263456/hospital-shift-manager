# Plan — Assisted roster planning and published revisions

## Status

Approved by the project owner on 2026-12-19. The amended DS-008 mock was visually approved on 2026-12-19. Implementation is complete on the existing branch.

## Size

**L.** The change spans preparation persistence, assignment and overage representation, validator/generation lifecycle, published revisions, API contracts, DS-008 and regression coverage.

## Approach

Keep the existing month workspace, fixed shift patterns, staffing places, solver, validator, design tokens and visual identity. During manual draft and revision editing, configured counts are targets; manual overages are persisted and shown as staffing ratios. Generation and publication enforce capacity. Manual assignments are preserved through generation/reset; generated assignments remain eligible for reconsideration. An eligible overage assignment is reconciled into a vacant configured place when possible.

Before initial generation, availability, preferences and manual shifts share one staged save operation. Generation saves pending preparation changes automatically. After generation and during revisions, successful edits save automatically. Published-roster changes are staged in a separate revision; published reads remain unchanged until republication validates and commits atomically.

## Lifecycle and actions

1. **Preparation:** Show C/L/E, PD/PA/PN and all five existing shift instruments, including weekend/holiday 8+4. `Salvează marcajele` saves the complete staged inputs and manual assignments. Generation autosaves pending preparation changes. Do not show uncovered-staffing warnings before initial generation.
2. **Generated draft:** Hide preference instruments while retaining saved preferences for regeneration. Persist and validate each successful manual edit. Permit temporary overages without automatic displacement, delete-first operations or extra overage confirmations. Show staffing ratios and one clickable warning indicator per affected day. Reconcile eligible overage rows into newly vacant places, retaining manual provenance and audit history. Applying C/L/E to a future assignment directly removes the assignment and applies the mark atomically without confirmation; the action supports undo. Preserve the existing confirmation when assigning an employee with C/L/E. Only shifts already started or ended are protected from manual editing, regardless of assignment provenance.
3. **Regeneration:** Preserve manual, imported, started and otherwise protected assignments. Reconcile eligible manual overages into configured places first. Reconsider eligible generated assignments to resolve excess staffing. Block only when protected assignments alone exceed their eligible configured capacity. Preserve all other hard scheduling rules and the current solver.
4. **Reset:** Rename to `Șterge turele generate`. Clear eligible generated assignments and obsolete generation-result messages. Preserve preparation inputs and D-071 protected assignments. Refresh validation/hours and leave the roster generation-ready.
5. **Published revision:** For published rosters eligible for Head Nurse correction under D-077, `Editează graficul` opens a separate revision. Employees keep seeing the live published roster. The revision supports direct editing, autosave, undo, overages and validation, with only not-yet-started shifts editable; a shift later today remains editable until its start. Show `Republică graficul` and `Renunță la modificări`; hide generation/reset. Recheck cutoff, base version, start times, validation, capacity, acknowledgements and adjacent-month conflicts at republication. Apply the accepted revision and any approved adjacent-month resolution atomically. On failure, keep the published roster unchanged and the revision available. Use existing notification infrastructure if supported; add no subsystem.

Ordinary validated edits do not stale a roster or require regeneration. External configuration changes require revalidation; regeneration is required only if the resulting roster is invalid or its assignment structure cannot be reconciled. Preserve current-month correction, cutoff, publication acknowledgement and adjacent-month resolution rules.

## Files

| Action | Path | What |
|---|---|---|
| Update | `docs/agents/DECISIONS.md` and `docs/agents/DECISIONS-SUPERSEDED.md` | Add confirmed D-074–D-077; supersede D-067 with D-077. |
| Update | `docs/agents/CONTRACTS.md` | Add confirmed C-020/C-021; supersede C-015/C-019. |
| Add | `docs/plans/assisted-roster-planning.md` | Record this approved implementation plan and knowledge calls. |
| Update | `docs/design/mocks/DS-008.html` | Add preparation-save, overage, and published-revision states using existing tokens. Present for visual approval before interface implementation. |
| Update after mock approval | `frontend/src/RosterPlanning.tsx`, `frontend/src/types.ts`, `frontend/src/index.css` | Implement DS-008 states and interactions after the approved mock. |
| Add migration/update | `backend/database/migrations/` and `backend/app/Models/` | Represent manual overage assignments separately from configured places; persist revision state and grouped edit history. |
| Update | `backend/app/Http/Controllers/RosterLifecycleController.php`, `backend/routes/api.php` | Preparation save, direct edit/undo, revision create/edit/discard/republish and lifecycle responses. |
| Update | `backend/app/Services/RosterLifecycleService.php`, `RosterSnapshotBuilder.php`, `WholeRosterValidator.php`, `RosterCutoff.php` | Final-state validation, overage reconciliation, protected-assignment generation handling, reset/freshness and revision transactions. |
| Update | `backend/app/Http/Controllers/RosterInputController.php` | Keep input reads and compatibility while removing unnecessary stale transitions from ordinary saves. |
| Update | `docs/API.md`, `docs/agents/ARCHITECTURE.md`, `docs/agents/DATABASE.md` | Document APIs, revision isolation, assignment persistence and transaction ownership. |
| Update | `docs/design/registry.yaml` and `docs/design/screens/implementation/DS-008.*` | Record the visually approved mock and compare implementation screenshots. |
| Update tests | `backend/tests/Feature/RosterLifecycleTest.php`, `RosterInputTest.php`, relevant validator/solver tests, `frontend/tests/roster-lifecycle-real-api.spec.ts`, `roster-inputs-real-api.spec.ts` | Cover approved lifecycle, persistence, validation and visual behavior. |

## Persistence and APIs

- Add an assignment kind for manual overage rows. They are occurrence/employee assignments with stable identity, not additional configured staffing places. Count them toward hours and employee-level constraints; do not count them as coverage until reconciled to an eligible vacant place.
- When a configured place becomes vacant, promote a compatible overage assignment into it in the same transaction. Preserve source, hours and audit history. Do not report a vacancy together with an overage when the eligible assignments meet the target.
- Add one atomic preparation save for the complete staged marks and manual assignments. Reuse its semantics for generation autosave.
- Persist grouped manual-action records covering assignment and mark edits so undo can reverse the latest action atomically and only when its inverse validates.
- Add a published-revision header and revision-scoped assignments/inputs, based on the live roster version. Employee and ordinary published reads continue to use live state. Discard removes only the revision; successful republication copies/commits it atomically.
- Keep immutable generation runs. Persist enough active-result state to hide obsolete results after reset.
- Recheck month/version locks and current shift start times on every revision edit and on republication. Started shifts are protected even if they started while the revision was being prepared.

## Frontend and backend responsibilities

Laravel owns authorization, persistence, final-state validation, assignment eligibility, generation, overage reconciliation, cutoff and atomic publication/republication. It returns specific Romanian validation errors and refreshed hours/findings after success.

React stages preparation changes, uses the single preparation save, and displays current draft/revision state. It separates generation-result information from edit feedback, keeps the existing tool selection behavior, displays one warning indicator per affected day with details, and does not expose whether an assignment is internally stored as a configured-place assignment or overage.

## Tests and acceptance criteria

| # | Behavior | Test |
|---|---|---|
| 1 | Preparation saves availability, preferences and manual assignments together; autosave precedes generation and failed save prevents generation | `RosterInputTest.php`, `RosterLifecycleTest.php`, existing real-API Playwright specs |
| 2 | Manual 3/2 overage persists, counts toward hours, validates employee constraints and displays its ratio without adding configured places | Lifecycle feature and real-API browser tests |
| 3 | Vacating a configured place promotes an eligible overage with manual provenance and audit history; no simultaneous vacancy/overage is returned when target is met | Lifecycle feature and validator tests |
| 4 | Regeneration preserves manual/imported/started assignments, reconsiders generated excess, succeeds when eligible generated assignments can resolve excess, and blocks without mutation only when protected assignments exceed eligible capacity | Lifecycle and solver integration tests |
| 5 | Applying C/L/E removes a future assignment without a dialog; staged/automatic save and undo work. Assigning to C/L/E retains its existing confirmation | Input/lifecycle feature and browser tests |
| 6 | Future assignments are manually editable regardless of provenance; started/ended shifts are protected; cutoff remains enforced | Lifecycle tests with controlled time and browser tests |
| 7 | Reset clears eligible generated assignments and obsolete result messages while preserving preparation inputs and protected assignments | Lifecycle feature and browser tests |
| 8 | Draft publication blocks unresolved overages and hard violations; resolved rosters retain vacancy/warning acknowledgement rules | Lifecycle feature and browser tests |
| 9 | Head Nurse revision writes remain separate from published reads; discard leaves published state unchanged | Lifecycle feature and browser tests |
| 10 | Revision can edit future shifts including later today; republication rechecks a shift that starts during editing and rolls back atomically | Lifecycle tests with frozen time and browser test |
| 11 | Valid revision republishes atomically; changed warnings require current acknowledgement; adjacent-month conflict behavior remains explicit and atomic | Lifecycle and browser tests |
| 12 | Revision UI has no generation/reset actions; saving/undo/overage states and day warnings are accessible in both themes and compact/wide sizes | Browser regression and screenshot review |

Run the backend suite through `docker compose -p p47-local run --build --rm backend-test composer run test`. Use the existing `frontend-e2e` Compose service and Chromium; do not provision another browser environment. Run database-dependent suites sequentially.

## Design and visual gate

DS-008 is the only changed screen. The owner visually approved its amended mock on 2026-12-19. Build from `docs/design/mocks/DS-008.html` and use only approved tokens/components. Cover preparation save, generated draft, overage detail, reset-ready state, published roster, revision, revision overage, publication confirmation, errors, focus, light/dark and compact/wide. After implementation, compare screenshots and update the registry.

## Risks

- Validator must treat overages as manual assignments for employee hard constraints while enforcing capacity at generation and publication.
- Overage reconciliation must select only an employee eligible for the specific configured requirement.
- Generation must map protected manual assignments to eligible places without discarding them and may reconsider only eligible generated assignments.
- Revision isolation must prevent unpublished data from reaching employees.
- Republication must recheck shift start times and concurrent roster versions in the committing transaction.
- Existing runtime may not support notifications; do not add notification infrastructure.

## Out of scope

Dedicated swaps, replacement-selection dialogs, automatic displacement, extra configured places, new solver modes, solver algorithm changes, new notification infrastructure, unpublish/reopen, unrelated refactoring, and payroll-target inference.

## Knowledge used

| Entry | Application | Call |
|---|---|---|
| D-074–D-077 | Manual overages, mark behavior, freshness/reset and published revisions | Confirmed 2026-12-19 |
| D-063 | Hard C/L/E generation rules and confirmed assignment override | Confirm; complemented by D-075 |
| D-067 | Cutoff, protection and adjacent-month behavior | Superseded by D-077; retain historical entry |
| D-071 | Imported provenance and safe reset preservation | Confirm; D-076 adds result-state behavior |
| D-014, D-044, D-066, D-068, D-072 | Publication acknowledgements, hard scheduling rules, solver and eligibility | Confirm unchanged |
| C-020, C-021 | Preparation/lifecycle API successors | Confirmed 2026-12-19; supersede C-015/C-019 |
| C-013, C-016 | Configured-place construction and solver boundary | Confirm unchanged |
| Q-008 | Scheduling/availability requirements | Answered; no further product clarification needed |

## Implementation progress

- Added the preparation save endpoint for the complete staged inputs and manual assignments; generation saves pending preparation state before invoking the existing solver.
- Added manual overage persistence and validation reporting. Draft/revision edits can exceed the configured target; publication blocks unresolved overages. Vacated configured places reconcile eligible overages with preserved manual source and assignment history. Regeneration seats protected manual overages by reconsidering eligible generated assignments, and blocks when protected assignments alone exceed configured capacity.
- Added direct occurrence assignment/removal, persisted undo actions, future availability-mark removal, and external shift-configuration revalidation. Ordinary edits do not mark a valid roster stale.
- Added a separate current-month published revision API, including isolated edits, undo, discard and atomic republication with start-time, cutoff, validation, capacity and acknowledgement checks.
- Added the DS-008 persistent lifecycle toolbar and compact scrollable instrument panel while retaining the existing shell, grid, tools and design tokens. Desktop workspace sizing was verified in the full application shell at compact and wide viewports in light and dark themes. On compact screens the instrument list scrolls within a bounded panel while its action footer stays reachable.
- The repository's canonical backend suite passed: 140 tests and 1,360 assertions. The sequential isolated Chromium suite passed: 48 passed and 4 production-only cases skipped. The frontend TypeScript check and ledger lint passed.
- Integrated shell evidence is captured in `docs/design/screens/implementation/DS-008.*`; the saved-input and generated-roster compact/wide light/dark captures include the approved workflow and existing 8+4 rendering.


## Manual acceptance and completion (2026-12-20)

The project owner manually tested the application and approved the current functionality. Assisted roster planning and all implementation tasks in this plan are complete. The targeted backend lifecycle regressions, frontend typecheck/lint, ledger lint and relevant Chromium real-API tests passed; the detailed suite results and known unrelated solver timing/test limitations are recorded in [the workflow fixes plan](assisted-roster-workflow-fixes.md). The one-time local December publication preserved imported assignments and provenance, recorded acknowledgements and verified employee reads and revision eligibility. Hospital-confirmation questions remain open as recorded in `docs/agents/OPEN-QUESTIONS.md`; no answer is inferred by this acceptance.
