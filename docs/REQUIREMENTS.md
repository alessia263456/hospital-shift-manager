# P47 requirements traceability matrix

Sources: [P47 specification](brief.md), project catalog §§2–5 and Lab 2 steps A–I and calendar. The original course PDFs stay local. The [roster](../ROSTER.md) supplies planning data. The [question ledger](agents/OPEN-QUESTIONS.md) tracks hospital-specific rules.

TODO means there is no verified implementation. PARTIAL identifies existing documentary evidence or a subset of a requirement. OK requires an actual code location, named passing test and applicable live evidence. A dash means evidence is pending. The final column describes the verification step unless an actual result is identified.

## December 6, 2026 · Lab 2 A and B

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| LIVE-01 | Reserve P47 by December 6 at 23:59 | TODO | — | — | Verify the reservation on the course selection page. |
| LIVE-02 | Deploy a production hello screen and working login at a stable public HTTPS URL | TODO | — | — | Open the login page, authenticate and access a protected screen. |
| LIVE-03 | Provide a database-aware health endpoint | OK | `backend/bootstrap/app.php` | `test_health_returns_success_when_postgresql_is_reachable`; `test_health_returns_generic_unavailable_response_when_database_fails` | Verified locally at `http://localhost:8000/health` with PostgreSQL running; both tests passed in [post-merge main CI](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47562389829). |
| LIVE-04 | Deploy passing main merges automatically with migrations and persistent data | TODO | — | — | Match deployed image to commit SHA and verify data survives redeploy. |
| LIVE-05 | Protect production sessions and secrets | TODO | — | — | Inspect Secure, HttpOnly, SameSite cookies and CSRF handling. Check server-only environment configuration and production build. |
| LIVE-06 | Run GitHub Actions on push and pull request with a real PostgreSQL service, lint, meaningful tests and ledger lint | OK | `.github/workflows/ci.yml` | PHPUnit health tests, Pint, TypeScript check, Oxlint, Vite build and ledger lint | All jobs passed on the [post-merge `main` push](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47562389829) for merge commit `a66ef0064e6b02c7f946e82651ccf0a73deac194`; all jobs also passed on the [pull request](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47562292338). |
| LIVE-07 | Run live smoke checks after deploy | TODO | — | — | Check health, login page, anonymous protected request (401) and successful test-account sign-in. |

## Milestone 1 · Production deployment implementation

