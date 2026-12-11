# Plan — Slice 1: authentication, protected shell and initial schema

**Status:** Complete; all four subplans implemented and accepted, with production smoke, owner-confirmed manual acceptance and four-role automated production acceptance recorded 2026-12-10

**Approved:** 2026-12-09

**Scope:** Slice 1, delivered through four implementation subplans. Planning deliverable for Day 1.

## Size

**L — 6–8 hours.** Split into four reviewable implementation plans while retaining one Slice 1 acceptance target.

## Approach

Build on the existing Laravel session guard, React/Vite app, PostgreSQL CI service, Caddy proxy and deployment workflow. Add eight approved account, staff and shift-configuration tables; update the deployed `users` table through a new migration; implement same-origin Sanctum session authentication and document its endpoints under C-009.

Implement confirmed DS-002 sign-in and DS-013 shared shell. Add PHPUnit tests and a Chromium Playwright flow to CI, plus dependency vulnerability audits for backend and frontend dependencies. Extend production smoke checks for homepage, database health and anonymous protected access; perform authenticated acceptance using dedicated test accounts for all four roles after an authorized deployment.

## Implementation subplans

1. **Schema and account foundation — complete:** See [the approved Subplan 1 implementation plan](slice-1-subplan-1-schema-account-foundation.md). Leave the already-applied `create_users_table` migration unchanged. Add a new migration for `users.application_role` and its constraint. Fail safely if existing accounts violate the empty-table precondition; never delete them or assign a role. Add the eight tables below, required constraints, `btree_gist`, the approved contract-period exclusion constraint, and initial Head Doctor provisioning support. Apply D-051's password validation and application-wide Argon2id hashing safeguards.
2. **Session authentication and API contract — complete:** Implement same-origin Sanctum CSRF bootstrap, login, logout, current-user endpoint, protected access, 30-minute inactivity expiry, password hashing and login rate limiting. Document endpoint and error shapes in `docs/API.md`. Add PHPUnit tests for authentication, rate limiting, session expiry, CSRF enforcement through active middleware, and server-side authorization: anonymous `401`, permitted access and forbidden `403`. Use only approved role permissions; test the authorization boundary without introducing a future workflow feature.
3. **Sign-in and shared shell — complete:** Implement confirmed DS-002 and DS-013 only, including role-directed routes and navigation. Do not expand into future dashboards, scheduling, swaps, attendance or payroll functionality.
4. **CI, production smoke and checkpoint evidence — complete:** Add the first Chromium Playwright flow and explicit backend/frontend dependency vulnerability audits to CI. Extend smoke checks for homepage, database health and anonymous protected access. After authorized deployment, record the deployed SHA and live acceptance using dedicated accounts for `employee`, `head_nurse`, `head_doctor` and `admin`. Keep owner checkpoint documentation and genuine `AI_LOG` entries as evidence tasks, not product features.

The eight new tables are `professional_roles`, `employees`, `qualifications`, `employee_qualifications`, `employee_contracts`, `shift_definitions`, `shift_definition_versions` and `shift_staffing_requirements`. Later related tables and workflow behavior remain in their roadmap slices.

## Files

| Action | Path | What |
|---|---|---|
| Add | `backend/database/migrations/` | New migration for `users.application_role` and fixed-role constraint; do not edit the deployed create-users migration. Add the eight named tables, constraints and `btree_gist`/contract exclusion constraint in ordered migrations. |
| Edit | `backend/app/Models/User.php`, `backend/routes/api.php`, `backend/bootstrap/app.php`, relevant `backend/app/Http/` files | Fixed-role handling, session-auth endpoints and protected API behavior. |
| Edit | `backend/config/session.php`, `backend/.env.example` | Approved inactivity expiry and secure production cookie settings. |
| Add | `backend/tests/Feature/` | PostgreSQL schema, authentication, rate-limit, CSRF and authorization tests. |
| Edit | `docs/API.md` | CSRF bootstrap, login, current user, logout, access rules, payloads and status/error shapes per C-009. |
| Edit | `frontend/src/App.tsx`, `frontend/src/index.css` and focused components/styles | DS-002 sign-in and DS-013 shared shell. |
| Edit | `frontend/package.json`, `frontend/package-lock.json` | Add Playwright tooling if not already available. |
| Add | `frontend/tests/` and Playwright configuration | Chromium end-to-end sign-in, refresh, logout and anonymous access flow. |
| Edit | `.github/workflows/ci.yml` | Run Playwright and backend/frontend dependency vulnerability audits in CI; retain existing checks. |
| Edit | `Caddyfile` | Preserve same-origin `/api` routing and ensure auth/CSRF paths reach Laravel. |
| Edit | `scripts/smoke.sh` | Add anonymous protected-access check alongside homepage and database health. |
| Edit only if needed | `docker-compose.prod.yml`, `backend/Dockerfile.production`, `backend/routes/console.php` or Artisan command | Initial Head Doctor provisioning or session deployment wiring consistent with approved decisions. |

