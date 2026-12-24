# P47 implementation roadmap

**Status: Approved with final adjustments on 2026-12-08.** This roadmap is approved as the stable milestone and vertical-slice structure. Daily task dates remain to be set in `docs/DAILY-PLAN.md` after the project owner provides availability. This approval does not authorize implementation; each slice still requires its own `/plan` and approval before `/build`.

**Planning baseline:** 2026-12-08, branch `chore/p47-course-audit-reconciliation`.

## Purpose and working method

Deliver P47 as major milestones made of small vertical slices. Each slice can be separately planned, approved, built, tested and reviewed. Every user-facing slice ends with a usable interface connected to its real backend and a browser-verifiable scenario. No slice is complete based on backend-only or mock-only work.

The separate design interview is complete. The project owner confirmed the approved screen inventory DS-002–DS-013, visual identity and responsive direction; the visual tokens are recorded in `docs/design/DESIGN.md`. DS-001 remains unchanged. DS-002 and DS-013 mocks have been created, reviewed and approved; their active registry entries are in `docs/design/registry.yaml`. DS-010 was visually approved on 2026-12-19. DS-014 was added and the DS-007/DS-014 removal and leadership amendments were visually approved on 2026-12-21; other planned screens remain reserved until their mocks exist. The approved screens group work by user workflow: the four roles have distinct dashboards; DS-007 shares staff management; DS-008 is one monthly roster-planning workspace; DS-010 groups marketplace and replacement workflows with role-specific layouts; DS-012 shares payroll review; DS-013 is the shared shell. Dialogs, drawers, actions and workflow states belong to their screen. Frontend implementation starts only after an approved slice plan. Keep backend/API/migrations/tests and mock/screenshots in separate ownership until contracts agree; avoid simultaneous edits to API docs, ledger entries or shared screen components.

The interview questionnaire remains paused at answer 111. Resolve open questions only as the relevant slice approaches. Do not infer hospital policy. Preserve approved decisions and never mark a requirement complete without code, named tests and applicable live evidence.

## Delivery state update — 2026-12-20

