# Plan — Slice 5D: Roster frontend integration and end-to-end testing

## Status

General plan and DS-008 mock approved by the project owner on 2026-12-17. Frontend implementation is authorized. On 2026-12-18 the owner approved the validator, solver, lifecycle and UI amendments for strict generation, permitted manual warnings, historical month boundaries and reason-free audit. December 2026 and January 2027 remain regression fixtures only. Implementation and sequential real-browser verification are complete. Project-owner manual acceptance was confirmed on 2026-12-20. The local database backup remains retained.

## Size

**L.** This slice integrates the roster workspace with the complete monthly lifecycle API and adds real-API Playwright coverage. The main work is accurately presenting assignment-level results, safe edits, publication and cross-month conflicts across a large set of loading, empty, error, success and read-only states.

## Approach

Extend the existing DS-008 workspace in `frontend/src/RosterPlanning.tsx`, reusing its month navigation, staff rows, planning-mark tools, calendar classifications, dialogs and Romanian copy conventions. Add handwritten TypeScript types for the implemented C-017 API and connect month loading, planning-mark edits, generation, manual assignment correction, clear-generated, publication and conflict preview/resolution. The selected month must be data-driven; December 2026 and January 2027 are fixture scenarios only.

Treat December 2026 as an ordinary selected month in the same workspace; do not add a separate imported-roster presentation. The approved month lifecycle and cutoff behavior still come from the API for every selected month. The focused DS-008 amendment adds a repeatable way to clear generated draft assignments so the Head Nurse can demonstrate generation more than once.

Add Playwright coverage against the isolated real API, then compare the implemented screen with the approved DS-008 mock at compact/wide sizes in light/dark themes. Do not alter scheduling rules, solver behavior or backend lifecycle semantics. Frontend implementation starts only after approval of the actual mock amendments.

## Files

| Action | Path | What |
|---|---|---|
| Amend draft | `docs/design/mocks/DS-008.html` | Add “Resetează” next to existing draft actions and a confirmation dialog using the existing DS-008 dialog style. Keep mock scenario selectors in the preview controls outside the simulated app. |
| Update after review | `docs/design/registry.yaml` | Record the 5D mock amendment and review/approval status; do not mark the amendment approved before owner confirmation. |
| Update | `frontend/src/RosterPlanning.tsx` | Integrate the C-017 monthly roster lifecycle into DS-008. Keep all actions month-scoped and derive enabled controls from API lifecycle state. |
| Update | `frontend/src/types.ts` | Handwrite the C-017 request/response types used by the screen, including month status, provenance, assignment source, validation findings, vacancy explanation, proof/context status and conflict preview. |
| Add/update | `frontend/tests/roster-lifecycle-real-api.spec.ts` (or extend `roster-inputs-real-api.spec.ts`) | Exercise the real API with the isolated test API/database for seeded month history and a generated month lifecycle. |
| Update if needed | `frontend/playwright.config.ts` and test setup | Reuse existing Chromium configuration and canonical isolated E2E service; make only required fixture/test setup changes. |
| Update | `compose.yaml`, `backend/database/seeders/RosterInputE2eSeeder.php` | Give only the isolated E2E API access to the private solver; seed source December and next-year calendar fixtures and wait for API readiness before browser tests. |
| Add | `docs/design/screens/implementation/DS-008.*` | Save compact/wide light/dark implementation evidence and record comparison with the approved mock. |

The approved 2026-12-18 amendment adds warning findings/fingerprints and an availability-confirmation field to existing C-017 correction/publication requests. No database or production schema change is planned.

## Design and mock amendment

**DS-008** remains the screen. Preserve its existing planning input, generated roster, editing, validation, publication, cutoff and conflict workflows and visual structure. The only product-visible mock amendment is an **“Resetează”** action beside the existing generated-draft actions, shown for an eligible editable generated draft. Use the existing DS-008 confirmation dialog style. Explain that generated assignments are cleared for the selected month while planning marks and protected assignments remain. After confirmation, the workspace returns to planning mode so generation can be repeated.

