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