- Slice 5A–5D assisted roster implementation, validation, lifecycle, frontend integration and owner manual acceptance are complete. The corrected DS-008 interface is deployed at commit `65ad4a5d4e414ab235cda9410e7f05341d1c0be0`; main workflow [50675949462](https://github.com/alessia263456/hospital-shift-manager/actions/runs/50675949462) passed all five CI jobs, SHA-tagged backend/frontend/solver publication, deployment and smoke step. The sequential isolated browser suite passed 50 with 4 production-only cases skipped.
- Slice 8 manual draft editing and DS-008 publication/revision behavior from Slice 10 are implemented within the Slice 5C/5D lifecycle. The owner reports the December roster is published in the local development database. This does not complete Slice 9's separate production transfer under D-046/DOD-03; explicit production mapping and verification remain pending.
- DS-003–DS-006 and DS-009–DS-010 are approved mocks but remain mock-only for separate frontend implementation. DS-011 and DS-012 remain drafts. DS-008 remains implemented; responsive Chromium checks cover 390px, 768px and 1920px. Do not treat mock approval as implementation acceptance.
- On 2026-12-20–21, D-085 and D-087–D-094 approved shared atomic employee/account provisioning, Admin password reset boundaries, removal of non-admin accounts without application restoration, Admin name/email editing with email as the login identifier, automatic role derivation and session revocation on login-email changes. The first Head Doctor remains server-provisioned. Password-reset identity verification, session revocation and credential handoff are resolved by D-087.
- **Account-management delivery (2026-12-21):** Slice 2B and the DS-007/DS-014 frontend implementation are complete. The owner manually accepted employee creation, profile editing, password reset, contracted hours, logical removal and the corrected desktop/mobile interfaces in the local app. Separately, `staff-management.spec.ts` passed 8 automated tests; light/dark screenshots at 360px, 390px, 768px and 1280px were visually reviewed. Requirements evidence is in `docs/REQUIREMENTS.md`; manual acceptance is recorded separately from automated results. A typecheck retry encountered read-only TypeScript build metadata after an earlier successful typecheck.
- The four temporary prototype acceptance accounts still require removal or conversion before actual hospital use. This follow-up remains separate from feature acceptance.
- Migration initialization, PHP dependency updates, test-database isolation and e2e runtime setup were verified through guarded migration-cycle checks and CI. The current workflow run completed successfully. Head Doctor rule validation, live human swap trials, unresolved hospital confirmations and the production roster transfer remain outstanding.

## Evidence-based starting point

The working tree was clean before this plan file was created. `git fetch --all --prune` succeeded. The branch has no upstream, so plain `git pull --ff-only` could not select a target; `git pull --ff-only origin main` reported “Already up to date.”

The current repository is a deployed foundation rather than a working shift-management application:

- **Implemented with evidence:** local Compose foundation; GitHub Actions CI with PostgreSQL, PHPUnit, PHP lint, TypeScript, frontend lint/build and ledger lint; production SHA-tagged images and automatic main deployment; HTTPS homepage, database-aware health check, HSTS/CSP, persistent database volume, migration-before-activation deployment.
- **Partial:** the December 13 live checkpoint (homepage is live, login is missing); session and secret protections (production secrets, headers and DB roles are addressed, Sanctum session/CSRF behavior is not); role-specific live smoke checks; real roster acquisition (permission and anonymization are confirmed, but the roster is not loaded live).
- **Missing in code:** authentication routes, application roles, feature screens, scheduling API, marketplace, attendance/payroll workflows and Playwright E2E coverage. The API route file is empty. The only migrations are Laravel users, cache and jobs tables; there is no department schema. The only backend feature test file tests `/health`. The frontend is a text-only placeholder. DS-001 is implemented; DS-002 and DS-013 are approved designs awaiting implementation. Other planned screens remain reserved until their mocks are approved.
- **External or owner evidence still needed:** five live swap participants; Head Doctor rule validation; a usable payroll benchmark and reconciliation; live demo feedback and submission/video actions. LIVE-01 is now recorded `OK`: the project owner reports reserving P47 on December 3, and a screenshot supplied December 8 shows “ai primit P47.” The screenshot itself is not stored in the repository because it contains personal details. The repository records interviews with the manager and three employees as complete. The cost alert is owner-verified.
- **Course sources:** all four required PDFs are present. Poppler is unavailable in this environment, so the existing PDF.js extracts and rendered-page record documented in `docs/agents/COURSE-SOURCES.md` were used. The catalog and Lab 2 call for early live login, CI and schema, followed by evidenced musts and twist work. Lab 1 requires approved mocks before UI implementation and mock-matched screenshots.

The requirements matrix already distinguishes `OK`, `PARTIAL` and `TODO`; keep that standard. Current `OK` rows include LIVE-01/03/04/06, M1-01/02/03/05/06/07/08/09/10, COM-05/12 and DOD-01/02. Its partial and missing rows should change only when implementation, named tests and applicable live or external evidence exist.

## Day 1 checkpoint documentation · 2026-12-09

The Day 1 planning deliverable is complete: the approved Slice 1 plan is recorded at `docs/plans/slice-1-auth-schema-protected-shell.md`; the project owner reviewed DS-002 and DS-013; both designs are approved in the registry; checkpoint evidence is recorded in `docs/CHECKPOINT-DEC-13.md`; and the owner added a 2026-12-09 `AI_LOG.md` entry. The approved twist plan, task list, five commit days, PostgreSQL-backed CI, ledger lint and latest main deployment are evidenced in the checkpoint report. Slice 1 implementation and four-role production acceptance are complete; the remaining December 13 checkpoint requirements are tracked separately in `docs/CHECKPOINT-DEC-13.md`.

## Priorities and recommended design work

1. **Authentication and December 13 checkpoint first.** Keep login, protected access, CI and initial relational schema on the critical path.
2. **Assisted roster generation is the first major product milestone after authentication.** Build its input screens incrementally; do not wait for all administrative workflows.
3. **Implement and test the short-chain search early.** Begin the pure search algorithm as soon as the shared validator exists. It can be developed and tested against constructed schedules while roster UI work proceeds; integrate and expose it after published assignments and basic swap requests exist.
4. **Publish a minimal roster and give employees calendar access before opening assignment exchange.** This provides a real published assignment foundation for swaps.
5. Add security, integration tests, concurrency tests, dependency auditing, human validation and evidence as continuous work, not final cleanup.

The design interview and inventory confirmation are complete. Each slice below references its approved workflow screen, reusing a screen across independently testable implementation slices. At the 2026-12-08 planning baseline, remaining mocks were pending. Current mock and integration status is recorded in the 2026-12-20 delivery update and `docs/design/registry.yaml`.

## Major milestones and independently deliverable slices

Effort estimates are individual coding-agent implementation hours, excluding owner activities and external waiting time. The prior **48–67-hour** estimate predates the expanded Slice 5 solver scope and is obsolete; re-estimate 5A–5D separately. Parallel work may shorten calendar time but does not reduce summed effort. This is above the catalog’s indicative ~36-hour P47 estimate due to staged UI, Playwright, security, concurrency and deployment evidence required by this roadmap.

Additional remaining owner effort is separate and estimated at **19–35 hours**: design interview (completed; 1–2h from the previous estimate); functional mock creation/review/approval (8–14h); Head Doctor feedback and other hospital validation (2–4h); arranging/completing live trials with five participants and capturing evidence (2–4h); payroll reconciliation with an approved benchmark (1–3h); daily AI_LOG/commit and review activities (3–5h); final submission, video and presentation preparation (3–5h). These estimates are planning allowances, not confirmed availability. External participant response time is additional. The combined workload is substantial for one student; use the availability answers and daily checklist to determine which parallel activities are feasible. Do not drop mandatory rules or evidence silently if the dates do not fit.

### Milestone 1 — Live access and checkpoint (Dec 8–13)

#### Slice 1 — Authentication, protected shell and initial schema · 6–8h — COMPLETE (2026-12-10)

- **Outcome / dependencies:** sign in at the production URL and reach the correct role-directed route within the shared shell; anonymous protected API request returns 401. Slice 1 implements DS-002 and DS-013 only; distinct DS-003–DS-006 dashboards remain later work. Existing Laravel, React, Caddy, health endpoint and CI are the base.
- **Database/backend:** implement same-origin Sanctum session login/logout/current-user, CSRF, secure cookies, rate limiting, hashed passwords and approved 30-minute inactivity expiry. By the December 13 checkpoint, add versioned migrations for at least six genuinely related tables in the account/staff/scheduling domain (for example employee accounts/profiles, professional roles, qualifications, employee qualifications, contracts and shift definitions/staffing places). These are real schema needed by subsequent slices; their user interfaces and behavior still arrive incrementally. Provision the first Head Doctor through the approved server-admin process.
- **API contract:** document CSRF bootstrap, login, current user, logout, status/error shapes and protected route behavior in `docs/API.md`; record provider contract only if a provided contract actually changes.
- **Design / parallel mock:** the DS-002 sign-in and DS-013 shared-shell mocks are approved. Backend schema/auth work and implementation can proceed under the approved Slice 1 plan. Frontend work uses those repository mocks and tokens; DS-003–DS-006 are out of scope for Slice 1.
- **Tests / acceptance:** PHPUnit auth/session/CSRF/401/role serialization tests; Playwright Chromium sign-in, refresh-protected-page, logout and anonymous 401 run in CI from this slice. Run dependency vulnerability audit in CI from this slice and retain current PHP/TS/lint/build/ledger checks. **Complete:** owner-reported production Playwright acceptance passed for all four roles on 2026-12-10; owner-confirmed manual desktop/mobile acceptance is recorded separately in `docs/CHECKPOINT-DEC-13.md`.
- **Requirements:** LIVE-02/05/07, COM-03/06/08/15/19/22/23/24; foundation for FUN-23/HOSP-02.
- **Blocking questions:** none for basic login. Role identifiers and initial Head Doctor provisioning are approved.

**Checkpoint evidence in parallel:** recorded human input; at least three decisions including one interview-backed decision; approved twist plan; task list; three commit days; genuine initial AI_LOG entries. These are owner/evidence tasks, not code features. LIVE-01 reservation is complete as recorded above.

### Milestone 2 — Minimum roster data, then assisted generation (Dec 14–19 target)

#### Slice 2 — Staff scheduling profiles · 2–3h

- **Outcome / dependencies:** Head Nurse/Admin can maintain staff profiles needed by the roster. Authentication from Slice 1. Head Nurse, Head Doctor and Admin can view the full directory; employee cannot. Head Doctor has oversight/read access, not roster-edit or shift-approval authority. Account provisioning is a separate workflow and does not block generation.
- **Database/backend:** professional role, qualifications, employee-qualification links and contracted weekly hours. Admin maintains shared qualifications and leadership professional roles (which derive application roles under D-089); Head Nurse may edit ordinary professions and qualifications. Apply exact fixed role permissions; do not add unconfirmed Admin duties.
- **API contract:** staff list/detail and update profile/qualification endpoints; handwritten TS types and explicit 401/403/422 behavior.
- **Design / implementation:** DS-007 is the staff-management screen. Its profile, details and contracted-hour behaviors were implemented in Slice 2. The employee/account creation and logical-removal amendments were approved on 2026-12-21 and implemented with DS-014 in completed Slice 2B. Removed employees are excluded from management screens; application restoration is out of scope.
- **Tests / acceptance:** role × endpoint PHPUnit tests for directory access and role/qualification editing; verify Head Nurse, Head Doctor and Admin access and employee denial. Playwright as Head Nurse updates a staff qualification and sees the saved profile; employee cannot access full directory.
- **Requirements:** FUN-01/02/23, HOSP-02, COM-03/06/07/08/14/22; portions of COM-15.
- **Blocking questions:** Other employee-management responsibilities remain limited to approved decisions; unlisted role permissions stay out of scope under Q-019.
- **Effort:** 2–3h.

#### Parallel Slice 2B — Admin account provisioning and password management · COMPLETE (2026-12-21)

- **Outcome / dependencies:** Admin creates employees and associated `employee` accounts atomically through the shared DS-007/DS-014 creation workflow, edits names and login email while preserving employee/account identity, resets eligible employee, Head Nurse and Head Doctor passwords, and logically removes non-admin employees from either screen. Leadership profile changes synchronize professional and application roles as specified in D-089. The owner manually accepted employee creation, profile editing, password reset and logical removal on 2026-12-21. Application restoration is out of scope.
- **Database/backend:** password hashing, role checks and approved no-forced-change behavior. Admin-account reset remains server-administrator-only; first Head Doctor provisioning stays the Slice 1 Artisan operation.
- **API contract:** Employee creation, profile edits, reset/removal routes, audit and future-assignment review persistence, validation and status codes are finalized in `docs/API.md` and the feature contract. Approved identity verification, session revocation and credential handoff behavior are preserved.
- **Design / implementation:** DS-007 and DS-014 remain based on their approved mocks; the registry records both as implemented. Responsive interface refinements use existing tokens and shared components. Light/dark implementation captures at 360px, 390px, 768px and 1280px are under `docs/design/screens/implementation/`.
- **Tests / acceptance:** focused PHPUnit account/profile tests and `frontend/tests/staff-management.spec.ts` pass; the staff-management Playwright suite passed 8 tests. On 2026-12-21, the owner manually accepted creation, profile editing, password reset, contracted hours and logical removal in the local app. Manual acceptance and automated results are recorded separately in `docs/DAILY-PLAN.md` and `docs/REQUIREMENTS.md`.
- **Requirements:** FUN-02, FUN-24–FUN-29, HOSP-02, COM-06/07/08/15/22.
- **Blocking questions:** No account-management product-behavior questions remain open after D-087 and D-090–D-094. Unrelated open questions remain unchanged.
- **Security follow-up (pending):** Four temporary production acceptance accounts remain. The owner will remove those accounts through the now-available account-management interface and verify access is revoked before actual hospital use. Do not mark cleanup complete before the owner reports it; this task does not add account-deletion permissions to D-052.
- **Effort:** 1–2h.

#### Slice 3 — Shift templates, roles and staffing places · 2–3h

- **Outcome / dependencies:** Head Nurse can configure and view a date’s required shift types and multiple staffing places, before generation. Slice 1 roles and Slice 2 profiles.
- **Database/backend:** shift templates, date-specific shifts, required professional role and qualification requirements, staffing-place counts; encode D-010 patterns and substitution/Brancardier rule exactly. Head Nurse maintains per-shift qualification requirements.
- **API contract:** shift template and date-shift create/read/update endpoints; return staffing places and explicit coverage requirements.
- **Design / parallel mock:** owner prepares the DS-008 roster-planning workspace, including its normally closed shift-configuration drawer while backend schema/API/tests proceed; implement frontend after approval. Keep the roster grid UI in its own files; backend changes stay in migrations/controllers/tests until integration.
- **Tests / acceptance:** PHPUnit coverage for weekday, weekend and holiday shift patterns, staffing counts, role/qualification requirement mapping; browser creates a weekday morning shift and sees all required places.
- **Requirements:** FUN-05, FUN-23, TECH-02, TW-07, HOSP-02, COM-03/07/08/14/22.
- **Blocking questions:** qualification concepts beyond the currently evidenced list remain data-driven; do not invent entries.
- **Effort:** 2–3h.

#### Slice 4 — Monthly availability and approved leave · 2–3h

- **Outcome / dependencies:** Head Nurse alone reads and records one mark per employee/date in the existing DS-008 workspace. The owner-approved Slice 4 plan is [`docs/plans/day-9-10-slice-4-monthly-planning-inputs.md`](../../plans/day-9-10-slice-4-monthly-planning-inputs.md). Slices 1–3 provide authentication, staff and shift configuration.
- **Status (2026-12-15):** Implementation and owner functional/visual acceptance are complete locally. The owner-authored AI_LOG entry is recorded separately. Slice 5 generation, constraint enforcement, editing and publication remain future work; HOSP-04 and FUN-05 therefore remain partial. No production deployment or verification is claimed.
- **Database/backend:** persist exactly one of `C`, `L`, `E`, `PD`, `PA`, or `PN` per employee/date; replace the month's saved set atomically. `C`, `L`, and `E` are hard restrictions; `PD`, `PA`, and `PN` are soft preferences. No employee leave-request or in-app leave-approval workflow. The month save remains disabled until all required inputs for the selected month load and validate successfully, preventing a failed/incomplete load from clearing persisted data.
- **API contract:** approved C-015 provides Head-Nurse-only month-scoped read and atomic full-month replacement routes. Invalid entries (including repeated employee/date entries) return `422`, and a failed submission preserves the prior month. A save cannot affect another month.
- **Design:** reuse the approved DS-008 unchanged except for its explicitly approved minor amendments: remove `I`, rename `PZ` to `PD`, and add `PA`. No regeneration, board republication, new mock, layout change or further design approval.
- **Tests / acceptance:** PHPUnit covers schema uniqueness/allowed marks, role boundaries, validation, atomic rollback, mark replacement/erase persistence, month isolation and the malformed duplicate-entry request. Playwright verifies Head Nurse mark/save/reload, replacement, erase, one-step undo and forbidden access for other roles. UI must keep save disabled after failed or incomplete month loading. Generator/shared-validator behavior is Slice 5.
- **Approved prototype decisions:** D-061 supersedes D-049; D-062 supersedes D-018; D-063 supersedes D-019. These owner-approved directions are not hospital-confirmed policy. The Head Doctor's approval of leave requests through the hospital's existing process is confirmed; the Head Nurse records approved leave in P47. D-065 allows qualified substitution through the emergency replacement chain for unexpected post-publication Head Nurse/Registrar vacancies. The requirements interview remains paused.
- **Requirements:** FUN-03/04, HOSP-03/04, TECH-02, COM-07/08/14/22.
- **Blocking questions:** none for Slice 4. Q-008 is answered and the post-publication substitution rule is approved in D-065.
- **Effort:** 2–3h.

#### Slice 5 — Complete assisted roster scheduling · 5A–5D · DONE (2026-12-20)

- **Master plan:** [`docs/plans/slice-5-master-plan.md`](../../plans/slice-5-master-plan.md). The master plan establishes scope and requirements; it does not authorize implementation. Each of 5A, 5B, 5C and 5D requires its own `/plan`, owner approval and `/build` in a fresh conversation.
- **5A — Complete scheduling rules and PHP validator:** implement every approved hard scheduling rule in one shared whole-roster validator and stable findings model. Separate hard violations, valid shortages, soft preferences and incomplete boundary context. Cover role/qualification and approved substitute eligibility, Brancardier `Concediu` fallback, C/L/E restrictions, one shift per roster date, actual-time rest/overlap, five consecutive workdays and following 48-hour rest, night limits, configured-hour Monday–Sunday Europe/Bucharest weekly cap, workday-based monthly cap, exact local week/month splits unaffected by DST, and before/after boundary context. Validate every supplied occurrence normally, including manual closure-date occurrences; automatic occurrence creation skips closures in 5B (D-069/D-070). Add hand-built PHPUnit cases for rules, interactions, DST configured-versus-elapsed durations and the Dec 31 19:00–Jan 1 07:00 rest boundary.
- **5B — OR-Tools integration and complete scheduling optimization:** private, pinned, containerized CP-SAT sidecar; skip automatic occurrence creation on closure dates; full month-wide model with all available relevant historical assignments; maximize filled places without relaxing hard constraints; use configured scheduled durations for caps; deterministic preference tie-breaks only; distinguish proven maximum from best valid result without proof. Test full and partial coverage, solver outcomes, determinism and a realistic ~20-employee full-month case against the 10-second p95 target. Correctness takes priority.
- **5C — Persistence, API and roster lifecycle:** persist assignments, vacancy findings, run provenance, solver identity/version, input fingerprint and optimality status. Laravel independently validates results. Enforce the Europe/Bucharest monthly cutoff on every relevant write, preserve started shifts and manual assignment corrections during regeneration, prevent conflicting concurrent commits, stale dependent drafts and require regeneration before publication. Published-next-month corrections require explicit preview, both-month validation and atomic confirmation; a failed resolution leaves both unchanged.
- **5D — Frontend integration and end-to-end testing — DONE:** DS-008 generation/result/lifecycle states integrated with the real Laravel API; Romanian staff-facing text, real-API Chromium coverage, light/dark compact/wide evidence, and project-owner manual acceptance completed on 2026-12-20.
- **Deployment / CI:** DONE for the approved Slice 5 integration: Laravel is the only solver client. Keep solver private and containerized with no host/public port. Pin runtime and solver dependencies, test/build it in CI, include it in SHA-tagged production deployment, and add service health/dependency checks.
- **Rules / policy boundary:** no unapproved weights, preference guarantees, workload formulas, or extra business rules. D-065 unexpected post-publication replacement chains remain outside this generator; their approved substitute eligibility in the existing workflow is unchanged. Q-014 payroll treatment remains open.
- **Requirements:** FUN-06/07/14, TECH-01/02/04, TW-02/03/05/06/07, DOD-05, HOSP-04, COM-07/08/14/15/22/23.
- **Completion:** 5A validator, 5B solver, 5C lifecycle/API and 5D frontend integration are implemented and accepted. Q-014 payroll treatment remains open; other hospital-confirmation requirements remain open under their Q entries. The measured solver p95 remains above the 10-second target as recorded in the 5B plan.
- **Effort:** re-estimate in each independently approved slice plan; previous 4–5h MVP estimate and later Slice 6/7 rule estimates are obsolete.

### Milestone 3 — Complete scheduling validation and publish a usable roster (Dec 20–28)

#### Slice 6 — Rest, consecutive-day, night and cross-month rules · retired into Slice 5A/5B

- This former slice is not a later implementation phase. Its complete responsibilities, validator cases and solver rules now belong to Slice 5A and 5B. No approved scheduling rule is deferred here.

#### Slice 7 — Weekly/monthly caps and scheduling-rule completeness · retired into Slice 5A/5B

- This former slice is not a later implementation phase. Weekly/monthly limits, local month-midnight hour splitting and all boundary tests now belong to Slice 5A and 5B. Payroll accounting under Q-014 remains separate and open.

#### Parallel algorithm task — Short-chain search (start after Slice 5 validator; integrate in Slice 12)

- **Work:** develop a bounded search for chains up to three participants using the shared validator. This is a backend-only, independently reviewed task; it may proceed alongside Slices 6–9, without delaying their UI. Produce constructed test cases and explain per-link eligibility/results.
- **Design:** the owner visually approved DS-010 on 2026-12-19. No frontend until the chain API shape and its implementation slice plan are approved.
- **Tests:** pure algorithm tests for direct swap failure, valid A→B→C, invalid qualification/rest/cap link, maximum length and termination; run in CI as soon as added.
- **Requirements:** TW-01/02/07, TECH-01/02, DOD-06. Integration and browser acceptance remain Slice 12.
- **Effort:** 2–3h, tracked independently.

#### Slice 8 — Manual draft edits reuse the validator · 2–3h

**Delivery status (2026-12-20): complete within Slice 5C/5D.** Manual staffing-place edits use the same whole-roster validator as generation, persist the monthly lifecycle and are covered by backend and real-API browser tests. Owner manual roster acceptance is complete.

- **Outcome / dependencies:** Head Nurse can assign/unassign a staffing place manually and sees whole-roster validation before save. Slice 5A validator and Slice 5C lifecycle/API.
- **Database/backend:** atomic assignment update, optimistic version or row lock as needed; call the exact validator used by generation. Record assignment history/reason for every change.
- **API contract:** assignment edit endpoint with current-version check and 409 validation-conflict response.
- **Design / parallel mock:** owner extends DS-008 with editing, confirmation and conflict states; backend endpoint/tests proceed while the mock is reviewed. Frontend work begins after approval; grid and API files have distinct ownership until integration.
- **Tests / acceptance:** PHPUnit stale-version and rule-conflict cases; Playwright saves a valid edit and sees an invalid edit rejected with assignments unchanged.
- **Requirements:** FUN-07/14, TECH-01/02/04, DOD-05, COM-07/08/22.
- **Blocking questions:** D-065 governs post-publication substitution separately from this scheduling validation work.
- **Effort:** 2–3h.

#### Slice 9 — Production roster seed and DS-008 refinement · 2–3h

**Delivery status (2026-12-20): partial.** The explicit-mapping seed command is implemented, the owner reports the December roster published in the local development database, and DS-008 refinement/regression work is complete. Production transfer and DOD-03 evidence remain outstanding; do not infer them from local data or application deployment.

- **Outcome / dependencies:** load the approved anonymized December 2026 roster into production for DOD-03, then verify its representation in the roster-planning workflow. Slices 2–8 establish the matching staff, shifts, availability model and validation behavior. Permission and anonymization are confirmed.
- **Database/backend:** use a dedicated seed script for production demo-data initialization, following the approved data in `ROSTER.md`; do not log personal data. This does not add a user-facing import screen, upload flow or import API.
- **Contract:** no import API is introduced. Document only the seed procedure and its verification as part of implementation planning when this slice begins.
- **Design / parallel refinement:** no new screen or mock. Refine the existing DS-008 roster workspace and verify its compact information hierarchy against the approved design. Use the time freed by removing import UI/API for test coverage and refinement.
- **Tests / acceptance:** independently verify seeded roster data against `ROSTER.md`, then run roster-generation/validation regression and browser checks for DS-008. Record production load evidence for DOD-03. Do not invent seed idempotency or other behavior; establish those technical details in the slice plan.
- **Requirements:** DOD-03, FUN-05/06, TECH-01/02, COM-03/04/07/08/22.
- **Blocking questions:** none for the approved seed approach; do not expand it into user-facing import.
- **Effort:** 2–3h, retained from the former import slice and redirected to seed verification, tests and refinement.

#### Slice 10 — Minimal publication, employee calendar and current shift · 3–4h

**Delivery status (2026-12-20): partial.** DS-008 month publication, shortage confirmation/reconfirmation and revision are implemented and owner-accepted within Slice 5C/5D. Employee-facing calendar/current-shift integration for DS-009/DS-003 remains outstanding. General publication-notice recipients/content stay open under Q-016.

- **Outcome / dependencies:** Head Nurse publishes one month; employees can view published department/personal calendars and who is currently on shift. This precedes assignment exchange. Slices 5–9 and the rules needed for publication.
- **Database/backend:** atomic month publication; shortages list and explicit confirmation; confirmation invalidation if shortage list changes (D-014); department visibility; compute current shift in Europe/Bucharest including midnight and DST.
- **API contract:** month publication/confirmation/version routes; role-limited department/personal/current-shift read routes; published versus draft visibility and explicit field selection.
- **Design / parallel mock:** owner extends DS-008 with publication states and prepares DS-009 employee calendar and DS-003 current-shift states. Backend publication and visibility tests proceed in parallel; frontend starts once each relevant mock is approved. Keep employee calendar view separate from Head Nurse draft grid to reduce file collisions.
- **Tests / acceptance:** PHPUnit atomicity, month isolation, shortage confirmation/reconfirmation, employee visibility and current-shift time boundaries; Playwright cancels then confirms shortage publication, signs in as employee, sees published assignments/colleagues and current-shift indicator, but cannot inspect drafts/vacancies.
- **Requirements:** FUN-08/20/21/22/23, TECH-01/02, DOD-03/05, HOSP-02, LIVE-07, COM-06/08/14/22.
- **Blocking questions:** Q-016 blocks general publication-notice recipients/content. Publication itself and already approved new-assignee notice can proceed.
- **Effort:** 3–4h.

### Milestone 4 — Assignment exchange and twist (Dec 28–Jan 3)

#### Slice 11 — Published-shift marketplace, direct swaps and illness transfers · 4–5h

- **Outcome / dependencies:** employees offer a published assignment for a named/open swap or illness-only transfer; eligible colleagues see offers update live and submit proposals. Head Nurse approves valid proposals. Slice 10 published assignments and shared validator.
- **Database/backend:** persist offers/proposals/status/deadlines/history; Reverb private authorized streams; transaction and row locks so concurrent marketplace acceptance for one offer yields exactly one success. Revalidate on Head Nurse approval and preserve assignments if invalid. Expire unapproved changes at affected shift start.
- **API contract:** offer, proposal, marketplace list, accept/withdraw, approve/reject and event payload contracts; 409 for schedule conflicts, 422 for invalid fields; explicit public colleague fields.
- **Design / parallel mock:** DS-010 has distinct Employee and Head Nurse layouts in an interactive mock, visually approved by the owner on 2026-12-19. Frontend implementation still requires an approved slice plan. Keep backend event/auth/locking work separate from the marketplace view; freeze event payload before frontend hookup.
- **Tests / acceptance:** PHPUnit feature tests for permissions, illness-only transfer, repeat/invalid requests, revalidation, exactly-one concurrent marketplace acceptance against PostgreSQL, plus approval concurrency; Playwright uses two sessions to observe an offer live, submit proposals concurrently (one wins), then Head Nurse approves and both employees see updated published assignments/history.
- **Requirements:** FUN-09/10/11/12/13/14/23, TECH-01/02/03/04, DOD-04/05/07, HOSP-02, COM-06/07/08/15/22.
- **Blocking questions:** Q-012 is answered: enforce the existing 24-hour submission cutoff and expire unapproved requests at shift start (D-025/D-041). Q-019 excludes unconfirmed account/marketplace permissions. DS-010's mock is visually approved; frontend implementation remains unapproved.
- **Effort:** 4–5h.

#### Slice 12 — Short-chain exchange and later invalidation detection · 3–4h

- **Outcome / dependencies:** Head Nurse sees bounded chain proposals when direct swap fails, reviews each link, and later sees an approved exchange flagged if a subsequent leave/assignment makes it invalid. Slices 7–11 plus parallel chain search task.
- **Database/backend:** integrate chain candidates and per-link results; require consent from every participant; transact multi-assignment approval; record changes and rerun validation when later roster/leave changes occur. Notify all original participants and the Head Nurse. For illness affecting an approved assignment, preserve the exchange, record a new absence and start standard replacement; preserve unaffected participants' assignments and consent. Persist conflict findings for authorized review without an automatic resolution.
- **API contract:** define chain proposal/explanation/consent/approval and later-invalidated status/finding payloads when the API plan is prepared; this mock does not define endpoint or event shapes. Q-015 is answered by D-080: notify all original participants and the Head Nurse. Illness is a new absence handled through standard replacement, with no renewed consent from unaffected participants; a replacement accepts and the Head Nurse approves. Other scheduling conflicts are flagged for authorized review without an automatic resolution.
- **Design / parallel mock:** visually approved DS-010 covers chain review, later-invalidated warnings, illness replacement, other-conflict review and bulk searches. Frontend work requires an approved slice plan; chain-review and marketplace implementation stay in separate components/files.
- **Tests / acceptance:** constructed A→B→C acceptance; reject a chain with one invalid link; verify max-three and all-consent behavior; approve an exchange, then test both a later illness and a separate scheduling conflict. Verify illness starts a new grouped absence and standard replacement flow, with the original exchange/history preserved and no renewed consent for unaffected participants. Verify a non-illness conflict notifies the same recipients and is flagged for authorized review without an automatic resolution. Browser demo of both states.
- **Requirements:** FUN-12/13/14, TECH-01/02/04, TW-01/02/03/04/05/06/07/08/09, DOD-05/06/07, COM-08/15/22.
- **Blocking questions:** Q-015 is answered by D-080. Preserve post-approval assignments and history; do not infer resolution behavior beyond the approved illness and conflict paths. D-065 governs post-publication substitution; TW-08 incompatibilities require employer evidence.
- **Effort:** 3–4h.

### Milestone 5 — Emergency coverage, attendance and payroll (Jan 3–8)

#### Slice 13 — Absence and emergency replacement chain · 3–4h

- **Outcome / dependencies:** Head Nurse records a date-range absence, reviews affected published assignments together, and separately starts independent replacement chains for selected shifts through a bulk action. The chains remain grouped under one absence; each accepted replacement receives individual Head Nurse approval. Slices 11–12 marketplace/validator and queue infrastructure.
- **Database/backend:** persist one absence with its affected published assignments and independent per-shift chain state. Candidate lists start ordered by fewest eligible scheduled monthly hours and may be reordered before bulk launch. Preserve 10-minute offers, accept/decline/timeout and individual Head Nurse approval, revalidation before assignment change, shift-start cutoff, concurrent eligibility checks and worker restart recovery. Required worker/scheduler runs in production.
- **API contract:** absence record, chain creation/order, offer actions/status, approval and timeout events.
- **Design / parallel mock:** DS-010 covers date-range absences, affected assignment grouping, bulk candidate review/reordering, independent chains, countdowns and per-shift approvals. The owner visually approved the mock on 2026-12-19; frontend implementation still requires its own approved slice plan. Queue/chain backend files remain separate from screen files.
- **Tests / acceptance:** PHPUnit simulated-time transitions, concurrency, restart recovery, ineligible approval and exhaustion; Playwright records a single-day and multi-day absence, confirms affected assignments before save, verifies no search starts automatically, selects multiple shifts, reorders each candidate list, launches independent chains together, walks decline/timeout to the next eligible candidate, and approves each accepted replacement separately.
- **Requirements:** FUN-14/15/23, TECH-01/02/04/05, DOD-05, HOSP-02, COM-08/15/16/22.
- **Blocking questions:** Q-015 is answered by D-080. Preserve the existing D-025 chain timing, order, cutoff and fallback behavior.
- **Effort:** 3–4h.

#### Slice 14 — Attendance capture and correction · 2–3h · backend implemented in `feat/presence-backend` (verification pending)

- **Outcome / dependencies:** signed-in employee records own clock-in/out with shared numeric code; Head Nurse records reported absences and corrects attendance within confirmed behavior. Slice 10 published roster and role access.
- **Database/backend:** Attendance, append-only corrections, reported absences and encrypted shared-code tables; assignment employee and roster-version snapshot; serialized code rotation, ownership checks and clock action locking; scheduled-end estimate flagged for Head Nurse verification under D-081; no inference when both timestamps are missing; Head Nurse corrections do not require a reason. No replacement chain or Pontaj behavior is added.
- **API contract:** Implemented routes and payloads are documented in `docs/API.md`. Admin alone manages/views the six-digit shared code; code attendance remains prototype behavior under Q-013.
- **Design / parallel mock:** owner extends DS-003 with attendance entry and prepares DS-011 Head Nurse attendance management while backend validation/tests proceed. Frontend after mock approval; do not edit the marketplace components in parallel.
- **Tests / acceptance:** `AttendanceTest.php` covers code access, clock-in/out, estimates, correction, absence and read role checks. Execution is pending because this worktree lacks installed Composer dependencies and network DNS prevented dependency installation. Playwright and frontend work are out of scope.
- **Requirements:** FUN-16/23, DOD-05, HOSP-02/05, COM-06/07/08/14/15/22.
- **Blocking questions:** Q-013 hospital confirmation of code attendance remains pending; do not present prototype behavior as hospital-confirmed. Q-006 missed-clock-out behavior is confirmed under D-081.
- **Effort:** 2–3h.

#### Slice 15 — Payroll report, premium, overtime status and Head Doctor approval · 3–4h

- **Outcome / dependencies:** Head Nurse exports a printable monthly PDF of planned/actual hours and differences; Head Doctor reviews/approves it. Slice 14 attendance and published roster.
- **Database/backend:** planned roster hours, actual attendance hours, difference, approved calendar-month 5/5/5 premium with 4/4/4 after at least five leave days; printed PDF. Do not automatically convert differences to payments/deductions. Keep overtime calculation separate until an approved formula exists.
- **API contract:** payroll month calculation/report/export, Head Nurse export permission, Head Doctor approval and explicit totals/uncertainty fields.
- **Design / parallel mock:** owner prepares shared DS-012 payroll report/review states and DS-006 Head Doctor dashboard states while backend calculations and reconciliation fixtures proceed. Frontend after mock approval; keep PDF generation and UI components separate until API result fields are agreed.
- **Tests / acceptance:** PHPUnit hours/premium thresholds, leave boundary, 12-hour and month boundaries as approved; Playwright Head Nurse exports and Head Doctor reviews. Reconcile December 2026 against usable manager/payroll calculation or document evidenced differences. For FUN-18, demonstrate the overtime result only after its rule is confirmed; until then the report must clearly show that overtime is not calculated, with no invented threshold.
- **Requirements:** FUN-17/18/19/23, TECH-06, DOD-05/08/09, HOSP-01/02/05, COM-07/08/14/22.
- **Blocking questions:** Q-014 blocks 12-hour payroll treatment, overtime/compensatory-time formula and usable benchmark; Q-006 affects estimates/corrections. Show only approved calculations until resolved.
- **Effort:** 3–4h.

### Milestone 6 — Integration buffer, submission and live proof (Jan 8–10; response Jan 13)

#### Slice 16 — Evidence, readiness and handover · 2–3h plus external activities

- **Outcome / dependencies:** honest requirement traceability, live test accounts, stable deployment and submitted package; all feature slices provide evidence as they finish.
- **Backend/operations:** verify migration rollout, production worker/scheduler, backup/recovery steps and health checks. Keep release pipeline on passing CI; no manual deployment outside owner approval.
- **Contract/docs:** continuously reconcile `docs/API.md`, C-entry, handwritten frontend types, README, CONTEXT, AI_LOG and requirements evidence. Create/update SUBMISSION.md with actual status, Classroom links and narrated 3–5-minute demo evidence.
- **Design / parallel work:** finish screenshot comparisons for approved mocks and arrange live trials while implementation continues. Design files remain independent from submission/evidence docs; one integrator updates the requirements matrix per completed proof.
- **Tests / acceptance:** CI contains existing checks plus Playwright on every PR, dependency vulnerability audit, rule suite, PostgreSQL concurrency and replacement restart tests. Final live smoke signs in as all four roles. Demo covers flow plus twist; evaluator response and independent surprise change are prepared for Jan 13.
- **Requirements:** LIVE-03/04/05/06/07, M1-04, DOD-03–09, COM-01/02/08/09/10/11/12/13/14/15/16/17/18/19/20/21/22/23/24.
- **Blocking questions:** only those needed for the specific claims; never hide a missing human benchmark or hospital confirmation.
- **Effort:** 2–3h agent work, plus owner time for interviews/feedback, live swaps, reconciliation, video and presentation.

## Continuous tracks (not end phases)

- **CI/E2E:** add Playwright in Slice 1. Add browser journeys as each screen is approved and implemented. Keep backend PHPUnit, type/lint/build, ledger lint and PostgreSQL CI green on every PR.
- **Security/dependencies:** dependency audit in Slice 1 CI; role × route tests, server validation, password/session/CSRF/rate-limit controls, XSS-safe rendering, origin/realtime permissions and secret review in the slice that introduces each surface. Run a focused security review before each merge, following Lab 1/2.
- **Concurrency/integration:** start transactional design with Slice 8 manual edits; test marketplace acceptance concurrency in Slice 11 and approval concurrency in Slices 11–13 against PostgreSQL. Integration tests use real API/database boundaries, not only isolated mocks.
- **Design:** the owner can work on the next screens in the confirmed inventory while backend proceeds. Every mock is approved before corresponding frontend build; every changed screen covers empty/loading/error/success/long content, light/dark and supported window sizes, keyboard and accessibility. Compare screenshots to the approved mock. The approved visual direction is documented in `docs/design/DESIGN.md`.
- **Human input/live evidence:** schedule Head Doctor rule validation during generation/rule development; arrange five live participants as soon as Slice 11 is stable; capture anonymized evidence with consent. Gather live client demo feedback by Dec 20 and document it.
- **Documentation/process:** update API and requirement evidence with each slice, keep decisions and Q- entries accurate, and keep genuine owner-authored AI_LOG entries and descriptive commits across at least eight days. Do not fabricate owner evidence.

## Realistic deadline schedule

This is a tight schedule for one student. The earlier 48–67-hour implementation estimate and generation MVP target predate the expanded Slice 5 solver scope and are no longer reliable. Re-estimate implementation and owner effort within the separate 5A–5D plans. Course deadlines take precedence; if any external validation is unavailable, record it as pending rather than claiming completion.

| Date window | Planned delivery | Deadline evidence |
|---|---|---|
| **Dec 8–13** | Slice 1; complete live auth, protected 401, first Playwright CI flow and six-related-table schema. Backend may establish staff/shift API contracts while the owner prepares the first approved screen mocks; the design interview and inventory are complete. | Dec 13 checkpoint: live HTTPS login and health, CI/ledger green, database schema, human input, decisions/twist plan/task list/commit and AI_LOG evidence. |
| **Dec 14–19** | Slices 2–4 and the four separately approved Slice 5 work plans. Slice 5 is now complete constraint modeling, solver, lifecycle and frontend work; the previous initial-generator duration is obsolete. Prepare and approve DS-008 additions before 5D. | Demonstrate only completed, validated behavior; do not claim a target date for the expanded solver scope without slice estimates. |
| **Dec 20–27** | Later roster, publication and exchange slices depend on the complete Slice 5 validator and lifecycle contracts. The former Slice 6/7 rule work is already in 5A/5B. | Head Doctor validates implemented rules; record performance and proof status honestly. |
| **Dec 28–Jan 3** | Slices 11–12: live marketplace with concurrency and short-chain integration/later invalidation. Begin five-person live trials as soon as the flow is stable. | Live two-session acceptance and first participant trials; fix issues before emergency/payroll work. |
| **Jan 3–5** | Slice 13 emergency replacement; backend work can overlap with attendance contracts/tests only where ownership is disjoint. | Worker restart/timeout browser scenario; continue live swap trials. |
| **Jan 5–6** | Slice 14 attendance capture and correction. | Attendance browser scenario and test role checks. |
| **Jan 6–8** | Slice 15 payroll/report/reconciliation; reserve part of this period for benchmark questions and corrections. | Head Doctor/payroll reconciliation or explicit evidence of unresolved benchmark and differences. |
| **Jan 8–10** | Slice 16 buffer: regression, bug fixes, role smoke, deployment verification, README/SUBMISSION and narrated demo. | Protect at least two days for integration/fixes and submission preparation; submission due Jan 10 23:59. |
| **Jan 11–13** | Prepare RESPONSE.md and independent walkthrough; practice explaining an endpoint, business rule and test. | Jan 13 evaluation response and independent demonstration. |

This sequence is a target, not a basis for reducing scope silently. If capacity falls short, report the exact unmet mandatory item and evidence; do not defer the chain twist, login, tests, security or live acceptance to make the schedule appear complete. Marketplace and chain work is targeted for Dec 28–Jan 3, emergency replacement Jan 3–5, attendance Jan 5–6 and payroll Jan 6–8, leaving Jan 8–10 for a real integration/fix/submission buffer rather than concentrating all features in the last few days.

## Requirement coverage index

- **Authentication/checkpoint/release:** LIVE-01–07, M1-01–10, COM-03/06/15/19/23/24.
- **Staff, shifts, availability, generation, editing and publication:** FUN-01–08, FUN-20–23, HOSP-02–04, TECH-01/02, TW-02–07.
- **Marketplace, transfers, concurrency, history and chain twist:** FUN-09–15, TECH-01–05, TW-01–09, DOD-04/06/07.
- **Attendance/payroll:** FUN-16–19, TECH-06, HOSP-01/05, DOD-05/08/09.
- **Course common requirements, responsive design, security, docs and submission:** COM-01–24, DOD-01–09.

Unresolved policy/evidence can prevent a particular requirement from reaching “complete,” but does not stop unrelated slices. In particular: Q-006/Q-013/Q-014 (attendance and payroll); Q-019 (unlisted role permissions); Q-016 (publication notice recipients/content); Q-017 (human validation/live swap evidence); and TW-08 incompatibilities (require employer evidence). Q-012 is answered: the existing 24-hour submission cutoff remains, and pending requests expire at shift start (D-025/D-041).

## Knowledge relied on; approval state

This approved roadmap preserves the approved stack, role mapping, workflow and constraints: D-001–009, D-010–019, D-021–047; C-008; PATTERN-001/002 as candidate patterns; and Q-006–Q-017 as currently recorded, with Q-015 answered on 2026-12-19 by D-080. No API contract change is proposed. The design interview and DS-002–DS-013 inventory are confirmed under D-045; the Powder Blue & Deep Blue visual identity is recorded under D-047. Mocks remain subject to the design approval workflow. DOD-03 data initialization by a dedicated production seed script, with no user-facing import, is confirmed under D-046.

Implementation should begin with a focused `/plan` for Slice 1 after the daily checklist is scheduled. Slice plans remain small and independently approvable; roadmap approval does not authorize implementation.
