# Slice 5D implementation checkpoint

**Recorded:** 2026-12-18  
**Branch:** `feat/roster-frontend-integration`  
**Implementation commit:** `c42f894` (`feat(roster): repair Slice 5D integration`)  
**State:** implementation committed; no merge, push or deployment. This checkpoint records the live local state; it does not change roster data.

## Working implementation

- DS-008 remains the monthly roster workspace. Imported and generated assignments render in the roster grid; correction is initiated from a grid place. Written correction reasons were removed from the frontend and API request. Availability confirmation remains when replacing a C/L/E mark.
- Manual corrections are validated server-side; permitted warning findings are shown in Romanian and must be explicitly confirmed at publication. Automatic generation remains strict. Historical-only findings do not block later generation; relevant month-boundary assignments remain in context.
- December import/provisioning are separate local-only commands. No production schema or eligibility change was made. The solver and Laravel validator were updated for the approved lifecycle and cross-month rules.
- The December source mirror matches `ROSTER.md` fingerprint `56feae73811af42a7cf0c60d7f5b448adda78995f97e5383c0bc5487db6a5da8`.

## Live local database snapshot

Read-only inspection of the running `p47-local` services on 2026-12-18 found:

| Data | Current state |
|---|---|
| Employee workforce | 18 employees |
| December 2026 | Draft, 255 imported assignments, 163 planning marks, 81 source occurrences |
| December lifecycle result | 25 unfilled configured places, 19 hard findings, 21 warnings |
| January 2027, run 3 | 227 places, 223 assigned, 4 vacancies, zero hard findings, zero warnings; optimality proven; following-month context unavailable |
| Local backup | `shift_manager_backup_20261218` exists; retain until owner approval |

The December API hard findings are 12 `coverage.place_count_mismatch`, 1 `night.consecutive_limit`, 3 `night.monthly_limit`, and 3 `rest.minimum_interval`. The UI currently displays “Registrul necesită verificări suplimentare.” whenever imported December has hard findings. That banner is misleading for historical source data and conflicts with the approved no-retrospective-compliance behavior, even though these findings do not block January generation.

## Vacancy interpretation requiring follow-up

The 25 API vacancies are unfilled **configured place rows**, not dates with no employees scheduled. A place can be vacant while another place on the same shift has an assignment. The previous response incorrectly described them as unfilled source assignments. The owner checked these examples; live database rows show:

- 11 Dec night: Asistent 1 is assigned as `asistenta-sefa` (place 495); a separate `asistent-medical` place (99) is vacant. Current `StaffingRole::eligibleCodes()` treats these professional roles separately. The owner says the Head Nurse “also counts”; reconcile this with the earlier instruction not to change employee eligibility rules before altering implementation or data.
- 12 and 13 Dec weekend day: each has one care-role assignment and a second configured `ingrijitor` place is vacant (places 506 and 503 respectively).
- 19 and 20 Dec weekend night: each has an assigned `asistent-medical` and a second configured assistant place is vacant (places 497 and 498 respectively).

Before describing all 25 as genuine roster shortages, compare the source assignments with approved staffing-place counts and role eligibility. Do not edit December's source assignments or planning marks. Do not silently relax role eligibility or hard constraints.

## Verification recorded

- Full isolated backend suite: 132 tests, 1,245 assertions passed.
- Solver suite: 26 tests passed, including month-transition coverage.
- Frontend typecheck, lint and build passed.
- Sequential Chromium suite: 47 passed, 4 production-target tests skipped. The dedicated real-API roster browser file contains three scenarios: December grid/source presentation (including a rejected correction due to hard historical findings), historical cutoff read-only state, and January generation/rendering. Backend lifecycle tests cover correction, warning confirmation/publication, reset and related API behavior. The published-next-month conflict browser flow remains for owner acceptance.
- DS-008 compact/wide, light/dark screenshots were reviewed. `git diff --check`, ledger lint and Compose configuration validation passed at implementation closeout.

## Next-session starting point