## Tests

| # | Behaviour | Test | Not automated? why |
|---|---|---|---|
| 1 | Eight tables, user-role constraint, foreign keys, uniqueness, `btree_gist` and contract-period exclusion constraint work on PostgreSQL | PHPUnit migration/schema tests and PostgreSQL CI service | None. |
| 2 | Existing users migration remains untouched; new role migration does not grant an unapproved role | Migration tests and review of explicit provisioning behavior | Existing production account assignments require authorized account setup. |
| 3 | Valid/invalid login, session creation, logout invalidation, 30-minute inactivity expiry and role serialization | PHPUnit feature tests with controlled time | None. |
| 4 | Login rate limit rejects excess attempts with documented response and resets/ages according to configured limiter behavior | PHPUnit feature tests against active limiter | None. |
| 5 | CSRF blocks state-changing request without a valid token and accepts it with the token while relevant middleware is enabled | PHPUnit feature test exercising the actual middleware stack | None. |
| 6 | Anonymous protected request returns `401`; an approved role is permitted; a disallowed role receives `403` | PHPUnit authorization tests using only an already-approved role boundary (D-033 directory visibility) without adding a production directory workflow in Slice 1 | None. |
| 7 | Current-user response exposes only approved identity and fixed application role fields | PHPUnit response tests | None. |
| 8 | Sign in, refresh protected route, log out, then verify anonymous API denial | Playwright Chromium flow in CI | None. |
| 9 | Dependency audit covers backend and frontend dependencies; formatting, typecheck, lint, build and ledger checks remain active | GitHub Actions | None. |
| 10 | Homepage and database health pass; anonymous protected API request returns `401` after deployment | `scripts/smoke.sh` in deployment workflow | Authenticated production acceptance uses the four dedicated role accounts in a browser after authorized deployment. |

## Design

- **DS-002 Sign-in** and **DS-013 Application shell** are approved and confirmed. Use their existing mocks and screenshots; do not redraw screens or restart the design interview.
- Use only tokens in `docs/design/DESIGN.md`.
- Cover sign-in default, focus, loading, invalid-credentials error, success/navigation, long text, supported small/large widths, and light/dark themes. Cover DS-013 role variants and responsive layout.
- Compare changed screens against approved light and dark screenshots during build acceptance. DS-003–DS-006 dashboards are out of scope.

## Sequencing

One builder, sequential subplans 1–4. Schema precedes authentication tests and endpoints; API shape precedes frontend hookup; the browser flow exercises the integrated app; smoke evidence follows deployment. No parallel file ownership is proposed. Production deployment verification follows only an authorized merge and deployment.

## Dependencies

- Approved `docs/DATABASE.md`, C-009 and D-002 session model.
- Existing PostgreSQL-backed PHPUnit CI, Laravel session guard, frontend, Caddy routing and deployment smoke workflow.
- Confirmed DS-002 and DS-013 mocks/screenshots.
- Dedicated production test accounts for all four fixed roles; first Head Doctor setup follows the approved server-administrator provisioning process.
- Merge/deployment authorization before production verification; this plan does not authorize either.

## Risks

- Keep the initial schema to the eight named tables; do not pull later roster, attendance or notification tables into Slice 1.
- `shift_staffing_requirements` is the initial configuration relation. Later qualification-link and fallback tables arrive in their roadmap slices; do not invent their behavior here.
- Existing deployed users need explicit, authorized role assignment. Do not silently default accounts to privileged roles or treat unclassified records as authorized.
- Sanctum, CSRF, secure cookies, Caddy routing and SPA origin assumptions must agree across local, CI and production; cover the integrated behavior in browser tests.
- Production test credentials must not be written to source or logs.
- Q-011 continues to bound permissions beyond those already approved. No other workflow permissions are inferred.

## Out of scope

