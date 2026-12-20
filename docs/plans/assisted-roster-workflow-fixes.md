# Plan — Assisted roster workflow fixes

## Status

Approved, implemented, verified and manually accepted by the project owner on
2026-12-20 on `feat/roster-frontend-integration`.

## Scope and approach

Fix Head Nurse substitution staffing counts, loading feedback, publication and
republication acknowledgements, adjacent-month publication assessment, published
roster revision eligibility, and Romanian roster terminology. Reuse existing
services, UI components, design tokens, workspace layout, shift colours, manual
assignment indicator, and weekend 8+4 representation. Do not redesign the module,
change the solver algorithm, or relax solver constraints.

An eligible Head Nurse substitute fills the designated Head Nurse place. Three
regular nurses plus that substitute meet the four-person daytime requirement.
Apply the same interpretation in generation, manual editing, validation, and UI
staffing counts. Preserve existing substitution eligibility rules.

Publication and republication display scheduling warnings and staffing
discrepancies and require explicit acknowledgement. Preserve structural,
authorization, and lifecycle protections. Preserve existing warning/hard finding
classifications and strict solver constraints; do not make a hard violation
publishable. Missing following-month data never blocks publication or requires
regeneration. Existing following-month data may still contribute relevant
conflicts. Preserve previous-month boundary checks and rest calculations.

Any published roster containing unstarted shifts can be revised, regardless of
month. Keep the separately and automatically saved revision workflow, live
published view for employees, republication behavior, and discard behavior.
Started or ended shifts remain read-only.

Generation and regeneration use an indeterminate indicator and clear Romanian
status text, retain the workspace layout, block duplicate requests, and show no
fabricated percentages. Replace user-facing “Registru” terminology with
grammatically correct forms of “Grafic”.

## Planned files

- Backend lifecycle, snapshot, and validation services for substitution counting,
  publication context, and future-month revisions.
- `frontend/src/RosterPlanning.tsx` and existing roster styling for loading,
  acknowledgement, adjacent-month messaging, revision controls, and Romanian copy.
- `docs/agents/DECISIONS.md`: revise D-014, D-074, and D-077 as approved.
- `docs/agents/CONTRACTS.md`: revise the relevant roster publication and revision
  contracts, including C-019 and C-021 as applicable.
- Existing PHPUnit and Playwright files for focused regression coverage.

## Verification

- Run targeted PHPUnit and Playwright regressions using the existing isolated test
  infrastructure. Preserve roster data; do not provision another audit environment.
- Run the repository ledger lint after ledger edits.
- Verify changed DS-008 visuals against the approved design in light and dark
  themes, using existing tokens and components.

## Implementation and verification

- S1 substitution uses the designated role place for a qualified, eligible nurse.
  The draft, preparation, revision, generation and legacy source paths share the
  configured place interpretation. Vacancy counts in the UI use actual findings.
- Publication and republication revalidate the roster and its available boundary
  context, compare current fingerprints, require acknowledgement of discrepancies
  and permitted warnings, and record acknowledged warnings in the audit history.
  Missing following-month data is informational. Hard violations still block.
- Published revision eligibility uses unstarted shifts and the monthly cutoff.
  Revision edits, undo and republication check shift start times. Employee reads
  continue to use published assignments until republication succeeds.
- Generation displays indeterminate progress in the existing workspace and
  duplicate generation requests are disabled. Staff-facing roster copy uses Grafic.
- D-014, D-074, D-077, C-021, API documentation and DS-008 registry updated;
  PATTERN-012 records the source replacement guard as a candidate practice.
- Focused roster suite: 25 passing tests, 696 assertions. Shared validator suite:
  65 passing tests, 156 assertions. Final complete backend feature suite:
  143 passing tests, 1,419 assertions.
- All six isolated Chromium roster workflow tests passed on the corrected source,
  including warning acknowledgement, loading, published revision and republication.
  Reviewed light/dark generation, confirmation, and compact/wide workspace screenshots
  in `docs/design/screens/implementation/`. Frontend typecheck, lint, build and
  ledger lint passed.

## December source correction

Refreshed the JSON mirror from the approved edits to `ROSTER.md`. Replaced the
local imported December source using the existing explicit employee mapping and
validated previous source mirror, after creating the PostgreSQL backup
`shift_manager_backup_roster_20261220`. The stored source fingerprint is
`83b113437c4586942ed773e460119318bb0336e732395fe8d85afa4d8ea16329`.
The local roster contains 253 imported assignments and 164 planning inputs for
18 existing employees. January's 227 published assignment rows have identical
counts and fingerprints in the original database and backup. The import reported
seven hard findings (three structural staffing count and four night-limit findings),
21 scheduling warnings and 17 unfilled places. These source facts are preserved.

## Follow-up verification (2026-12-20)

- Verified the source mirror fingerprint and compared every imported employee/date/shift
  and planning mark against the mirror using the existing local mapping. All 253
  assignments and 164 marks matched. The 227 published January assignment rows
  still match the local backup.
- Reproduced an introduced no-op regression: repeating an assignment for an
  existing imported substitute could migrate its place without recording a version
  change, or return a normalized revision state that had not been saved. Both
  assignment paths now return their existing state before place normalization.
  The existing imported-substitution regression covers both draft and revision
  requests and passed with 27 assertions.
- Complete backend feature suite before the no-op correction: 143 passing tests,
  1,419 assertions. Affected lifecycle and seeder suites after the correction:
  25 passing tests, 716 assertions. Shared validator suite: 65 passing tests,
  156 assertions. Solver suite: 29 passing tests (measured end-to-end p95 11.07 s against the 10 s performance target; solver implementation is unchanged). Laravel-to-solver integration:
  2 passing tests after refreshing the stale integration solver image with the
  canonical build command.
- The broader PHP unit directory has one pre-existing failure out of 74 tests:
  `RosterOptimizationServiceTest::test_request_factory_canonicalizes_collections_and_fingerprints_the_input`
  expects schema version 1 while the unchanged request factory emits version 2.
  Both files are identical to the branch baseline; the outdated assertion is
  outside this approved roster workflow change and was left intact.
- TypeScript, frontend lint/build, ledger lint and `git diff --check` passed.


## Final manual acceptance (2026-12-20)

The project owner reports manual testing passed and approves the completed functionality. Four follow-up acceptance findings were fixed: scheduling/staffing/context publication findings require acknowledgment without blocking; instruments hide outside published revision mode; missing following-month data does not require generation/regeneration; and valid manual corrections save directly with inline errors and undo while publication confirmations remain. Targeted backend and Chromium regression results are recorded in the preceding follow-up entries. Remaining hospital-confirmation questions are unchanged.