1. Reopen this checkpoint, `docs/plans/slice-5d-roster-frontend.md`, DS-008 registry entry, C-017 and the current `StaffingRole`/December importer implementation.
2. Resolve the 25-place discrepancy against the source and approved staffing configuration; separately correct the historical imported-roster banner behavior.
3. Keep the existing branch and local backup. Preserve December source data. Do not merge, push or deploy.

No implementation or database changes were made while recording this checkpoint.

## Follow-up verification — 2026-12-19

The owner clarified that an employee assigned to a different shift-pattern occurrence on the same roster date is unavailable for the target shift, so a qualified Head Nurse or Registrar substitute may cover it. The Head Nurse assigned on Dec 11 S3 must also count toward the regular assistant requirement without a false vacancy. D-073 and C-019 record this rule; C-018 and D-065 remain in the superseded ledgers.

Root causes found in the complete flow:

- The December source importer and snapshot builder activated pre-generation substitutions only for C/L/E marks. They did not interpret the designated employee's different same-date shift as unavailability.
- Existing non-S1 Head Nurse assignments were persisted on surplus zero-count dedicated Head Nurse place rows. The lifecycle snapshot kept that row and left the regular assistant place vacant, so the validator reported the false Dec 11 night shortage.
- Frontend manual vacancy eligibility duplicated the old C/L/E-only condition and now recognizes same-date assignments to another shift pattern.

Fixes normalize imported assignments for validation and vacancy reporting without changing stored roster assignments or `ROSTER.md`; solver locks are translated to the normalized place where needed. Source qualifications used in E2E are the two owner-confirmed fixed substitute qualifications.

Verification: backend full suite **137 tests / 1,310 assertions passed**; focused validator/import regression rerun **74 tests / 651 assertions passed**; solver suite **29 tests passed**; frontend typecheck, lint and build passed; targeted sequential real-API Chromium roster suite **4/4 passed**. It confirms the Dec 11 response and grid show neither an uncovered Head Nurse nor the false S3 regular nurse vacancy. The full sequential Chromium suite produced **47 passed, 4 skipped, 1 failed**: the roster-input reload test timed out after reload while clicking the Planificare link; rerunning that test alone passed (**1/1 in 48.6 seconds**). The solver's large-month performance probe measured about 11.7 seconds end-to-end / 10.0 seconds CP-SAT against its 10-second target. Ledger lint and `git diff --check` passed. The wide light DS-008 roster repair screenshot was inspected.

The local development December database, original source roster, and persisted December assignments were not modified. Rebuild/restart the local backend before checking the UI against the development API. No branch change, merge, push or deployment was performed.

## Closeout follow-up — 2026-12-20

- The owner completed manual acceptance of the assisted DS-008 roster workflow. Slice 5A–5D implementation includes the shared validator, solver integration, monthly lifecycle, manual corrections, publication/revision and real-API UI. This does not claim Head Doctor validation of hospital rules; DOD-09 remains pending.
- The owner reports the December 2026 roster is published in the local development database. No production roster transfer is recorded here. D-046/DOD-03 still require the explicit production source-label-to-existing-employee mapping and production verification.
- Responsive layout correction preserves roster behavior and scheduling rules. Sequential Chromium checks pass at 390px, 768px and 1920px; reviewed DS-008 evidence is `docs/design/screens/implementation/DS-008.roster-repair-{light,dark}.{compact,medium,wide}.png`.
- Final local verification on 2026-12-20: backend feature suite 143 passed / 1,444 assertions; guarded migration cycle passed; sequential Chromium 50 passed / 4 production-only cases skipped; frontend typecheck, lint and build passed; production backend image build, Composer audit and ledger lint passed.
- Main commit `65ad4a5d4e414ab235cda9410e7f05341d1c0be0` deployed in successful workflow [50675949462](https://github.com/alessia263456/hospital-shift-manager/actions/runs/50675949462), including all CI jobs, SHA-tagged image publication, deployment and deployment smoke step.

Unresolved hospital-confirmation requirements, Head Doctor rule validation, live human swap trials and the separate production roster transfer remain outstanding. No scheduling decision or source assignment was reopened by this follow-up.
