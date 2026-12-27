# Plan — Stage A: classified absences and emergency replacement backend

- **Status:** Approved for sequential delivery on 2026-12-26; C-028 was accepted by both workstream owners on 2026-12-26. A1 and A2 backend are accepted. Stage B implementation and focused real-API verification are complete; the full E2E suite is deferred until the Prezență/Pontaj and absence-search branches are integrated.
- **Branch:** `feat/stage-a-absence-search`
- **Worktree:** `/home/elena/Work/worktrees/stage-a-absence-search`
- **Base:** local `main` at `ecae95927c58fea0c8e9bca7cdc94ddf1ec3c413`.
- **Parallel dependency:** `/home/elena/Work/worktrees/presence-pontaj` on `plan/presence-pontaj`. C-028 is accepted. This worktree owns classified absence, roster and replacement source writes; the parallel worktree owns attendance records/corrections and Pontaj lifecycle, calculations, snapshots, exports and DS-011/DS-012 UI. Both workstreams coordinate shared routes, attendance models, handwritten types and docs before editing overlapping files.

## Size

**L** — Three dependent deliveries: classified date-range absence storage and roster integration; independent timed replacement chains with concurrent approval; then frontend integration across DS-010, Planificare, Prezență and Pontaj.

## Approved behavior recorded for this plan

The following project-owner decisions were supplied on 2026-12-26 and recorded as approved decisions D-104–D-113. D-104–D-111 are also recorded in the parallel `presence-pontaj` worktree; preserve the same IDs and reconcile duplicate documentation changes when integrating branches.

- Absence classes are `CO`, `CM`, `E` and `Ab.`. CO/CM are separate from worked time and each CO or CM leave date contributes 8 leave hours. Only CO counts toward the D-012 premium threshold. Never infer CM from a reported absence.
- Classified periods may cross months. Include shifts by the shift's Europe/Bucharest roster start date. Reject overlapping classified periods for the same employee.
- Absences can be edited or cancelled with historical changes retained. Once a replacement search has launched, protect the dates affected by that search; unaffected dates remain editable.
- Planificare reflects active classified periods, rejects conflicting manual overrides, preserves existing manual planning behavior and counts a CO date once when a manual `C` mark and classified `CO` refer to the same employee/date.
- A reported absent shift with no approved replacement is uncovered in the effective roster. An approved replacement becomes the ordinary effective assignment; preserve the original employee's classified absence and all assignment/replacement history.
- Changes affecting draft Pontaj may proceed. Changes affecting submitted Pontaj require return/correction/resubmission before approval, consistent with D-110's submitted-source lock and stale-snapshot guard. Changes affecting approved Pontaj are blocked.
- The Head Nurse may reject an accepted offer. Preserve all prior offer and chain states. Candidate ties after ascending scheduled monthly hours use ascending employee ID. Bulk launch is atomic.
- Preserve the approved offer duration, expiry, shift-start cutoff and eligibility/revalidation rules.

## Approach

Use the absence-search worktree as the sole writer for classified absence periods, affected assignments, and replacement history. A1 adds the classified absence source of truth and connects it to Planificare and the shared Pontaj contract. A2 adds per-assignment replacement chains and sequential offers without reusing marketplace exchange records: those records have reciprocal/consent behavior and C-025 explicitly keeps emergency replacement out of that contract. Reuse the whole-roster validator and the existing transactional published-assignment/history approach.

Keep one grouped absence parent with durable per-date/per-assignment rows so searched dates can be frozen while unaffected dates remain editable. Keep change history append-only; cancellation deactivates eligible dates rather than deleting their history. Map the existing single-assignment `POST /api/attendance/absences` to explicit `Ab.` in the new source of truth after the parallel consumer contract is agreed; do not retain two independent absence writers.

