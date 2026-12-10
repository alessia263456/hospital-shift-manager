# December 13 checkpoint evidence

**Reviewed:** 2026-12-10
**Overall status:** Pending. Slice 1 implementation and production acceptance are complete: the deployed application passes production smoke checks, owner-confirmed manual acceptance for all four roles, and the four-role automated production Playwright suite. Other December 13 checkpoint requirements remain open; do not report the overall checkpoint as complete.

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
| Slice 1 implementation | The approved account/schema foundation, Sanctum session contract, DS-002/DS-013 shell and D-052 acceptance provisioning commands are merged and deployed. Local tests and main CI/deployment checks pass. Owner-confirmed manual acceptance and the four-role automated production Playwright suite pass; evidence is recorded separately below. |
| Three commit days | Git history includes commits dated 2026-12-05, 12-06, 12-07, 12-08 and 12-09. This exceeds the three-day checkpoint threshold. |
| Green CI and ledger lint | Main run [48522147288](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48522147288), merge SHA `3bcb1890eec2c47571bcf349261aa80b2856f4e1`, completed successfully on 2026-12-10 after PR #12. Backend, frontend (including Chromium), dependency audits, ledger, image publication, deployment and smoke jobs passed. |
| Production deployment | Main CI run [48522147288](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48522147288) published both SHA-tagged images for SHA `3bcb1890eec2c47571bcf349261aa80b2856f4e1` and passed automatic deployment and smoke checks. D-052 is included in this deployed main commit. |
| Owner-confirmed manual production acceptance | On 2026-12-10, the owner reported manually verifying `employee`, `head_nurse`, `head_doctor` and `admin` on the live site at desktop and mobile sizes. For each role, sign-in, role-specific navigation, session persistence after refresh, logout and responsive layout behaved as expected. This is manual evidence; automated Playwright results are tracked separately below. |
| Automated production Playwright acceptance | On 2026-12-10, the owner reported running the production Chromium acceptance suite against `https://grafic-smart.me` with the four dedicated role accounts. Employee, head_nurse, head_doctor and admin each passed sign-in, session refresh, protected API access (HTTP 200), logout and anonymous protected access (HTTP 401). Result: 4 passed in 5.1 seconds; process exit status 0. Credentials were supplied locally and are not recorded here. This is automated evidence, distinct from the owner-confirmed manual acceptance above. |
| Initial AI_LOG entries | `AI_LOG.md` contains seven dated entries from 2026-12-06 through 2026-12-10. The owner added two entries in their own words on 2026-12-10; COM-13 still requires at least ten genuine entries and remains incomplete. |

## Partially completed

| Requirement | Evidence and remaining work |
|---|---|
| LIVE-02 production hello screen and login | Deployed homepage and anonymous protected API checks pass, and Sanctum CSRF bootstrap returns HTTP 204. The owner reports successful manual sign-in for all four roles. The owner also reports all four production Playwright cases passed, including authenticated protected access and anonymous HTTP 401. |
| LIVE-05 session and secret protections | Sanctum CSRF, secure production cookies, 30-minute inactivity expiry and login rate limiting are implemented and covered by PostgreSQL PHPUnit tests. Production CSRF bootstrap and anonymous protected access pass; authenticated session expiry has not been exercised against production. |
| LIVE-07 post-deploy smoke checks and per-role sign-in | `scripts/smoke.sh` passed against production on 2026-12-10 (homepage, database health, CSRF 204, anonymous `401`). The owner also reports manual live sign-in and expected behavior for all four roles. The owner reports all four automated production Playwright cases passed (4 passed in 5.1 seconds; exit status 0). |
| Current Slice 1 CI coverage | Main run [48500457089](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48500457089) passed backend, frontend/Chromium, dependency audits, ledger, image publication, deployment and smoke jobs. D-052 local command tests passed 13 tests / 67 assertions; the full backend suite passed 45 tests / 263 assertions. |

## Pending

| Requirement | Evidence and remaining work |
|---|---|
| Full checkpoint | COM-19 remains TODO until the remaining checkpoint requirements are reviewed and all applicable evidence is complete. Slice 1 implementation, production deployment and four-role manual and automated acceptance are recorded above. |

## Verification notes

- Main CI/deployment run after PR #12: [48522147288](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48522147288), deployed SHA `3bcb1890eec2c47571bcf349261aa80b2856f4e1`; backend, frontend (including Chromium), dependency audits, ledger, publish and deploy jobs succeeded.
- Live checks performed 2026-12-10 against SHA `fb4ec7225bfb416691e7efbc61102d21de152227`: homepage served application HTML; `/health` returned HTTP 200 with `status=ok`; `/sanctum/csrf-cookie` returned HTTP 204; anonymous `/api/user` returned HTTP 401. The deployment job also confirmed internal backend/frontend health, HTTPS headers and the `www` redirect. The standalone `scripts/smoke.sh https://grafic-smart.me` passed all four checks.
- Owner-confirmed manual production acceptance reported 2026-12-10: all four application roles tested on the live site at desktop and mobile sizes; sign-in, role-specific navigation, session persistence after refresh, logout and responsive interface behavior were reported as expected. This evidence is separate from the automated run.
- Slice 1 local checks on 2026-12-09: PostgreSQL PHPUnit 32 tests / 196 assertions, including seven focused session-authentication tests / 42 assertions; Pint 39 files; Playwright Chromium 10 passed (4 production-account cases skipped without dedicated production credentials); Composer and npm audits found no advisories; TypeScript, Oxlint and Vite build passed; ledger lint passed. The review found and fixed the frontend's mismatch with the documented current-user response (`data.application_role`) and two DS-013 visual differences (header account icon and footer alignment). Four regenerated DS-013 light/dark wide/compact screenshots were visually reviewed. The ignored `frontend/dist` directory's inaccessible ownership was cleared through a root container without changing tracked files; the final build used `/tmp/proiect2-frontend-dist`.
- The owner reports completing the DS-002/DS-013 design review and authored the 2026-12-09 AI_LOG entry. No AI_LOG entry was written on the owner's behalf. Existing unresolved Q-entries were left unchanged.
- Production account review: D-026–D-040 and D-051 were read before D-052 was approved. D-052 was approved and deployed via PR #9 as SHA `fb4ec7225bfb416691e7efbc61102d21de152227`. The owner reports provisioning all four dedicated production acceptance accounts and manually testing them. Credentials are not recorded here or shared in chat. The four automated acceptance cases also passed using credentials supplied locally. The browser suite tests sign-in, session refresh, protected access and logout only.
- Local implementation tests pass (13 focused cases / 67 assertions; full backend suite 45 tests / 263 assertions). The public smoke script and CI deployment smoke pass. D-040's initial Head Doctor command remains in place. Owner-reported manual acceptance and automated Playwright evidence are kept separate. The owner reports the production suite passed all four roles on 2026-12-10 (4 passed in 5.1 seconds; exit status 0).
