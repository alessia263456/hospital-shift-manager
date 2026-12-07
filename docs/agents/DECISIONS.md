# Decisions — proiect2

<!-- graffino-agentic:begin v1 -->
> Constraints the code must obey. Status: `approved` (obey) · `proposed` (do not
> build on it) · `superseded-by <ID>` (kept to explain old code).
> Adding or changing an entry needs the user's OK (AGENTS.md → The gate).
<!-- graffino-agentic:end -->

## Index
- D-001 · Standalone frontend and REST backend
- D-002 · Same-origin session authentication
- D-003 · PostgreSQL, database queues and Reverb
- D-004 · Handwritten API types and minimal testing infrastructure
- D-005 · Rule-based scheduling and roster presentation
- D-006 · Single-instance deployment and manual backups
- D-007 · Automated release from main
- D-008 · Key-only public SSH deployment access
- D-009 · Owner-controlled releases with automatic deployment
- D-010 · Department shift patterns and staffing baseline
- D-012 · Monthly shift premium eligibility
- D-013 · Department roster and timesheet responsibilities
- D-014 · Reconfirm changed publication shortages
- D-015 · Record hospital-approved leave
- D-016 · Head Nurse records staff availability
- D-017 · Night-shift assignment limits
- D-018 · Monthly date-specific availability
- D-019 · Unavailable dates block assignments
- D-020 · Rest and consecutive-work limits
- D-021 · Roster-based payroll planning and attendance comparison
- D-022 · Simple printable payroll report
- D-023 · Shared marketplace for swaps and illness transfers
- D-024 · Fixed application-role responsibilities
- D-026 · Admin provisions employee accounts
- D-027 · Admin resets employee passwords
- D-025 · Shift-change approval by either authorized role

## D-001 · Standalone frontend and REST backend
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-05
- **Rule:** Use React, TypeScript, Vite and Tailwind in frontend/ and a Laravel REST API in backend/. Keep both in one repository with shared Docker Compose configuration.
- **Why:** The frontend communicates with Laravel through REST.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high

## D-002 · Same-origin session authentication
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-05
- **Rule:** Use Laravel Sanctum session cookies. Caddy serves the frontend and routes API, authentication and Reverb traffic on one HTTPS origin.
- **Why:** The browser uses one hostname for the standalone frontend and API.
- **Evidence:** Project owner’s stack interview, recorded in ARCHITECTURE.md.
- **Source:** user · confidence high

## D-003 · PostgreSQL, database queues and Reverb
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-05
- **Rule:** Use PostgreSQL for application data and Laravel queued jobs. Use Reverb for in-app notifications.
- **Why:** The department chose in-app delivery and one database service.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high

## D-004 · Handwritten API types and minimal testing infrastructure
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-05
- **Rule:** Document endpoints in docs/API.md, maintain handwritten TypeScript types and verify response structures with PHPUnit. Use Playwright with Chromium locally and on GitHub-hosted Ubuntu.
- **Why:** Keep testing and contract tooling minimal.
- **Evidence:** Project owner’s stack interview, recorded in CONTRACTS.md.
- **Source:** user · confidence high

## D-005 · Rule-based scheduling and roster presentation
- **Status:** approved
- **Date:** 2026-12-05
- **Rule:** Generate proposed assignments using PHP rules. Build a custom React grid with employees in rows and days in columns.
- **Why:** Managers review generated schedules and unfilled places.
- **Evidence:** Project owner’s stack interview, recorded in ARCHITECTURE.md.
- **Source:** user · confidence high

## D-006 · Single-instance deployment and manual backups
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-05
- **Rule:** Run Docker Compose and PostgreSQL on one AWS Lightsail instance. Persist database files in a Docker volume and support manual pg_dump backups. Off-instance backups are deferred.
- **Why:** Simpler infrastructure and predictable monthly costs.
- **Evidence:** Project owner’s stack interview, recorded in ARCHITECTURE.md.
- **Source:** user · confidence high

## D-007 · Automated release from main
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-05
- **Rule:** GitHub Actions builds images, tags them with the commit SHA and publishes them to GHCR. Automatically deploy passing main commits by pulling their images on Lightsail.
- **Why:** Deploy the image associated with the tested commit.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high

## D-008 · Key-only public SSH deployment access
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-05
- **Rule:** Standard GitHub-hosted runners may connect to Lightsail through public TCP port 22 for automatic deployment after successful CI on `main`. Require SSH public-key authentication; disable password authentication, keyboard-interactive authentication and direct root login. Use a dedicated ED25519 deployment key and account restricted to a root-owned, SHA-validating deployment command. Enforce strict host key checking, serialize deployments, and preserve existing administrative SSH and Lightsail browser SSH access.
- **Why:** Standard GitHub-hosted runner egress addresses change. The project owner selected standard runners, approved public port 22 subject to the listed safeguards, and excluded larger/self-hosted runners, AWS IAM/OIDC and dynamic firewall management.
- **Evidence:** Project owner’s explicit approval of the Milestone 1 plan and D-008 proposal on 2026-12-05.
- **Source:** user · confidence high

