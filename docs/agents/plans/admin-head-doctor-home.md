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
3. Use current `/api/employees` data for the Admin staff count and current-contract alert. Keep the Personal action on its existing destination; make the Cont nou action open the shared DS-014 employee/account creation dialog on arrival at Conturi.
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

## Implementation and verification evidence (2026-12-26)

- Plan B implementation is committed as `03f5af4` and local `main` was integrated into this branch. The only merge conflict was `frontend/src/App.tsx`; its resolution retains local `main`'s Employee and Head Nurse dashboard routes and seven-link Head Nurse navigation, plus Admin and Head Doctor routes and the Head Doctor department calendar destination. Employee and Head Nurse dashboard components were not changed by Plan B.
- Admin reads the authorized employee directory and derives its count and missing-current-contract notice from returned records. Loading, request failure and an empty directory have explicit states; a failed request is not rendered as zero.
- The Admin dashboard's Cont nou action now opens the existing DS-014 employee/account creation dialog after navigating to Conturi. Direct Conturi navigation still opens the account page without opening a dialog. The project owner manually checked this flow and confirmed it looks good on 2026-12-26.
- Head Doctor access follows C-021: published department roster assignments and published shifts are readable; draft assignments, planning inputs, findings and personal marks are absent; shift writes and roster planning, assignment, revision, conflict and publish mutations return 403. The focused feature tests cover these boundaries.
- The backend schema issue was test-environment overlap: test projects reused a `postgres-test` network alias and a stale service. Verification used the dedicated `p47-admin-doctor` project and private internal networks. The E2E API applied the lifecycle migration containing `employees.removed_at`; its fixture seeder completed with `E2E_HEAD_NURSE_PASSWORD` supplied. An empty temporary `.env` mount prevented Laravel Dotenv warnings in backend tests.
- Focused Playwright run after integration: **54 passed** across Admin, Head Doctor, Employee, Head Nurse, auth shell, Employee Calendar and staff management. This includes the seven-link Head Nurse navigation assertion from local `main` and captures for DS-005/DS-006 at 390px, 768px and 1440px in light and dark themes. One test initially used a link role for the Head Doctor staff CTA, which is a button; the test selector was corrected and the clean rerun passed all 54 cases.
- Focused backend run: `RosterLifecycleTest.php` and `ShiftOccurrenceTest.php` **31 passed, 317 assertions, 0 warnings, 0 failures**. The published-only Head Doctor test passed with 34 assertions. The previous missing `employees.removed_at` and fixture password errors did not recur.
- Frontend checks: lint completed with 0 errors and 2 React purity warnings in the Employee and Head Nurse dashboard files imported from local `main`; typecheck passed; production build passed. Vite reported the existing 500 kB chunk-size warning (501.52 kB JS bundle). Temporary writable cache mounts were kept under `/tmp`.
- The exact approved DS-005 and DS-006 illustration files remain in use. The twelve committed implementation screenshots were visually inspected against the approved mocks; no dashboard layout, illustration, proportion, responsive or color discrepancy remains. The focused browser rerun wrote captures under `/tmp`, so the committed DS-005/DS-006 artifacts were not replaced.
- Unrelated DS-007, DS-008, DS-009, DS-013 and DS-014 screenshot changes are preserved in the descriptive Git stash `preserve unrelated dashboard screenshot captures from admin-doctor-home verification`. A later integration-test screenshot refresh is also preserved separately before completion.
- Remaining deferred integrations: DS-012 monthly report API and workflow; all report aggregation/status/review actions; unanswered Q-014 attendance reconciliation and eligibility rules. These remain unrepresented in the Head Doctor UI.

## Knowledge used

| Entry | Application | Call |
|---|---|---|
| D-024, D-033, D-045, D-047 | Fixed roles, leadership directory access, role-specific dashboards, shell reuse and visual identity. | Confirmed 2026-12-24 |
| C-021 | Head Doctor published-roster reads; Head Nurse-only mutation and revision access. | Confirmed 2026-12-24; code/test alignment is in scope |
| D-083 | Monthly report review lifecycle is approved but not implemented. | Confirmed 2026-12-24 |
| Q-014 | Report eligibility and reconciliation details remain unresolved. | Remains open; acknowledged 2026-12-24 |
| Q-019 | Do not infer permissions beyond approved entries. | Remains open; acknowledged 2026-12-24 |

