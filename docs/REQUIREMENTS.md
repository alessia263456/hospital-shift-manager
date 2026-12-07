# P47 requirements traceability matrix

Sources: [P47 specification](brief.md), project catalog §§2–5 and Lab 2 steps A–I and calendar. The original course PDFs stay local. The [roster](../ROSTER.md) supplies planning data. The [question ledger](agents/OPEN-QUESTIONS.md) tracks hospital-specific rules.

TODO means there is no verified implementation. PARTIAL identifies existing documentary evidence or a subset of a requirement. OK requires an actual code location, named passing test and applicable live evidence. A dash means evidence is pending. The final column describes the verification step unless an actual result is identified.

## December 6, 2026 · Lab 2 A and B

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| LIVE-01 | Reserve P47 by December 6 at 23:59 | TODO | — | — | Verify the reservation on the course selection page. |
| LIVE-02 | Deploy a production hello screen and working login at a stable public HTTPS URL | PARTIAL | `Caddyfile`, `backend/bootstrap/app.php` | — | `https://grafic-smart.me/` returns the M1 homepage over HTTPS. Login and protected-screen access remain M2 work. |
| LIVE-03 | Provide a database-aware health endpoint | OK | `backend/bootstrap/app.php` | `test_health_returns_success_when_postgresql_is_reachable`; `test_health_returns_generic_unavailable_response_when_database_fails` | Both tests passed in [post-merge main CI](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47562389829); production `https://grafic-smart.me/health` returned healthy after deployment run [47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686). |
| LIVE-04 | Deploy passing main merges automatically with migrations and persistent data | OK | `.github/workflows/ci.yml`, `deploy/lightsail-deploy.sh`, `docker-compose.prod.yml` | PR #3 merge commit `f10158981e10437d681142fbae7659b14cc7193d` passed backend, frontend and ledger CI; both SHA-tagged GHCR images published; deployment run [47670082923](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47670082923) ran automatically without Environment approval. Migrations reported “Nothing to migrate”; PostgreSQL, backend and frontend were healthy. | Deployment activated Caddy after application health checks. Public HTTPS homepage, database-aware `/health`, HSTS, CSP, `www` redirect and external homepage/database smoke tests passed. Both running app images use the merge SHA. PostgreSQL restart/data-survival test remains unexecuted and is tracked separately under M1-04. |
| LIVE-05 | Protect production sessions and secrets | PARTIAL | `.env.production.example`, `docker-compose.prod.yml`, `Caddyfile` | Production env file verified root-owned mode `0600`; exposed database passwords rotated in place; `APP_KEY` preserved; runtime database authentication verified without displaying credentials. | HSTS/CSP and server-only secrets are verified. Secure session-cookie and CSRF behavior require M2 authentication implementation. |
| LIVE-06 | Run GitHub Actions on push and pull request with a real PostgreSQL service, lint, meaningful tests and ledger lint | OK | `.github/workflows/ci.yml` | PHPUnit health tests, Pint, TypeScript check, Oxlint, Vite build and ledger lint | All jobs passed on the [post-merge `main` push](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47562389829) for merge commit `a66ef0064e6b02c7f946e82651ccf0a73deac194`; all jobs also passed on the [pull request](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47562292338). |
| LIVE-07 | Run live smoke checks after deploy | PARTIAL | `scripts/smoke.sh`, `.github/workflows/ci.yml` | Workflow external smoke passed homepage and database-aware health checks for the deployed SHA. | Login page, anonymous protected request (401) and successful test-account sign-in remain M2 checks. |

## Milestone 1 · Production deployment implementation

