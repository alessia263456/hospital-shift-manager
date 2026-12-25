# Plan — DS-003 and DS-004 manual review follow-up

**Status:** Implemented on 2026-12-25; functional verification complete, awaiting the owner's visual re-check.
**Worktree:** `/home/elena/Work/worktrees/fix-dashboard-integration`
**Branch:** `fix/dashboard-integration`
**Base:** local `main` at `edeab24`

## Audit findings

- The local development backend returned HTTP 500 for authenticated `GET /api/attendance?month=2026-12`. Laravel logged PostgreSQL `42P01`, relation `attendances` does not exist, from `AttendanceController::index` eager loading at line 60.
- `php artisan migrate:status` showed `2026_12_23_000001_create_attendance_tables` pending; all other listed migrations had run. The existing migration creates the missing attendance schema.
- On the isolated backend after migration, authenticated Employee and Head Nurse dashboard reads returned HTTP 200, including attendance. This reproduced that the UI's generic warning is triggered by the missing local schema. The Employee fixture had no shift today; the Head Nurse fixture had a same-day assignment.
- Employee dashboard logic selects the next future assignment as `current`, uses the browser timezone, and selects greeting text from shift type. It repeats shift details in the hero and weekly card and renders colleague initials instead of names.
- Head Nurse dashboard repeats the roster status in its hero heading and a second status line. It offers its personal check-in action for a same-day assignment after the shift ends, although the backend rejects check-in outside the scheduled interval.
- Employee check-in and check-out rendering is gated by a successful attendance read and today's shift. Its two controls are not independently evaluated. Head Nurse currently chooses one action from whether a clock-in exists without checking the distinct backend timing rules.

## Approach

Apply the approved pending attendance migration to the local development database and verify the previously failing authenticated requests against that backend. Keep the aggregate warning for genuine failures. Correct the dashboards to use Europe/Bucharest schedule dates and time, show a free-day hero plus the next shift separately, and render attendance actions according to the existing backend rules. Evaluate check-in and check-out independently: check-in is available only within the published shift interval with no existing attendance; check-out remains available after shift end when there is a clock-in and no recorded clock-out. Preserve all approved screen layouts, illustrations and design tokens.

## Files and operation

| Action | Path or operation | What |
|---|---|---|
| Run | Local `backend` service: `php artisan migrate` | Apply the already-present attendance tables migration to the local development database. |
| Change | `frontend/src/EmployeeDashboard.tsx`, `frontend/src/dashboardAttendance.ts` | Bucharest-local date/time, today versus next shift, independent attendance eligibility, readable colleague names, and removal of duplicated shift details. |
| Change | `frontend/src/HeadNurseDashboard.tsx` | Remove duplicate roster status and independently gate own check-in/check-out by schedule and attendance state. |
| Change | `frontend/tests/employee-dashboard.spec.ts`, `frontend/tests/head-nurse-dashboard.spec.ts` | Focused schedule, time, overnight and eligibility regressions. |
| Add | `frontend/tests/dashboard-real-api.spec.ts` | Authenticated real-backend dashboard reads and status verification. |
| Change | `docs/design/registry.yaml`, `docs/design/screens/implementation/DS-003.*.png`, `docs/design/screens/implementation/DS-004.*.png` | Record separate visual and functional evidence and refresh the six viewport/theme captures per dashboard. |
| Change | `docs/agents/DECISIONS.md` | Record confirmed D-102 greeting time ranges. |
| Add | `docs/agents/plans/dashboard-manual-review-followup.md` | This approved plan and final implementation evidence. |

## Tests

| # | Behaviour | Test |
|---|---|---|
| 1 | If today is free and the next day has an assignment, show today's free-day state and the next shift separately. | `employee-dashboard.spec.ts`, mocked Playwright |
| 2 | Greeting uses the selected Bucharest-time ranges (05:00, 12:00 and 18:00), independent of the next shift's start. | `employee-dashboard.spec.ts`, fixed browser clock and timezone |
| 3 | Check-in is offered only for a published personal assignment within its scheduled interval and before an attendance row exists. | Dashboard Playwright tests and existing `AttendanceTest.php` backend coverage |
| 4 | Check-out remains offered after scheduled end when a clock-in exists and no clock-out has been recorded; completed attendance has no action. | Dashboard Playwright tests and existing `AttendanceTest.php` backend coverage |
| 5 | Shifts crossing midnight retain eligibility through the next local day, and check-out stays available after the scheduled end. | `AttendanceTest.php` and dashboard Playwright tests with Bucharest timezone |
| 6 | Authenticated dashboard reads, especially attendance, return successfully against the local development API after migration. | `dashboard-real-api.spec.ts` plus a manual authenticated local API smoke check |
| 7 | Visual corrections preserve approved layouts, illustrations and tokens in light/dark themes at supported widths. | Capture and inspect DS-003 and DS-004 screenshots |

