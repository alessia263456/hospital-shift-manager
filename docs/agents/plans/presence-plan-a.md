# Plan A — Prezență și codul zilnic Admin

- **Status:** Approved by both workstream owners on 2026-12-26; implementation started on 2026-12-26.
- **Branch/worktree:** `plan/presence-pontaj` · `/home/elena/Work/worktrees/presence-pontaj`
- **Base:** local `main` at `ecae95927c58fea0c8e9bca7cdc94ddf1ec3c413` (2026-12-26)
- **Sequential successor:** [Plan B — Pontaj](pontaj-plan-b.md) starts only after Plan A verification and C-028 provider integration.

## Size

**L** — The Admin card is small, but the complete plan includes shared monthly attendance calculations, audited manual record creation, classified absence consumption, the Head Nurse review UI and real-API verification.

## Approach

Keep the existing clock-in/out endpoints and Admin-only code API. C-028 is accepted and frozen; the Admin card can proceed independently of provider implementation. Build the card and shared monthly calculation/DS-011 consumer in separate increments. Absence-dependent real-API integration waits for provider implementation to be available. Plan A does not add report persistence or report-dependent mutation locks; those belong to Plan B.

## Integration contract and gates

The accepted **C-028** in `docs/agents/CONTRACTS.md` is the authoritative integration boundary. The absence-search worktree is the sole writer for classified date-range absences, affected assignments, Planificare availability effects and replacement history. This worktree consumes those reads and does not add absence tables, a second date-range writer, search/replacement logic or provider-owned mutations. C-028 defines exact routes, payloads, preview/version checks, partial edits/cancellations, role scopes, legacy `Ab.` adaptation and source locks.

**Ownership and integration:** The provider owner implements absence writes, assignment/replacement history and availability effects. This worktree owns attendance reads/calculations, manual attendance corrections and verification, the Admin card, DS-011, and later Pontaj. Coordinate any shared route/contract/document changes; never independently edit provider-owned services. The Admin code work is unblocked by C-028 agreement and does not wait for provider code. C-028-dependent DS-011 API integration and real-API verification use the provider implementation once integrated; independent calculator/UI work may proceed against the frozen contract and isolated fixtures.

## Incremental steps and acceptance criteria

### A1 — C-028 agreement (complete; coordination only)

- Both workstream owners accepted the exact routes, payloads, group/day identity and versions, search-protected edit/cancel behavior, legacy route adaptation, role scopes and report-lock semantics recorded in C-028 on 2026-12-26.
- No absence model or provider route is duplicated in this worktree. Consumer code uses the frozen C-028 shapes.

**Acceptance:** Complete. Both workstreams use one absence writer and the same documented, versioned contract. Implementation remains governed by the sequence and prerequisites below.

### A2 — Admin daily attendance-code card

- Extend DS-005 below existing cards without a new navigation entry.
- Read the current six-digit code and `rotates_at` with existing Admin-only `GET /api/attendance/code`; use existing `PUT /api/attendance/code` for manual replacement after explicit confirmation.
- Add copy action and accessible copy feedback. Refresh at expiration and when a suspended tab becomes visible after the boundary. Keep code in Admin-only component state; do not log it or expose it to other roles.
- Update the DS-005 mock/registry to record the approved card and cover loading/error, copy success/failure, replacement confirm/cancel, expiration refresh, keyboard/touch and both themes.

**Acceptance:** Admin can view, copy and manually replace the active code. Cancel does not change it. Other roles still receive 403 and never fetch/display it. Rotation refreshes the UI. No new route, role or code exposure is added.

### A3 — Shared monthly attendance calculation and DS-011

- Extend attendance monthly reads with provider-owned CO/CM/E/Ab ranges and effective assignments/replacements. Preserve Employee own-only and Head Nurse department scopes.
- Add one shared monthly service for assignment-date daily cells and planned/worked totals, leave categories, missing/incomplete/estimated/verified states and roster-based premium eligibility. Keep all shift hours on their start date (D-105). Use the effective published roster and existing D-012 rule (D-106), never actual punch times, for premium eligibility.
- Report each CO and CM leave date as 8 leave hours separately from work; only CO affects the D-012 leave threshold. Keep E and Ab visible as classifications/counts; do not invent an hour conversion for them. Do not mix leave hours into worked totals.
- Implement DS-011 as a Head Nurse-only, desktop-first responsive review: month selection, employee search, verification filters, compact employee summaries, chronological records, error/empty/loading states, correction history, elapsed-time preview, and classified absence/replacement context. Preserve the mock’s no-31-day-grid layout.
- Let the Head Nurse manually enter and verify missing timestamps even if both punches are absent. Require an ended shift, valid timestamp order and explicit verification. Preserve before/after values, actor, time and version in append-only audit history. Alternatively, a classified absence resolves the assignment; never infer worked time when both punches are absent.
- Preserve existing Employee and Head Nurse dashboard clock-in/out actions unchanged.