M1 production evidence includes the initial deployment run [47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686) for `94c47b47d887253c7538a002201233e0bc1f0819` and the automatic post-PR-merge deployment run [47670082923](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47670082923) for `f10158981e10437d681142fbae7659b14cc7193d`. The initial deployment used the production Environment approval gate. The final Environment has no required reviewer, administrator bypass disabled, and a `main`-only deployment branch policy. The owner manually verified both GHCR packages are private and repository Actions access is granted; both images pulled successfully in both deployment runs. The available CLI token still lacks `read:packages`, so CLI package listing was not used as verification. Authentication checks remain M2 work.

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| M1-01 | Production Laravel and React images build and publish privately with the source SHA | OK | `backend/Dockerfile.production`, `frontend/Dockerfile`, `.github/workflows/ci.yml` | Production images were published by CI and both SHA-tagged images pulled successfully in run [47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686) for `94c47b47d887253c7538a002201233e0bc1f0819`. The owner manually verified both packages are private and repository Actions access is granted. | Deployed image SHA and private visibility/access verified; package-listing CLI scope limitation is documented and was not treated as contrary evidence. |
| M1-02 | Publish and deploy only after all CI checks pass on `main`; keep production deployment main-only and serialized | OK | `.github/workflows/ci.yml` (`publish`, `deploy`), GitHub Environment `production` | PR #3 merge commit `f10158981e10437d681142fbae7659b14cc7193d` passed backend, frontend and ledger CI; run [47670082923](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47670082923) published and deployed automatically without manual Environment approval. Read-only Environment verification confirms no required reviewer, administrator bypass disabled, and `main` only. | Automatic publication/deployment and deployed SHA were verified; GitHub concurrency serializes deployments. `main` is not branch-protected, so owner PR review is a process rather than an enforced restriction. |
| M1-03 | Preserve Caddy HTTPS, certificates and `www` redirect while routing app/API/health | OK | `Caddyfile`, `docker-compose.prod.yml`, `deploy/lightsail-deploy.sh` | Live HTTPS homepage, database-aware health, HSTS, CSP and `www` redirect passed after activation. Existing Caddy data/config volumes and certificate mounts were preserved. | Public checks passed in deployment run [47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686); active M1 Caddy routing serves `grafic-smart.me`. |
| M1-04 | Persist PostgreSQL data with no published port and restrict database network access | PARTIAL | `docker-compose.prod.yml` (`postgres`, `database`, `postgres_data`) | PostgreSQL is healthy on the internal database network with no published port; the existing persistent volume remained mounted through credential rotation and deployment. | Volume preservation is verified; a separate restart/data-survival check has not been recorded. |
| M1-05 | Keep production secrets server-only and run migrations before service update | OK | `.env.production.example`, `deploy/lightsail-deploy.sh`, `docker-compose.prod.yml` | `.env.production` is root-owned mode `0600`; exposed database passwords were rotated in place and authentication checked without outputting values; APP_KEY was preserved. Deployment migrations succeeded (`Nothing to migrate`) before app service activation. | Runtime backend health and database-aware health passed after recreation. No credentials were added to GitHub or repository files. |
| M1-06 | Run homepage and database-aware health smoke checks after every deployment | OK | `scripts/smoke.sh`, `.github/workflows/ci.yml` (`Deploy exact commit image and smoke check`), `deploy/lightsail-deploy.sh` | The deployed run passed server and external homepage plus database-aware health checks. HSTS/CSP and `www` redirect checks also passed. | Run [47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686), attempt 4, against `https://grafic-smart.me/` and `/health`. |
| M1-07 | Document manual AWS/GitHub setup, recovery and pre-merge reviews | OK | `docs/DEPLOY.md` | Setup, rollback, incident and deployment evidence are documented. SSH restrictions, protected paths, admin access, fixed command, Environment approval gate, private GHCR packages and repository Actions access were verified. | Workflow GHCR pull/deploy access succeeded; main branch protection is not asserted as verified. |
| M1-08 | Set production HSTS and CSP compatible with the SPA, same-origin Sanctum and future Reverb WSS | OK | `Caddyfile` | Live HTTPS responses contain HSTS and CSP; active Caddy routing and frontend/API health checks pass. | Verified by deployment workflow live smoke checks on `grafic-smart.me`. |
| M1-09 | Use a separate non-superuser PostgreSQL runtime role with Laravel migration permissions | OK | `deploy/postgres-init-app-role.sh`, `docker-compose.prod.yml` | Live role flags and permission boundaries were verified; Laravel migrations completed with the runtime role during deployment. | Run [47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686) completed migration step successfully. |
| M1-10 | Configure an AWS cost alert with a verified email recipient | OK | AWS Billing → Budgets (owner-verified) | Owner verified the existing “My Zero-Spend Budget” on 2026-12-06: US$1.00 budget, US$0.00 actual spending, actual-cost alert above US$0.01, and verified email recipient. No new budget was created. | Owner verification satisfies the Lab 2 cost-alert criterion. Recheck if the budget or recipient changes. |