For Planificare, expose active classified absence as an effective-date overlay rather than adding new values to the fixed monthly planning-mark catalogue. Treat a classified `CO` plus a manual `C` for the same employee/date as one effective CO date; preserve the manual source if the classified record is cancelled. `CM` and `Ab.` remain distinct from `C`, while their active dates still block assignment. A classified `E` is surfaced as the same effective event date without creating a second planning mark. Reject assignment/manual override attempts that conflict with an active classified date.

When recording an absence against a published assignment, retain the original holder in the absence snapshot and assignment history, and expose the effective place as uncovered until an approved replacement fills it. Editing/cancelling makes the employee available again but does not restore the former assignment; the Head Nurse makes any new assignment manually. This preserves history and avoids silently restoring a potentially stale assignment (D-113).

Offer expiry is persisted as a deadline, checked synchronously on every response/approval, and advanced by a scheduled catch-up command. Existing local/production Compose runs Laravel's scheduler; there is no queue worker service to depend on. Each assignment has its own chain and at most one active offer. Bulk launch validates all selected assignments and ordered candidates, then creates every selected chain in one transaction.

## Stages

### A1 — Absence recording, classification, attendance compatibility, roster integration and shared Pontaj contract

**Scope**

- Add Head Nurse-only affected-assignment preview and grouped classified absence create/read/edit/cancel operations. Preview is based on published assigned shifts whose roster start date falls within the inclusive range, across month boundaries.
- Persist class, employee, inclusive dates, per-date/per-assignment snapshots, actor/timestamps, cancellation/edit history and links to existing per-assignment reported-absence provenance. Reject overlap with another active classified period for the employee. Preserve old attendance absence reads; the legacy endpoint maps to explicit `Ab.` and writes through the same source of truth.
- Make absence dates available to Planificare/whole-roster validation without expanding the approved fixed planning-mark enum. Prevent conflicting manual marks/assignments. Dedupe CO against an existing manual `C`; do not change D-012's CO-only premium threshold.
- Invalidate/unassign the affected holder in the effective published roster and show the place as uncovered until approved cover exists. Keep the absent employee, original assignment and history in the classified absence record. Ensure a no-replacement shift contributes no effective assigned holder.
- Expose source IDs and versions in C-028 and call the shared report-state guard from provider-owned source mutations. The Pontaj owner owns report transitions and transactional snapshot checks; the provider owner integrates the guard in classified-absence, roster and replacement write paths. Joint lock tests run when the Pontaj lifecycle is available; do not create a second report lifecycle/model here.
- Implement the accepted C-028 exactly: stable classified absence/day/assignment identifiers, category and date membership, effective replacement identity, source versions, partial edit/cancel and report-lock behavior, and compatibility for `POST /api/attendance/absences`.

**Likely files**

| Action | Paths |
|---|---|
| Add | `backend/database/migrations/*classified_absences*`, `backend/app/Models/ClassifiedAbsence.php`, date/assignment/history models, `backend/app/Http/Controllers/ClassifiedAbsenceController.php`, request validation and `backend/app/Services/ClassifiedAbsenceService.php` |
| Change | `backend/routes/api.php`, `backend/app/Services/RosterSnapshotBuilder.php`, `backend/app/Services/WholeRosterValidator.php`, `backend/app/Services/RosterLifecycleService.php`, and the appropriate roster-input/read boundary to consume classified dates and block conflicting writes |
| Coordinate before touching | `backend/app/Http/Controllers/AttendanceController.php`, `backend/app/Services/AttendanceService.php`, `backend/app/Models/AttendanceAbsence.php`, attendance migration/tests, `backend/app/Services/PayrollReportService.php` (if present after the consumer work lands), `backend/routes/api.php`, `docs/API.md`, `docs/agents/CONTRACTS.md`, `docs/agents/DECISIONS.md`, `docs/DATABASE.md` |
| Add tests | Focused `ClassifiedAbsenceTest.php`; roster integration tests; contract/compatibility tests in new files where possible |

**Acceptance**

