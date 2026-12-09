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
| Slice 1 local implementation | The feature branch includes the approved schema, Sanctum session contract and DS-002/DS-013 shell. PostgreSQL PHPUnit, Chromium, static checks and dependency audits passed locally; branch and production acceptance remain pending. |
| Three commit days | Git history includes commits dated 2026-12-05, 12-06, 12-07, 12-08 and 12-09. This exceeds the three-day checkpoint threshold. |
| Green CI and ledger lint | Main CI run [48273086882](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48273086882), SHA `609bdb0e836c2417e24c32112681e186b09b4017`, completed successfully on 2026-12-09. Backend (PostgreSQL service, PHPUnit and Pint), frontend (TypeScript, Oxlint and Vite build) and ledger jobs passed. |
| Production deployment | In the same main run, SHA-tagged image publication and the deployment job both succeeded. The public homepage returned HTTP 200, `/health` returned `{"status":"ok"}` with HTTP 200, and `www.grafic-smart.me` returned HTTP 301 to the apex HTTPS URL during this review. |
| Initial AI_LOG entries | `AI_LOG.md` contains five dated entries covering 2026-12-06 through 2026-12-09, including the owner's new 2026-12-09 entry. The later COM-13 requirement for ten entries is separate and remains incomplete. |

## Partially completed

| Requirement | Evidence and remaining work |
|---|---|
| LIVE-02 production hello screen and login | Session login, logout, current-user and protected API access are implemented on the feature branch. The currently deployed SHA still serves the earlier homepage; live login and protected-screen access require authorized deployment. |
| LIVE-05 session and secret protections | Sanctum CSRF, secure production cookies, 30-minute inactivity expiry and login rate limiting are implemented and covered by PostgreSQL PHPUnit tests. Production behavior is not reverified until deployment. |
| LIVE-07 post-deploy smoke checks and per-role sign-in | `scripts/smoke.sh` now checks homepage, database health, CSRF bootstrap and anonymous `401`; an opt-in Chromium suite covers all four roles. Neither was run against a new deployment because deployment is not authorized. |
| Current Slice 1 CI coverage | The feature branch workflow adds Chromium Playwright and Composer/npm audits. Local browser tests pass (10); local audits report zero advisories. A GitHub Actions run for this branch remains pending because it has not been pushed. |

## Pending

| Requirement | Evidence and remaining work |
|---|---|
| Live login and protected access (LIVE-02, COM-06) | Login, session expiry, CSRF, protected `401` and the approved server-side role boundary are tested locally. Production `401`/role acceptance awaits authorized deployment. |
| Per-role live authentication (LIVE-07, COM-24) | Dedicated production accounts and browser verification for `employee`, `head_nurse`, `head_doctor` and `admin` are pending. |
| Full checkpoint | COM-19 remains TODO until live login and protected access, product schema and all applicable evidence are complete. |

## Verification notes

- Latest CI run inspected: [48273086882](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48273086882), main SHA `609bdb0e836c2417e24c32112681e186b09b4017`; backend, frontend, ledger, publish and deploy jobs all succeeded.
- Live checks performed 2026-12-09: homepage HTTP 200; `/health` HTTP 200 with `status=ok`; `www` redirect HTTP 301 to `https://grafic-smart.me/`.
- Slice 1 local checks on 2026-12-09: PostgreSQL PHPUnit 32 tests / 196 assertions, including seven focused session-authentication tests / 42 assertions; Pint 39 files; Playwright Chromium 10 passed (4 production-account cases skipped without dedicated production credentials); Composer and npm audits found no advisories; TypeScript, Oxlint and Vite build passed; ledger lint passed. The review found and fixed the frontend's mismatch with the documented current-user response (`data.application_role`) and two DS-013 visual differences (header account icon and footer alignment). Four regenerated DS-013 light/dark wide/compact screenshots were visually reviewed. The ignored `frontend/dist` directory's inaccessible ownership was cleared through a root container without changing tracked files; the final build used `/tmp/proiect2-frontend-dist`.
- The owner reports completing the DS-002/DS-013 design review and authored the 2026-12-09 AI_LOG entry. No AI_LOG entry was written on the owner's behalf. Existing unresolved Q-entries were left unchanged.
