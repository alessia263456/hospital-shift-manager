# Plan B — Pontaj lunar

- **Status:** Approved and implemented in this worktree on 2026-12-26. Automated verification is recorded below. Cross-worktree C-028 guard integration and owner manual acceptance on local `main` remain pending. Q-014 and accountant-format acceptance remain open.
- **Branch/worktree:** `plan/presence-pontaj` · `/home/elena/Work/worktrees/presence-pontaj`
- **Base:** local `main` at `ecae95927c58fea0c8e9bca7cdc94ddf1ec3c413` (2026-12-26); implementation follows completed Plan A in this same worktree.
- **Predecessor:** [Plan A — Prezență și codul zilnic Admin](presence-plan-a.md). Plan B starts only after Plan A, C-028 provider integration and Plan A verification are complete.

## Size

**L** — Adds versioned report persistence, shared-source snapshots, concurrent mutation guards, role-specific review actions, PDF output and full integrated lifecycle verification.

## Approach

Reuse Plan A’s monthly attendance calculation and the agreed C-028 absence/effective-assignment contract. Snapshot the effective roster, attendance, classified absences, assignment/replacement identities and shared D-012 premium result on submission. Enforce source locks at the mutation service boundaries as well as a transactional version check at Head Doctor approval so the API cannot approve an outdated snapshot. Build DS-012 over the persisted report lifecycle and use a print stylesheet for the single continuous landscape PDF without adding a PDF dependency unless implementation proves that browser PDF output cannot meet the approved requirements.

## Approved behavior

- D-104–D-111 and D-021/D-022/D-012/D-082/D-083 govern report content, month/date attribution, premium, submission eligibility, workflow, versions, mutation locks and export.
- Pontaj can be previewed during a month; only submit after month-end and after all relevant shifts end. Missing/incomplete attendance and unverified estimates block submission. Verified estimates, resolved classified absences and planned/worked differences do not.
- CO and CM are separate from worked hours and each leave date is reported as 8 leave hours. E and Ab remain separately identified. Planned and actual shift hours are assigned to the shift start date, including across month boundaries. Premium comes from the effective published roster, including approved assignment changes, never from punch time.
- Head Nurse submits, corrects returned attendance through DS-011 and exports. Head Doctor approves/returns with required reason and may export. Both roles can read/export; no other role can access reports.
- Each submission is immutable; each resubmission creates a new version. Approved reports are final and do not reopen. While submitted, lock attendance corrections and any classified-absence or relevant roster mutation that would alter report sources. After return, Head Nurse may correct and resubmit. An approved report blocks source changes that would affect it. If source-version drift is detected before approval, reject approval and keep the report submitted until Head Doctor returns it with a reason.

## Dependencies and lock ownership

- Plan A must have completed the shared summary calculator, DS-011 manual correction/verification and C-028 consumer integration. Report calculations do not duplicate that logic.
- The absence-search provider owns absence recording and roster integration. Plan B adds report guards to the integrated provider-owned mutation service boundaries; it does not add a competing absence writer or duplicate search/chain behavior. Make those code changes only after the provider branch’s work is integrated into this worktree and with its owner’s agreed contract.
- Guard every mutation path that can change report inputs for a submitted or approved month: attendance correction/manual entry/verification; classified absence create/edit/void/range changes; published roster assignment, revision/republication and approved replacement changes. Put checks inside the same transaction/row-lock boundary as the mutation, and validate the report state again before write. A returned report permits Head Nurse attendance correction and the agreed absence/roster changes needed to resolve it. A submitted report locks those sources until Head Doctor returns it. Approval locks those sources permanently.
- Snapshot all source identities and versions on submit. Before approval, compare the effective published roster/assignment versions, absence versions and attendance versions to the immutable report snapshot under a transaction. If any drift exists, do not approve or alter the submitted snapshot; leave it submitted and require a Head Doctor return reason before correction/resubmission.
- Add tests for each mutation path and authorization. A frontend-only disable state is not sufficient protection.

## Incremental steps and acceptance criteria

### B1 — Report persistence and shared calculations

- Add report, version/snapshot and summary-line persistence. Store version, lifecycle status, actor/timestamps, return reason and enough normalized/source data to render each historical version unchanged.
- Snapshot effective roster revision and assignments, relevant C-028 absence IDs/categories/ranges/source versions/replacement history, attendance IDs/versions/statuses, calculated totals and premium results.
- Reuse Plan A’s month calculation for planned/worked/difference totals, per-day data, CO/CM leave hours, E/Ab classification, estimated markers and missing-resolution state. Reuse effective roster premium eligibility; do not calculate salary/overtime.
- Serialize concurrent report creation/submission by month and version; preserve every prior submission/resubmission snapshot.