## Design

Touch confirmed DS-003 and DS-004. Preserve approved layouts, five DS-003 papercraft illustrations, DS-004 calendar illustration, tokens and breakpoints. Cover loading, error, empty/free-day, next-day, eligible/ineligible attendance and overnight states in light and dark themes.

## Sequencing

One builder in this worktree. Apply and verify the pending local migration first; then add focused regressions, implement corrections, verify the local API and isolated tests, inspect screenshots, and update the registry and evidence.

## Risks

The authorized migration creates attendance tables in the local development database without rewriting roster data. Do not roll it back after attendance data is recorded. Keep the backend authoritative; UI eligibility only controls which action is offered and does not replace authorization or validation.

## Out of scope

No new attendance workflow, permission change, API contract change, dashboard redesign or unrelated feature work. Do not push this branch.

## Knowledge used

- Confirmed and unchanged: D-042, D-043 (shared numeric-code attendance), D-045 (role-responsive screens), D-047 (approved visual identity), D-101 (DS-003 scope and illustrations), C-026 (Head Nurse session employee association).
- Open and unchanged: Q-006, Q-013 and Q-014. No missing-clock-out, code-management or payroll behavior is inferred.
- Confirmed by the project owner for this plan: D-102 greeting ranges are 05:00–11:59 “Bună dimineața”, 12:00–17:59 “Bună ziua”, and 18:00–04:59 “Bună seara”.
- PATTERN-016 remains a candidate and is not relied on as approved behavior.

## Implementation and verification evidence

- Applied `2026_12_23_000001_create_attendance_tables` to the local development database after approval. The previously failing authenticated `GET /api/attendance?month=2026-12` returned HTTP 200 for Employee and Head Nurse after migration; no attendance SQL exception remained in the local backend log.
- Employee dashboard now shows today's free-day state separately from a future assignment, greets by the confirmed Bucharest ranges at application open, displays colleague names, and removes repeated schedule details. Head Nurse no longer repeats the roster status.
- Both dashboards use separate check-in and check-out eligibility. Check-in requires the current instant to be within the assignment interval and no existing clock-in. Check-out requires an existing clock-in with no clock-out and remains available after scheduled end, including for overnight assignments across midnight. Backend authorization and daily-code checks remain authoritative.
- `frontend/tests/dashboard-real-api.spec.ts` plus both dashboard specs: **11 Playwright tests passed**, including authenticated isolated-API reads, greeting boundaries, free today/shift tomorrow, ineligible check-in, post-end check-out, and overnight cases.
- After the owner reported that “Înregistrează intrarea” did not show its form, the attendance dialogs were moved to the browser modal top layer with `showModal()`. The focused Employee and Head Nurse dashboard suites then passed **10 tests**, including assertions that each attendance dialog is visibly open and modal.
- `backend/tests/Feature/AttendanceTest.php`: **15 tests, 107 assertions, no failures** in the isolated backend-test service. PHPUnit reported 15 existing warnings from file-backed fixtures.
- `npm run typecheck`: passed, including after the dialog correction.
- The Vite production build passed to `/tmp/p47-dashboard-dialog-build`. The default `frontend/dist` output could not be cleaned because old E2E container files there are owned by `nobody`; no source files were affected.
- Refreshed DS-003 and DS-004 captures at 390px, 768px and 1440px in light and dark themes. The updated captures were inspected for preserved layout, illustration and design tokens. This inspection is implementation evidence, not owner approval.
- The owner's earlier successful manual visual review of DS-003 and DS-004 remains distinct from this follow-up's functional verification. The owner should visually re-check the updated captures and dashboard after this local merge. No push was performed.
- A broader `composer run test` attempt was stopped after it surfaced the unrelated `AccountManagementTest::removed employee cannot sign in` failure. The focused attendance suite above completed separately; the full backend suite remains unverified.