## D-009 · Owner-controlled releases with automatic deployment
- **Status:** approved
- **Date:** 2026-12-06
- **Confirmed:** 2026-12-06
- **Rule:** After all CI checks pass for a `main` push, GitHub Actions automatically publishes commit-SHA images and deploys them to Lightsail without a required GitHub Environment reviewer. Restrict deployment eligibility to `main` and serialize deploy jobs. The project owner controls releases by personally reviewing and merging PRs; this is an owner process, not enforced by branch protection while `main` remains unprotected.
- **Why:** Satisfy the automatic deployment requirement while retaining owner control of intended releases through PR review.
- **Evidence:** Project owner's explicit final decision on 2026-12-06; read-only GitHub API verification confirmed no required reviewer, `main`-only Environment deployment policy and disabled administrator bypass.
- **Source:** user · confidence high

## D-010 · Department shift patterns and staffing baseline
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Use three 8-hour shifts on weekdays (07:00–15:00, 15:00–23:00, 23:00–07:00) and two 12-hour shifts on weekends and public holidays (07:00–19:00, 19:00–07:00). Apply the department's stated minimum coverage: weekday shift 1 has three assistants plus a Head Nurse, one nurse aide/care worker, one porter and one registrar; weekday shifts 2 and 3 each have one assistant and one nurse aide/care worker; each weekend/holiday shift has one assistant and one nurse aide/care worker. The weekday morning shift requires Head Nurse coverage (the Head Nurse or one substitute) and registrar coverage (the registrar or one substitute). If no porter is assigned on weekday shift 1, assign two nurse aides/care workers. The Head Doctor stated that the listed scheduling rules are mandatory.
- **Why:** The department's real shift pattern and minimum coverage are inputs to assisted scheduling and validation.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:17-19,45-57,96-102`; the 19:00–07:00 end time was clarified by the project owner on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-012 · Monthly shift premium eligibility
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Evaluate the optional shift premium by calendar month. The reported minimum pattern is five morning, five afternoon and five night shifts. When an employee has at least five leave days in the month, the minimum pattern becomes four morning, four afternoon and four night shifts.
- **Why:** The department's payroll eligibility includes a shift-pattern premium that depends on the monthly shift mix and leave.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:266-268`; the project owner confirmed the calendar-month payroll period and that exactly five leave days trigger the 4-4-4 minimum on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-013 · Department roster and timesheet responsibilities
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Only the Head Nurse may edit the department roster. The Head Nurse approves shift swaps. The Head Doctor approves the monthly timesheet. These hospital responsibilities do not, by themselves, determine the corresponding P47 application roles.
- **Why:** Roster editing, swap approval and payroll sign-off belong to distinct department responsibilities.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:120-122,225-227,253-255`; approved by the project owner on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-014 · Reconfirm changed publication shortages
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** If roster shortages change while publication confirmation is open, invalidate the old confirmation, show the current shortage list, and require a new explicit confirmation before publication.
- **Why:** The Head Nurse must confirm the shortages in the roster version that will actually be published.
- **Evidence:** Project owner's answer to Q-007 on 2026-12-07.
- **Source:** user · confidence high

## D-015 · Record hospital-approved leave
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Leave is approved through the hospital's existing process. The Head Nurse records approved leave in P47. P47 does not provide an employee leave-request or leave-approval workflow.
- **Why:** The project owner selected the minimal leave workflow and the interview did not establish an in-app request process.
- **Evidence:** Project owner's answer to Q-008, option A, on 2026-12-07. Hospital confirmation of the existing approval process remains pending.
- **Source:** user · confidence high

## D-016 · Head Nurse records staff availability
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** The Head Nurse enters staff availability in P47 based on the department's existing discussions. Employees do not enter availability directly in P47.
- **Why:** The project owner selected the Head Nurse-entered workflow.
- **Evidence:** Project owner's answer to Q-008 on 2026-12-07.
- **Source:** user · confidence high

## D-017 · Night-shift assignment limits
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Treat weekday 23:00–07:00 shifts and weekend/holiday 19:00–07:00 shifts as night shifts. An employee may work at most three consecutive night-shift assignments and five night-shift assignments per month. Count each overnight assignment once on the roster date it starts.
- **Why:** The monthly and consecutive night limits must count the department's two overnight shift types consistently.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:80-86`; the project owner clarified that both types count, that the monthly limit counts assignments, and that overnight shifts count on their start date on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-018 · Monthly date-specific availability
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** For each roster month, record each employee's available and unavailable dates and any preferred shifts. The Head Nurse enters this information in P47.
- **Why:** The monthly scheduling process needs date-specific availability and preferences as inputs to assisted generation.
- **Evidence:** Project owner's answers to Q-008 on 2026-12-07; Head Nurse entry is D-016.
- **Source:** user · confidence high

## D-019 · Unavailable dates block assignments
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Treat a date entered as unavailable as a hard scheduling block. If coverage is short, the Head Nurse may update the availability entry and run generation again; the generator does not override the unavailable status. Keep this rule for the current implementation plan and revisit it if implementation evidence shows a necessary change.
- **Why:** Availability should remain a constraint distinct from preferred shifts, while the Head Nurse retains control of the source data.
- **Evidence:** Project owner's answer to Q-008 on 2026-12-07.
- **Source:** user · confidence high

