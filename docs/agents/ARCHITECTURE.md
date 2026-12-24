# Architecture — proiect2

<!-- graffino-agentic:begin v1 -->
> How this repo is built, generated from the code at backfill and kept current by
> whoever changes the structure. The code wins: when this page is wrong, fix it.
<!-- graffino-agentic:end -->

## Planned application behavior

- The approved PostgreSQL relational schema, ER diagrams, table lifecycles, dependencies and unresolved boundaries are documented in [the database architecture](../DATABASE.md). Product migrations provide employee, qualification, contract, versioned shift-configuration, requirement-qualification, dated-occurrence and place tables. D-060 and C-014 govern configurable counts, shared Infirmier/Îngrijitor eligibility, versioning, draft reconciliation and occurrence APIs. Slice 3A uses a `CalendarClassificationProvider` boundary; Slice 3B supplies its holiday and closure implementation. Any schema change requires an approved `/plan`.
- Laravel owns scheduling inputs, authorization, persistence, lifecycle and the independent whole-roster validator. A private, pinned Python 3.12.16 / OR-Tools 9.15.6755 CP-SAT sidecar solves the complete month-wide scheduling optimization over a canonical, fingerprinted request; only Laravel can access it over the private solver network. Laravel validates every result before persistence. The roster lifecycle stores immutable run provenance, stable place-key assignments, temporary manual overages, append-only assignment history, draft undo actions and isolated published revisions. A dedicated operator-mapped seed imports December 2026 source assignments and C/L/E inputs with imported provenance; reset clears eligible generated holders without changing manual/imported assignments or planning inputs. Preparation uses one atomic input/assignment save; generated drafts and revisions persist validated edits automatically. Mutations serialize on the roster row and recheck cutoff/version state before commit. Hard scheduling constraints remain enforced; publication also enforces configured staffing capacity.
- The Slice 5A whole-roster validator checks every supplied occurrence, including manually created closure-date occurrences. The callable Slice 5B monthly occurrence creator skips closure dates, adds only missing configured occurrences and preserves existing occurrences; the 5C generation flow calls it for the selected month (D-070).
- Scheduled-hour caps use configured shift durations unaffected by daylight-saving changes; allocate those hours at Europe/Bucharest local week/month boundaries without changing the configured total. Actual timestamps and elapsed time govern rest and overlap (D-044, D-069).
- The scheduling model includes relevant boundary assignments and evaluates cross-month restrictions using actual shift timestamps. See D-044 and D-066–D-070 for approved scheduling and lifecycle rules.
- Prezență stores attendance against the employee and source assignment ID, with a JSON assignment snapshot and roster version so later roster edits cannot silently reassign history. Head Nurse corrections append before/after values and increment attendance version; later Pontaj work can detect post-snapshot corrections. Admin-only shared-code storage is encrypted and daily rotation/estimation run through Laravel's scheduler. See D-028, D-029, D-042–D-043, D-081 and D-099. Pontaj remains unimplemented.
- The React roster grid shows employees in rows and days in columns. DS-008 keeps preparation instruments, direct assignment editing, autosaved drafts, undo, reset and separate published revisions in the existing application shell and design system.
- Reverb delivers live in-app updates. Staff see pending replacement requests when they reopen P47. No external notification channels are planned.
- Payroll receives a printed report. P47 generates the PDF. Payroll staff will confirm the fields and layout.

## Current foundation

- `frontend/` is the standalone React, strict TypeScript, Vite and Tailwind application.
- `backend/` is the Laravel REST API. Application routes are registered under `/api`; the operational `GET /health` route is outside browser session middleware and checks PostgreSQL with a minimal query. Product models/controllers cover authentication, acceptance-account provisioning, employee directory/profile, qualification catalogue, contract hours, shift configuration, dated occurrences and the C-017 monthly roster lifecycle API. Holiday/closure classification remains the Slice 3B provider dependency.
- `compose.yaml` runs the frontend, API, PostgreSQL and private solver for local development. PostgreSQL data uses a named Docker volume. The solver has no public port or frontend network attachment; Laravel is its only application caller.
- `.github/workflows/ci.yml` runs PHPUnit against a PostgreSQL service, PHP formatting, frontend type checking/lint/build and ledger validation.
- Authentication, hospital workflows, Reverb runtime and queue workers are not implemented in Milestone 1.

## Production hosting

Deploy P47 with `docker-compose.prod.yml` on one AWS Lightsail instance. The project owner selected Lightsail for simpler infrastructure management and predictable monthly costs.

Run PostgreSQL in Docker Compose on the same instance. Store its data in the persistent `hospital-shift-manager_postgres_data` Docker volume with no published host port, on a private internal network reachable by the backend only. The PostgreSQL initialization superuser is kept in the database container; Laravel connects as a separate non-superuser role with permissions to run migrations and manage its tables. Support manual backups with `pg_dump` when needed. Off-instance backups are deferred.

Use one HTTPS origin in production. Serve the standalone React frontend at `/` and route `/api` requests to Laravel. The `/health` endpoint is routed to Laravel and checks database availability.

Use the existing Caddy service as the public reverse proxy. Preserve its `/data` and `/config` certificate volumes, HTTPS automation and `www` to apex redirect. Route `/` to the Nginx frontend image and `/api` plus `/health` to the Apache Laravel image. Add HSTS and a restrictive CSP for same-origin assets and API requests, including same-origin WSS for future Reverb. Reverb runtime remains out of scope.

GitHub Actions runs CI for pushes and pull requests. After all backend, solver, frontend and ledger jobs pass on `main`, it publishes SHA-tagged GHCR images, then serially deploys that SHA over strict-host-key SSH using the restricted D-008 deployment account. The solver image is included in the production Compose deployment on a private network accessible only to Laravel. The server runs migrations before updating services and the workflow runs public homepage and database health smoke checks after deployment. Production secrets remain in the root-only server environment file. The owner manually verified the GHCR packages are private and repository Actions access is granted.

## Verified production state · 2026-12-06

M1 commit `94c47b47d887253c7538a002201233e0bc1f0819` is live at
`https://grafic-smart.me`. Deployment run
[47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686),
rerun attempt 4, pulled both SHA-tagged images, completed migrations before
activating Caddy, and reported healthy PostgreSQL, backend and frontend. Public
homepage, database-aware health, HSTS, CSP and the `www` redirect passed smoke
checks. Existing PostgreSQL and Caddy volumes remain in use. The production
Environment has no required reviewer and is restricted to `main`; administrator
bypass is disabled. CI, GHCR publication and production deployment run
automatically after passing checks on `main`. The owner retains release control
through PR review and merge, though `main` has no branch protection and direct
pushes can bypass that process. The owner manually verified private GHCR package
visibility and repository Actions access. The automatic post-PR-merge deployment
was verified in run [47670082923](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47670082923) for SHA
`f10158981e10437d681142fbae7659b14cc7193d`; CI, publication, service health and
external smoke checks passed without manual Environment approval. The separate
Login and other M2 authentication behavior are not implemented.
