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
- D-044 · Rest, consecutive-work and hour limits
- D-021 · Roster-based payroll planning and attendance comparison
- D-022 · Simple printable payroll report
- D-023 · Shared marketplace for swaps and illness transfers
- D-024 · Hospital-specific application roles mapped to P47
- D-026 · Admin provisions employee accounts
- D-027 · Admin resets employee passwords
- D-028 · Head Nurse corrects attendance records
- D-029 · Head Nurse records reported absences
- D-030 · Admin maintains employee qualification records
- D-031 · Admin maintains the shared qualification list
- D-032 · Head Nurse maintains shift qualification requirements
- D-033 · Head Nurse, Head Doctor and Admin view employee directory
- D-034 · Admin resets Head Nurse and Head Doctor passwords
- D-035 · Server administrator resets Admin passwords
- D-036 · Do not force password changes after Admin reset
- D-037 · Admin and Head Nurse maintain employee professional roles and qualifications
- D-038 · Admin sets and directly provides initial employee passwords
- D-039 · Do not force password change at first employee sign-in
- D-040 · Server administrator provides the first Head Doctor's initial password
- D-041 · Expire unapproved shift changes when the shift starts
- D-042 · Record attendance using a numeric code
- D-043 · Use a shared attendance code for signed-in employees
- D-025 · Head Nurse approval for shift changes and replacement chains
- D-045 · Confirmed screen inventory and role-responsive experience
- D-046 · Initialize the anonymized roster with a dedicated production seed script
- D-047 · Powder Blue & Deep Blue visual identity
- D-048 · Configurable versioned multi-role shift staffing and conditional substitution
- D-049 · Mutually exclusive planned leave categories
- D-050 · Porter and registrar contracted weekly hours
- D-051 · Application password policy and Argon2id hashing
- D-052 · Dedicated acceptance account provisioning commands
- D-053 · Temporary exception for Laravel file-validation advisory metadata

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