The following implementation evidence describes the M1 branch. SSH account setup and both administrator access paths are verified. The owner-configured public runner firewall rule and GitHub Actions secret/variables are verified. The verified AWS cost alert is complete. GHCR publication and live deployment remain pending; authentication checks remain in M2.

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| M1-01 | Production Laravel and React images build and publish privately with the source SHA | PARTIAL | `backend/Dockerfile.production`, `frontend/Dockerfile`, `.github/workflows/ci.yml` | Both local production image builds passed on 2026-12-06. The first M1 main publication has not run. Package listing returned 403 because the existing CLI token lacks `read:packages`; no new token was created. | Confirm package existence, private visibility, access and image SHA after first main publication. |
| M1-02 | Publish and deploy only after all CI checks pass on `main`; serialize deployments and require initial production approval | PARTIAL | `.github/workflows/ci.yml` (`publish`, `deploy`), GitHub Environment `production` | GitHub API confirmed on 2026-12-06: required reviewer `alessia263456`; self-review prevention setting false; no wait timer; administrator bypass false; only selected branch `main`. Environment secret and variable name lists are empty. `publish` remains main-only and needs backend/frontend/ledger; `deploy` needs publish, is main-only, serialized and references this Environment, so protection pauses before its first step. | After the first successful deployment and live verification, remove the required reviewer so subsequent trusted main pushes deploy automatically. Main branch protection remains a separate policy choice. |
| M1-03 | Preserve Caddy HTTPS, certificates and `www` redirect while routing app/API/health | PARTIAL | `Caddyfile`, `docker-compose.prod.yml`, `deploy/lightsail-deploy.sh` | Prepared Compose validation and Caddy validation passed on 2026-12-06. Active M0 config and both Caddy volumes were backed up and preserved; the active welcome page still returns HTTPS 200 with verified TLS, and `www` redirects with HTTP 301. The deployment script waits for backend/frontend health before Caddy activation and has a first-activation welcome rollback. | After separate deployment approval, activate M1 Caddy routing and verify certificate continuity, redirects, headers and application routes. |
| M1-04 | Persist PostgreSQL data with no published port and restrict database network access | PARTIAL | `docker-compose.prod.yml` (`postgres`, `database`, `postgres_data`) | On 2026-12-06, only PostgreSQL was started. Its health check passed; the new named volume is mounted at `/var/lib/postgresql`; it is attached only to internal network `hospital-shift-manager_database`; no host port is published. | Verify application health and database data survival after an approved restart/redeployment without deleting the volume. |
| M1-05 | Keep production secrets server-only and run migrations before service update | PARTIAL | `.env.production.example`, `deploy/lightsail-deploy.sh`, `docker-compose.prod.yml` | `/home/ubuntu/hospital-shift-manager/.env.production` was created on 2026-12-06, root-owned mode `0600`; a stable APP_KEY and distinct PostgreSQL superuser/app-role passwords were generated on the host and never printed or copied to GitHub/repository. No backend was started and migrations have not run. | Verify runtime secret isolation and successful automatic migrations during separately approved first deployment. |
| M1-06 | Run homepage and database-aware health smoke checks after every deployment | PARTIAL | `scripts/smoke.sh`, `.github/workflows/ci.yml` (`Deploy exact commit image and smoke check`), `deploy/lightsail-deploy.sh` | Simulated healthy responses printed PASS for both checks; simulated unavailable responses printed FAIL and returned nonzero on 2026-12-06. The deployment script now verifies public homepage, database health, HSTS/CSP and `www` redirect before reporting success; this sequence has not run against application images. | On first approved deployment, verify the server's checks and the workflow's external smoke checks pass against `https://grafic-smart.me/` and `/health`. |
| M1-07 | Document manual AWS/GitHub setup, recovery and pre-merge reviews | PARTIAL | `docs/DEPLOY.md` | Server SSH restrictions, protected paths, fresh administrator SSH and owner-confirmed Lightsail browser SSH passed. Owner changed IPv4 TCP 22 to `0.0.0.0/0`; restricted invalid-SHA access rejected before deployment, with container/volume inventories unchanged. The revised command is root-owned at `/usr/local/sbin/p47-deploy`; key/sudo restrictions remain unchanged. GitHub verified repository deployment entries and production Environment protections without reading secret values. | Verify GHCR package access after first publication. `main` has no branch protection; owner decision on PR-required protection remains pending. |
| M1-08 | Set production HSTS and CSP compatible with the SPA, same-origin Sanctum and future Reverb WSS | PARTIAL | `Caddyfile` | Caddy 2.10.2 `caddy validate` passed on 2026-12-06; directives inspected for same-origin assets/API and `wss://grafic-smart.me`. | Inspect response headers after approved deployment; current live server is unchanged. |
| M1-09 | Use a separate non-superuser PostgreSQL runtime role with Laravel migration permissions | PARTIAL | `deploy/postgres-init-app-role.sh`, `docker-compose.prod.yml` | Fresh PostgreSQL 18 tmpfs check and live prepared PostgreSQL check passed on 2026-12-06: all superuser/role-create/database-create flags false; app-role table create/alter/drop passed; role/database creation denied. | Verify Laravel migrations using this role during separately approved first deployment. |
| M1-10 | Configure an AWS cost alert with a verified email recipient | OK | AWS Billing → Budgets (owner-verified) | Owner verified the existing “My Zero-Spend Budget” on 2026-12-06: US$1.00 budget, US$0.00 actual spending, actual-cost alert above US$0.01, and verified email recipient. No new budget was created. | Owner verification satisfies the Lab 2 cost-alert criterion. Recheck if the budget or recipient changes. |

Branch verification record (2026-12-06): frontend typecheck, lint, build to `/tmp`, ledger lint, shell syntax and whitespace checks passed. The ignored `frontend/dist` tree is owned by UID/GID 65534 with standard 755/644 modes; changing ownership was denied by the workspace filesystem. The same build succeeds with `--outDir /tmp/proiect2-frontend-dist`, and no permissions were weakened. Local PHPUnit now takes `DB_HOST` from the execution environment; the documented direct PHPUnit command passed on the ordinary Compose bridge: `OK (2 tests, 5 assertions)`. The GitHub Actions workflow still supplies `127.0.0.1` for its hosted PostgreSQL service and was not changed. The Compose network-allocation issue was resolved after the project owner cleaned unused local networks; no existing volumes were deleted. A fresh PostgreSQL 18 tmpfs Compose instance verified the separate role permission boundaries. Caddy validation passed after HSTS/CSP changes. Outside the sandbox, DNS resolved successfully. Public deployment and image SHA verification remain pending because the site still serves its pre-deployment welcome response.

