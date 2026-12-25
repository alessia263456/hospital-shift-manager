# Employee and Head Nurse dashboard implementation plan

**Status:** Dashboard implementation is integrated with the current local `main`. Dashboard regression checks pass; attendance verification and ledger identity cleanup remain blocked as documented below.
**Worktree:** `/home/elena/Work/worktrees/employee-home-current`  
**Branch:** `employee-home`  
**Baseline:** local `main` at `533e484` (integrated by merge commit `403912c`)
**Screens:** DS-003 Employee dashboard; DS-004 Head Nurse dashboard

## Scope and assessment

Implement the two approved dashboards in the existing application shell. Keep the approved layouts, card arrangement, proportions, hierarchy, colors and illustrations. Use the exact five DS-003 papercraft hero assets for morning, afternoon, night, day-off and leave states. Do not retain mock-only theme or hero-state controls, and do not use demonstration values in production.

### Available data and functionality

- `GET /api/shifts` and `GET /api/rosters` provide current roster, personal assignments, colleagues, personal marks and department staffing data for the current supported roles. `EmployeeCalendar`, `RosterPlanning` and `ShiftMarketplace` are the nearest existing UI examples.
- Existing marketplace APIs provide available offers and marketplace requests. Use returned values for the marketplace summary and, where available, request activity. Do not represent this subset as a general activity feed.
- Local `main` commit `533e484` contains the merged shared-code attendance APIs, setter fix, regression test and Head Nurse E2E fixture. The APIs support Employee and Head Nurse clock-in/out against each user’s own published assignment and expose monthly attendance rows/statuses. Clock endpoints accept an assignment ID and user-entered code; the active code is Admin-only and must never be fetched by either dashboard.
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

No backend source or attendance contract changes are part of this dashboard worktree. The separately authorized setter regression and Head Nurse fixture changes remain isolated in `presence-backend`; no attendance behavior was duplicated here.

## Verification and acceptance

- Run the repository’s isolated frontend E2E command. Backend setter and Head Nurse fixture changes are verified separately in `presence-backend` using its isolated backend test service.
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
| D-042, D-043, D-081 | Shared numeric code, Admin-only code access/rotation, attendance status and correction semantics. | Confirmed 2026-12-24 |
| D-025, D-028, D-029 | Head Nurse duties; emergency replacement remains distinct from marketplace exchanges. | Confirmed 2026-12-24 |
| Q-014, Q-019 | No inferred payroll rule or additional role permission. | Remain open; acknowledged 2026-12-24 |
| C-025 and attendance API documentation on `feat/presence-backend` | Existing marketplace/attendance response and action boundaries. | Confirmed 2026-12-24; no contract change |

## Implementation and verification evidence

- Added role-specific Employee and Head Nurse dashboards and dashboard-only styles; routed each role's home view through `App.tsx`. The Admin and Head Doctor dashboard implementations were not changed.
- The dashboard branch was integrated with local `main` at `533e484` by merge commit `403912c`, with no conflicts. The merged main already contains the corrected seven-link Head Nurse navigation assertion; no duplicate navigation change was made. No backend files were changed in this worktree.
- Dashboard accessibility names were corrected to avoid colliding with the existing Calendar and Planificare sidebar links. Six focused local Chromium cases covering Employee/Head Nurse calendar and roster entry points then passed.
- On 2026-12-25, the isolated regression selection covering auth shell, both dashboards, employee calendar, shift configuration, staff management and marketplace passed: **68 passed**. The marketplace test now waits for the Head Nurse dashboard to load and scopes its shift-read count to requests made after entering marketplace. The dashboard’s legitimate shift and roster reads are mocked in this marketplace-focused case. Marketplace behavior is still asserted before and after approval; no assertion was weakened. The focused marketplace rerun passed.
- All eight isolated real-API roster workflow specs passed (**8 passed in 2.6m**) after giving the disposable E2E services a valid ephemeral `APP_KEY` and waiting for `/up` before starting Playwright. Earlier roster timeouts were environment setup failures, not regressions against the latest `main`.
- The latest fetched local refs still have `main` at `533e484`; this branch already includes it through `403912c`. No newer corrected attendance backend commit was available to integrate. The focused isolated backend API tests for Employee and Head Nurse check-in/check-out completed with no failures (2 warning-marked tests, 12 assertions). Those tests advance Carbon by six hours before clock-out. A real API probe with the Head Nurse confirmed login and check-in (`201`) but returned `422` on clock-out soon after check-in with `Ora de ieșire trebuie să fie după ora de intrare.` Employee near-term real API clock-out remains unverified. This is not recorded as successful real API verification for both roles.
- The source path explains the discrepancy: `AttendanceService` creates timestamps in `Europe/Bucharest`, while Laravel's app timezone is UTC and Eloquent persists `timestampTz` values without retaining the original offset. This makes an immediate subsequent clock-out compare as earlier than the stored clock-in; the existing six-hour test clock jump masks that interval. The corrective backend commit is absent from fetched `main`, and this worktree has not duplicated a backend fix. Successful real API check-in and check-out for both roles remain a merge blocker. The automatic review rejection of changing a test expectation to accept the `422` remains relevant: assertions were preserved.
- `npx tsc --noEmit`, `npx tsc -p tsconfig.node.json --noEmit`, and `npm run lint` passed. The production build passed with `VITE_CACHE_DIR=/tmp/employee-home-vite-build npm run build -- --configLoader runner --outDir /tmp/employee-home-build` (Vite 8.4.1, 2,224 modules). Vite reports that `runner` is deprecated and will be removed in Vite 9.
- Both dashboards were captured and visually inspected at 390px, 768px and 1440px in light and dark themes. The updated DS-004 768px shell now hides the desktop sidebar and shows a correctly sized mobile navigation, matching the approved mock breakpoint. All 12 latest captures are in `/tmp/employee-home-captures-final`. The assigned worktree's screenshot directory and existing screenshot files are read-only; an elevated copy attempt was denied by filesystem permissions, so the final captures could not be persisted in the worktree. The existing worktree screenshots therefore predate the final DS-004 768px navigation adjustment.
- The isolated backend test service completed `composer run test` with exit status 0: **6 passed, 1,853 assertions, 189 warnings**. The focused Employee/Head Nurse attendance API run also completed without failures but reported two warnings. `python3 docs/agents/tools/ledger-lint.py` fails because merged local `main` contains two `D-099` entries. The first is shared attendance code rotation/admin access; the second is premium-aware roster generation. Their rules do not semantically conflict, but the ID collision makes ledger references ambiguous. Repo rules require approval before changing an approved entry. Proposed correction: retain the attendance entry as D-099 and move the premium-aware rule to the next free ID D-100, update its references and ledger indexes, then run ledger lint. No ledger file was changed pending that approval.
- DS-011 detailed attendance review and emergency replacement management remain deferred. Employee leave balance and general activity feed remain unavailable/out of scope. Marketplace requests are labeled as the activity source.

**Acceptance status:** The local-main integration, 68 selected dashboard regressions, eight real-API roster workflows, frontend checks/build, and visual inspection of all 12 viewport/theme combinations are complete. Focused API tests pass for both roles only with a six-hour test-clock advance; near-term API clock-out failed for the Head Nurse, and the same real API interval has not been checked for Employee. Merge readiness remains blocked until backend timestamp handling is corrected and both roles pass real API clock-in/out verification. The duplicate D-099 identity also needs the proposed approved-ledger correction. No merge into `main` or push was performed.