## D-020 · Rest and consecutive-work limits
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** After an 8-hour shift, at least 24 hours must pass between consecutive shift start times. After any 12-hour shift, including a night shift, require at least 24 hours of rest from the shift's end. An employee may work at most one shift per roster day and at most five consecutive working days; after the fifth day, require at least 48 hours of rest from the end of the last shift. Apply the consecutive-days rule across calendar-week and calendar-month boundaries. Do not impose a 40-hour weekly cap or a five-shift calendar-week limit without confirmation; the explicit weekly-hour maximum remains unresolved. Apply these constraints to assisted generation, manual editing, swaps, transfers, emergency replacements and every link in a proposed chain.
- **Why:** The department's confirmed rest and consecutive-day constraints must be applied consistently to every way a roster assignment can be created or changed.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:75-90`; project-owner clarifications on 2026-12-07. The project owner reports that the supplied roster includes weeks exceeding 40 worked hours (`ROSTER.md:18-62`).
- **Source:** user-confirmed requirements · confidence high

## D-021 · Roster-based payroll planning and attendance comparison
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Calculate planned hours from the published roster and actual worked hours from clock-in and clock-out times. Calculate shift premiums from the published roster. Include planned hours, actual hours and their differences in the payroll report. Do not automatically convert differences into additional payments or salary deductions. The exact treatment of discrepancies awaits hospital confirmation.
- **Why:** Payroll needs planned and actual records for comparison while the department confirms how discrepancies affect pay.
- **Evidence:** Project owner's answer to Q-014 on 2026-12-07.
- **Source:** user · confidence high

## D-022 · Simple printable payroll report
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** P47 produces a simple printable payroll report; there is no existing hospital template to reproduce. Include planned hours, actual hours, their difference, and the roster-based shift premium.
- **Why:** The project owner confirmed the hospital has no report template and selected the simple report option.
- **Evidence:** Project owner's answer to Q-005 on 2026-12-07.
- **Source:** user · confidence high

## D-023 · Shared marketplace for swaps and illness transfers
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Employees may submit a named-colleague swap or publish an open swap offer. An open transfer without a reciprocal shift is permitted only for illness. Eligible colleagues may view open offers and submit proposals in real time. Automatically validate every proposal against current scheduling rules and require approval by the Head Nurse or Head Doctor. Use one marketplace for swaps and transfers. Preserve approval deadlines, assignment history, concurrency protection and chain-swap functionality; unresolved deadline and chain details remain under Q-012 and Q-015.
- **Why:** The shared marketplace supports P47's open-offer requirements while retaining the hospital's named-swap practice and illness-only transfer exception.
- **Evidence:** Project owner's answer to Q-010 on 2026-12-07.
- **Source:** user · confidence high

## D-024 · Fixed application-role responsibilities
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Keep the four application roles Employee, Shift Lead, Manager and Admin, with fixed permissions and no automatic inheritance or configurable permission system. Assign the Head Nurse the Shift Lead role, with permissions to generate, edit and publish the roster, approve shift changes and export payroll. Assign the Head Doctor the Manager role, with permissions to view the roster, review and approve payroll, and approve shift changes. One approval from either Shift Lead or Manager is sufficient for a shift change. The Admin role may create employee accounts (D-026); its other permissions and other unconfirmed responsibilities remain under Q-011.
- **Why:** Application roles should match the department's actual responsibilities while keeping access simple.
- **Evidence:** Project owner's answers to Q-011 and question 93 on 2026-12-07.
- **Source:** user · confidence high

## D-026 · Admin provisions employee accounts
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** The P47 Admin role may create employee accounts. This does not establish other Admin permissions or permissions for password recovery; those remain unresolved under Q-011.
- **Why:** The project owner selected Admin as the application role responsible for employee account creation.
- **Evidence:** Project owner's answer to question 93 on 2026-12-07.
- **Source:** user · confidence high

## D-027 · Admin resets employee passwords
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** The P47 Admin role may reset standard employee account passwords. This does not establish password-reset permissions for Head Nurse, Head Doctor or Admin accounts, or the reset procedure; those details remain unresolved under Q-011.
- **Why:** The project owner selected Admin to handle employee password recovery.
- **Evidence:** Project owner's answer to question 94 on 2026-12-07.
- **Source:** user · confidence high

## D-025 · Shift-change approval by either authorized role
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** A shift change must be requested at least 24 hours before the shift, pass automatic scheduling-rule validation and receive one approval from either the Shift Lead or Manager. Do not require both roles to approve and do not approve automatically. Every participant must consent to a multi-person chain. Keep each emergency replacement offer open for 10 minutes. If no candidate accepts, the Head Nurse covers the shift.
- **Why:** The Head Nurse and Head Doctor both have authorized approval responsibility, and one approval is sufficient.
- **Evidence:** Project owner's answer to Q-011 on 2026-12-07; supersedes the Head Nurse-only approval in D-011.
- **Source:** user · confidence high