- Role checks deny Employee, Head Doctor and Admin mutations; only Head Nurse manages these absences.
- Preview and mutation use the same inclusive start-date rule. CO/CM/E/Ab can cross calendar-month boundaries.
- Overlap is rejected atomically; editing one period cannot duplicate a date or erase history. Searched dates cannot change; unaffected dates can.
- Manual planning remains available for unrelated dates; active classifications prevent conflicting assignment overrides. A manual C plus classified CO counts once, and cancelling one source preserves the other.
- Absence-only places are uncovered in the effective roster and remain linkable to the original employee/assignment for attendance and Pontaj. Editing/cancellation never auto-restores the former assignment.
- Provider source mutations expose C-028 source versions and invoke the shared lock boundary. Joint tests prove draft changes are allowed, submitted sources require return before mutation, approved sources are locked, and stale snapshots cannot be approved. The Pontaj owner supplies report-state transitions and version checks; neither workstream bypasses the other's source boundary.
- Legacy single-assignment absence callers resolve to the same classified absence source; no duplicate source can be created.

### A2 — Emergency replacement searches and approvals

**Scope**

- For an absence group, return independently eligible candidates per affected uncovered assignment, ordered by ascending scheduled monthly hours and then ascending employee ID. Allow the Head Nurse to reorder each candidate list before launch.
- Launch selected searches atomically, each as an independent chain linked to the same absence. Absence creation never launches a search.
- Persist ordered offers and 10-minute deadlines. Employee accept/decline is allowed only for the current offer and only to its candidate. Declines, expiry and invalidation advance within that chain; exhaustion closes unfilled. A later search is a new chain.
- A candidate acceptance pauses the chain and leaves the effective place uncovered until Head Nurse decision. Head Nurse may approve or reject. Reject advances to the next candidate. Approval rechecks current employee/role/qualification and whole-roster constraints under deterministic locks, then assigns the replacement and appends assignment history. If revalidation fails, preserve the invalid offer and advance to the next eligible candidate.
- Preserve the original classified absence, rejected/expired/invalid offers and every earlier chain when a new chain is launched.
- Add a scheduler catch-up command for persisted expired offers. Enforce the shift-start cutoff at mutation time, even if the command has not run.

**Likely files**

| Action | Paths |
|---|---|
| Add | `backend/database/migrations/*emergency_replacement*`, chain/offer models, `backend/app/Http/Controllers/EmergencyReplacementController.php`, `backend/app/Services/EmergencyReplacementService.php`, an expiry command and event(s) |
| Change | `backend/routes/api.php`, `backend/routes/console.php`, `backend/routes/channels.php`, possibly `docker-compose.prod.yml` only if scheduler configuration proves insufficient, `docs/API.md`, `docs/agents/CONTRACTS.md`, `docs/DATABASE.md` |
| Add tests | `EmergencyReplacementTest.php` and focused concurrency/simulated-time tests; retain existing marketplace tests untouched |

**Acceptance**

- Independent chain state/order/timeout for each selected shift, atomic bulk launch and no eager chain creation on absence save.
- Only current candidate may answer; only Head Nurse may approve/reject; 10-minute expiry, shift-start cutoff, revalidation, rejection, advancement, exhaustion, later-search history and restart catch-up are covered.
- Approval changes the published assignment atomically, records history, removes the effective vacancy, and preserves absence/attendance provenance. No candidate decline/timeout/rejection/invalidity changes the assignment.
- Concurrent approvals cannot assign one employee incompatibly across chains or bypass current scheduling rules.

### B — Frontend integration

Frontend starts after A1/A2 endpoints and C-028 are stable. Build the approved DS-010 Head Nurse date-range preview, categorized absence editor/history, affected shifts, candidate review/reordering, bulk launch, chain monitoring and per-shift approval/rejection. Integrate Planificare overlays and conflict feedback, plus Prezență/Pontaj category and effective-assignment reads from the shared contract. Keep existing manual planning controls and role navigation.

