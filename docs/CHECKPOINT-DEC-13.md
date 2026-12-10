# December 13 checkpoint evidence

**Reviewed:** 2026-12-09
**Overall status:** Pending. Slice 1 code, schema, authentication and shell are implemented and tested on the local feature branch. The branch is not merged or deployed; live acceptance and the production checkpoint remain pending. Do not report the checkpoint as complete.

Statuses describe evidence available in the repository or verified during this review. A passing CI/deployment or production foundation does not imply the missing product features are done.

## Completed

| Requirement | Evidence |
|---|---|
| LIVE-01 P47 reservation | `docs/REQUIREMENTS.md` records owner confirmation and the supplied course-page screenshot evidence; personal details are intentionally not stored. |
| Recorded human input | `INTERVIEW.md` contains one dated manager interview and three dated employee interviews with consent recorded. The requirements matrix records DOD-01 and DOD-02 as OK. |
| At least three decisions, including one interview-backed decision | Approved entries include D-002, D-003 and D-010. D-010 cites the Head Doctor interview (`INTERVIEW.md:17-19,45-57,96-102`). |
| Approved twist plan | The approved `docs/agents/plans/p47-implementation-roadmap.md` contains a bounded short-chain search task, test cases and Slice 12 integration. This completes the planning-evidence item only; all TW-01–TW-09 implementation evidence remains TODO in `docs/REQUIREMENTS.md`. |
| Task list | `docs/DAILY-PLAN.md` is the approved, sequenced daily task checklist derived from the roadmap. |
| Day 1 design review | The project owner reports reviewing the designs. `docs/design/registry.yaml` records DS-002 and DS-013 as approved, with their repository mocks and screenshots available. |
| Slice 1 implementation | The approved account/schema foundation, Sanctum session contract and DS-002/DS-013 shell are merged and deployed. Local tests and all main CI/deployment checks pass; authenticated production acceptance for four roles remains pending dedicated accounts. |
| Three commit days | Git history includes commits dated 2026-12-05, 12-06, 12-07, 12-08 and 12-09. This exceeds the three-day checkpoint threshold. |
| Green CI and ledger lint | Main CI run [48407323162](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48407323162), SHA `068765517db359ba790159d92fb90d78b565fedb`, completed successfully on 2026-12-09. Backend (PostgreSQL PHPUnit and Pint), frontend (TypeScript, Oxlint, Vite build, Chromium Playwright and dependency audit), ledger, publish, deployment and production smoke jobs passed. |
| Production deployment | Slice 1 is deployed at SHA `068765517db359ba790159d92fb90d78b565fedb`. Main CI run [48407323162](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48407323162) completed successfully, including SHA-tagged image publication, deployment and smoke checks. The first deployment smoke identified stale prepared Caddy routing for session-auth paths; follow-up PR #8 added frontend Nginx routing and the successful deployment verified CSRF bootstrap. |
| Initial AI_LOG entries | `AI_LOG.md` contains five dated entries covering 2026-12-06 through 2026-12-09, including the owner's new 2026-12-09 entry. The later COM-13 requirement for ten entries is separate and remains incomplete. |

## Partially completed

| Requirement | Evidence and remaining work |
|---|---|
| LIVE-02 production hello screen and login | Deployed homepage and anonymous protected API checks pass, and Sanctum CSRF bootstrap returns HTTP 204. Authenticated production role sign-in remains pending dedicated test accounts. |
| LIVE-05 session and secret protections | Sanctum CSRF, secure production cookies, 30-minute inactivity expiry and login rate limiting are implemented and covered by PostgreSQL PHPUnit tests. Production CSRF bootstrap and anonymous protected access pass; authenticated session expiry has not been exercised against production. |
| LIVE-07 post-deploy smoke checks and per-role sign-in | `scripts/smoke.sh` passed against production (homepage, database health, CSRF 204, anonymous `401`). The Chromium acceptance suite covers all four roles but requires dedicated role accounts, which are not configured. |
| Current Slice 1 CI coverage | Main run [48407323162](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48407323162) passed backend, frontend/Chromium, ledger, image publication, deployment and smoke jobs. The PR validation runs for #7 and #8 passed backend, frontend/Chromium, dependency audits and ledger jobs. |

## Pending

| Requirement | Evidence and remaining work |
|---|---|
| Authenticated production acceptance (LIVE-02, LIVE-07, COM-06, COM-24) | Production smoke verifies CSRF bootstrap (`204`) and anonymous protected access (`401`). The four browser sign-in, session refresh, protected access and logout cases were not run. D-052 now authorizes four fixed-role Artisan commands for dedicated acceptance accounts. The implementation and local command tests are pending review and deployment; no production accounts were created and no production user records were inspected. |
| Full checkpoint | COM-19 remains TODO until live login and protected access, product schema and all applicable evidence are complete. |

## Verification notes

- Latest CI/deployment run: [48407323162](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48407323162), deployed SHA `068765517db359ba790159d92fb90d78b565fedb`; backend, frontend (including Chromium), ledger, publish and deploy jobs succeeded.
- Live checks performed 2026-12-09 against SHA `068765517db359ba790159d92fb90d78b565fedb`: homepage served application HTML; `/health` returned HTTP 200 with `status=ok`; `/sanctum/csrf-cookie` returned HTTP 204; anonymous `/api/user` returned HTTP 401. The deployment job also confirmed internal backend/frontend health, HTTPS headers and the `www` redirect.
- Slice 1 local checks on 2026-12-09: PostgreSQL PHPUnit 32 tests / 196 assertions, including seven focused session-authentication tests / 42 assertions; Pint 39 files; Playwright Chromium 10 passed (4 production-account cases skipped without dedicated production credentials); Composer and npm audits found no advisories; TypeScript, Oxlint and Vite build passed; ledger lint passed. The review found and fixed the frontend's mismatch with the documented current-user response (`data.application_role`) and two DS-013 visual differences (header account icon and footer alignment). Four regenerated DS-013 light/dark wide/compact screenshots were visually reviewed. The ignored `frontend/dist` directory's inaccessible ownership was cleared through a root container without changing tracked files; the final build used `/tmp/proiect2-frontend-dist`.
- The owner reports completing the DS-002/DS-013 design review and authored the 2026-12-09 AI_LOG entry. No AI_LOG entry was written on the owner's behalf. Existing unresolved Q-entries were left unchanged.
- Production account review: D-026–D-040 and D-051 were read before D-052 was approved. `backend/routes/api.php` has no Admin employee-creation endpoint. No E2E account variables are available locally and no role-test credential secrets are configured in the GitHub production environment. No production passwords were generated because the D-052 commands have not been deployed and run. After an authorized deployment and provisioning, credentials must be made available securely to the test process as `E2E_EMPLOYEE_EMAIL` / `E2E_EMPLOYEE_PASSWORD`, `E2E_HEAD_NURSE_EMAIL` / `E2E_HEAD_NURSE_PASSWORD`, `E2E_HEAD_DOCTOR_EMAIL` / `E2E_HEAD_DOCTOR_PASSWORD`, and `E2E_ADMIN_EMAIL` / `E2E_ADMIN_PASSWORD`, plus `E2E_BASE_URL=https://grafic-smart.me`. Do not send passwords in chat. The browser suite tests sign-in, session refresh, protected access and logout only.
- D-052 was approved on 2026-12-10 for four fixed-role acceptance provisioning commands. Local implementation tests pass (13 focused cases / 67 assertions; full backend suite 45 tests / 263 assertions); production deployment, provisioning and authenticated acceptance remain pending authorization and execution. D-040's initial Head Doctor command remains in place. No passwords or production user records were created or inspected.
