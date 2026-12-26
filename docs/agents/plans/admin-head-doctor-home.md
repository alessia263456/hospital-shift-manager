# Admin and Head Doctor dashboard implementation plan

**Status:** Implemented in this worktree; verification completed with the limitations recorded below.
**Worktree:** `/home/elena/Work/worktrees/admin-doctor-home`  
**Branch:** `admin-doctor-home`  
**Baseline:** local `main` at `102e7ae646b5758dbcc2a6a8dbf89ea315109476`  
**Screens:** DS-005 Admin dashboard; DS-006 Head Doctor dashboard

## Scope and assessment

Implement the two approved dashboards in the existing application shell. Preserve the approved HTML mock layouts, card arrangement, proportions, hierarchy, color treatment and exact illustrations. Use the existing design tokens and components. Remove mock-only preview controls and never show demo counts or fake statuses in production.

### Available data and functionality

- `GET /api/employees` provides the authorized directory, employee profiles and contract records for Admin and Head Doctor. Existing `StaffDirectory` supports staff-directory navigation, and Admin has the Conturi account-management destination.
- Contract status can be derived from the returned contract records using the existing current-contract semantics. Render the mock’s missing-current-contract alert only when those records establish that condition; never infer a contract from a missing/failed response.
- Head Doctor has approved read access to published roster data in C-021, but the current `RosterLifecycleController::show` implementation denies `head_doctor`, and `RosterLifecycleTest` asserts that denial. The current code therefore contradicts the approved contract. This plan includes a narrow correction: allow the Head Doctor to read published roster data only, without planning inputs, draft data or mutation access. The existing `EmployeeCalendar` can then be reused in read-only department mode for the DS-006 “Graficul secției” destination.

### Deferred integrations

- The DS-012 monthly report screen/API, report aggregation, submission, review, approval and return workflow are not implemented. Preserve the DS-006 timesheet hero layout with explicit unavailable copy and no invented month, status, count or review action.
- Do not infer export columns, reconciliation completion, or whether incomplete/estimated attendance blocks submission or approval; Q-014 remains open.

## Implementation sequence

1. Re-read `docs/design/mocks/DS-005.html`, `DS-006.html`, `docs/design/DESIGN.md`, their registry entries, D-024/D-033/D-083, C-021 and the role-specific API documentation.
2. Add separate Admin and Head Doctor dashboard components and dashboard-specific styles. Wire the role’s initial home destination through the current shell without replacing the shell or changing other roles.
3. Use current `/api/employees` data for the Admin staff count and current-contract alert. Connect dashboard actions to existing Personal and Conturi destinations.
4. Align `/api/rosters?month=YYYY-MM` read authorization with C-021: Head Doctor reads published department roster data only; employee-specific visibility remains unchanged, and all draft mutation/revision operations remain Head Nurse-only. Update API documentation and tests for the actual approved boundary.
5. Reuse `EmployeeCalendar` for Head Doctor’s read-only published department view and wire the DS-006 roster destination to it. Do not add a second roster workflow or expose planning inputs.
6. Preserve DS-005/DS-006 layout, exact hero illustrations, crop, proportions, hierarchy and color. Use `DESIGN.md` tokens and existing shared shell components; add no unapproved decoration or preview controls.
7. Keep the DS-006 timesheet card in its approved layout and show a clear unavailable state until the separate DS-012 integration exists.
8. Update only DS-005/DS-006 registry entries and this plan’s implementation evidence. Record the DS-012 deferral. No decision or contract amendment is needed; C-021 already specifies the Head Doctor published-roster read.

## Files

| Action | Path | What |
|---|---|---|
| Add | `frontend/src/AdminDashboard.tsx` | DS-005 live employee count, current-contract alert and existing management destinations. |
| Add | `frontend/src/HeadDoctorDashboard.tsx` | DS-006 timesheet unavailable state and staff/department-roster destinations. |
| Add | `frontend/src/admin-dashboard.css` | DS-005-only responsive styles using existing tokens. |
| Add | `frontend/src/head-doctor-dashboard.css` | DS-006-only responsive styles using existing tokens. |
| Change | `frontend/src/App.tsx` | Small Admin/Head Doctor dashboard and destination wiring. This is the only planned source file shared with Plan A. |
| Change | `frontend/src/EmployeeCalendar.tsx` | Support a read-only department view for Head Doctor while retaining Employee and Head Nurse behavior. |
| Change | `backend/app/Http/Controllers/RosterLifecycleController.php` | Permit Head Doctor’s published read path only, per C-021. Preserve Head Nurse-only mutations. |
| Change | `backend/tests/Feature/RosterLifecycleTest.php` | Replace the conflicting denial assertion with published-read coverage and verify draft/private data remains unavailable. |
| Change | `docs/API.md` | State role-specific published roster read access and preserved mutation boundaries accurately. |
| Add | `frontend/tests/admin-dashboard.spec.ts` | Admin role, live count/contract alert, navigation and states. |
| Add | `frontend/tests/head-doctor-dashboard.spec.ts` | Head Doctor dashboard, staff/roster navigation and honest timesheet unavailable state. |
| Change | `docs/design/registry.yaml` | Update DS-005 and DS-006 entries only, with source, evidence and deferral notes. |
| Change | `docs/agents/plans/admin-head-doctor-home.md` | Record implementation and verification evidence after implementation. |
| Add | `docs/design/screens/implementation/DS-005.*`, `DS-006.*` | Reviewed desktop, mobile and intermediate screenshots in light and dark themes. |