Use the existing preview controls outside the simulated application to select planning, generated review and clear-confirmation views. Those controls are mock tooling and are not part of the product UI. The confirmation buttons are illustrative; this mock does not need to implement the clear action. December’s seeded roster uses the same workspace and presentation as every other month; it receives no special imported-roster panel or status treatment. No tokens or other approved DS-008 behavior change.

## Tests and visual verification

| # | Behaviour | Test | Not automated? why |
|---|---|---|---|
| 1 | Selected month loads its roster and planning marks in the existing workspace; December’s seeded data uses the same presentation as any month | Playwright real API | — |
| 2 | Generation shows assignments, vacancies, Romanian explanations, validator findings, proof state and history completeness | Playwright real API | — |
| 3 | Any selected month can be generated; results render assignments, place vacancies, Romanian explanations, validator findings, proof state and history completeness | Playwright real API | — |
| 4 | Planning marks can be saved and regeneration reflects the inputs while preserving started/imported/manual assignments | Playwright real API | — |
| 5 | “Resetează” calls the existing clear-generated API after confirmation, returns to planning mode, and preserves planning marks, protected assignments, staffing requirements and other months so generation can be repeated | Playwright real API | — |
| 6 | Manual correction saves only when server validation accepts it and refreshes the affected lifecycle state | Playwright real API | — |
| 7 | Publication with shortages requires explicit confirmation; changed shortages invalidate the open confirmation | Playwright real API | — |
| 8 | At/after cutoff, reads remain available and all mutations are unavailable | Playwright real API with fixed time | — |
| 9 | Stale downstream draft cannot publish until regenerated; published-next-month conflict requires preview and explicit atomic resolution | Lifecycle UI implements the preview and explicit resolution path; API conflict behavior is covered in the lifecycle backend suite. A real-API browser scenario for the published-next-month conflict remains for owner manual acceptance. | — |
| 10 | Loading, empty, error, success, long text, focus and disabled behavior are accessible and responsive | Playwright/browser assertions | Manual review of Romanian clarity remains part of acceptance. |
| 11 | Changed screen compares against the approved DS-008 at compact and wide sizes in light and dark themes | Chromium screenshots | Human visual comparison is required. |

Use the repository’s canonical `frontend-e2e` Compose service and isolated `postgres-test` database. Run database-dependent suites sequentially. Do not use the development database. Capture the smallest and largest supported layouts; retain the four light/dark × compact/wide screenshots for review and compare them to the approved mock. The roster grid is the primary assignment view and correction entry point; source provenance and cutoff status remain distinct.

**Completion record (2026-12-18):** the full Chromium Playwright suite passed with **47 passed, 4 skipped**. The four skipped tests are the production-acceptance scenarios, which require the production target. The three dedicated real-API roster browser scenarios cover imported December in the grid, historical read-only cutoff, and January generation/rendering against the December boundary. Backend lifecycle tests cover manual correction, warning confirmation/publication, stale-draft regeneration, clearing while retaining marks/protected assignments, and vacancy confirmation. The published-next-month conflict preview/resolution browser flow remains for owner manual acceptance. The full suite was run sequentially against the isolated E2E API and `postgres-test` database. `npm run typecheck`, `npm run lint`, `npm run build`, `python3 docs/agents/tools/ledger-lint.py`, `docker compose config --quiet`, and `git diff --check` passed. Compact/wide light/dark implementation screenshots were reviewed and are linked from the DS-008 registry entry. Owner manual acceptance remains pending.

## Approved 2026-12-18 amendments and acceptance criteria

The owner approved D-072 and C-017 → C-018, confirmed the previously listed knowledge entries, and approved the revised DS-008 visual mock before implementation. At approval, substitution designation came from the unique employee in the designated professional role; recorded C/L/E marks were the documented pre-generation trigger. The 2026-12-19 amendment below extends that trigger to a different same-date shift-pattern assignment. Head Nurse eligibility for regular assistant places applies to S2, S3, D12 and N12, but not S1, consistently in occurrence construction, PHP validation, OR-Tools, manual correction and vacancy calculation. The S1 dedicated Head Nurse place and regular nurse requirements remain separate.