UI ownership: this worktree owns DS-010 absence/replacement UI in `frontend/src/ShiftMarketplace.tsx` and its styles, plus Planificare overlays/override errors in `frontend/src/RosterPlanning.tsx`. The parallel worktree owns Admin daily code, DS-011 Prezență and DS-012 Pontaj screens. Coordinate shared handwritten types, `App.tsx`, API helpers, design registry and screenshots before edits; do not edit shared files concurrently. DS-010, DS-008, DS-011 and DS-012 require the approved mock/registry updates and the repo-required light/dark review before implementation acceptance.

## Tests

| Stage | Required behaviour | Test evidence |
|---|---|---|
| A1 | Authorization, date preview, cross-month and overnight start-date inclusion, overlap, create/edit/cancel, protected searched dates, audit retention, CO/C dedupe, manual override rejection, effective vacancy, compatibility adapter | New PHPUnit feature tests, including role matrix and transaction/concurrency cases |
| A1 / Pontaj Plan B integration | Draft source changes, submitted return/resubmit requirement, approved-report mutation block and stale-source rejection | Joint provider/consumer PHPUnit contract and concurrency tests after Pontaj report lifecycle is available; provider tests also prove every provider mutation calls the shared guard |
| A2 | Eligibility and ordering (including employee-ID tie), persisted reorder, atomic bulk launch, isolated chains, accept/decline/timeout, restart catch-up, start cutoff, Head Nurse rejection, approval revalidation and assignment history | New PHPUnit simulated-time and concurrency tests |
| A2 | Response contract, stable group/chain/offer IDs, source versions and cross-month reads | PHPUnit API response contract tests against C-028 |
| B | Single/multi-day flow, no automatic search, candidate reordering, independent countdowns, rejection/approval, protected dates, Planificare conflict behavior, attendance/Pontaj categories, responsive states | Playwright using the isolated E2E API; run database-backed suites sequentially under D-064 |

Do not run tests during this planning update. Build verification uses only the canonical isolated `backend-test`/`postgres-test` and `frontend-e2e` services from `AGENTS.md`; never run PHPUnit or migration-cycle commands against the development backend database.

## Implementation prerequisites and verification

- Start A1 only from this branch/worktree with a clean worktree and after reviewing `AGENTS.md`, `CONTEXT.md`, `docs/agents/DECISIONS.md`, `PATTERNS.md`, `CONTRACTS.md`, `OPEN-QUESTIONS.md` and `BUSINESS-RULES.md`. Build only from approved entries; Q-014 remains open and does not authorize new payroll behavior.
- Before changing a shared attendance route/model/service or frontend type, coordinate file ownership and current edits with `/home/elena/Work/worktrees/presence-pontaj`. The provider owns C-028 and absence/roster/replacement writes. Do not copy the consumer's duplicate D-104–D-111 entries into this ledger or edit that worktree concurrently.
- A1 acceptance requires provider migration/model/API/legacy compatibility and roster tests, C-028 response fixtures, and source-version/guard-call tests. Pontaj state-lock and stale-snapshot integration tests require the consumer report lifecycle and are a joint provider/consumer gate before Pontaj integration is accepted.
- A2 acceptance requires isolated chain/offer state, eligibility/reordering, bulk atomicity, response/expiry/cutoff, rejection/revalidation, assignment history, concurrency and scheduler catch-up tests.
- B acceptance requires Playwright coverage against the isolated E2E API, responsive and keyboard states, and light/dark screenshot comparison for changed approved screens. Keep DS-011/DS-012 UI work in the consumer worktree.
- For each database-backed stage, run the focused suite and canonical full backend suite through the isolated test Compose project, then run migration-cycle verification when migrations change. Run database-dependent suites sequentially as required by D-064. Use `docker compose -p p47-local run --build --rm backend-test composer run test` and `docker compose -p p47-local run --rm -e MIGRATION_CYCLE_DISPOSABLE=1 backend-test sh tests/migration-cycle.sh`. For B, use `E2E_HEAD_NURSE_PASSWORD="$(openssl rand -base64 32)" docker compose -p p47-local run --build --rm frontend-e2e`.
- Every stage updates `docs/API.md`, `docs/DATABASE.md`, requirements/design evidence as applicable, and this plan only to report verified outcomes. Run `python3 docs/agents/tools/ledger-lint.py` after ledger edits and `git diff --check` before each stage commit. Do not change requirement status or claim screenshots/tests passed without evidence.