## P47 functional musts · project sheet

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| FUN-01 | Manage employee roles and qualifications | TODO | — | — | View an employee with a role and qualifications. |
| FUN-02 | Record weekly contracted hours | TODO | — | — | Inspect weekly hours for two contracts. |
| FUN-03 | Record declared availability | TODO | — | — | Declare availability and use it to generate a schedule. |
| FUN-04 | Manage leave | TODO | — | — | Show leave affecting eligibility. |
| FUN-05 | Plan daily shifts with required role and staff count | TODO | — | — | Create a shift with multiple staffing places. |
| FUN-06 | Generate suggested assignments from availability and real rules | TODO | — | — | Show eligible proposals and unfilled places. |
| FUN-07 | Support manual schedule editing | TODO | — | — | Edit a draft assignment. |
| FUN-08 | Publish the roster and notify staff | TODO | — | — | Publish a month with a shortage warning and inspect notifications. |
| FUN-09 | Offer a shift for swap and allow colleague proposals | TODO | — | — | Post an offer, view it from another session and propose an exchange. |
| FUN-10 | Offer a transfer to any eligible colleague | TODO | — | — | Demonstrate an open offer and eligibility checks. See Q-010. |
| FUN-11 | Display offers in real time | TODO | — | — | Open the marketplace in two browsers. |
| FUN-12 | Validate each proposal before manager review | TODO | — | — | Submit an invalid proposal and inspect the conflict. |
| FUN-13 | Approve requests under a deadline | TODO | — | — | Demonstrate manager review and deadline handling. See Q-012. |
| FUN-14 | Keep full assignment history with holder and reason for each change | TODO | — | — | Inspect the history after a transfer. |
| FUN-15 | Handle an unannounced absence and sequential timed offers | TODO | — | — | Mark absence and follow the replacement chain. |
| FUN-16 | Clock in and out by QR or code | TODO | — | — | Demonstrate the selected mechanism once confirmed. |
| FUN-17 | Compare worked and scheduled hours | TODO | — | — | Show both totals for an assignment. |
| FUN-18 | Report overtime | TODO | — | — | Compare a worked example with the confirmed payroll rules. |
| FUN-19 | Export in the accountant-required format | TODO | — | — | Print a PDF and check its contents with payroll. |
| FUN-20 | Show personal calendar | TODO | — | — | Sign in and view own schedule. |
| FUN-21 | Show department calendar | TODO | — | — | Inspect the published roster as an employee. |
| FUN-22 | Show who is on shift now | TODO | — | — | Compare current view with a shift spanning midnight. |
| FUN-23 | Support employee, shift lead, manager and admin | TODO | — | — | Verify protected actions for each role. See Q-011. |

## P47 specific technical requirements

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| TECH-01 | Validate the entire schedule using a pure function | TODO | — | — | Evaluate a proposal that invalidates a different assignment. |
| TECH-02 | Use hand-built test cases per actual rule | TODO | — | — | Run named rule tests and demonstrate a boundary case. |
| TECH-03 | Serve live marketplace updates via SSE or WebSocket | TODO | — | — | Observe a Reverb marketplace event as an authorized employee. |
| TECH-04 | Prevent two simultaneous acceptances of one offer | TODO | — | — | Run concurrent requests against PostgreSQL and show exactly one success. |
| TECH-05 | Persist the replacement chain and recover after restart | TODO | — | — | Restart the worker mid-chain and verify the deadline with simulated time. |
| TECH-06 | Test payroll export on the real roster month against manager calculations | TODO | — | — | Reconcile totals for December 2026 and explain discrepancies. |

## P47 twist · short swap chains

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| TW-01 | Find and propose valid chains of at most three participants when a direct swap fails | TODO | — | — | Show a constructed case where B takes A’s shift and C takes B’s. |
| TW-02 | Validate every link and explain the proposed chain to the manager | TODO | — | — | Inspect the reason and rule results for each link. |
| TW-03 | Enforce minimum rest across midnight and week boundaries | TODO | — | — | Exercise a Sunday-night to Monday-morning case using the confirmed threshold. |
| TW-04 | Check daily hour caps | TODO | — | — | Exercise a boundary from a confirmed rule. |
| TW-05 | Check weekly hour caps | TODO | — | — | Exercise a boundary from a confirmed rule. |
| TW-06 | Check monthly hour caps | TODO | — | — | Exercise a boundary from a confirmed rule. |
| TW-07 | Match qualifications on each shift | TODO | — | — | Reject a chain with one unqualified participant. |
| TW-08 | Apply employer incompatibilities | TODO | — | — | Exercise a confirmed incompatibility or document employer evidence about applicability. |
| TW-09 | Detect and flag previously approved changes invalidated later | TODO | — | — | Approve an exchange, then add conflicting leave. |

