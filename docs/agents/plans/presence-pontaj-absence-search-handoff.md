# Prezență/Pontaj → absence-search handoff

- **Date:** 2026-12-26
- **Purpose:** complete joint C-028 source-lock acceptance after the absence-search workstream is ready to integrate.
- **No contract change:** C-028 is approved and frozen. D-104–D-111 remain approved. Q-014 remains open.

## Worktree and commit state

The absence-search implementation baseline is `feat/stage-a-absence-search` commit `1290552` (`feat(absence): add classified absence provider and roster integration`). Its latest local commit is `d7b90fe docs(absence): record Pontaj guard handoff`; Plan A1 remains partially accepted until the consumer report-state guard is integrated and joint source-lock tests pass.

The consumer implementation chain in `plan/presence-pontaj` is:

1. `5361191 feat(absence): add classified absence provider and roster integration` — provider integration available to the consumer branch.
2. `13e95b4 feat(attendance): complete classified monthly review integration` — Plan A.
3. `62850c5 feat(pontaj): implement versioned monthly report workflow` — Plan B and the report-state guards below.

The consumer worktree's latest local commit is `f3fd56c docs(presence): record C-028 handoff and pending acceptance`.

The provider branches have distinct commit IDs and histories. Do not cherry-pick the consumer chain blindly onto the absence-search branch while its A2/B work is in progress. Reconcile shared-file changes after that work is ready, preserving the provider branch's latest implementation.

## Report-state owner and guard API

Plan B owns report state and its lock helper in `backend/app/Services/PayrollReportService.php`; the report tables, immutable versions and report routes also remain consumer-owned. Provider code calls that helper inside its existing write transaction:

- `assertSourcesWritable($month)` acquires the month-scoped PostgreSQL transaction advisory lock and rejects submitted/approved sources with `409`.
- `assertDateRangeWritable($start, $end)` applies the same check to every touched month, including old and new dates in a cross-month edit/cancel.
- `assertAttendanceWritable($attendance)` resolves the attendance source month and applies the same guard.

Preparation and returned reports permit source writes. Submitted and approved reports lock affected source months. Approval recomputes the source fingerprint; drift returns `409` and leaves the report submitted until the Head Doctor returns it with a reason. Keep the helper call inside the provider mutation transaction so the report transition and source write serialize on the same advisory lock.

## Exact files to reconcile

Provider and shared source-write boundaries changed by Plan B:

- `backend/app/Services/ClassifiedAbsenceService.php` — guard `create`, `legacyReport`, and `mutate` (edit/cancel/range changes) through `assertDateRangeWritable` for all affected dates.
- `backend/app/Services/RosterLifecycleService.php` — guard the central `lockRoster` boundary through `assertSourcesWritable`.
- `backend/app/Http/Controllers/RosterInputController.php` — guard monthly input replacement through `assertSourcesWritable` inside its transaction.
- `backend/app/Services/ShiftMarketplaceService.php` — guard all distinct affected months before approved replacement assignment writes.
- `backend/app/Services/AttendanceService.php` — guard clock actions, scheduled missing-clock-out estimates, corrections and manual attendance writes. This is consumer-owned attendance behavior but shares the same report lock.

Plan B service/migration dependencies that must be present in the integration tree for those calls to resolve:

- `backend/app/Services/PayrollReportService.php`
- `backend/app/Models/PontajReport.php`
- `backend/app/Models/PontajReportVersion.php`
- `backend/database/migrations/2026_12_26_000001_create_pontaj_reports.php`
- `backend/routes/api.php` and `backend/app/Http/Controllers/PayrollReportController.php`

Do not add a provider-owned report model, a second absence writer, or a duplicate report lifecycle. Keep C-028 payloads, routes and source ownership unchanged.

## Joint acceptance still required

The Plan B feature suite currently verifies report role access, month-end and attendance blockers, attendance correction lock/unlock, classified-absence create lock, stale-source approval rejection, estimate handling, immutable versions and the return/resubmit/approve flow. The real-API browser check verifies the Head Nurse preview/export surface and responsive screenshots; it does not exercise the Head Doctor browser actions or the full workflow.

Add or complete joint API tests for:

- classified absence create, legacy `Ab.` create, edit, date addition/removal and cancellation against preparation, returned, submitted and approved states;
- atomic rejection when a partial or cross-month absence mutation touches any submitted/approved date, while unrelated months remain writable;
- roster input replacement, roster lifecycle/revision/republication writes and approved marketplace replacement writes under the same report states;
- unchanged source rows after each `409`, return re-enabling permitted correction, approved report remaining final, and concurrent report/source writes serializing without a lock bypass;
- source drift from each relevant provider source rejecting approval while preserving the submitted snapshot until a reasoned Head Doctor return.

Run the joint suites sequentially in the isolated `p47-presence-pontaj` project: `ClassifiedAbsenceTest`, `AttendanceTest`, `RosterInputTest`, `RosterLifecycleTest`, `ShiftMarketplaceTest`, and `PayrollReportTest`, then the full backend suite and migration-cycle. Keep all test databases disposable. The current Plan B verification is **214 backend tests / 2,019 assertions**, final focused report suite **8 / 40**, migration-cycle passed, and the DS-012 real-API browser check **1/1**; these results do not replace the joint guard matrix above.

## Manual acceptance

Do owner manual acceptance on local `main` only after both workstreams are integrated. The owner will review the complete Prezență/Pontaj and absence/replacement flows there. Keep accountant-format acceptance and Q-014 hospital-timesheet reconciliation pending until that review and the required hospital evidence are available.