“Ore repartizate” uses the same validator scheduled-hour allocator for the selected month, including cross-month portions. Vacancy markers in the roster date header identify each uncovered shift and required role and open a compact inspector for that staffing place; eligible manual correction remains within the existing assignment workflow. Shift tools show Romanian weekday/weekend labels and 8 or 8+4 marks; there is no separate legend. Selecting a tool and clicking the matching employee/date cell uses the existing API validation, warnings and approved manual exceptions. Generating with unsaved planning marks first saves them; a save failure blocks generation and keeps the unsaved marks visible. December's original source roster remains unchanged.

Regression coverage includes all five shift patterns in snapshot construction, PHP validation and OR-Tools; substitute role, qualification and availability gates; validator-identical monthly hours; visible date/shift/role vacancies; real-API save-before-generate ordering and failed-save behavior; and a scrolled employee/date manual-edit target. Verification completed 2026-12-18: all 133 backend feature tests passed, all 28 OR-Tools tests passed, frontend typecheck/lint/build passed, and the complete roster real-API Playwright suite passed 4/4 sequentially. The four compact/wide light/dark screenshots were reviewed against the approved DS-008 mock and are recorded in the DS-008 registry entry. December's original source files and roster were not modified. No merge, push or deployment was performed.

## Approved substitution and existing-roster amendment (2026-12-19)

The owner clarified that a designated Head Nurse or Registrar assigned to a different shift-pattern occurrence on the same roster date is unavailable for the target shift, allowing a substitute with the matching fixed qualification. A same-date assignment only activates substitution for another occurrence/shift; being unassigned remains insufficient. For Dec 11, the Head Nurse's S3 assignment must cover the regular assistant place and must not create an artificial vacancy. Existing imported assignment rows and the original December source roster remain unchanged; snapshot normalization, source-to-place mapping, the PHP validator and OR-Tools must agree on these rules for any selected month. Keep S1's designated Head Nurse requirement separate from its regular nurse requirement, and preserve D-072 eligibility and all other validation, manual exception, cutoff, authorization and audit rules. Add regressions for both designated roles and the existing Dec 11 S1/S3 and night-shift representation. No visual redesign is included in this amendment.

**Amendment completion (2026-12-19):** D-073 and C-019 record the approved substitution trigger. The December importer recognizes a designated employee's different same-date source shift; snapshot normalization recognizes existing imported substitutes and maps zero-count non-S1 Head Nurse rows to regular assistant coverage without modifying persisted December assignments. PHP validation, OR-Tools and the manual vacancy eligibility check use the same trigger. The Dec 11 regression verifies no Head Nurse vacancy and no false regular nurse vacancy on the night shift. Verification: full backend suite passed **137 tests / 1,310 assertions**; focused backend regression rerun passed **74 tests / 651 assertions**; solver suite passed **29 tests**, with its existing large-month probe at about **11.7 seconds end-to-end / 10.0 seconds solver time** against the 10-second target; frontend typecheck, lint and build passed; targeted real-API Chromium roster suite passed **4/4**. Full sequential Chromium suite: **47 passed, 4 skipped, 1 failed**; the planning-input reload test timed out while clicking the Planificare link after page reload, then passed when rerun alone (**1/1 in 48.6 seconds**). The Dec 11 actual-browser/API assertions passed. The wide light DS-008 roster repair screenshot was inspected. Ledger lint and `git diff --check` passed. No development database rows, `ROSTER.md` content, original December assignments, or deployment state were changed.

**Repair verification update (2026-12-18):** re-imported the latest owner-edited `ROSTER.md` after refreshing the source mirror. The local December roster has 255 imported assignments, 163 planning marks and the current source fingerprint; the 18-person workforce and backup `shift_manager_backup_20261218` are intact. January generation initially failed independent validation because a 7-hour February portion of a Jan 31 overnight shift was tested against a zero-day February calendar. `RosterSnapshotBuilder` now includes each complete calendar month touched by a shift while preserving configured-hour splitting, public-holiday classifications and the solver's strict target-month cap. The existing local solver container was also rebuilt to match contract version 2. Local January generation now returns 227 assigned places, zero vacancies, zero hard violations and zero warnings; incomplete following-month context is disclosed. No qualification was assigned and no schema or eligibility rule changed. The full sequential isolated Chromium run passed **47 tests with 4 production-target tests skipped**. It exposed and verified a second UI defect: generation refreshed roster rows but not occurrences, leaving the grid empty; generation now reloads the full month dataset. Screenshots were reviewed at compact and wide sizes in light and dark themes. `python3 docs/agents/tools/ledger-lint.py --fix` and the plain ledger lint passed; full backend suite passed **132 tests / 1,245 assertions**; the solver suite passed **26 tests**; frontend typecheck, lint and build passed. `git diff --check` and quiet Compose validation are being rerun after final documentation updates.