## D-044 · Rest, consecutive-work and hour limits
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** After an 8-hour shift, at least 24 hours must pass between consecutive shift start times. After any 12-hour shift, including a night shift, require at least 24 hours of rest from the shift's end. An employee may work at most one shift per roster day and at most five consecutive working days; after the fifth day, require at least 48 hours of rest from the end of the last shift. Apply the consecutive-days rule across calendar-week and calendar-month boundaries. Limit scheduled work to 48 hours per week. Limit scheduled work in a calendar month to eight hours multiplied by the number of workdays in that month, excluding Saturdays, Sundays and legal holidays; for 20 workdays the limit is 160 hours. Apply these constraints to assisted generation, manual editing, swaps, transfers, emergency replacements and every link in a proposed chain. The precise weekly boundary and payroll treatment of 12-hour shifts and compensatory time remain open under Q-008 and Q-014.
- **Why:** The project owner supplied the 48-hour weekly maximum and reaffirmed the monthly workdays-times-eight formula while retaining the previously confirmed rest and consecutive-work rules.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:75-90`; project-owner answers on 2026-12-07 and 2026-12-08. The supplied roster includes weeks exceeding 40 worked hours (`ROSTER.md:18-62`).
- **Source:** user-confirmed project requirements · confidence high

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
- **Confirmed:** 2026-12-08
- **Rule:** Employees may submit a named-colleague swap or publish an open swap offer. An open transfer without a reciprocal shift is permitted only for illness. Eligible colleagues may view open offers and submit proposals in real time. Automatically validate every proposal against current scheduling rules and require one approval from the Head Nurse. Use one marketplace for swaps and transfers. Preserve approval deadlines, assignment history, concurrency protection and chain-swap functionality; unresolved deadline and chain details remain under Q-012 and Q-015.
- **Why:** The shared marketplace supports P47's open-offer requirements while retaining the hospital's named-swap practice and illness-only transfer exception.
- **Evidence:** Project owner's answer to Q-010 on 2026-12-07 and role-mapping clarification on 2026-12-08.
- **Source:** user · confidence high

## D-024 · Hospital-specific application roles mapped to P47
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-08
- **Rule:** Use exactly four fixed application role identifiers: `employee`, `head_nurse`, `head_doctor` and `admin`. Map them to P47's required role functions as follows: `employee` fulfills Employee; `head_nurse` corresponds to Shift Lead and also carries the operational manager responsibilities P47 requires for roster generation, editing, publication, shift approvals, emergency replacement chains and payroll export; `head_doctor` corresponds to Manager for department oversight, roster viewing and payroll approval; `admin` fulfills Admin and may create employee accounts and reset standard employee passwords (D-026, D-027). The Head Nurse's operational approval duties are a deliberate difference from P47's generic Manager title; do not grant the Head Doctor shift-approval permissions solely to imitate that title. Keep permissions fixed, without automatic inheritance or a configurable permission system. Do not introduce additional application roles or permissions solely to reproduce generic job titles. Unconfirmed permissions remain under Q-011.
- **Why:** The application's role names and authority should follow the hospital hierarchy while documenting how those roles fulfill P47's four role requirements.
- **Evidence:** Project owner's role-mapping instructions on 2026-12-08, refining the answers to Q-011 and questions 93–95.
- **Source:** user · confidence high

## D-026 · Admin provisions employee accounts
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** The `admin` application role may create employee accounts. Other Admin permissions remain unresolved under Q-011; employee password reset is separately confirmed in D-027.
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

## D-028 · Head Nurse corrects attendance records
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** The `head_nurse` application role may correct attendance records, including estimated clock-outs. This establishes the application's role permission only. The exact missed-clock-out estimate, audit details, reason requirement, approval workflow and payroll-export behavior remain pending hospital confirmation under Q-006.
- **Why:** The project owner selected the Head Nurse as the role responsible for attendance corrections, consistent with the hospital-specific operational role mapping.
- **Evidence:** Project owner's answer A to question 96 on 2026-12-08.
- **Source:** user · confidence high

## D-029 · Head Nurse records reported absences
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** The `head_nurse` application role records an employee's reported absence against the employee's shift assignment for attendance and payroll reporting. Recording the absence does not automatically start an emergency replacement chain; the Head Nurse starts that chain separately after learning of the absence (D-025).
- **Why:** The project owner assigned absence recording to the Head Nurse, whose role manages the operational roster and replacement process.
- **Evidence:** Project owner's answer A to question 97 on 2026-12-08.
- **Source:** user · confidence high

## D-030 · Admin maintains employee qualification records
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** The `admin` application role may maintain employee qualification records in P47. This permission does not establish who maintains the shared department qualification list or the qualifications required by shifts; those responsibilities remain unresolved under Q-011.
- **Why:** The project owner selected Admin to maintain employee qualification records.
- **Evidence:** Project owner's answer C to question 98 on 2026-12-08.
- **Source:** user · confidence high

## D-031 · Admin maintains the shared qualification list
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** The `admin` application role may maintain the shared department qualification list used by employee qualification records and shift qualification requirements. This decision does not determine who maintains the qualifications required by individual shifts.
- **Why:** The project owner selected Admin to maintain the shared qualification list, extending the existing Admin permission to maintain employee qualification records (D-030).
- **Evidence:** Project owner's answer A to question 99 on 2026-12-08.
- **Source:** user · confidence high

## D-032 · Head Nurse maintains shift qualification requirements
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** The `head_nurse` application role may maintain the qualification requirements for individual shifts. Admin continues to maintain the shared department qualification list under D-031.
- **Why:** The project owner selected the Head Nurse for this permission, which is tied to operational roster management.
- **Evidence:** Project owner's answer A to question 100 on 2026-12-08.
- **Source:** user · confidence high

## D-033 · Head Nurse, Head Doctor and Admin view employee directory
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory, including employee professional roles and qualification records. This is read access only and does not grant additional editing or employee-management permissions. Employee-facing roster and marketplace responses remain limited to the fields specified for those workflows.
- **Why:** The project owner selected all three hospital roles for full directory visibility, reflecting their operational, oversight and administrative responsibilities.
- **Evidence:** Project owner's answer D to question 101 on 2026-12-08.
- **Source:** user · confidence high

## D-034 · Admin resets Head Nurse and Head Doctor passwords
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** The `admin` application role may reset passwords for `head_nurse` and `head_doctor` accounts. This does not establish who may reset Admin account passwords or the reset procedure.
- **Why:** The project owner selected Admin to handle password resets for the two operational and oversight roles.
- **Evidence:** Project owner's answer A to question 102 on 2026-12-08.
- **Source:** user · confidence high

## D-035 · Server administrator resets Admin passwords
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** Only a server administrator may reset the password for an `admin` application account. This does not decide the recovery procedure.
- **Why:** The project owner selected the server administrator, keeping Admin-account recovery outside the application roles.
- **Evidence:** Project owner's answer A to question 103 on 2026-12-08.
- **Source:** user · confidence high

## D-036 · Do not force password changes after Admin reset
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** After Admin resets a standard employee, Head Nurse or Head Doctor password, do not require a password change at the account's next sign-in. This does not determine the rest of the reset procedure or the procedure for server-administrator resets of Admin accounts.
- **Why:** The project owner selected the simpler behavior for this school project.
- **Evidence:** Project owner's answer B to question 104 on 2026-12-08, with the clarification to keep the policy simple for now.
- **Source:** user · confidence high

## D-037 · Admin and Head Nurse maintain employee professional roles and qualifications
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** Both the `admin` and `head_nurse` application roles may assign or change an employee's professional role and qualification records. This does not change Admin's authority to maintain the shared department qualification list (D-031) or the Head Nurse's authority to maintain qualification requirements for individual shifts (D-032).
- **Why:** The project owner selected both roles to maintain these employee records.
- **Evidence:** Project owner's answer to question 105 and clarification on 2026-12-08.
- **Source:** user · confidence high

## D-038 · Admin sets and directly provides initial employee passwords
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** When creating an employee account, Admin sets the initial password and gives it directly to the employee. The employee is not required to change it at first sign-in (D-039).
- **Why:** The project owner selected the simple direct handoff for the school project.
- **Evidence:** Project owner's answer A to question 106 on 2026-12-08.
- **Source:** user · confidence high

## D-039 · Do not force password change at first employee sign-in
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** A newly created employee is not required to change the Admin-provided initial password at first sign-in. This decision applies to new employee accounts only and does not determine password-reset or recovery behavior for existing accounts.
- **Why:** The project owner selected option B for question 107.
- **Evidence:** Project owner's answer B to question 107 on 2026-12-08.
- **Source:** user · confidence high

## D-040 · Server administrator provides the first Head Doctor's initial password
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** For a new installation, a server administrator sets the first Head Doctor account's initial password and gives it directly to the Head Doctor.
- **Why:** The project owner selected option A for question 108.
- **Evidence:** Project owner's answer A to question 108 on 2026-12-08.
- **Source:** user · confidence high

## D-041 · Expire unapproved shift changes when the shift starts
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** A shift-change request that has not been approved expires automatically when the affected shift starts. The existing requirement to submit requests at least 24 hours before the shift remains in force (D-025).
- **Why:** The project owner selected automatic expiry at the shift-start boundary to prevent stale requests from remaining actionable.
- **Evidence:** Project owner's answer A to question 109 on 2026-12-08.
- **Source:** user · confidence high

## D-042 · Record attendance using a numeric code
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** Staff record attendance by entering a numeric code. This decision does not specify how the code is issued, presented, changed or validated.
- **Why:** The project owner selected numeric-code attendance for the school project.
- **Evidence:** Project owner's answer C to question 110 on 2026-12-08.
- **Source:** user · confidence high

## D-043 · Use a shared attendance code for signed-in employees
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** Use one numeric attendance code shared by the department. Employees must be signed in to record attendance with it. Code generation, presentation, rotation and validation remain unspecified.
- **Why:** The project owner selected the shared-code option for the school project.
- **Evidence:** Project owner's answer A to question 111 on 2026-12-08.
- **Source:** user · confidence high

## D-025 · Head Nurse approval for shift changes and replacement chains
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-08
- **Rule:** A shift change must be requested at least 24 hours before the shift, pass automatic scheduling-rule validation and receive one approval from the Head Nurse, who fulfills P47's operational manager approval function. The Head Doctor does not receive shift-approval permission solely to match P47's generic Manager title. Do not approve automatically. Every participant must consent to a multi-person chain. The Head Nurse manages emergency replacement chains, including starting and ordering offers and approving the accepted replacement. Keep each emergency replacement offer open for 10 minutes. If no candidate accepts, the Head Nurse covers the shift.
- **Why:** The Head Nurse is responsible for daily roster operations and emergency coverage in the hospital hierarchy.
- **Evidence:** Project owner's answers to questions 95 and the hospital-specific role-mapping instructions on 2026-12-08; retains the 24-hour notice, consent, timing and fallback constraints previously confirmed in D-011.
- **Source:** user · confidence high

## D-045 · Confirmed screen inventory and role-responsive experience
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** Use the project-owner-confirmed DS-002–DS-013 inventory and scopes in `docs/design/registry.yaml`; DS-001 remains unchanged. Keep DS-002–DS-012 as user workflow screens and DS-013 as the shared application-shell component. Each role has a distinct dashboard. The whole Employee experience is mobile-first; management interfaces are desktop-first and responsive. Reuse a screen across implementation slices where appropriate; dialogs, drawers, actions and workflow states are part of their owning screen, not separate screens. Registry entries remain inactive until their mocks exist.
- **Why:** The confirmed inventory groups screens by actual user workflows and gives the design and implementation plans stable screen references.
- **Evidence:** Project owner's confirmed inventory and instruction on 2026-12-08.
- **Source:** user · confidence high

## D-046 · Initialize the anonymized roster with a dedicated production seed script
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** Keep DOD-03 in scope and load the permitted anonymized monthly roster into the production database through a dedicated seed script. This is demo-data initialization; it does not add a user-facing roster import screen, upload functionality or import API.
- **Why:** DOD-03 requires the real anonymized monthly roster to be loaded live, while the project owner explicitly excluded user-facing import functionality.
- **Evidence:** Project owner's approval and clarification on 2026-12-08.
- **Source:** user · confidence high

## D-047 · Powder Blue & Deep Blue visual identity
- **Status:** approved
- **Date:** 2026-12-09
- **Confirmed:** 2026-12-09
- **Rule:** Use the Powder Blue & Deep Blue semantic color mapping in `docs/design/DESIGN.md` across Hospital Shift Manager (Grafic Smart). Use powder blue for large brand surfaces, deep blue for primary and interactive accents, and soft lilac as a complementary accent. Keep the roster semantic colors unchanged. This is a color-only identity change; preserve screen and component layouts, dimensions, typography, spacing, radii, shadows, motion, breakpoints, copy and behavior. The repository's design tokens and mocks remain the source of truth for Figma.
- **Why:** The project owner approved a new global color direction and supplied a login visual reference while explicitly preserving all non-color design decisions.
- **Evidence:** Project owner's explicit approval of the Powder Blue & Deep Blue palette and plan on 2026-12-09.
- **Source:** user · confidence high

## D-048 · Configurable versioned multi-role shift staffing and conditional substitution
- **Status:** approved
- **Date:** 2026-12-09
- **Confirmed:** 2026-12-09
- **Rule:** Represent one dated shift occurrence as one time interval with one or more staffing requirements. Each requirement identifies one professional role, required count, required qualifications and applicable substitute qualifications, and expands into independently assignable places. Store reusable shift definitions as immutable versions. D-010's patterns and counts are initial configuration data, not hardcoded staffing logic. A dated occurrence remains tied to the version used when created; changing configuration creates a new version for future occurrences and does not silently alter existing or published rosters. A change to an existing draft occurrence must be explicit. The designated Head Nurse and designated registrar must each fill their respective day-shift places unless a recorded `Concediu`, `Liber`, `Eveniment` or declared-unavailability input makes that employee unavailable for the applicable shift. Substitution eligibility is represented separately by qualifications: `head_nurse_substitute` and `registrar_substitute`. Only when the corresponding designated employee is unavailable under one of those recorded inputs may an employee with the matching substitute qualification fill that place. Being unassigned is not an activation condition. The substitute must also be available and satisfy all other approved scheduling constraints. If no eligible substitute exists, report a staffing shortage. Preserve the leave/unavailability input category for its existing payroll and working-hour treatment. Do not add a separate absence mechanism for these substitutions. If no porter is assigned on weekday shift 1, require two nurse aides/care workers through a separate staffing fallback, not substitution. Keep exactly four fixed application roles; the roles allowed to edit shift definitions and staffing counts remain subject to Q-011. The Admin maintains the shared qualification list; the Head Nurse maintains per-shift qualification requirements; Admin and Head Nurse may maintain employee qualification records, as already approved. Do not add a generic rule engine, qualification expiry, documents or proficiency levels.
- **Why:** The staffing baseline includes several professional roles in one dated shift. Versioned configuration supports authorized changes while preserving existing roster meaning, and the substitution gate prevents a qualified substitute from displacing a present designated employee.
- **Evidence:** Project owner's explicit clarifications on 2026-12-09, read with D-010, D-015–D-019, D-031–D-032, D-037 and Q-008.
- **Source:** user · confidence high

## D-049 · Mutually exclusive planned leave categories
- **Status:** approved
- **Date:** 2026-12-09
- **Confirmed:** 2026-12-09
- **Rule:** An employee may have at most one of `Concediu`, `Liber` or `Eveniment` recorded for the same calendar date. Declared unavailability remains a separate input category and is not included in this mutual-exclusion rule. Preserve the categories and their existing payroll and working-hour implications; this decision adds no payroll behavior.
- **Why:** The project owner clarified the relationship between the three planned leave categories while approving the relational schema.
- **Evidence:** Project-owner clarification recorded under Q-008 on 2026-12-09 and explicit approval of the schema and D-049 proposal on 2026-12-09.
- **Source:** user · confidence high

## D-050 · Porter and registrar contracted weekly hours
- **Status:** approved
- **Date:** 2026-12-09
- **Confirmed:** 2026-12-09
- **Rule:** The porter and registrar have 40-hour weekly contracts. Keep contractual hours separate from D-044's maximum of 48 scheduled hours per week. This does not establish contract hours for other roles, an additional scheduling cap, overtime rules, 12-hour shift payroll treatment or payroll reconciliation behavior.
- **Why:** The project owner clarified the two contract values and their relationship to the approved scheduling limit while reviewing the relational schema.
- **Evidence:** Project-owner clarification recorded under Q-014 on 2026-12-09 and explicit approval of the schema and D-050 proposal on 2026-12-09.
- **Source:** user · confidence high

## D-051 · Application password policy and Argon2id hashing
- **Status:** approved
- **Date:** 2026-12-09
- **Confirmed:** 2026-12-09
- **Rule:** All application account passwords must be at least 15 characters. Support passwords of at least 64 characters, including spaces and passphrases; impose no mandatory character-composition rules. Reject missing or empty passwords, never silently truncate a password, and persist only password hashes. Use Laravel's native Argon2id hashing facilities application-wide, configured with `HASH_DRIVER=argon2id` in local development, tests, CI and production. Retain Laravel's standard Argon2id cost parameters unless measured performance justifies a change and the project owner approves it. Ensure the entire submitted password is verified, including inputs beyond bcrypt's 72-byte limit.
- **Why:** The project requires long passphrases without composition rules and must avoid bcrypt's 72-byte input limit. NIST SP 800-63B-4 specifies a 15-character minimum for single-factor passwords, recommends allowing at least 64 characters, and advises accepting spaces, avoiding composition rules and verifying the full password.
- **Evidence:** Project owner's explicit approval on 2026-12-09; [NIST SP 800-63B-4, Password Verifiers](https://pages.nist.gov/800-63-4/sp800-63b.html).
- **Source:** user · confidence high

## D-052 · Dedicated acceptance account provisioning commands
- **Status:** approved
- **Date:** 2026-12-10
- **Confirmed:** 2026-12-10
- **Rule:** Provide four separate Artisan commands, `acceptance:provision-employee`, `acceptance:provision-head-nurse`, `acceptance:provision-head-doctor` and `acceptance:provision-admin`. Each command creates one dedicated acceptance account with its fixed application role and accepts no configurable role. Prompt interactively for name, email and a hidden password. Share the provisioning logic; reject duplicate emails and never overwrite an existing account or change its role. Apply D-051 validation and Argon2id hashing. Restrict command use to authorized server administrators through server-side command access. Do not expose acceptance provisioning through APIs or the frontend. This authorization applies only to dedicated acceptance accounts and does not authorize general staff account management. Preserve D-040's initial Head Doctor provisioning command.
- **Why:** Dedicated role accounts are required for Slice 1 production acceptance, and the owner explicitly authorized a constrained server-side provisioning mechanism after existing approved provisioning mechanisms proved insufficient.
- **Evidence:** Project owner's explicit approval of the four fixed-role commands and constraints on 2026-12-10.
- **Source:** user · confidence high

## D-053 · Temporary exception for Laravel file-validation advisory metadata
- **Status:** approved
- **Date:** 2026-12-10
- **Rule:** Temporarily configure Composer to ignore only Packagist advisory `PKSA-8qx3-n5y5-vvnd` (`GHSA-78fx-h6xr-vch4`) for security blocking and audit reporting. Omit `on-block` and `on-audit` so Composer applies the ignore in both contexts. Keep Composer audit enabled and retain default blocking and reporting for every other advisory. This is a metadata false-positive exception, not a code-level vulnerability waiver.
- **Why:** The original GitHub advisory lists affected versions as `<11.44.1, >=12, <12.1.1`, which excludes Laravel 13. Packagist currently reports `<11.44.1|>=12|<12.1.1`; Composer interprets `|` as OR, incorrectly classifying every Laravel 12+ release as affected and blocking Laravel 13.46.0.
- **Risks:** This ID-level exception also hides and unblocks this advisory if its affected range is later expanded to include Laravel 13 or another version used by this project.
- **Removal condition:** Remove the exception after Packagist publishes the corrected range and a cache-cleared Composer audit and dependency resolution confirm the advisory no longer matches the project's Laravel version. Until then, review the upstream advisory and Packagist metadata periodically.
- **Evidence:** [GitHub advisory GHSA-78fx-h6xr-vch4](https://github.com/laravel/framework/security/advisories/GHSA-78fx-h6xr-vch4); [Composer version constraint syntax](https://getcomposer.org/doc/articles/versions.md); [Composer advisory ignore-id configuration](https://getcomposer.org/doc/06-config.md#ignore-id); Composer 2.11.3's `IgnoreIdRule` and `AdvisoriesPolicyConfig::getIgnoreIdForOperation` default both scope flags to `true`; Packagist audit output dated 2026-12-10.
- **Source:** user approval dated 2026-12-10 · confidence high