**Acceptance:** Every ended assignment is represented and resolvable as attendance or classified absence. A both-punches-missing record creates no inferred work. Manual completion and verification are auditable. Cross-month absence dates are present in each affected month. Planned/worked totals remain separate from CO/CM leave hours. Employee and other roles cannot read or mutate the Head Nurse department review.

### A4 — Independent verification and documentation

- Backend PHPUnit covers existing clock regressions, code permissions/rotation, month reads, manual no-punch entry, verification, correction history and provider contract examples.
- Frontend tests cover the Admin card independently and Head Nurse DS-011 against isolated real APIs, including unauthorized roles and provider absence/replacement fixtures.
- Update `docs/API.md`, `docs/DATABASE.md`, C-028, FUN-16 evidence, design registry and daily plan to match the delivered Plan A behavior. Mark DS-005/DS-011 `implemented` only after both themes/sizes are captured and compared. Leave Q-013 open for hospital confirmation; Q-014 remains open for external real-month reconciliation.
- Do not add attendance locks based on Pontaj state in Plan A; no Pontaj report exists yet. All report-dependent locks belong to Plan B.

**Acceptance:** Existing clock paths pass focused backend/browser tests; Admin and Head Nurse role boundaries pass real-API checks; screenshots cover 390px, 768px and 1440px in light/dark; docs and requirements state only verified results; ledger lint passes.

## Files

| Action | Path | Purpose |
|---|---|---|
| Update | `frontend/src/AdminDashboard.tsx`, `frontend/src/admin-dashboard.css` | Daily code card; independent of provider implementation. |
| Update | `frontend/src/App.tsx`, `frontend/src/types.ts` | DS-011 route/view and agreed attendance/absence types; no new nav item for Admin. |
| Update | `backend/app/Http/Controllers/AttendanceController.php` | Monthly read and manual attendance creation/correction surface; consume accepted C-028. |
| Update | `backend/app/Services/AttendanceService.php` | Audited manual attendance entry/verification; preserve clock/code behavior. |
| Add | `backend/app/Services/MonthlyAttendanceSummaryService.php` | Shared per-month attendance, work-hour and category calculations for DS-011 and later Plan B. |
| Add/update | `backend/app/Services/ShiftPremiumCalculator.php`, `backend/app/Services/RosterLifecycleService.php` | Reuse/extract current D-012 premium calculation for current published assignments. |
| Update | `backend/routes/api.php`, `docs/API.md`, `docs/agents/CONTRACTS.md` | Attendance response/manual-entry endpoints and finalized C-028 consumer contract. |
| Update | `backend/tests/Feature/AttendanceTest.php`, `DatabaseSchemaTest.php` | No-punch manual record, audit, code permissions and schema regressions. |
| Add | `frontend/src/AttendanceReview.tsx`, `attendance-review.css` | DS-011 Head Nurse review, correction, verification and classified absence view. |
| Add | `frontend/tests/presence-real-api.spec.ts` | Role-scoped real API attendance and C-028 consumer checks. |
| Add/update | `frontend/tests/admin-attendance-code.spec.ts`, dashboard tests | Admin code card; preserve DS-003/004 punch tests. |
| Update | `docs/design/mocks/DS-005.html`, `DS-011.html`, `docs/design/registry.yaml` | Approved details and implementation status/evidence. |
| Update | `docs/REQUIREMENTS.md`, `docs/DATABASE.md`, `docs/DAILY-PLAN.md` | Plan A implementation evidence only. |

Absence provider models, routes, search/chain services and roster integration remain owned by the parallel worktree. If provider-owned files must be adjusted to expose the agreed C-028 contract, coordinate with that owner and incorporate the provider change before wiring the consumer.

## Tests and isolated resources

Use the Compose project name **`p47-presence-pontaj`** for every test command from this worktree. Compose will create separate `postgres-test`, `test_only` network and named volumes for this project, distinct from the absence-search session’s project. Do not use the default `p47-local` test project for this worktree. Keep this worktree’s DB-dependent test invocations sequential even inside its isolated project.

| Behaviour | Verification |
|---|---|
| Admin code GET/PUT, other-role denial, code rotation and no leakage | `AttendanceTest.php` PHPUnit; `admin-attendance-code.spec.ts` Playwright. |
| Existing Employee/Head Nurse clock flows unchanged | `AttendanceTest.php`, dashboard browser regressions and real-API attendance specs. |
| No-punch manual entry, timestamp order, explicit verification and immutable audit | PHPUnit feature/schema tests and DS-011 Playwright path. |
| C-028 inclusive date range, monthly reads, protected dates, replacement assignment and role scopes | Provider contract fixtures, `presence-real-api.spec.ts`, sequential with provider tests after provider integration. |
| Responsive/two-theme states | Light/dark screenshots at 390px, 768px and 1440px; compare each changed DS screen against the approved mock. |

