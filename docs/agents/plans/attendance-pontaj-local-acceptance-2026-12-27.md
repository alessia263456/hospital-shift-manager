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