## Sequencing and coordination

Keep A1, A2 and B in this worktree and branch, in that order. C-028 is accepted and is the wire contract; do not reopen it or implement a second writer. A1 builds the absence source of truth, legacy adapter, Planificare/roster effects and provider-side source version/guard integration. A2 starts only after A1 is accepted and builds the independent emergency-search lifecycle on A1 identities and availability. B starts only after A2 is accepted and integrates DS-010 and Planificare in this branch against both APIs.

The parallel `presence-pontaj` worktree consumes C-028. Its Plan A owns attendance correction/verification and DS-011; its Pontaj plan owns report lifecycle, immutable snapshots, source-state decisions, exports and DS-012. The provider owns absence/roster/replacement mutations and must enforce the consumer-owned submitted/approved state at each applicable provider write boundary. The consumer owns attendance write guards. Joint source-lock and stale-snapshot tests are required when the report lifecycle exists. Coordinate shared `AttendanceController`, attendance models/services, route registration, API documentation and frontend type files in sequence; never edit these in both worktrees concurrently. Reconcile duplicate D-104–D-111 ledger additions by ID when branches are integrated; C-028 is provided only by this worktree and linked by the consumer. No merge or push is part of these stages.

## Risks and boundaries

- Existing D-075 permits an explicit assignment override of a manual C/L/E planning mark. The new approved classified-period rule is stricter: active classified dates cannot be overridden. Keep ordinary marks and manual operations unchanged on all other dates.
- Existing `attendance_absences` is assignment-scoped and stores one report per assignment. A compatibility adapter and one source of truth are required so legacy Prezență reads do not show duplicates or lose the original absent employee after a replacement.
- Editing/cancelling a group after some searches launch needs date-level protection and append-only history; range-only mutable columns are insufficient if locked and editable dates become interleaved.
- Pontaj enforcement is split by source ownership: report state and snapshot version checks belong to the consumer; provider-owned absence, roster and replacement writes must consult that state transactionally. Do not duplicate report state or rely on frontend-only locks.
- Candidate filtering uses the shared validator and current roster state. Marketplace exchange search is not reused as a lifecycle.
- No absence is classified as CM by default. CM is stored only when explicitly selected; CO/CM leave hours never enter worked totals.
- Existing Q-014 real-month hospital reconciliation remains open; it does not change the approved project calculation rules.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-012 | Only explicit CO marks affect the leave-based premium threshold. | Deduplicate CO dates without counting CM/E/Ab. | Confirmed 2026-12-26; unchanged |
| D-015, D-061–D-063 | Existing approved leave and fixed planning marks; no employee request workflow. | Preserve marks and keep classified-period source separate. | Confirmed 2026-12-26; unchanged |
| D-025, D-041, D-065 | Head Nurse chain authority, offer expiry/cutoff and qualified substitution. | Existing offer and candidate eligibility constraints. | Confirmed 2026-12-26; unchanged |
| D-028, D-029, D-075 | Attendance correction/reporting and manual planning behavior. | Legacy compatibility and Planificare integration. | Confirmed 2026-12-26; classified dates take precedence only on active dates |
| D-079 | Grouped date-range reports, preview, bulk independent chains and per-shift approval. | Core absence/replacement behavior. | Confirmed 2026-12-26; unchanged except as extended by D-112 |
| D-081–D-083 | Attendance history, no CO/CM work-hour inclusion, 12-hour reporting and Pontaj lifecycle. | Attendance/Pontaj compatibility. | Confirmed 2026-12-26; unchanged |
| D-104–D-113 | Classified categories, reporting attribution, effective roster, report locks, overlap/edit/cancel rules, manual reassignment after cancellation, candidate order and atomic launch. | Approved classification and Stage A decisions. | Confirmed 2026-12-26 |
| C-025 | Marketplace exchange contract excludes emergency absence/replacement. | Keep chain domain separate from marketplace exchange objects. | Confirmed 2026-12-26; unchanged |
| C-028 | Classified absence/effective-assignment provider and Pontaj consumer boundary. | Shared IDs, fields, source versions and state guards are the accepted build contract. | Confirmed 2026-12-26 by both workstream owners |
| Q-004 | Offer remains open 10 minutes. | Preserve offer deadline. | Confirmed 2026-12-26; answered |
| Q-014 | Full hospital-timesheet reconciliation remains open. | Avoid claiming reconciliation or financial treatment. | Remains open; no new payroll formula |

