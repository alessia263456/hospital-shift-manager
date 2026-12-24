# Employee and Head Nurse dashboard implementation plan

**Status:** Approved by the project owner on 2026-12-24; implementation not started.  
**Worktree:** `/home/elena/Work/worktrees/employee-home-current`  
**Branch:** `employee-home`  
**Baseline:** local `main` at `102e7ae646b5758dbcc2a6a8dbf89ea315109476`  
**Screens:** DS-003 Employee dashboard; DS-004 Head Nurse dashboard

## Scope and assessment

Implement the two approved dashboards in the existing application shell. Keep the approved layouts, card arrangement, proportions, hierarchy, colors and illustrations. Use the exact five DS-003 papercraft hero assets for morning, afternoon, night, day-off and leave states. Do not retain mock-only theme or hero-state controls, and do not use demonstration values in production.

### Available data and functionality

- `GET /api/shifts` and `GET /api/rosters` provide current roster, personal assignments, colleagues, personal marks and department staffing data for the current supported roles. `EmployeeCalendar`, `RosterPlanning` and `ShiftMarketplace` are the nearest existing UI examples.
- Existing marketplace APIs provide available offers and marketplace requests. Use returned values for the marketplace summary and, where available, request activity. Do not represent this subset as a general activity feed.
- The separate branch `feat/presence-backend` at `09a46b06b1fff6f3d77639762f14c84b4aeb8409` implements shared-code attendance APIs. It supports signed-in employee clock-in/out against that employee’s own published assignment and exposes monthly attendance rows/statuses to employees and the Head Nurse. Clock endpoints accept an assignment ID and user-entered code; the active code is Admin-only and must never be fetched by either dashboard.
- The attendance API supports Head Nurse review, correction and reported absence. It returns explicit statuses, including `requires_verification`; future or in-progress shifts are not missing attendance.

### Deferred integrations

- The detailed DS-011 attendance review interface is not implemented. DS-004 may show the real count of records whose API status is `requires_verification`, but must say that detailed review is unavailable and must not link to an empty or nonexistent page.
- Emergency replacement chains are not implemented. Marketplace chain exchanges do not represent that workflow. Keep the approved DS-004 replacement card footprint with clear unavailable copy and no fabricated person, shift or countdown.

### Out of scope

- Employee leave balance: there is no approved data source or implementation to connect.
- A general recent activity feed: no such feed exists. The DS-003 activity card may display real marketplace request activity returned by existing APIs, with its scope named accurately. Do not create or imply roster-change activity.
- New attendance backend services, routes, models, code-management UI or code rotation logic.

## Attendance backend coordination

Before implementation begins, coordinate with the owner of `feat/presence-backend` and confirm the exact commit and integration target for its API. The attendance backend is outside the `employee-home` baseline and must be made available to the dashboard integration/E2E test base before real-API verification. Reuse its documented routes and response fields; do not duplicate or reimplement its backend behavior. Do not claim real-API attendance verification until the dashboard and this backend run together in the isolated test environment.

Both `employee` and `head_nurse` users must be able to clock in and clock out for their own published assignments through the shared numeric-code interaction. DS-003 uses the approved attendance dialog. DS-004 exposes the Head Nurse’s own applicable check-in/check-out action within the existing attendance summary card, without adding a card or changing the approved bento arrangement. Keep the department verification count distinct from the Head Nurse’s personal clock state. If there is no actionable personal assignment, show the truthful inactive/empty state.

## Implementation sequence

1. Re-read `docs/design/mocks/DS-003.html`, `DS-004.html`, `docs/design/DESIGN.md`, the DS-003/DS-004 registry entries, and the relevant approved decisions and API documentation in the selected integration base.
2. Coordinate and verify the attendance backend dependency as described above. Confirm the authenticated Head Nurse-to-employee association and published-assignment behavior from the existing API; do not add a replacement endpoint.
3. Add separate Employee and Head Nurse dashboard components and dashboard-specific styles. Wire each role’s home page from the existing authenticated shell. Reuse existing calendar, roster and marketplace data sources and navigation destinations.
4. Connect Employee shift/week/colleague and marketplace values to real responses; connect employee clock-in/out actions to the attendance API. Connect Head Nurse roster status, coverage and pending marketplace approvals; derive attendance verification count and own clock-in/out state from the attendance API.
5. Preserve every approved DS-003/DS-004 illustration, card position, bento relation, proportion, hierarchy and color treatment. Use `DESIGN.md` tokens and existing shell/shared components. Add no decorative elements or mock-only production controls.
6. Handle loading, empty and error states consistently in Romanian. Keep unavailable cards in their approved positions and make their status text explicit. Protect against stale responses and do not convert failed reads into zero counts.
7. Update only DS-003/DS-004 registry entries and this plan’s implementation evidence. Record the DS-011 and emergency-replacement deferrals. Do not change decisions or contracts.