## Repair audit and outcome (2026-12-18)

The December API response contained 260 assignment places, but the source roster has 255 filled assignments. It also exposed no source provenance. The E2E workforce had an unrelated nineteenth employee; the local development database had eight unrelated employee profiles and their generated December/January rows. On the frontend, the grid grouped the wrong object shape: it treated assignment records as shift occurrences, so assignments were not rendered in cells. A separate assignment disclosure was the only visible list. Long shift labels and times also overflowed narrow day cells. Vacancy explanations repeated per place, and the correction dialog/API required a written reason even though C-017 does not.

Repairs: add an explicit, local-only workforce provisioner with exact source role mapping and no qualification assignments; add an explicit guarded `--replace-generated-draft` option to the separate December importer; replace the generated December draft with source assignments/marks and restore its missing occurrence; clear January's generated draft; remove the eight dependency-audited employee demo records while preserving the Head Nurse, Head Doctor, Admin and the unlinked ninth employee login. The retained local PostgreSQL backup is `shift_manager_backup_20261218` and remains until the owner approves browser results. Local database verification reports exactly 18 profiles (1 asistenta-sefa, 9 asistent-medical, 1 registrator, 3 infirmier, 3 ingrijitor, 1 brancardier), 255 imported December assignments, 81 occurrences and 163 C/L/E marks.

The frontend now joins assignments into the DS-008 grid, uses compact 8/4 shift marks and the approved shift legend, groups vacancy explanations, hides preference tools outside planning, clears stale month feedback on navigation and removes reason collection/submission. `docs/API.md` documents the reason-free correction payload; C-017 itself is unchanged because it never required a written reason. Automatic correction history still records actor, employee transition, timestamp and source, with nullable reason.

The focused Chromium real-API scenarios pass **3/3 sequentially** for imported December grid visibility and role counts, historical read-only behavior, and January generation/rendering from the latest December boundary. The separate solver/validator regression suite covers absent eligible substitutes as vacancies where applicable; local January's configured roles did not trigger a substitute requirement, so it correctly has no vacancies. No qualifications were invented. The retained local backup remains `shift_manager_backup_20261218` pending owner approval of browser results. Browser scenarios do not directly exercise manual correction, warning confirmation/publication, reset, or regeneration; those behaviors are covered by backend lifecycle tests, while the published-next-month conflict browser flow remains for owner manual acceptance.

## Approved scheduling and lifecycle amendments (2026-12-18)

- Keep OR-Tools generation strict under every approved hard rule. Historical-only violations do not constrain a later month; relevant assignments still carry rest, streak, night and hour restrictions across any month/year boundary.
- Manual corrections can override only the hospital-confirmed five-day/associated post-fifth 48-hour rule as a single sixth-day exception, and the 48-hour weekly cap. Do not invent a 48-hour rest after day six. Minimum rest, monthly cap, night limits, structure, role, qualification, designated employee, overlaps, duplicate assignments and locked history remain blockers.
- Replacing a `C`, `L` or `E` planning mark requires explicit availability confirmation and atomically removes the mark. No written reasons are accepted or required. Preserve automatic audit history and prior manual exceptions through regeneration without extending them.
- Publication warnings and vacancies appear in the existing confirmation workflow in Romanian and are fingerprinted so changed lists require reconfirmation. DS-008 remains the primary grid workspace; the mock/layout and backup remain in place.
- Historical boundary regressions are parameterized across year transitions, February, leap years and both daylight-saving transitions; no implementation branches on month or imported-roster status.
- The latest `ROSTER.md` source changes Asistent 4 on December 19 from `N12` to `D12`. The separate import mirror and local imported draft were reconciled using the authorized guarded replacement mode; the database backup was retained.

