# Prezență și Pontaj lunar — local acceptance follow-up

Date: 2026-12-27
Branch: `integration/absence-presence-pontaj`

## Findings

- The Head Nurse `GET /api/attendance?month=2026-12` returned HTTP 500 when a classified absence assignment was present. Laravel logged `Undefined property: stdClass::$absence_version` in `AttendanceController.php`; the dashboard card uses the same endpoint, so it failed for the same reason.
- The classified-absence query joined the group and day tables but selected only the default assignment columns. Its response mapper read `absence_version` and `day_version`, which were never projected by that query.
- The December 2026 published roster is present in the local database. The migration status showed no pending migrations, including `2026_12_27_000001_add_replacement_decision_to_absence_assignments`.

## Corrections

- The attendance query now selects the assignment columns, group version, day version and day classification before mapping rows. It retains the existing response fields and source versions, including C-029 replacement data.
- Added a classified-absence attendance-read regression covering the 200 response, group/day versions and uncovered effective assignment.
- Removed the department eyebrow from both Prezență and Pontaj lunar. Their page headings use the existing page-title tokens at desktop and compact title tokens on narrow screens.
- Existing responsive/theme checks now assert the eyebrow is absent; the Prezență check also asserts the page-title size.

## Manual acceptance still to complete

- Sign in as Head Nurse and open Prezență for December 2026. Confirm published roster shifts, classified absences, effective replacements and daily records render without an error.
- Confirm the Head Nurse dashboard “Prezențe de verificat” card loads its count and own clock action state.
- Open Pontaj lunar as Head Nurse and Head Doctor. Review report data, actions and export against the local data.
- Inspect both pages at mobile, tablet and desktop widths in light and dark themes. Confirm no department eyebrow and no page-level horizontal overflow.
- Reconcile the export against the hospital timesheet separately; Q-014 remains open.

## Environment and data

- The local development database was not reset or seeded. The current migration state already includes all pending-to-this-branch migrations, so no migration was needed.
- Restart the local backend and frontend services after this correction so manual acceptance uses the current source.
- Focused backend and browser checks use the isolated test database; they do not modify local development records.

## Verification

- Confirmed the bug first with a focused regression: the classified-absence attendance read failed with HTTP 500 and the missing `absence_version` property. After the projection fix, `ClassifiedAbsenceTest.php` and `EmergencyReplacementTest.php` passed: 18 tests, 227 assertions.
- The selected DS-011 Chromium suite passed 3/3 tests. It checks the page heading/label, mobile navigation, no horizontal overflow and light/dark captures at 320, 390, 430, 768, 1024 and 1440 pixels.
- After restarting local `backend` and `frontend`, invoking the attendance controller as the existing Head Nurse against the local December data returned HTTP 200 with 253 rows, including one classified-absence row. The December roster remains published. JSON unauthenticated access returns 401.
- Migration status still shows the Dec 27 replacement-decision migration as applied; no migration command or data reset was run.
- The broader attendance/absence/replacement/Pontaj run exposed an unrelated existing `PayrollReportTest` case failure: `returned_report_resubmits_as_immutable_version_then_approval_locks` receives 404 for its hard-coded `/api/attendance/1` lookup. The existing assertion and test setup were not changed.
- `npm run typecheck` could not run in the frontend container because `tsc` is absent from its installed dependencies. The host Playwright run also could not launch Chromium in the sandbox; the selected Chromium suite passed inside the repository's existing browser container.

## Approved attendance verification follow-up — 2026-12-27

