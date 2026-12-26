# Patterns — proiect2

<!-- graffino-agentic:begin v1 -->
> How we build things here. Copy only `approved` entries. `candidate` = seen once or
> not yet confirmed; agents add these freely. Promotion needs the user's OK.
<!-- graffino-agentic:end -->

## Index
- PATTERN-001 · Isolated database-aware health checks · candidate
- PATTERN-002 · Smoke checks assert application and database responses · candidate
- PATTERN-003 · Opt-in live role acceptance with environment credentials · candidate
- PATTERN-004 · Preserve Compose environment in the local Laravel HTTP worker · candidate
- PATTERN-005 · Keep local visual-review data opt-in and environment-guarded · candidate
- PATTERN-006 · Apply bulk employee assignment changes transactionally · candidate
- PATTERN-007 · Map shadcn semantic variables to approved design tokens · candidate
- PATTERN-008 · Reconcile dated shift places by role and number · candidate
- PATTERN-009 · Independently validate every optimization result · candidate
- PATTERN-010 · Canonicalize and fingerprint solver inputs · candidate
- PATTERN-011 · Serialize roster mutations through the month row · candidate
- PATTERN-012 · Verify the previous source before replacing imported planning marks · candidate
- PATTERN-013 · Serialize browser tests sharing an isolated database · candidate
- PATTERN-014 · Recompute derived roster attainment from current assignments · candidate
- PATTERN-015 · Use feasible roster assignments as solver hints · candidate
- PATTERN-016 · Isolate independent dashboard resource failures · candidate

## Patterns

### PATTERN-001 · Isolated database-aware health checks
- **Status:** candidate
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-05
- **Rule:** Register a service health route outside browser session middleware, issue a minimal database query, and return a generic unavailable response when the query fails.
- **How:** Keep the health route outside the `web` middleware group, catch database connection failures, and omit exception details from the response.
- **Example:** `GET /health` checks PostgreSQL with `SELECT 1`; tests assert `200` on success and `503` with a generic body when the connection fails.
- **Why:** Session middleware can fail before the route runs when sessions use the same unavailable database, and raw database errors should not reach health-check callers.
- **Evidence:** `backend/bootstrap/app.php` and `backend/tests/Feature/HealthTest.php` in Milestone 0.
- **Source:** agent · confidence medium

### PATTERN-002 · Smoke checks assert application and database responses
- **Status:** candidate
- **Date:** 2026-12-06
- **Rule:** A deployment smoke check should verify an identifying application response and the database-aware health result, and fail the release if either check fails.
- **How:** Check the expected production document marker and a successful health response body, not only that the host returns HTTP 200.
- **Example:** `scripts/smoke.sh` checks the application title/assets and `/health` returning `{"status":"ok"}`.
- **Why:** A generic reverse-proxy welcome page can return HTTP 200 while the application or its database is unavailable.
- **Evidence:** Milestone 1 smoke script and its simulated healthy/unavailable response checks.
- **Source:** agent · confidence medium

### PATTERN-003 · Opt-in live role acceptance with environment credentials
- **Status:** candidate
- **Date:** 2026-12-09
- **Rule:** Keep live authentication acceptance opt-in and supply dedicated role account credentials through environment variables, never source files or command output.
- **How:** Require an explicit target URL and per-role email/password variables before running the browser suite; exercise sign-in, protected access, reload and logout for each fixed role.
- **Example:** `frontend/tests/production-acceptance.spec.ts` skips without `E2E_BASE_URL` and the four role-specific account pairs.
- **Why:** CI can validate the browser flow without storing production credentials, while the same suite can perform live acceptance after deployment approval.
- **Evidence:** Slice 1 authentication and shell acceptance suite.
- **Source:** agent · confidence medium

### PATTERN-004 · Preserve Compose environment in the local Laravel HTTP worker
- **Status:** candidate
- **Date:** 2026-12-10
- **Rule:** In a local Compose development service, the Laravel HTTP worker must receive the same explicit local runtime environment as Artisan commands.
- **How:** If `artisan serve` starts a worker that omits required Compose variables, run PHP's bundled development server directly from `public/` with Laravel's bundled `server.php` router so the worker inherits the container environment.
- **Example:** `compose.yaml` starts `php -S` from `public/`; health and Sanctum CSRF requests use the local PostgreSQL database and app key.
- **Why:** Laravel's `artisan serve` forwards a restricted set of variables to its PHP worker, which can otherwise fall back to an incomplete or host-specific `.env` file.
- **Evidence:** Local Compose environment verification on 2026-12-10.
- **Source:** agent · confidence medium