## Files

| Action | Path | What |
|---|---|---|
| Add | `frontend/src/EmployeeDashboard.tsx` | DS-003 live shift, week, colleagues, marketplace summary/activity and attendance controls. |
| Add | `frontend/src/HeadNurseDashboard.tsx` | DS-004 live roster/coverage/approvals, department attendance verification count and personal clock controls. |
| Add | `frontend/src/employee-dashboard.css` | DS-003-only responsive styles using existing tokens. |
| Add | `frontend/src/head-nurse-dashboard.css` | DS-004-only responsive styles using existing tokens. |
| Change | `frontend/src/App.tsx` | Small role-specific dashboard and existing destination wiring. This is the only planned source file shared with Plan B. |
| Add | `frontend/tests/employee-dashboard.spec.ts` | Employee role, data, attendance, navigation and visual states. |
| Add | `frontend/tests/head-nurse-dashboard.spec.ts` | Head Nurse role, roster/marketplace/attendance data, own attendance actions and truthful deferred state. |
| Change | `docs/design/registry.yaml` | Update DS-003 and DS-004 entries only; include implementation files, screenshot evidence and deferred integrations. |
| Change | `docs/agents/plans/employee-head-nurse-home.md` | Record implementation and verification evidence after implementation. |
| Add | `docs/design/screens/implementation/DS-003.*`, `DS-004.*` | Reviewed desktop, mobile and intermediate screenshots in light and dark themes. |

No backend source or attendance contract changes are planned. If coordination reveals that the separate backend branch does not match the reviewed API contract, stop and report the discrepancy rather than duplicating or silently changing backend behavior.

## Verification and acceptance

- Run the repository’s isolated frontend E2E command. Run the isolated backend test command only if backend files change under an explicitly approved follow-up.
- Verify role-based dashboard selection, navigation, loading/error/empty states, and that no demonstration values or mock preview controls reach production.
- Against the combined attendance backend, verify Employee and Head Nurse clock-in and clock-out for their own published assignments, invalid/expired code feedback, duplicate/out-of-order responses, and the Head Nurse verification count. Confirm neither role can retrieve the Admin-only code.
- Verify roster and marketplace data from the real API. Ensure a failed read never appears as a real zero.
- Capture and inspect both dashboards at 390px, 768px and 1440px in light and dark themes against the approved HTML mocks. Visual fidelity is an acceptance criterion: correct any screenshot discrepancy in illustration identity/crop, layout, card placement, proportion, hierarchy, spacing or color before marking either screen implemented.
- Update the DS-003/DS-004 registry entries and implementation evidence only after screenshots have been visually reviewed.

## Sequencing and isolation

Build in this worktree only. Keep styles and tests dashboard-specific. `frontend/src/App.tsx` is a narrow shared integration point with Plan B; avoid other shared source changes. The registry changes are limited to DS-003/DS-004. Do not switch, modify, merge, rebase or push Plan B’s worktree/branch. Coordinate the attendance backend dependency without changing its worktree.

## Out of scope summary

Leave balance and a general activity feed are out of scope. Detailed attendance review and emergency replacement management remain deferred. Marketplace request activity may be displayed as a specifically labeled existing activity source.

## Knowledge used

| Entry | Application | Call |
|---|---|---|
| D-078 | DS-003 scope and exact five hero variants; implementation follows this separately approved plan. | Confirmed 2026-12-24 |
| D-024, D-045, D-047 | Fixed roles, distinct responsive dashboards, shell reuse and visual identity. | Confirmed 2026-12-24 |
| D-042, D-043, D-099, D-081 | Shared numeric code, Admin-only code access/rotation, attendance status and correction semantics. | Confirmed 2026-12-24 |
| D-025, D-028, D-029 | Head Nurse duties; emergency replacement remains distinct from marketplace exchanges. | Confirmed 2026-12-24 |
| Q-014, Q-019 | No inferred payroll rule or additional role permission. | Remain open; acknowledged 2026-12-24 |
| C-025 and attendance API documentation on `feat/presence-backend` | Existing marketplace/attendance response and action boundaries. | Confirmed 2026-12-24; no contract change |