## Decision and contract records

D-104–D-113 are recorded as confirmed decisions in `docs/agents/DECISIONS.md`. The parallel worktree also has D-104–D-111; retain the shared IDs and reconcile identical additions when integrating documentation. C-028 is approved in `docs/agents/CONTRACTS.md` and accepted by both workstream owners. That provider contract is canonical; the consumer links to it.

## Gate

The staged plan and C-028 are approved. A1 and A2 backend are accepted in this worktree. Stage B UI integration is implemented and the focused isolated real-API browser flow verifies candidate ordering, bulk launch, independent chains, employee decline/acceptance, Head Nurse rejection/approval, and downstream roster and calendar reads. The E2E fixture now seeds eligible replacement candidates and a valid published April roster. Positive replacement behavior is no longer a manual functional check. Follow the ownership and shared-file coordination above. No merge or push is authorized by this plan.

## Stage B implementation and verification — 2026-12-27

- Implemented the DS-010 Head Nurse classified-absence flow against the existing A1/A2 APIs and frozen C-028: preview, record, edit/cancel by date, candidate ordering, bulk search launch, independent chain monitoring, and per-shift approval/rejection. Added employee offer inbox and accept/decline actions.
- Planificare overlays active categories and blocks conflicting row edits; the personal calendar shows the classified category. Prezență/Pontaj and C-028 implementation were preserved.
- Extended `RosterInputE2eSeeder` with two eligible existing roster employees and a valid published April test roster. The fixture roster is seeded directly so real UI/API lifecycle tests do not depend on roster solver availability; the existing employee count and imported December place mapping stay unchanged.
- The final clean isolated real-API Playwright run passed 5/5 affected marketplace and replacement cases. The replacement case covers API/UI candidate order, reordering, bulk launch, independent chains, two simultaneous offers to one employee, decline and acceptance, Head Nurse rejection and approval, effective assignment IDs, Planificare overlays and both affected personal calendars.
- Captured and visually checked DS-010, DS-008 and DS-009 states at 390px, 768px and 1440px in both themes. TypeScript check passed. Lint exits 0; the two Stage B effect warnings are gone. Three existing warnings remain in HeadNurseDashboard, EmployeeDashboard and StaffDirectory.
- The latest complete isolated suite run before this focused pass reported 99 passed, 3 failed and 4 skipped. Two failures exercise unchanged paths: the Head Nurse dashboard test expects an attendance read that the unchanged dashboard does not request, and the roster preparation test observes a changed assignment ID/version after a repeated save. January generation also returned solver HTTP 503; because the E2E fixture has since been narrowed to existing employees, that result needs a full-suite rerun after cross-branch integration before it can be classified as pre-existing or fixed. Per the integration sequence, the full suite was not rerun here.
- Remaining manual acceptance: review the populated DS-010/DS-008/DS-009 captures; exercise absence date editing and cancellation in the UI; and accept DS-011/DS-012 consumer integration in its owning workstream. Full-suite status and the three previously failing cases remain automated follow-up checks after branch integration.
- Focused browser tests, typecheck, lint, diff and screenshot checks are recorded for this final pass. C-028 text, Prezență/Pontaj implementation, Compose configuration and lockfiles are unchanged. No merge or push was performed.