Branch verification record (2026-12-06): frontend typecheck, lint, build to `/tmp`, ledger lint, shell syntax and whitespace checks passed. The ignored `frontend/dist` tree is owned by UID/GID 65534 with standard 755/644 modes; changing ownership was denied by the workspace filesystem. The same build succeeds with `--outDir /tmp/proiect2-frontend-dist`, and no permissions were weakened. Local PHPUnit now takes `DB_HOST` from the execution environment; the documented direct PHPUnit command passed on the ordinary Compose bridge: `OK (2 tests, 5 assertions)`. The GitHub Actions workflow still supplies `127.0.0.1` for its hosted PostgreSQL service and was not changed. The Compose network-allocation issue was resolved after the project owner cleaned unused local networks; no existing volumes were deleted. A fresh PostgreSQL 18 tmpfs Compose instance verified the separate role permission boundaries. Caddy validation passed after HSTS/CSP changes. Outside the sandbox, DNS resolved. Production deployment, image SHA, health, security headers and redirect verification completed successfully in run [47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686). Automatic production deployment without manual Environment approval was verified after PR #3 merged in run [47670082923](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47670082923); M2 authentication remains pending.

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
| FUN-09 | Offer a shift for a named-colleague swap or open swap and allow colleague proposals | TODO | D-023 | Post an offer, view it from another session in real time and submit a proposal. |
| FUN-10 | Offer an illness-only transfer without a reciprocal shift to eligible colleagues | TODO | D-023 | Demonstrate an open illness transfer and proposal eligibility checks. |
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
| TW-03 | Enforce minimum rest across midnight and week boundaries | TODO | — | — | Test 24 hours between start times after 8-hour shifts, 24 hours from the end of any 12-hour shift, and the 48-hour break after five consecutive days; include week and month boundaries (D-020). |
| TW-04 | Check daily hour caps | TODO | — | — | Reject more than one shift per roster day (D-020). |
| TW-05 | Check weekly hour caps | TODO | — | — | Explicit weekly-hour maximum remains unresolved (Q-008); do not assume 40 hours or five shifts per calendar week. |
| TW-06 | Check monthly hour caps | TODO | — | — | Exercise a boundary from a confirmed rule. |
| TW-07 | Match qualifications on each shift | TODO | — | — | Reject a chain with one unqualified participant. |
| TW-08 | Apply employer incompatibilities | TODO | — | — | Exercise a confirmed incompatibility or document employer evidence about applicability. |
| TW-09 | Detect and flag previously approved changes invalidated later | TODO | — | — | Approve an exchange, then add conflicting leave. |

## P47 human input and Definition of Done

| ID | Requirement | Status | Code (file:line) | Test (name) | Live proof (URL or step) |
|---|---|---|---|---|---|
| DOD-01 | Interview the real manager on planning, swaps, qualifications, limits, rest and absences | OK | `INTERVIEW.md:1-268` | — | Dated manager interview and recorded agreement to notes and project use. |
| DOD-02 | Interview three employees about adoption | OK | `INTERVIEW.md:270-628` | — | Three dated employee interviews with recorded agreement to notes and project use. |
| DOD-03 | Obtain one real anonymized monthly roster and load it live | PARTIAL | ROSTER.md:1 | — | Compare the live December roster with the transcription. |
| DOD-04 | At least five real employees or colleagues in role complete swaps on live | TODO | — | — | Review anonymized evidence of completed swaps. |
| DOD-05 | Test every rule | TODO | — | — | Link named passing tests to each confirmed rule. |
| DOD-06 | Find a short swap chain in a constructed test | TODO | — | — | Run the named chain test. |
| DOD-07 | Test simultaneous acceptances | TODO | — | — | Show exactly one winner in the integration test. |
| DOD-08 | Match real-month payroll to the manager’s manual result or explain differences | TODO | — | — | Inspect calculation, export and reconciliation. |
| DOD-09 | Obtain manager rule validation and record feedback | TODO | — | — | Read dated feedback in INTERVIEW.md. |

## Interview-discovered hospital requirements