- D-114 supersedes D-081 and D-107. C-029 remains unchanged. The existing automatic scheduled-end clock-out estimator is preserved; missing timestamps otherwise receive suggestions only when a Head Nurse reviews an ended non-absence assignment.
- Attendance stores independent clock-in/clock-out provenance (`recorded`, `estimated`, `manually_corrected`). Verification retains estimate provenance. Individual confirmation writes and verifies the displayed values; bulk verification uses a reviewed, explicitly confirmed atomic selection and refuses stale versions, locked sources, invalid intervals, absences and overwrites of recorded timestamps.
- Pontaj snapshots include both provenance values and block submission for any unverified estimate. Existing source locks and report lifecycle remain in force.
- The additive provenance migration was applied to the existing `p47-local` development database without reset or reseed; backend, scheduler and frontend services were restarted. Migration status shows the migration as applied.
- Focused backend regressions passed: 5 tests / 36 assertions across attendance, classified absence and Pontaj. Focused DS-011 Playwright passed 4/4 cases; the bulk review case also passed independently while capturing and checking 390px light/dark modal screenshots. Typecheck and production build passed; build output used `/tmp/p47-frontend-dist` because the existing `frontend/dist/assets` could not be cleared by the current workspace user. Ledger lint and `git diff --check` passed.
- Manual acceptance of individual and bulk flows on the local application remains to be completed by the project owner. Full backend and full E2E suites were not rerun.

## Grouped Prezență verification interface — 2026-12-27

- Replaced the page-level record selection grid with a compact eligible-record count and **Verifică pontările** action. The employee monthly table and calculations remain unchanged.
- Reused the atomic verification endpoint for a grouped, collapsed-by-default modal with employee/group/record selection, inline timestamp edits, recalculated durations, provenance labels, pending changes, and discard confirmation before close or employee navigation. Employee names open their individual monthly attendance view without changing month; the employee view opens the same modal scoped to that employee.
- Focused `attendance-review.spec.ts` covers grouped selection, inline correction submission, discard warning and month retention, employee scope, the unchanged summary flow, and responsive light/dark captures at 320px, 390px, 768px, 1024px and 1440px.

## Pre-merge correction follow-up — 2026-12-28

- Classified absence reads now deny employee accounts without a linked employee profile for both the month list and single-absence endpoints. Added a regression that first creates a real classified absence, then confirms a profileless employee receives 403 for both reads.
- The attendance endpoint now batches classified absence and day version lookups rather than issuing two queries per affected assignment.
- Repeated roster preparation saves retain existing manual assignment rows when the occurrence and employee stay the same. The roster version still advances for each successful save, as required by D-076.
- Migration-cycle rollback depth is ten so the legacy-upgrade path rolls back and reruns the reference-data reconciler plus all later migrations. The all-seven-role fixture remains intact.
- Real-API E2E expectations now match the manually accepted “Schimburile mele” and “Luna graficului” labels and the approved shift title. The dashboard request assertion waits for the async attendance request. The marketplace publication scenario selects a later fixture shift to satisfy the existing 24-hour submission cutoff.
- The bulk attendance review callback now has stable hook dependencies; the new lint warning is cleared.
- Focused profileless-employee backend regression passed (1 test / 4 assertions). Focused dashboard E2E passed (1/1). Migration-cycle passed fresh install, rollback, legacy-style upgrade and idempotent rerun.
- Final isolated verification passed: backend PHPUnit 238 tests / 2,298 assertions; migration-cycle passed fresh install, ten-step rollback, legacy-style upgrade and idempotent rerun; Chromium E2E 122 passed, 4 skipped (production-only), 126 total. The E2E run includes absence replacement, marketplace publication, dashboard attendance, payroll and roster lifecycle coverage.
- All checks use the isolated `p47-presence-pontaj` test database. The local development database was not reset, seeded or otherwise changed.

- Final frontend typecheck passed. Lint exited successfully with seven existing warnings in `MonthlyPayrollReport.tsx`, `HeadNurseDashboard.tsx`, `EmployeeDashboard.tsx` and `StaffDirectory.tsx`; the newly introduced `AttendanceReview.tsx` warning is cleared. The production build passed to `/tmp/p47-frontend-dist`; Vite reports the existing large-chunk advisory (549.59 kB JS bundle).
- npm and Composer audits were retried, but both registries were unreachable due DNS failures (`registry.npmjs.org`: `EAI_AGAIN`; `repo.packagist.org`: curl error 6). No package vulnerability result can be claimed from those runs.
- Final ledger lint and `git diff --check` passed. The full browser run generated implementation screenshot artifacts; those artifacts were restored/removed and are not part of this diff.