**Acceptance:** Report snapshots reproduce the exact inputs and totals shown at submission. Later attendance, absence or roster changes never rewrite existing versions. One current workflow per month and monotonically increasing resubmission versions are enforced under concurrency.

### B2 — Submission validation, approval lifecycle and source locks

- Implement preview in all report states allowed by D-083. Permit submission only after local month-end and once each relevant shift has ended.
- Block submission if any relevant assignment is missing attendance, incomplete attendance, or has an unverified estimated punch. Accept verified estimates, resolved classified absences and nonzero hour differences.
- Implement prepare → submit → Head Doctor approve or return with required reason → Head Nurse correction after return → resubmit as a new version → review again. Approval completes the lifecycle with no reopening.
- Lock relevant source mutations while submitted and after approved as specified above. Check report state and month/source ownership within each mutation transaction in Attendance, absence provider and roster/replacement paths.
- Before Head Doctor approval, compare captured source versions/fingerprint to current data transactionally. Unexpected drift rejects approval and leaves the report submitted; only explicit Head Doctor return with reason re-enables correction.
- Ensure approved-report checks include classified absence and effective roster changes as well as attendance corrections. Prevent profile/assignment replacement actions from silently changing the report’s employee or shift identity.

**Acceptance:** Unit/feature tests prove all submission blockers and allowed cases; unauthenticated/Employee/Admin and wrong leadership role operations are denied; concurrent correction/submit/approve/absence/roster mutations cannot bypass locks; return reasons reach Head Nurse; stale reports cannot approve; approved snapshots and sources cannot be modified.

### B3 — DS-012 and PDF export

- Build the shared Head Nurse and Head Doctor report view from DS-012, replacing “Flux propus” with actual status, version and permitted actions.
- Show month selection and daily rows with CO/CM/E/Ab classifications; summaries include planned/worked hours, difference, leave and absence totals, relevant morning/afternoon/night counts and premium eligibility. Keep 12-hour shifts as 12 hours; do not call the planning 8+4 representation overtime.
- Head Nurse actions follow status: preview, submit, export and resubmit after return. Head Doctor sees submitted/resubmitted reports, can approve or return with required reason, and can export. Both leadership roles export; all other roles are denied.
- Render one continuous landscape PDF table: employee information on the left, calendar days in the middle, monthly totals on the right. Include department, month, report status/version and preparation/approval details. Repeat table headers on each page. Clearly identify draft, submitted, returned and resubmitted exports as unapproved. No salary or compensation data.
- Use a responsive UI with no compact-screen page overflow; employee summaries/cards may replace the wide day table on mobile while PDF stays continuous landscape. Cover both themes.

**Acceptance:** Both roles see the same version/status and correct action set; export contains all approved data and metadata; pre-approval exports are labeled; table repeats headings in a saved PDF; no report surface treats differences as automatic payable overtime or deductions.

### B4 — Full integrated verification and documentation

- Test the full workflow against the real isolated API: employee punch or missing record → Head Nurse correction/verification or classified absence → resolved report preview → submit → Head Doctor return with reason → Head Nurse correction/resubmit → Head Doctor approve → verify all source locks.
- Test absences crossing month boundaries and approved replacements as normal assignments; test shift-start date attribution, effective-roster premium, export authorization, source staleness and mutation locks.
- Update API/database/contracts, requirements, design registry and daily plan only with verified results. Keep Q-014 open for real-month hospital reconciliation and do not claim a match without evidence.
- Capture and inspect light/dark screenshots of DS-012 at 390px, 768px and 1440px. Save and inspect landscape PDFs for content, repeated headers and unapproved labels.

**Acceptance:** All focused backend, real-API and end-to-end checks pass in this worktree’s isolated Compose project; full lifecycle is proven; manual PDF inspection and responsive light/dark comparisons are recorded; no docs overstate verification; ledger lint passes.

## Files