## Verification and acceptance

- Run the repository’s isolated backend and frontend E2E commands. Do not run database-dependent suites concurrently against the shared test database.
- Verify Admin can read live employee/contract data and that the alert appears only for returned records without a current contract. Verify loading/error responses never become fake zero values.
- Verify Head Doctor can read published department roster data, cannot read draft roster data or planning inputs, and cannot use Head Nurse mutation/revision routes. Verify the Head Doctor’s published calendar destination and directory navigation.
- Verify the DS-012 timesheet card makes no unsupported status, date, aggregation or action claim.
- Capture and inspect both dashboards at 390px, 768px and 1440px in light and dark themes against the approved HTML mocks. Visual fidelity is an acceptance criterion: correct screenshot discrepancies in illustration identity/crop, layout, card placement, proportion, hierarchy, spacing and color before marking either screen implemented.
- Update the DS-005/DS-006 registry entries and implementation evidence only after screenshots have been visually reviewed.

## Sequencing and isolation

Build in this worktree only. Keep styles and tests dashboard-specific. `frontend/src/App.tsx` is a narrow shared integration point with Plan A; avoid other shared source changes. The registry changes are limited to DS-005/DS-006. Do not switch, modify, merge, rebase or push Plan A’s worktree/branch. Plan B has no dependency on the attendance backend branch.

## Deferred work summary

DS-012 monthly report and approval integrations remain deferred. Their status, dates, counts and actions must not be represented as implemented until the separate report feature exists and its unresolved Q-014 rules are resolved.

## Implementation and verification evidence (2026-12-24)

- Added role-specific Admin and Head Doctor home components and scoped dashboard styles. App shell routing is limited to the two requested roles; Employee and Head Nurse dashboard components were not changed. `EmployeeCalendar` now opens in a read-only department mode for Head Doctor.
- Admin reads the authorized employee directory and derives its count and missing-current-contract notice from returned records. Loading, request failure and an empty directory have explicit states; a failed request is not rendered as zero.
- Corrected C-021 access narrowly: Head Doctor roster reads return published department assignments only, with no draft, planning inputs, findings or personal marks. The shift index uses the published-only path for Head Doctor. Mutations remain Head Nurse-only. Added feature tests for these read and denial boundaries and updated `docs/API.md`.
- Reused the exact approved DS-005 and DS-006 illustration files. Captures for both dashboards at 390px, 768px and 1440px in light and dark themes are in `docs/design/screens/implementation/DS-005.*.png` and `DS-006.*.png`. All twelve captures were visually inspected against the approved mocks; no remaining dashboard-specific illustration, card placement, responsive or color discrepancy was observed. The existing app shell remains the shared shell.
- Frontend dashboard Playwright specs passed in the full E2E run, including all twelve screenshot captures. Existing employee calendar tests also passed. The full E2E run did not complete: the isolated API fixture seeder exited because it did not receive its required browser-test password; downstream API E2E cases then failed or timed out. An unrelated existing auth-shell navigation assertion also failed. Therefore the full frontend suite is not verified green.
- Focused backend Head Doctor roster and published-shift authorization tests completed with 2 tests and 19 assertions, both reported as warnings by the test runner and with no failures. The full isolated backend suite failed (21 failed, 155 warnings, 6 passed); failures include the test schema missing the existing `employees.removed_at` column. This prevents claiming a green backend suite and needs environment/schema investigation before a clean full-suite result.
- Final frontend checks ran inside the isolated E2E container using the existing frontend dependency installation: lint passed with 0 warnings and 0 errors; typecheck passed; production build passed and bundled the two approved illustration assets.
- Repository pre-work `git fetch --all --prune && git pull --ff-only` was attempted but blocked because the linked worktree Git metadata is read-only in this environment. No merge, rebase or push was performed.
- Remaining deferred integrations: DS-012 monthly report API and workflow; all report aggregation/status/review actions; unanswered Q-014 attendance reconciliation and eligibility rules. These remain unrepresented in the Head Doctor UI.

## Knowledge used

| Entry | Application | Call |
|---|---|---|
| D-024, D-033, D-045, D-047 | Fixed roles, leadership directory access, role-specific dashboards, shell reuse and visual identity. | Confirmed 2026-12-24 |
| C-021 | Head Doctor published-roster reads; Head Nurse-only mutation and revision access. | Confirmed 2026-12-24; code/test alignment is in scope |
| D-083 | Monthly report review lifecycle is approved but not implemented. | Confirmed 2026-12-24 |
| Q-014 | Report eligibility and reconciliation details remain unresolved. | Remains open; acknowledged 2026-12-24 |
| Q-019 | Do not infer permissions beyond approved entries. | Remains open; acknowledged 2026-12-24 |