## Verified implementation outcomes — 2026-12-26

- **A1 accepted:** Integrated Plan B's `PayrollReportService` state guard into provider-owned absence, roster-input, published-roster, marketplace and attendance writes. Joint tests cover submitted/approved blocking, returned unlock, month isolation, atomic cross-month absence mutation, stale C-028 source fingerprint rejection and independent-connection advisory-lock serialization. Existing classified-absence, attendance, roster-input, roster-lifecycle and marketplace tests pass.
- **A2 accepted:** Added independent ordered chains and persisted timed offers, Head Nurse approval/rejection, candidate revalidation, assignment and absence history, expiry catch-up and synchronous shift-start cutoff. Tests cover two-process approval concurrency, a later search retaining the prior exhausted chain, protected searched dates, Pontaj locks and accepted-offer scheduler cutoff.
- **Full backend suite:** `docker compose -p p47-presence-pontaj run --build --rm backend-test composer run test` — 227 passed, 2,167 assertions. An ephemeral test-only `APP_KEY` was supplied because the Compose service defaults `APP_KEY` to empty and the existing sign-in test needs Laravel encryption.
- **Migration cycle:** `docker compose -p p47-presence-pontaj run --rm -e MIGRATION_CYCLE_DISPOSABLE=1 backend-test sh tests/migration-cycle.sh` — passed fresh install, rollback, legacy-style upgrade and idempotent rerun against the guarded disposable `postgres-test` database. The suite ran sequentially after PHPUnit.
- **Git checks:** `git diff --check` passed. No ledger entries or C-028 contract text changed.

## Plan B report-state guard handoff — 2026-12-26

The consumer branch contains `5361191` (provider integration in the consumer history), `13e95b4` (Plan A), and `62850c5` (Plan B). This worktree contains the separate provider commit `1290552`; the histories are distinct. Do not copy the full consumer chain into this branch while A2/B are still in progress.

Plan B owns `backend/app/Services/PayrollReportService.php` and the report schema/models/routes. Its shared methods are `assertSourcesWritable($month)`, `assertDateRangeWritable($start, $end)`, and `assertAttendanceWritable($attendance)`. Keep report state in the consumer. Provider-side write boundaries that need the Plan B guard are:

- `backend/app/Services/ClassifiedAbsenceService.php`: create, legacy `Ab.`, edit, date addition/removal and cancellation, covering every old/new date and month touched.
- `backend/app/Services/RosterLifecycleService.php`: central roster lock for draft/revision/republication mutations.
- `backend/app/Http/Controllers/RosterInputController.php`: monthly planning-input replacement.
- `backend/app/Services/ShiftMarketplaceService.php`: approved assignment replacement, checking all affected months before writes.

Plan A/Plan B also guard consumer-owned writes in `backend/app/Services/AttendanceService.php`. All calls must remain inside their write transaction and use the same month advisory lock. Preparation/returned sources remain writable; submitted/approved affected sources return `409`; a stale approval remains submitted until a reasoned Head Doctor return. Do not add a provider-owned report model or a second absence writer.

The joint provider/consumer guard tests, full backend suite and migration-cycle listed in this handoff were completed in this worktree; see the verified implementation outcomes above. Owner manual acceptance belongs on local `main` after both workstreams are integrated; accountant-format acceptance and Q-014 hospital reconciliation remain pending.