Commands after implementation:

```bash
docker compose -p p47-presence-pontaj run --build --rm backend-test composer run test
E2E_HEAD_NURSE_PASSWORD="$(openssl rand -base64 32)" docker compose -p p47-presence-pontaj run --build --rm frontend-e2e
```

No PHPUnit, migration-cycle or browser command runs in the development `backend` service. The implementation and verification progress is recorded below.

## Design and knowledge

- **DS-005:** Approved existing Admin dashboard; compact card below current cards, no navigation item.
- **DS-011:** Approved design direction from the owner; desktop-first employee summaries and chronological records, no 31-day grid, audit-preserving correction.
- Use existing Powder Blue & Deep Blue tokens, application shell and themes. No horizontal page overflow on compact screens; all action targets remain touch-usable.
- Confirm unchanged: D-004, D-012, D-028, D-042/D-043, D-064, D-067/D-069, D-081, D-099, D-100; C-026 and C-021 where consumed. D-104–D-108 apply to Plan A. Q-013 remains open but does not block the approved prototype. Q-014 remains open for real-month reconciliation.
- **C-028:** approved and frozen on 2026-12-26. Consumer implementation uses this contract; provider-owned writes and services remain in the absence-search workstream.
- `PATTERN-013`/`PATTERN-014` remain candidates and are not build authority; use approved D-064 and current code behavior.

## Sequencing, risks and out of scope

Plan A is approved. A1 is complete. A2 (Admin card) and provider-independent parts of A3 may proceed on disjoint files. C-028-dependent reads, fixtures and real-API verification require the provider implementation to be available and integrated; coordinate shared API/contract documentation and never duplicate provider-owned files. Complete A4 before Plan B starts. Plan A does not implement Pontaj persistence, submission, approval, report locks, PDF export, salary/overtime calculation or changes to solver scheduling limits. Do not merge or push.

## Gate

Approved 2026-12-26. C-028 is accepted by both workstreams. This approval records the implementation plan but does not itself start implementation; a separate `/build` instruction is required. Once started, A2 may proceed without waiting for provider code, while absence-consuming work observes the integration prerequisites above. This does not authorize merge or push.

## Implementation progress — 2026-12-26

- **A1:** Complete. C-028 remains approved and unchanged.
- **A2:** Implemented in `AdminDashboard.tsx`: Admin-only daily code read, copy success/failure feedback, explicit two-step replacement, cancel, rotation-boundary refresh and visible-tab refresh. The DS-005 mock and registry were updated. Light/dark screenshots at 390px, 768px and 1440px are under `docs/design/screens/implementation/DS-005.*.png` and were visually reviewed.
- **Provider-independent A3 backend:** Added `POST /api/attendance/manual` for a Head Nurse to enter and verify timestamps after an ended published shift when no attendance row exists. It uses existing attendance tables and appends the initial before/after record to correction history; it creates no absence model. The two focused PHPUnit cases passed with 21 assertions.
- **A3:** Provider-independent DS-011 implementation is in place: Head Nurse monthly summary, employee search, review filter, chronological shift rows, planned/worked totals, incomplete/estimated states, correction preview/history, audited correction and verified manual entry. CO/CM amounts, classified absence-only dates, effective replacement context and D-012 eligibility remain explicitly unavailable until C-028 reads arrive. The UI shows placeholders instead of inferring those values. DS-011 remains `approved` in the design registry pending provider integration and complete acceptance.
- **Still outstanding:** C-028 `GET /api/absences` and classified attendance fields; provider-backed effective replacement assignment/history reads; CO/CM/E/Ab. month aggregation, off-shift leave dates and D-012 premium calculation; real-API provider contract verification. The absence-search worktree remains at its planning commit with no provider implementation available to integrate. Q-014 remains open for external hospital-timesheet reconciliation. Plan B has not started.
- **Verification note:** Combined Admin code, Admin dashboard and DS-011 Playwright specs passed 12 cases; the earlier broader Admin/dashboard selection passed 15 cases with 1 production-only case skipped. DS-011's three focused monthly-review, mobile and screenshot cases passed. The full backend suite passed 200 tests / 1,929 assertions in the isolated Compose project. Frontend typecheck and production build passed; lint completed with 3 warnings in existing `HeadNurseDashboard.tsx`, `EmployeeDashboard.tsx` and `StaffDirectory.tsx` code. The full 109-case Playwright command did not finish: an existing dashboard real-API case failed at 30 seconds, then the roster-input real-API case stalled for three minutes before interruption. A later broad grep also matched an unrelated marketplace-real test that timed out; the dedicated DS-011 spec passed. `git diff --check` and ledger lint pass.