| Action | Path | Purpose |
|---|---|---|
| Add | `backend/app/Models/PayrollReport.php`, `PayrollReportLine.php`, report-version/snapshot model | Immutable report history and summary. |
| Add | `backend/database/migrations/` report schema migration | Report/version/source snapshot constraints and indexes. |
| Add | `backend/app/Services/PayrollReportService.php` | Preview, submit, return, resubmit, approve, source fingerprint and snapshot lifecycle. |
| Add | `backend/app/Http/Controllers/PayrollReportController.php` and requests/resources | Role-checked report routes and payloads. |
| Update | `backend/app/Services/AttendanceService.php` | Submitted/approved source mutation guard. |
| Update | `backend/app/Services/ClassifiedAbsenceService.php` | Invoke the consumer-owned report-state guard from provider absence write transactions; no second writer. |
| Update | `backend/app/Services/RosterLifecycleService.php` and relevant approved replacement mutation services | Guard report-relevant roster/replacement mutations. |
| Update | `backend/routes/api.php`, `docs/API.md`, `docs/agents/CONTRACTS.md` | Pontaj lifecycle/export API and final C-028 consumption details. |
| Add | `backend/tests/Feature/PayrollReportTest.php` | Calculation, lifecycle, concurrency, mutation-lock and role matrix. |
| Update | `backend/tests/Feature/AttendanceTest.php`, `DatabaseSchemaTest.php` | Attendance lock and report snapshot constraints. |
| Add | `frontend/src/MonthlyPayrollReport.tsx`, `monthly-payroll-report.css` | Shared role-aware DS-012 report surface and print styling. |
| Update | `frontend/src/App.tsx`, `frontend/src/types.ts` | Wire DS-012 and typed report contract; preserve role navigation. |
| Add | `frontend/tests/payroll-real-api.spec.ts` | Real-API Head Nurse preview, export action and responsive theme captures. |
| Update | `docs/design/mocks/DS-012.html`, `docs/design/registry.yaml` | Actual workflow status/actions and verified implementation evidence. |
| Update | `docs/REQUIREMENTS.md`, `docs/DATABASE.md`, `docs/DAILY-PLAN.md` | Verified Pontaj functionality and requirement evidence. |

See the [absence-search handoff](presence-pontaj-absence-search-handoff.md) for the exact shared guard files, source-state behavior, commit sequence and remaining C-028 integration tests. No files in the absence-search worktree were edited.

## Implementation progress — 2026-12-26

- **B1/B2:** Added immutable monthly report versions and append-only return/approval events. Snapshot data includes employee identities, effective published assignments, attendance, classified absences, planning inputs, monthly totals and premium eligibility. Submit/resubmit, reasoned return, final approval, source-fingerprint checks and transaction-scoped month locks are implemented. Report input mutation guards cover attendance, provider-owned classified absences, roster inputs, roster lifecycle writes and approved marketplace assignments.
- **B3:** Added the shared Head Nurse/Head Doctor DS-012 screen, responsive employee summaries and browser print/PDF styling. The print output uses a continuous landscape table with repeated headings, report state/version and an unapproved label before approval. No PDF dependency or compensation fields were added.
- **Calculation boundary:** Plan A's monthly calculator is TypeScript-only. Immutable report snapshots are produced inside the Laravel transaction from locked database sources, following the same approved monthly rules. A feature assertion keeps the unverified-estimate difference behavior aligned with DS-011; complete month and hospital reconciliation remain Q-014.
- **B4 verification:** The full isolated backend suite passed **214 tests / 2,019 assertions** with a disposable test-only `APP_KEY`. The first run exposed a missing `APP_KEY` in the test environment (213 passed, 1 existing account test failed); rerunning with the disposable key passed. After the final summary alignment, `PayrollReportTest.php` passed **8 tests / 40 assertions**. The isolated migration-cycle passed after updating its rollback depth from six to eight migrations so it still recreates the legacy reference-data fixture. The DS-012 real-API Chromium test passed **1/1**. Light/dark screenshots at 390px, 768px and 1440px were captured and visually inspected. A saved landscape PDF was inspected: it is two pages, all 18 seeded employee rows are present in print preview, and the unapproved label is at the top; CSS sets the table head to repeat across pages. Typecheck and production build pass; Vite reports a large-chunk advisory. `git diff --check` and ledger lint pass.
- **Dependencies:** The provider mutation guards are present on this consumer branch but are not yet integrated into the separate absence-search branch. C-028 remains approved and frozen; joint guard tests and source-state matrix verification are pending there. Q-014 stays open; no real payroll benchmark was available. Owner manual acceptance will happen on local `main` after both workstreams are integrated. D-104–D-111 and C-028 were not edited. The [handoff](presence-pontaj-absence-search-handoff.md) records the exact commits, files and verification gap.

## Tests and isolated resources

Use the dedicated Compose project **`p47-presence-pontaj`** for all backend and browser tests in this worktree. Its `postgres-test`, internal network and named volumes are project-scoped and separate from the parallel absence-search session. Do not run these commands under `p47-local`. Run the database-dependent commands serially inside this project.