Future dashboards, scheduling and roster workflows, swaps, attendance, payroll, configurable roles/permissions, unresolved authorization decisions, publishing/deployment authorization, and changes to any unresolved Q-entry.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-001 | React/TypeScript/Vite frontend and Laravel REST API in one repository | Defines implementation boundary | Confirmed |
| D-002 | Same-origin Laravel Sanctum session cookies; Caddy routes frontend, API, auth and Reverb on one HTTPS origin | Governs login, cookies and routing | Confirmed |
| D-003 | PostgreSQL stores application records and Laravel queues; Reverb is for in-app notifications | Governs schema engine and existing architecture; no queue/Reverb feature added | Confirmed |
| D-004 | Handwritten API types, PHPUnit response checks and Chromium Playwright | Governs API contract and tests | Confirmed |
| D-007, D-008, D-009 | SHA-tagged CI publishing, guarded SSH deployment and automatic deployment after passing CI on `main` | Production verification depends on this pipeline; no deploy authorization implied | Confirmed |
| D-024 | Exactly four fixed application roles and their hospital mappings | Governs role values and protected access | Confirmed |
| D-026–D-040 | Account provisioning, password reset and first Head Doctor setup rules | Governs initial account setup; only approved Slice 1 provisioning is included | Confirmed |
| D-044 | Approved rest, working-day and scheduled-hours constraints | Schema context for following scheduling slices; Slice 1 adds no scheduling validation behavior | Confirmed |
| D-048 | Versioned multi-role staffing and conditional substitution rules | Governs initial shift configuration schema shape; scheduling behavior remains out of scope | Confirmed |
| D-050 | Brancardier and registrar contracted weekly hours are 40, separate from the 48-hour scheduling cap | Governs contract data and exclusion constraint; no scheduling or payroll behavior added | Confirmed |
| PATTERN-001 | Isolated database-aware health checks | Applies to smoke-check design | Confirmed |
| PATTERN-002 | Smoke checks assert application and database responses | Applies to production smoke coverage | Confirmed |
| C-009 | Laravel API under `/api`, same-origin Sanctum, fixed roles, status/error conventions and handwritten types/tests | Governs endpoints and consumer relationship | Confirmed |
| Q-011 | Other role permissions and password recovery details remain open | Prevents inferred permissions in shell/API | Preserve open |
| Q-003, Q-006, Q-008, Q-013–Q-017 | Unresolved roster-month, attendance, scheduling, code, payroll, chain and notification boundaries | Remain untouched by Slice 1 | Preserve all open Q-entries unchanged |
| DATABASE.md | Approved physical schema and lifecycle; migration work requires its own approved plan | Governs tables and deployed users migration handling | Confirmed |
| Slice 1 roadmap | Auth, protected shell, initial schema, PHPUnit, CI Playwright, dependency audit and production acceptance; 6–8h | Defines outcome and dependencies | Confirmed |
| DAILY-PLAN.md Day 1 | Plan and design inventory only; no application edits | Defines planning scope | Confirmed |
| DS-002, DS-013 | Confirmed sign-in and shared-shell designs | UI implementation references | Confirmed |

### Considered, not applied

- **D-049:** Mutually exclusive planned leave categories. No leave or planning-input behavior is implemented in Slice 1.
- **DS-003–DS-006:** Distinct role dashboards are later work, outside this Slice 1 plan.
- Later schema for occurrences, roster months, planning inputs, attendance, payroll and notifications is deferred to its roadmap slice.

### Assumptions

- None. Existing users without an explicitly authorized role assignment remain unable to authenticate until provisioned.

## Acceptance criteria

- The eight named product tables and `users.application_role` change migrate cleanly against PostgreSQL with approved constraints, including `btree_gist` and the contract-period exclusion constraint.
- The deployed create-users migration is unchanged; existing user records receive no unapproved role or privilege.
- Login, logout, current-user, CSRF and protected-access behavior follow the documented C-009 contract and same-origin Sanctum sessions.
- Login rate limiting is active and tested; password hashes and production secure-cookie settings are verified.
- CSRF tests exercise enabled middleware; server-side tests cover anonymous `401`, approved permitted access and forbidden `403` without expanding approved role permissions.
- DS-002 and DS-013 are implemented against confirmed designs with role-specific shell navigation and responsive variants.
- PHPUnit and Chromium Playwright run in CI; backend and frontend dependency vulnerability audits run in CI; existing PHP, frontend and ledger checks remain active.
- Production smoke checks confirm homepage, database health and anonymous protected access; authenticated live sign-in, refresh and logout are recorded for all four dedicated role accounts after authorized deployment.
- All unresolved Q-entries remain unchanged, and checkpoint evidence is reported honestly.