### PATTERN-005 · Keep local visual-review data opt-in and environment-guarded
- **Status:** candidate
- **Date:** 2026-12-11
- **Rule:** Keep fictional UI-review records in a dedicated explicit command, guard it to the local environment, and leave ordinary database seeding free of demo accounts.
- **How:** Use approved mock data, generate inaccessible random passwords for fixture employees, and require an existing Admin account when seeded audit fields need an actor.
- **Example:** `demo:seed-employees` adds the DS-007 directory records only when explicitly invoked in `APP_ENV=local`.
- **Why:** Local visual review needs realistic directory content while normal setup, CI and production seeding must not gain placeholder accounts.
- **Evidence:** DS-007 employee records and the opt-in local demo seeder.
- **Source:** agent · confidence medium

### PATTERN-006 · Apply bulk employee assignment changes transactionally
- **Status:** candidate
- **Date:** 2026-12-11
- **Rule:** A bulk edit that changes related records across multiple employees should commit all changes together or leave every employee unchanged.
- **How:** Validate the full request, lock the target employees, and apply all assignment sets in one database transaction; report success only after commit.
- **Example:** `PATCH /api/employee-qualifications` saves the fixed qualification assignments for multiple employees atomically.
- **Why:** A failed batch must not leave the interface showing only part of the requested responsibility changes.
- **Evidence:** Owner-approved all-or-nothing bulk edit behavior for DS-007.
- **Source:** agent · confidence medium

### PATTERN-007 · Map shadcn semantic variables to approved design tokens
- **Status:** candidate
- **Date:** 2026-12-13
- **Rule:** When initializing shadcn/ui in an existing themed app, map its semantic CSS variables to the app's approved design tokens and preserve the app's existing theme selector and global reset behavior.
- **How:** Keep existing CSS imports and global rules; add semantic aliases that reference the existing token variables. Install individual shadcn components only when a screen needs them.
- **Example:** P47 maps shadcn foreground, surface, primary, border, input and ring semantics to Powder Blue & Deep Blue tokens while keeping `html[data-theme="dark"]`.
- **Why:** Component styles should inherit the established product design system without changing existing screen rendering.
- **Evidence:** Approved D-057 and visual baseline comparisons for DS-002, DS-007 and DS-013.
- **Source:** agent · confidence medium

### PATTERN-008 · Reconcile dated shift places by role and number
- **Status:** candidate
- **Date:** 2026-12-13
- **Rule:** When an approved configuration version changes draft shift staffing, reconcile places inside the same transaction by professional role and place number, retaining IDs for matching places.
- **How:** Lock affected draft occurrences, point them at the new version, update matching place requirement links, add missing numbers and remove excess places. Leave published and out-of-period occurrences untouched.
- **Example:** `ShiftOccurrenceSynchronizer::synchronizeDrafts()` updates future draft places after a Head Nurse saves all five shift patterns.
- **Why:** Draft place references remain stable where the configured staffing shape still matches, while the version and place set change atomically.
- **Evidence:** `ShiftConfigurationTest::test_configuration_save_updates_affected_drafts_and_preserves_matching_place_ids` passes against PostgreSQL.
- **Source:** agent · confidence medium

### PATTERN-009 · Independently validate every optimization result
- **Status:** candidate
- **Date:** 2026-12-15
- **Rule:** Treat an external optimization service as a proposal source only. Validate its complete result through the application's shared business-rule validator before persistence.
- **How:** Validate returned assignments and vacancies against canonical roster inputs and all hard rules; reject the whole result on mismatch and retain the prior persisted roster.
- **Example:** Laravel validates an OR-Tools CP-SAT roster before its generation run can commit.
- **Why:** Solver correctness, service availability and contract compatibility must not become an alternate authority for business rules.
- **Evidence:** Approved D-066 and Slice 5 plan.
- **Source:** agent · confidence medium

### PATTERN-010 · Canonicalize and fingerprint solver inputs
- **Status:** candidate
- **Date:** 2026-12-16
- **Rule:** A deterministic service request should have canonical collection ordering and a fingerprint computed from the exact submitted data.
- **How:** Sort roster entities by stable identity and date, recursively sort object keys, pin deterministic run settings, then hash the serialized request before adding the fingerprint field.
- **Example:** `SolverRequestFactory` creates the versioned Laravel-to-CP-SAT payload and stable SHA-256 input fingerprint.
- **Why:** Repeated requests with identical roster data and solver settings must be comparable and solver responses must be bound to the exact input.
- **Evidence:** Slice 5B C-016 boundary implementation.
- **Source:** agent · confidence medium