| ID | Requirement | Status | Evidence | Remaining verification |
|---|---|---|---|---|
| HOSP-01 | Calculate the optional shift premium from the published roster per calendar month using a minimum 5/5/5 morning/afternoon/night pattern, reduced to 4/4/4 when leave is at least five days | TODO | `INTERVIEW.md:266-268`; D-012, D-021 | Reconcile eligibility for the real month with the manager's payroll result. |
| HOSP-02 | Assign fixed Shift Lead permissions to the Head Nurse and fixed Manager permissions to the Head Doctor; either role may approve a shift change, with one approval sufficient; Admin may create employee accounts and reset standard employee passwords | TODO | D-024–D-027; project owner answers to Q-011 and questions 93–94 on 2026-12-07 | Verify listed permissions; confirm remaining Admin permissions and account-recovery procedures separately. |
| HOSP-03 | Record hospital-approved leave in P47 through the Head Nurse, without an employee leave-request workflow | TODO | D-015; project owner answer to Q-008 on 2026-12-07 | Confirm the existing leave-approval process with the hospital manager. |
| HOSP-04 | Record each employee's available/unavailable dates and preferred shifts for each roster month, entered by the Head Nurse; block assignments on unavailable dates and rerun generation after a Head Nurse update | TODO | D-016, D-018, D-019; project owner answers to Q-008 on 2026-12-07 | Verify unavailable dates block generation and that updating an entry allows a fresh generation attempt. |
| HOSP-05 | Report planned hours from the published roster and actual hours from attendance, show their difference, and avoid automatic pay/deduction adjustments | TODO | D-021; project owner answer to Q-014 on 2026-12-07 | Confirm discrepancy treatment and reconcile the actual month with the manager's payroll result. |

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
| COM-10 | Write root README with scope, five-minute local setup, variables, .env.example, architecture diagram, live URL and implementation status | PARTIAL | `README.md`, `.env.example` | README documents scope, local setup, environment template, architecture, implementation status and live URL. | The live URL and M1 homepage are verified; retain PARTIAL pending a complete checklist review of all README criteria. |
| COM-11 | Complete root SUBMISSION.md with evidenced DoD self-check | TODO | — | — | Verify each reference and use dedicated test accounts for each role. |
| COM-12 | Record at least eight approved decisions with rationale, alternatives and verifiable evidence | PARTIAL | docs/agents/DECISIONS.md:1 | — | Seven entries exist. Review real evidence as implementation proceeds. |
| COM-13 | Maintain root AI_LOG.md with at least ten genuine entries | TODO | — | — | Inspect dated requests, outputs, corrections and lessons. |
| COM-14 | Support responsive views, keyboard navigation, labels and contrast | TODO | — | — | Check core workflows at mobile width and by keyboard. |
| COM-15 | Protect secrets, rate-limit authentication and apply Lab 2 security checks before merge | PARTIAL | `.gitignore`, `backend/.dockerignore`, `frontend/.dockerignore`, `Caddyfile`, `docker-compose.prod.yml`, `deploy/postgres-init-app-role.sh` | Credential exclusions, server-only env file mode, in-place credential rotation, HSTS/CSP, SSH restrictions and non-superuser database permissions have production evidence. Composer audit found no advisories; frontend install audit reported 0 vulnerabilities. | Authentication rate limiting, session/CSRF protections, Reverb privacy and hospital transaction controls remain pending by milestone scope. |
| COM-16 | Run required workers and scheduled jobs in production | TODO | — | — | Observe execution and restart recovery on the live service. |
| COM-17 | Document personal project variables, client vocabulary and decision rationale | TODO | — | — | Cross-check README, CONTEXT.md and decision ledger. |
| COM-18 | Collect consented human input by December 10 and live client demo feedback by December 20 | PARTIAL | `INTERVIEW.md:1-5,270-273,390-393,510-513` | — | Dated consented manager and three employee interviews are recorded; live client demo feedback remains pending. |
| COM-19 | Meet December 13 at 23:59 checkpoint | TODO | — | — | Verify live, green CI, initial schema diagram and migrations, task list, three decisions including one interview-backed, approved twist plan, three commit days and first AI log entries. |
| COM-20 | Submit by January 10 at 23:59 with green CI, Classroom links and narrated 3–5 minute live demo | TODO | — | — | Check submission package and pre-deadline commit. |
| COM-21 | Respond to evaluation and demonstrate independently | TODO | — | — | Prepare RESPONSE.md by January 13 and demonstrate live explanation and an unaided change at presentation. |