| Behaviour | Verification |
|---|---|
| Report summaries and calculation parity | `PayrollReportTest.php` covers estimate/difference behavior and report blockers. Shift/month edges, leave aggregation and premium-threshold parity remain in joint verification. |
| Month-end and attendance eligibility gate | PHPUnit plus real-API report preview/submit tests. |
| Submit/correction/absence locks, return unlock, approval finality | `PayrollReportTest.php` covers attendance correction locks after approval and classified-absence create locks while submitted. Roster, replacement, legacy-absence and classified edit/cancel guard cases remain for joint C-028 verification. |
| Snapshot versioning and stale-data rejection | `PayrollReportTest.php` verifies immutable versions and stale-source rejection; Head Doctor stale-state UI has not yet been exercised in a real-API browser test. |
| Head Nurse/Head Doctor access and all other role denial | `PayrollReportTest.php` role matrix. The real-API browser test signs in as Head Nurse and verifies preview/export; Head Doctor browser actions remain unverified. |
| Return reason and versioned resubmission | `PayrollReportTest.php` verifies return, correction, resubmission and approval through HTTP feature requests. A browser-driven lifecycle test remains pending. |
| Landscape export, columns, page headers and pre-approval labeling | Export tests plus saved-PDF manual inspection. |
| Attendance correction-to-approved-report lifecycle | `PayrollReportTest.php` exercises report submit, Head Doctor return, Head Nurse verification, new immutable resubmission, approval and final attendance lock through the isolated API. Browser-driven lifecycle and joint absence/replacement scenarios remain pending. |
| Responsive/two-theme DS-012 | Playwright state tests and screenshots at 390px, 768px and 1440px in light/dark. |

Commands after Plan A and Plan B implementation:

```bash
docker compose -p p47-presence-pontaj run --build --rm backend-test composer run test
E2E_HEAD_NURSE_PASSWORD="$(openssl rand -base64 32)" docker compose -p p47-presence-pontaj run --build --rm frontend-e2e
```

The unique Compose project name gives separate test containers, volume and internal network from other worktrees; the E2E API clears config and verifies the disposable database before migration reset. PHPUnit, focused tests, migration-cycle and the DS-012 real-API browser check ran sequentially. The backend test service used the already-installed lockfile-matched vendor tree read-only because the worktree did not contain vendor and package network access was unavailable. The e2e backend image was rebuilt from this worktree so the test used the new routes. The browser test covered the Head Nurse preview/export and visual layout, not the complete role-to-role workflow. Do not run PHPUnit or migration-cycle through the development backend service.

## Design and knowledge

- **DS-012:** Approved direction from the owner; actual report state/actions replace “Flux propus”. Use the approved landscape table for PDF and responsive summaries for narrow UI.
- Reuse Plan A’s shared monthly calculation and existing Powder Blue & Deep Blue tokens/shell; no new roles or navigation permissions.
- Confirm unchanged: D-004, D-012, D-013, D-021/D-022, D-064, D-067/D-069, D-081/D-082/D-083, D-100; D-104–D-111 apply. C-028 is approved; provider implementation must be integrated before report-source locking and full lifecycle verification. Q-014 remains open for external reconciliation; Q-013 is unrelated to report implementation.
- `PATTERN-013`/`PATTERN-014` remain candidates and are not build authority; use approved D-064 and current code behavior.

## Sequencing, risks and out of scope

Plan B follows Plan A in this same worktree. Before B1, Plan A’s provider contract, shared summary, DS-011 and independent verification must be accepted. Before B2, integrate the absence provider’s mutation services into this worktree so guards can be placed at actual write boundaries. Re-run provider tests, then attendance/report tests, then full browser E2E sequentially in `p47-presence-pontaj`.

Main risks are snapshot drift through a non-attendance mutation path, inconsistent source versions, report-lock races, and PDF pagination differences. Mitigate with transaction-bound guards at attendance, absence and roster mutation paths, source fingerprint checks before approval, concurrency tests and manual saved-PDF inspection. Out of scope: salary/compensation, overtime formula, approved-report reopening, duplicate absence/replacement workflows, solver scheduling-limit changes, merge, push or deployment.

## Gate

Approved 2026-12-26 as Plan A's sequential successor and implemented after Plan A verification. Report locks cover attendance, provider-owned classified-absence mutations and relevant roster/replacement mutations in this consumer worktree. This does not authorize merge or push.