## Sequencing

Approved mock: (1) map the screen to the existing C-017 API and handwritten types; (2) add real-API Playwright lifecycle scenarios; (3) implement month lifecycle controls and feedback; (4) run the canonical isolated E2E flow; (5) capture and review the compact/wide light/dark screenshots.

## Risks

| Risk | Mitigation |
|---|---|
| UI duplicates server scheduling rules or misstates solver proof | Render returned findings and statuses; never infer optimality or eligibility in React. |
| Protected assignment sources are changed by an action | Use API-provided source/state and verify regeneration/clear behavior through the real API. |
| Stale publication confirmation or partial cross-month correction | Refresh changed conflict/shortage responses; require explicit current confirmation and display the API result. |
| Month-specific implementation fails outside the demonstration months | Use selected-month parameters throughout; test at least one additional month through the same scenario setup. |

## Out of scope

- Changes to D-068/D-069/D-070/D-071 and unrelated C-015/C-017 behavior.
- New roles, permissions, staffing rules, preference weights, payroll behavior or publication-notification policy.
- Treating December or January as special-case product behavior.
- Frontend implementation before DS-008 mock approval.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-001–D-004 | React/Laravel REST, Sanctum, handwritten API types and test conventions | Defines frontend/API integration and test approach | confirmed 2026-12-17 |
| D-013–D-017, D-024–D-025, D-044 | Roster authority, fixed roles, publication/shortage behavior and scheduling constraints | Limits Head Nurse actions and defines returned states to represent | confirmed 2026-12-17 |
| D-056, D-060–D-063 | Qualifications, shared staffing places and planning-mark semantics | Determines assignment, vacancy and input presentation | confirmed 2026-12-17 |
| D-064 | Isolated test-database identity and sequential test use | Governs real-API E2E environment | confirmed 2026-12-17 |
| D-066–D-070 | Solver ownership, month lifecycle, proof, hour accounting and closure behavior | UI must represent validated outcomes without changing rules | confirmed 2026-12-17 |
| D-071 | Safe clear-generated behavior and protected assignment retention | Defines what the action preserves | confirmed 2026-12-17 |
| C-015 | Monthly planning-input API | Governs mark edits | confirmed 2026-12-17 |
| C-017 | Monthly roster API, lifecycle, conflict and clear behavior | Governs all lifecycle integration | confirmed 2026-12-17 |
| DS-008 | Approved monthly roster workspace, tokens and responsive behavior | Preserve the screen; the added reset action and confirmation are approved in the mock | confirmed 2026-12-17 |
| Q-014, Q-016 | Payroll details and publication-notice policy remain unresolved | Not required for this UI; keep open and infer no behavior | remain open |
| PATTERN-009 | Independent optimization validation practice | Backend validation is relied on via API; pattern remains candidate | remain candidate |

### Considered, not applied

- **Q-011** — Other role permissions remain unresolved. Slice 5D follows C-017 Head Nurse access and does not add other-role draft/vacancy visibility.

### Assumptions

- Demonstration fixtures may use December 2026 and January 2027, but API calls, labels, state transitions and cutoff handling are parameterized by the selected month.
- The implemented 5C API is the source of truth. If its behavior or response fields differ from C-017, surface the precise contract gap for review rather than inventing UI behavior.


**Final acceptance (2026-12-20):** project owner manually tested the application and approved the completed assisted roster planning functionality, including publication/republication warning acknowledgment, incomplete adjacent-month context, published revision controls and direct manual corrections. The owner explicitly retained hospital confirmation requirements; Q-014 payroll treatment and Q-016 publication-notice recipients/content remain open. The local December imported demonstration roster was published only in the verified development database by a one-time transaction; its 253 assignments and `ROSTER.md` provenance were preserved, 30 warnings were recorded, 81 occurrences were published, employee-facing roster access was verified, and a 253-assignment revision opened. No generation run was fabricated.