### PATTERN-011 · Serialize roster mutations through the month row
- **Status:** candidate
- **Date:** 2026-12-17
- **Rule:** A write that changes a month's solver inputs or assignments must acquire that month's lifecycle row lock, enforce the local cutoff, and update its version or stale state in the same transaction.
- **How:** Lock affected month rows in stable month order, validate against the complete roster, recheck the version/fingerprint before committing and invalidate dependent draft months atomically.
- **Example:** `RosterCutoff::lockMonth()` and `invalidateDraft()` coordinate generation, assignment edits, planning-input replacement, shift-definition changes and dated occurrence changes.
- **Why:** Solver results and downstream drafts must not commit against inputs that changed concurrently.
- **Evidence:** C-017 monthly generation and lifecycle implementation; PostgreSQL-backed lifecycle feature tests.
- **Source:** agent · confidence medium


### PATTERN-012 · Verify the previous source before replacing imported planning marks
- **Status:** candidate
- **Date:** 2026-12-20
- **Rule:** When replacing a previously imported source whose planning marks changed, compare saved marks with the previous source before importing corrections.
- **How:** Require the previous source mirror to match the stored provenance fingerprint and compare its expected marks with the current stored marks. Retain the existing protections for manual corrections and require a local backup before replacement.
- **Example:** `roster:seed-december-2026 --replace-imported-source --previous-source` replaces the corrected local December source after verifying the prior import.
- **Why:** Comparing saved marks with the new source would reject legitimate source corrections. Comparing with the previous source protects independently edited marks.
- **Evidence:** `December2026RosterSeederTest::test_replacing_source_with_a_changed_mark_requires_matching_previous_source` and the successful local December 2026 replacement.
- **Source:** agent · confidence medium

### PATTERN-013 · Serialize browser tests sharing an isolated database
- **Status:** candidate
- **Date:** 2026-12-20
- **Rule:** When browser tests mutate one shared isolated PostgreSQL database, run the browser suite with one worker and disable full parallel execution.
- **How:** Set `workers: 1` and `fullyParallel: false` in the Playwright configuration. Keep the existing guarded test database and seed flow unchanged.
- **Example:** `frontend/playwright.config.ts` runs the real-API roster scenarios sequentially against the single Compose test database.
- **Why:** Parallel browser scenarios can overwrite each other's roster and planning state and produce misleading authorization, timeout, and API failures.
- **Evidence:** The 2026-12-20 four-worker suite produced four shared-database failures; the correctly configured sequential rerun passed those scenarios and the final full suite.
- **Source:** agent · confidence high

### PATTERN-014 · Recompute derived roster attainment from current assignments
- **Status:** candidate
- **Date:** 2026-12-23
- **Rule:** A roster status derived from assignments must be computed from the current validated roster snapshot whenever the lifecycle response is produced.
- **How:** Reuse the canonical snapshot and the same configured shift-period data used by generation; return derived values with lifecycle responses so corrections, clearing and revisions cannot display frozen generation-time values.
- **Example:** `RosterLifecycleService` derives monthly premium attainment from current assignments and saved `C` marks alongside validator-calculated scheduled hours.
- **Why:** Manual corrections and publication revisions can change attainment after generation.
- **Evidence:** Project-owner-approved premium-aware roster generation plan and the current roster response implementation.
- **Source:** agent · confidence medium

### PATTERN-015 · Use feasible roster assignments as solver hints
- **Status:** candidate
- **Date:** 2026-12-24
- **Rule:** A complete assignment set from a feasible roster may seed a later CP-SAT solve as hints, while every assignment remains movable under the model's hard constraints and objective tiers.
- **How:** Add hints for the seeded assignment variables without adding equality constraints. Let the solver validate and improve the hinted solution under the normal unrestricted model.
- **Example:** The 20-employee fixed-pattern witness reached 258/264 with all six premium patterns; passing its assignments as hints to a fresh unrestricted solve retained 20/20 Head Nurse mornings, 6/6 premiums and 258 coverage.
- **Why:** A feasible premium-heavy roster can provide a useful starting point for coverage optimization without permanently locking the witness assignments.
- **Evidence:** Five production benchmark repetitions and one unrestricted fixed-pattern witness-hint solve on 2026-12-24.
- **Source:** agent · confidence medium

### PATTERN-016 · Isolate independent dashboard resource failures
- **Status:** candidate
- **Date:** 2026-12-25
- **Rule:** A failed API read for one independently rendered dashboard section must not hide data from successful reads or present the failed value as zero.
- **How:** Settle independent reads separately, track errors by resource, and render an explicit unavailable state in the affected section while keeping successful sections visible.
- **Example:** Employee and Head Nurse dashboards retain roster and attendance information when a marketplace request fails.
- **Why:** Multi-source dashboards remain useful when one backend resource is temporarily unavailable.
- **Evidence:** Focused Playwright regressions for mocked 503 responses in the DS-003 and DS-004 dashboard tests.
- **Source:** agent · confidence medium