## P47 human input and Definition of Done

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| DOD-01 | Interview the real manager on planning, swaps, qualifications, limits, rest and absences | TODO | — | — | Inspect consented dated notes in root INTERVIEW.md. |
| DOD-02 | Interview three employees about adoption | TODO | — | — | Inspect three genuine interview records. |
| DOD-03 | Obtain one real anonymized monthly roster and load it live | PARTIAL | ROSTER.md:1 | — | Compare the live December roster with the transcription. |
| DOD-04 | At least five real employees or colleagues in role complete swaps on live | TODO | — | — | Review anonymized evidence of completed swaps. |
| DOD-05 | Test every rule | TODO | — | — | Link named passing tests to each confirmed rule. |
| DOD-06 | Find a short swap chain in a constructed test | TODO | — | — | Run the named chain test. |
| DOD-07 | Test simultaneous acceptances | TODO | — | — | Show exactly one winner in the integration test. |
| DOD-08 | Match real-month payroll to the manager’s manual result or explain differences | TODO | — | — | Inspect calculation, export and reconciliation. |
| DOD-09 | Obtain manager rule validation and record feedback | TODO | — | — | Read dated feedback in INTERVIEW.md. |

## Catalog common requirements and Lab 2 delivery gates

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| COM-01 | Install Graffino base rules, glossary and knowledge ledger | PARTIAL | AGENTS.md:1 | — | Run ledger-lint.py in CI. |
| COM-02 | Document backend API and register C-entry | PARTIAL | docs/API.md:1 | — | Compare implemented routes and examples with C-001. |
| COM-03 | Version relational migrations with at least six genuinely related tables | TODO | — | — | Inspect schema and apply migrations to an empty PostgreSQL database. |
| COM-04 | Seed real anonymized data | TODO | — | — | Compare seeded data with ROSTER.md. |
| COM-05 | Start all local services with docker compose up | OK | `compose.yaml` | `docker compose up --build -d` | Verified locally: frontend, Laravel API and PostgreSQL reached running/healthy state. |
| COM-06 | Implement hashed passwords and server-checked role permissions | TODO | — | — | Exercise protected routes for each role, including 401 and 403 cases. |
| COM-07 | Validate all input and protect against SQL injection and XSS | TODO | — | — | Exercise invalid inputs and safe rendering in a live demonstration. |
| COM-08 | Provide at least ten meaningful unit and integration tests including four for business rules or twist | TODO | — | — | Inspect assertions and green CI. |
| COM-09 | Maintain public GitHub repository created with gh and 25 descriptive commits across at least eight days | TODO | — | — | Inspect repository and history. |
| COM-10 | Write root README with scope, five-minute local setup, variables, .env.example, architecture diagram, live URL and implementation status | PARTIAL | `README.md`, `.env.example` | Local Compose setup instructions verified | Live URL is pending deployment. |
| COM-11 | Complete root SUBMISSION.md with evidenced DoD self-check | TODO | — | — | Verify each reference and use dedicated test accounts for each role. |
| COM-12 | Record at least eight approved decisions with rationale, alternatives and verifiable evidence | PARTIAL | docs/agents/DECISIONS.md:1 | — | Seven entries exist. Review real evidence as implementation proceeds. |
| COM-13 | Maintain root AI_LOG.md with at least ten genuine entries | TODO | — | — | Inspect dated requests, outputs, corrections and lessons. |
| COM-14 | Support responsive views, keyboard navigation, labels and contrast | TODO | — | — | Check core workflows at mobile width and by keyboard. |
| COM-15 | Protect secrets, rate-limit authentication and apply Lab 2 security checks before merge | PARTIAL | `.gitignore`, `backend/.dockerignore`, `frontend/.dockerignore`, `Caddyfile`, `docker-compose.prod.yml`, `deploy/postgres-init-app-role.sh` | Local review verifies credential exclusions, backend secret isolation, HSTS/CSP configuration and non-superuser database privileges. Composer audit found no advisories; frontend install audit reported 0 vulnerabilities. | Verify production file ownership/modes, SSH restrictions, firewall, GHCR access, live headers and runtime role during approved setup. Authentication rate limiting, Reverb privacy and hospital transaction controls remain pending by milestone scope. |
| COM-16 | Run required workers and scheduled jobs in production | TODO | — | — | Observe execution and restart recovery on the live service. |
| COM-17 | Document personal project variables, client vocabulary and decision rationale | TODO | — | — | Cross-check README, CONTEXT.md and decision ledger. |
| COM-18 | Collect consented human input by December 10 and live client demo feedback by December 20 | TODO | — | — | Check authentic dated evidence and changed decisions. |
| COM-19 | Meet December 13 at 23:59 checkpoint | TODO | — | — | Verify live, green CI, initial schema diagram and migrations, task list, three decisions including one interview-backed, approved twist plan, three commit days and first AI log entries. |
| COM-20 | Submit by January 10 at 23:59 with green CI, Classroom links and narrated 3–5 minute live demo | TODO | — | — | Check submission package and pre-deadline commit. |
| COM-21 | Respond to evaluation and demonstrate independently | TODO | — | — | Prepare RESPONSE.md by January 13 and demonstrate live explanation and an unaided change at presentation. |
