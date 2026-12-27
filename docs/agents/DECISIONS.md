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
- D-066 · OR-Tools CP-SAT month-wide scheduling sidecar
- D-068 · Deterministic preference tie-breaks and honest solver optimality
- D-069 · Configured scheduled-hour accounting across daylight-saving changes
- D-070 · Closure-date occurrence creation and shared validation boundary
- D-071 · Seeded roster provenance and clearing generated draft assignments
- D-072 · Head Nurse eligibility for regular assistant staffing places
- D-006 · Single-instance deployment and manual backups
- D-007 · Automated release from main
- D-008 · Key-only public SSH deployment access
- D-009 · Owner-controlled releases with automatic deployment
- D-012 · Monthly shift premium eligibility
- D-013 · Department roster and timesheet responsibilities
- D-014 · Reconfirm changed publication shortages
- D-015 · Record hospital-approved leave
- D-016 · Head Nurse records staff availability
- D-017 · Night-shift assignment limits
- D-044 · Rest, consecutive-work and hour limits
- D-021 · Roster-based payroll planning and attendance comparison
- D-022 · Simple printable payroll report
- D-024 · Hospital-specific application roles mapped to P47
- D-026 · Admin provisions employee accounts
- D-027 · Admin resets employee passwords
- D-028 · Head Nurse corrects attendance records
- D-029 · Head Nurse records reported absences
- D-030 · Admin maintains employee qualification records
- D-056 · Fixed department qualification catalogue
- D-033 · Head Nurse, Head Doctor and Admin view employee directory
- D-034 · Admin resets Head Nurse and Head Doctor passwords
- D-035 · Server administrator resets Admin passwords
- D-036 · Do not force password changes after Admin reset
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
- D-051 · Application password policy and Argon2id hashing
- D-052 · Dedicated acceptance account provisioning commands
- D-053 · Temporary exception for Laravel file-validation advisory metadata
- D-054 · Admin maintains contracted weekly hours
- D-057 · shadcn/ui as the frontend component foundation
- D-060 · Shared Infirmier/Îngrijitor staffing places
- D-061 · One monthly planning mark per employee and date
- D-062 · Monthly planning marks and preference semantics
- D-063 · Hard planning restrictions and partial roster generation
- D-064 · Isolate and verify automated test databases
- D-073 · Same-date shift assignments activate qualified substitution
- D-074 · Temporary overstaffing during manual roster editing
- D-075 · Availability marks remove future assignments without confirmation
- D-076 · Roster freshness, preparation saving and reset results
- D-077 · Published roster revisions
- D-079 · Range-based absences and bulk replacement searches
- D-080 · Responses to approved exchanges that later become invalid
- D-081 · Estimated attendance records and correction history
- D-082 · Attendance export and 12-hour payroll reporting
- D-083 · Monthly timesheet review and resubmission lifecycle
- D-088 · Logical removal of non-admin accounts without application restoration
- D-089 · Leadership professional roles determine application roles
- D-090 · Admin edits employee names and login email addresses
- D-091 · Employee and account provisioning is atomic
- D-092 · Password management remains Admin-only
- D-093 · Derive application roles during employee creation
- D-094 · Revoke sessions when login email changes
- D-099 · Rotate and administer the shared attendance code
- D-085 · Shared employee provisioning and administrator password resets
- D-087 · Password reset procedure, audit and session revocation
- D-095 · Marketplace request consent, cancellation and atomic approval
- D-097 · Marketplace exchanges stay within one calendar month
- D-098 · Defer marketplace eligibility validation until employee action
- D-100 · Premium-aware roster generation and current attainment
- D-102 · Employee dashboard greeting follows Bucharest time
- D-103 · Remove schedule-colleague names from the Employee dashboard
- D-104 · Classify and report leave and absence separately from worked time
- D-105 · Attribute planned and worked hours to the shift start date
- D-106 · Calculate shift-premium eligibility from the effective published roster
- D-107 · Resolve missing attendance through manual entry or classified absence
- D-108 · Treat an approved replacement as a normal shift assignment
- D-109 · Submit Pontaj only after month-end attendance is resolved
- D-110 · Keep Pontaj submissions immutable and version resubmissions
- D-111 · Allow both leadership roles to export a clearly identified Pontaj PDF
- D-112 · Classified absence lifecycle and effective roster integration
- D-113 · Do not restore roster assignments after absence cancellation

## D-001 · Standalone frontend and REST backend
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-18
- **Rule:** Use React, TypeScript, Vite and Tailwind in frontend/ and a Laravel REST API in backend/. Keep both in one repository with shared Docker Compose configuration.
- **Why:** The frontend communicates with Laravel through REST.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high

## D-002 · Same-origin session authentication
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-18
- **Rule:** Use Laravel Sanctum session cookies. Caddy serves the frontend and routes API, authentication and Reverb traffic on one HTTPS origin.
- **Why:** The browser uses one hostname for the standalone frontend and API.
- **Evidence:** Project owner’s stack interview, recorded in ARCHITECTURE.md.
- **Source:** user · confidence high

## D-003 · PostgreSQL, database queues and Reverb
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-18
- **Rule:** Use PostgreSQL for application data and Laravel queued jobs. Use Reverb for in-app notifications.
- **Why:** The department chose in-app delivery and one database service.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high

## D-004 · Handwritten API types and minimal testing infrastructure
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-18
- **Rule:** Document endpoints in docs/API.md, maintain handwritten TypeScript types and verify response structures with PHPUnit. Use Playwright with Chromium locally and on GitHub-hosted Ubuntu.
- **Why:** Keep testing and contract tooling minimal.
- **Evidence:** Project owner’s stack interview, recorded in CONTRACTS.md.
- **Source:** user · confidence high

## D-066 · OR-Tools CP-SAT month-wide scheduling sidecar
- **Status:** approved
- **Date:** 2026-12-15
- **Confirmed:** 2026-12-24
- **Rule:** Laravel remains P47's main backend and owns authentication, authorization, business data, persistence, lifecycle and independent whole-roster validation. A private, containerized OR-Tools CP-SAT sidecar performs complete month-wide scheduling optimization and is accessible only by Laravel over a private network. Pin the solver runtime and dependencies and include the service in Compose, CI and production deployment. Model the target month with relevant boundary assignments. Enforce every approved scheduling constraint strictly; order objectives as designated Head Nurse morning-place coverage, count of eligible employees meeting their complete premium pattern, total filled places, then PD/PA/PN preferences; return a valid partial roster when vacancies are necessary. Historical-only violations never make a subsequent month infeasible; boundary assignments still constrain target assignments where the rule spans the boundary. Do not persist a solver result that fails strict Laravel validation.
- **Why:** The project owner approved CP-SAT after reconsidering the earlier custom PHP search proposal; this replaces D-005's PHP generation implementation while retaining its React roster presentation.
- **Evidence:** Project owner's explicit approval of the revised Slice 5 plan and D-005 → D-066 architecture change on 2026-12-15; hierarchy change confirmed by the project owner on 2026-12-24.
- **Source:** project-owner-approved architecture · confidence high

## D-068 · Deterministic preference tie-breaks and honest solver optimality
- **Status:** approved
- **Date:** 2026-12-15
- **Confirmed:** 2026-12-24
- **Rule:** Apply all approved hard constraints before objectives. Lexicographically maximize designated Head Nurse morning-place coverage, completed premium patterns among eligible employees, total filled places, then PD/PA/PN preference matches. A premium pattern is 5/5/5 or 4/4/4 after five qualifying `C` marks. Do not add numeric preference weights, guarantees or new workload-balancing formulas. Canonicalize identical inputs and pin deterministic solver settings. Exact assignment repeatability is retained for controlled regression fixtures; assignment and vacancy identities may vary between wall-clock-limited `FEASIBLE` runs. Every returned result must satisfy all hard constraints, preserve established higher-priority objective values as lower tiers are solved, and report proof status truthfully. Distinguish a proven optimum across every objective tier from the best valid result found when search terminates without proof. The 10-second p95 generation target is a performance goal, not permission to weaken correctness or constraints.
- **Why:** The owner approved this tie-break semantics and target while requiring truthful optimization reporting and correctness priority.
- **Evidence:** Project-owner answers and explicit approval of the final Slice 5 plan on 2026-12-15; hierarchy and time-limited assignment-repeatability clarification confirmed by the project owner on 2026-12-24.
- **Source:** project-owner-approved prototype decision · confidence high

## D-069 · Configured scheduled-hour accounting across daylight-saving changes
- **Status:** approved
- **Date:** 2026-12-15
- **Confirmed:** 2026-12-25
- **Rule:** Scheduled-hour limits use each shift's configured duration and are unaffected by daylight-saving time changes. An 8-hour shift counts as 8 scheduled hours and a 12-hour shift counts as 12, even when the elapsed interval is respectively 7 or 9 hours, or 11 or 13 hours. For weekly and monthly caps, split the configured scheduled hours at local calendar boundaries in Europe/Bucharest according to the local scheduled interval; the split portions must sum exactly to the configured duration without adding or losing hours. Use actual timestamps and elapsed time for mandatory rest and overlap detection. This clarifies D-044's scheduled-hour accounting and preserves its local month-splitting rule.
- **Why:** Hospital staff confirmed that daylight-saving changes do not affect scheduled-hour accounting; actual elapsed time continues to govern rest and overlap.
- **Evidence:** Project owner's confirmation after consulting hospital staff on 2026-12-15.
- **Source:** hospital-confirmed scheduling requirement · confidence high
## D-070 · Closure-date occurrence creation and shared validation boundary
- **Status:** approved
- **Date:** 2026-12-15
- **Confirmed:** 2026-12-18
- **Rule:** Automatic occurrence creation skips hospital closure dates. Manually created occurrences during closures remain allowed. The Slice 5A shared validator validates assignments on every supplied occurrence normally, including manually created closure-date occurrences; it does not filter or reject supplied occurrences based on closure status. Automatic occurrence creation and its closure-date exclusion belong to Slice 5B.
- **Why:** The project owner approved keeping occurrence creation separate from the shared assignment validator while preserving the existing manual-closure exception in D-058.
- **Evidence:** Project owner's explicit approval of the Slice 5A plan clarification on 2026-12-15.
- **Source:** project-owner-approved implementation boundary · confidence high

## D-071 · Seeded roster provenance and clearing generated draft assignments
- **Status:** approved
- **Date:** 2026-12-17
- **Confirmed:** 2026-12-18
- **Rule:** Import the anonymized December 2026 roster from `ROSTER.md` through a dedicated backend seed command using an explicit mapping from each source roster label to an existing employee record. The command must not create employee accounts or guess mappings. Import the original shift assignments and `C`, `L`, and `E` planning inputs, retain source provenance, and report validation findings without changing the source assignments to make them pass validation. Repeated runs must not create duplicates or overwrite later manual assignment corrections. A Head Nurse may clear generated assignments only from an unpublished, editable draft before its roster cutoff; clear atomically, retain manual corrections, imported assignments, and assignments for shifts that have started, preserve planning inputs and staffing requirements, and append audit history. Clearing one month must not modify another month.
- **Why:** The approved December data is needed as historical scheduling context, while repeated January generation and safe draft clearing must preserve the imported source and subsequent manual work.
- **Evidence:** Project owner's explicit approval of the Slice 5C seed and clear-action amendments on 2026-12-17.
- **Source:** user · confidence high

## D-072 · Head Nurse eligibility for regular assistant staffing places
- **Status:** approved
- **Date:** 2026-12-18
- **Confirmed:** 2026-12-18
- **Rule:** An employee whose professional role is `asistenta-sefa` may fill a regular `asistent-medical` staffing place on S2, S3, D12 and N12, but not on S1 (weekday 07:00–15:00). S1 retains its dedicated Head Nurse place, separate regular assistant requirements and existing designated-role substitution rules. When the Head Nurse fills a regular assistant place, count that place as covered; do not create an artificial vacancy. Apply this eligibility consistently when constructing occurrences, validating assignments in PHP, generating with OR-Tools, correcting assignments manually and calculating vacancies. Preserve all other approved scheduling, substitution and manual-exception rules.
- **Why:** The project owner clarified the Head Nurse's regular assistant eligibility for the four non-S1 shift patterns.
- **Evidence:** Project owner's explicit approval of Slice 5D plan amendment on 2026-12-18.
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
- **Confirmed:** 2026-12-15
- **Rule:** GitHub Actions builds images, tags them with the commit SHA and publishes them to GHCR. Automatically deploy passing main commits by pulling their images on Lightsail.
- **Why:** Deploy the image associated with the tested commit.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high

## D-008 · Key-only public SSH deployment access
- **Status:** approved
- **Date:** 2026-12-05
- **Confirmed:** 2026-12-15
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

## D-012 · Monthly shift premium eligibility
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-23
- **Rule:** Evaluate the optional shift premium by calendar month. The minimum pattern is five morning, five afternoon and five night shifts, reduced to four of each after at least five explicit `Concediu` (`C`) marks recorded by the Head Nurse for that month. `L`, `E` and absent marks do not qualify. Count an 8-hour afternoon shift as one afternoon shift; a 12-hour day or night shift contributes one matching morning or night shift and four afternoon hours, with two such 12-hour shifts equaling one afternoon shift. The premium is not payroll calculation.
- **Why:** The department's payroll eligibility includes a shift-pattern premium that depends on the monthly shift mix and leave.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:266-268`; the project owner confirmed the calendar-month payroll period and that exactly five leave days trigger the 4-4-4 minimum on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-013 · Department roster and timesheet responsibilities
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-18
- **Rule:** Only the Head Nurse may edit the department roster. The Head Nurse approves shift swaps. The Head Doctor approves the monthly timesheet. These hospital responsibilities do not, by themselves, determine the corresponding P47 application roles.
- **Why:** Roster editing, swap approval and payroll sign-off belong to distinct department responsibilities.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:120-122,225-227,253-255`; approved by the project owner on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-014 · Reconfirm changed publication shortages
- **Status:** approved
- **Date:** 2026-12-07
- **Rule:** If roster shortages, scheduling warnings, staffing discrepancies or boundary context findings change while publication or republication confirmation is open, invalidate the old confirmation, show the current vacancies and warnings, and require a new explicit confirmation before publication or republication. Missing following-month data never blocks publication or requires regeneration. When adjacent-month assignments are available, validate relevant boundary constraints, including previous-month rest and hour calculations. Invalid structure, assignment eligibility, overlap, authorization and lifecycle conditions remain blocking. Scheduling limits, staffing discrepancies and incomplete adjacent-month context are shown for acknowledgement and do not block publication. Record acknowledged warning codes and affected assignments automatically in the audit history; do not require written reasons.
- **Why:** The Head Nurse must confirm the shortages in the roster version that will actually be published.
- **Evidence:** Project owner's answer to Q-007 on 2026-12-07, approved [assisted roster workflow fixes](../plans/assisted-roster-workflow-fixes.md) on 2026-12-20, and manual acceptance corrections on 2026-12-20.
- **Source:** user · confidence high

## D-015 · Record hospital-approved leave
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-18
- **Rule:** Leave is approved through the hospital's existing process. The Head Nurse records approved leave in P47. P47 does not provide an employee leave-request or leave-approval workflow.
- **Why:** The project owner selected the minimal leave workflow and the interview did not establish an in-app request process.
- **Evidence:** Project owner's answer to Q-008, option A, on 2026-12-07; hospital staff confirmed on 2026-12-15 that the Head Doctor approves leave requests through the hospital's existing process.
- **Source:** user · confidence high

## D-016 · Head Nurse records staff availability
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-18
- **Rule:** The Head Nurse enters staff availability in P47 based on the department's existing discussions. Employees do not enter availability directly in P47.
- **Why:** The project owner selected the Head Nurse-entered workflow.
- **Evidence:** Project owner's answer to Q-008 on 2026-12-07.
- **Source:** user · confidence high

## D-017 · Night-shift assignment limits
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-18
- **Rule:** Treat weekday 23:00–07:00 shifts and weekend/holiday 19:00–07:00 shifts as night shifts. An employee may work at most three consecutive night-shift assignments and five night-shift assignments per month. Count each overnight assignment once on the roster date it starts.
- **Why:** The monthly and consecutive night limits must count the department's two overnight shift types consistently.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:80-86`; the project owner clarified that both types count, that the monthly limit counts assignments, and that overnight shifts count on their start date on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-044 · Rest, consecutive-work and hour limits
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-18
- **Rule:** After an 8-hour shift, at least 24 hours must pass between consecutive shift start times. After any 12-hour shift, including a night shift, require at least 24 hours of rest from the shift's end. Automatic generation strictly enforces at most five consecutive working days and at least 48 hours of rest after the fifth day. Manual corrections may override the five-day maximum and the associated 48-hour rest after day five as one permitted exception; no new 48-hour rest is imposed after day six, and existing minimum-rest, overlap, one-shift-per-roster-day, consecutive-night, monthly-night and monthly-cap blockers remain strict. Manual corrections may also override the 48-hour calendar-week scheduled-work cap; generation remains strict. Monthly scheduled work remains capped at eight hours multiplied by the month's workdays, excluding Saturdays, Sundays and legal holidays. For a shift crossing local month midnight, split configured hours at local month boundaries. Evaluate relevant rest and cross-month restrictions from actual start/end timestamps without resetting at month boundaries. Payroll treatment remains open under Q-014.
- **Why:** The project owner supplied the 48-hour weekly maximum and reaffirmed the monthly workdays-times-eight formula while retaining the previously confirmed rest and consecutive-work rules.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:75-90`; project-owner answers on 2026-12-07, 2026-12-08 and 2026-12-15. The supplied roster includes weeks exceeding 40 worked hours (`ROSTER.md:18-62`).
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

## D-024 · Hospital-specific application roles mapped to P47
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-18
- **Rule:** Use exactly four fixed application role identifiers: `employee`, `head_nurse`, `head_doctor` and `admin`. Map them to P47's required role functions as follows: `employee` fulfills Employee; `head_nurse` corresponds to Shift Lead and also carries the operational manager responsibilities P47 requires for roster generation, editing, publication, shift approvals, emergency replacement chains and payroll export; `head_doctor` corresponds to Manager for department oversight, roster viewing and payroll approval; `admin` fulfills Admin and may create employee accounts and reset standard employee passwords (D-026, D-027). The Head Nurse's operational approval duties are a deliberate difference from P47's generic Manager title; do not grant the Head Doctor shift-approval permissions solely to imitate that title. Keep permissions fixed, without automatic inheritance or a configurable permission system. Do not introduce additional application roles or permissions solely to reproduce generic job titles. Unconfirmed permissions remain under Q-011.
- **Why:** The application's role names and authority should follow the hospital hierarchy while documenting how those roles fulfill P47's four role requirements.
- **Evidence:** Project owner's role-mapping instructions on 2026-12-08, refining the answers to Q-011 and questions 93–95.
- **Source:** user · confidence high

## D-026 · Admin provisions employee accounts
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-15
- **Rule:** The `admin` application role may create employee accounts. Other Admin permissions remain unresolved under Q-011; employee password reset is separately confirmed in D-027.
- **Why:** The project owner selected Admin as the application role responsible for employee account creation.
- **Evidence:** Project owner's answer to question 93 on 2026-12-07.
- **Source:** user · confidence high

## D-027 · Admin resets employee passwords
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-15
- **Rule:** The P47 Admin role may reset standard employee account passwords. This does not establish password-reset permissions for Head Nurse, Head Doctor or Admin accounts, or the reset procedure; those details remain unresolved under Q-011.
- **Why:** The project owner selected Admin to handle employee password recovery.
- **Evidence:** Project owner's answer to question 94 on 2026-12-07.
- **Source:** user · confidence high

## D-028 · Head Nurse corrects attendance records
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-15
- **Rule:** The `head_nurse` application role may correct attendance records, including estimated clock-outs. This establishes the application's role permission only. Hospital staff later confirmed the scheduled-shift-end estimate, review flag and audit-preserving correction under Q-006 and D-081. Other correction-preview and reason details remain project-approved prototype behavior; accounting reconciliation remains open under Q-014.
- **Why:** The project owner selected the Head Nurse as the role responsible for attendance corrections, consistent with the hospital-specific operational role mapping.
- **Evidence:** Project owner's answer A to question 96 on 2026-12-08.
- **Source:** user · confidence high

## D-029 · Head Nurse records reported absences
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-15
- **Rule:** The `head_nurse` application role records an employee's reported absence against the employee's shift assignment for attendance and payroll reporting. Recording the absence does not automatically start an emergency replacement chain; the Head Nurse starts that chain separately after learning of the absence (D-025).
- **Why:** The project owner assigned absence recording to the Head Nurse, whose role manages the operational roster and replacement process.
- **Evidence:** Project owner's answer A to question 97 on 2026-12-08.
- **Source:** user · confidence high

## D-030 · Admin maintains employee qualification records
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-15
- **Rule:** The `admin` application role may maintain employee qualification records in P47. This permission does not establish who maintains the shared department qualification list or the qualifications required by shifts; those responsibilities remain unresolved under Q-011.
- **Why:** The project owner selected Admin to maintain employee qualification records.
- **Evidence:** Project owner's answer C to question 98 on 2026-12-08.
- **Source:** user · confidence high

## D-056 · Fixed department qualification catalogue
- **Status:** approved
- **Date:** 2026-12-11
- **Confirmed:** 2026-12-18
- **Rule:** Keep the shared department qualification catalogue fixed to exactly two seeded entries: `head_nurse_substitute` named `Înlocuitor asistentă șefă` and `registrar_substitute` named `Înlocuitor registrator`. Do not provide catalogue creation, rename or retirement management. Admin and Head Nurse may still assign or change these qualifications on employee records under D-037; the Head Nurse may maintain shift qualification requirements under D-032.
- **Why:** The project owner limited Slice 2 to the two current replacement responsibilities and excluded dynamic catalogue management.
- **Evidence:** Project owner's explicit approval of the fixed two-item catalogue replacing D-031 on 2026-12-11.
- **Source:** user · confidence high

## D-033 · Head Nurse, Head Doctor and Admin view employee directory
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-15
- **Rule:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory, including employee professional roles and qualification records. This is read access only and does not grant additional editing or employee-management permissions. Employee-facing roster and marketplace responses remain limited to the fields specified for those workflows.
- **Why:** The project owner selected all three hospital roles for full directory visibility, reflecting their operational, oversight and administrative responsibilities.
- **Evidence:** Project owner's answer D to question 101 on 2026-12-08.
- **Source:** user · confidence high

## D-034 · Admin resets Head Nurse and Head Doctor passwords
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-15
- **Rule:** The `admin` application role may reset passwords for `head_nurse` and `head_doctor` accounts. This does not establish who may reset Admin account passwords or the reset procedure.
- **Why:** The project owner selected Admin to handle password resets for the two operational and oversight roles.
- **Evidence:** Project owner's answer A to question 102 on 2026-12-08.
- **Source:** user · confidence high

## D-035 · Server administrator resets Admin passwords
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-15
- **Rule:** Only a server administrator may reset the password for an `admin` application account. This does not decide the recovery procedure.
- **Why:** The project owner selected the server administrator, keeping Admin-account recovery outside the application roles.
- **Evidence:** Project owner's answer A to question 103 on 2026-12-08.
- **Source:** user · confidence high

## D-036 · Do not force password changes after Admin reset
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-15
- **Rule:** After Admin resets a standard employee, Head Nurse or Head Doctor password, do not require a password change at the account's next sign-in. This does not determine the rest of the reset procedure or the procedure for server-administrator resets of Admin accounts.
- **Why:** The project owner selected the simpler behavior for this school project.
- **Evidence:** Project owner's answer B to question 104 on 2026-12-08, with the clarification to keep the policy simple for now.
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
- **Confirmed:** 2026-12-15
- **Rule:** A shift-change request that has not been approved expires automatically when the affected shift starts. The existing requirement to submit requests at least 24 hours before the shift remains in force (D-025).
- **Why:** The project owner selected automatic expiry at the shift-start boundary to prevent stale requests from remaining actionable.
- **Evidence:** Project owner's answer A to question 109 on 2026-12-08.
- **Source:** user · confidence high

## D-042 · Record attendance using a numeric code
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-25
- **Rule:** Staff record attendance by entering a numeric code. This decision does not specify how the code is issued, presented, changed or validated.
- **Why:** The project owner selected numeric-code attendance for the school project.
- **Evidence:** Project owner's answer C to question 110 on 2026-12-08.
- **Source:** user · confidence high
## D-043 · Use a shared attendance code for signed-in employees
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-25
- **Rule:** Use one numeric attendance code shared by the department. Employees must be signed in to record attendance with it. Code generation, presentation, rotation and validation remain unspecified.
- **Why:** The project owner selected the shared-code option for the school project.
- **Evidence:** Project owner's answer A to question 111 on 2026-12-08.
- **Source:** user · confidence high
## D-025 · Head Nurse approval for shift changes and replacement chains
- **Status:** approved
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-18
- **Rule:** A shift change must be requested at least 24 hours before the shift, pass automatic scheduling-rule validation and receive one approval from the Head Nurse, who fulfills P47's operational manager approval function. The Head Doctor does not receive shift-approval permission solely to match P47's generic Manager title. Do not approve automatically. Every participant must consent to a multi-person chain. The Head Nurse manages emergency replacement chains, including starting and ordering offers and approving the accepted replacement. Keep each emergency replacement offer open for 10 minutes. If no candidate accepts, the Head Nurse covers the shift.
- **Why:** The Head Nurse is responsible for daily roster operations and emergency coverage in the hospital hierarchy.
- **Evidence:** Project owner's answers to questions 95 and the hospital-specific role-mapping instructions on 2026-12-08; retains the 24-hour notice, consent, timing and fallback constraints previously confirmed in D-011.
- **Source:** user · confidence high

## D-045 · Confirmed screen inventory and role-responsive experience
- **Status:** approved
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-25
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
- **Confirmed:** 2026-12-25
- **Rule:** Use the Powder Blue & Deep Blue semantic color mapping in `docs/design/DESIGN.md` across Hospital Shift Manager (Grafic Smart). Use powder blue for large brand surfaces, deep blue for primary and interactive accents, and soft lilac as a complementary accent. Keep the roster semantic colors unchanged. This is a color-only identity change; preserve screen and component layouts, dimensions, typography, spacing, radii, shadows, motion, breakpoints, copy and behavior. The repository's design tokens and mocks remain the source of truth for Figma.
- **Why:** The project owner approved a new global color direction and supplied a login visual reference while explicitly preserving all non-color design decisions.
- **Evidence:** Project owner's explicit approval of the Powder Blue & Deep Blue palette and plan on 2026-12-09.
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

## D-054 · Admin maintains contracted weekly hours
- **Status:** approved
- **Date:** 2026-12-11
- **Confirmed:** 2026-12-11
- **Rule:** Only the `admin` application role may create or change employees’ contracted weekly hours. This permission does not make contract hours a scheduling cap or define payroll, overtime, or additional-pay treatment.
- **Why:** The project owner selected Admin-only access for contracted-hours maintenance while planning Slice 2 staff profiles.
- **Evidence:** Project owner's explicit approval of the combined Day 5/Day 6 Slice 2 plan on 2026-12-11.
- **Source:** user · confidence high

## D-057 · shadcn/ui as the frontend component foundation
- **Status:** approved
- **Date:** 2026-12-13
- **Confirmed:** 2026-12-15
- **Rule:** Use shadcn/ui as the source for future shared frontend components. Initialize it using the official procedure for the existing React, Vite and Tailwind stack, and map its semantic theme variables to the approved tokens in `docs/design/DESIGN.md`. Add components individually when needed. Preserve existing screens and their behavior, keep the current theme configuration and global CSS reset behavior, and retain custom domain-specific interfaces such as shift scheduling and calendar visualization.
- **Why:** Establish a reusable component foundation for future UI development while preserving the approved P47 design system and existing screens.
- **Evidence:** Project owner's explicit approval of the shadcn/ui integration plan and constraints on 2026-12-13.
- **Source:** user · confidence high

## D-060 · Shared Infirmier/Îngrijitor staffing places
- **Status:** approved
- **Date:** 2026-12-13
- **Confirmed:** 2026-12-18
- **Rule:** Preserve D-059's roster exclusions, employee substitute qualifications, fixed shift patterns and staffing versioning. Each new shift definition uses one `Infirmier/Îngrijitor` staffing count, stored under the existing `ingrijitor` professional role code. An employee whose professional role is `infirmier` or `ingrijitor` is eligible for any place in that requirement. Keep those two employee professional roles distinct in the directory. Read existing positive counts for both roles as one sum in configuration; saving creates a new canonical version and does not rewrite published or historical occurrences. The Brancardier leave fallback adds one place to the shared requirement for new versions, while retaining historical role-specific behavior for old versions.
- **Why:** The project owner clarified that Infirmier and Îngrijitor are interchangeable for shift planning and must appear as one option in staffing configuration.
- **Evidence:** Project owner's explicit approval of the shared-count proposal on 2026-12-13.
- **Source:** user · confidence high

## D-061 · One monthly planning mark per employee and date
- **Status:** approved
- **Date:** 2026-12-14
- **Confirmed:** 2026-12-18
- **Rule:** For each employee and calendar date, store at most one monthly planning mark from `C` (`Concediu`), `L` (`Liber`), `E` (`Eveniment`), `PD` (`Preferință dimineață`), `PA` (`Preferință după-amiază`) and `PN` (`Preferință noapte`). Selecting a new mark replaces the existing mark without confirmation. Erase removes the mark; one-step undo restores the prior cell value. Empty cells have no date-specific restriction or preference. Do not display or store multiple marks for one employee/date. Invalid submissions containing multiple entries for one employee/date are rejected without changing saved data. This supersedes D-049's leave-only exclusivity and separate-unavailability behavior.
- **Why:** The project owner approved a single-mark prototype interaction consistent with the existing DS-008 cell editing, erase and undo controls.
- **Evidence:** Project owner's explicit approval of the revised Slice 4 plan on 2026-12-14.
- **Source:** project-owner-approved prototype direction; not a hospital-confirmed policy · confidence high

## D-062 · Monthly planning marks and preference semantics
- **Status:** approved
- **Date:** 2026-12-14
- **Confirmed:** 2026-12-18
- **Rule:** The Head Nurse is the only application role that can view or edit monthly planning inputs. Record one mark per employee/date under D-061; an empty cell means no date-specific restriction or preference. `PD` applies to morning shifts and 12-hour daytime shifts starting in the morning; `PA` applies to afternoon shifts; `PN` applies to regular night shifts and 12-hour overnight shifts. Preferences are soft constraints and are not guaranteed assignments. Keep the existing leave categories and do not add employee leave requests or an in-app approval workflow. This supersedes D-018's earlier available/unavailable-date and preference representation.
- **Why:** The project owner specified the monthly mark vocabulary, preference mapping and role boundary for Slice 4 while retaining the approved external leave workflow.
- **Evidence:** Project owner's explicit approval of the revised Slice 4 plan on 2026-12-14; preference labels and roster interaction are represented in approved DS-008, with the three expressly approved label changes.
- **Source:** project-owner-approved prototype direction; not a hospital-confirmed policy · confidence high

## D-063 · Hard planning restrictions and partial roster generation
- **Status:** approved
- **Date:** 2026-12-14
- **Confirmed:** 2026-12-18
- **Rule:** `C` (`Concediu`), `L` (`Liber`) and `E` (`Eveniment`) are hard scheduling restrictions for automatic generation. A generator never overrides these restrictions to fill coverage. If it cannot fill all staffing places, it generates as much of the roster as possible and leaves remaining places unfilled. During manual correction, the Head Nurse may explicitly confirm that the selected employee is available, replace that employee's existing `C`, `L` or `E` mark with the shift assignment, remove the contradictory mark atomically and record the change automatically in audit history. `L` replaces the hard-unavailability function previously represented by `I`; `I` is not a planning mark. This supersedes D-019's narrower unavailable-date rule.
- **Why:** The project owner defined the hard restriction categories and required partial generation with explicit unfilled-place reasons.
- **Evidence:** Project owner's explicit approval of the revised Slice 4 plan on 2026-12-14.
- **Source:** project-owner-approved prototype direction; not a hospital-confirmed policy · confidence high

## D-064 · Isolate and verify automated test databases
- **Status:** approved
- **Date:** 2026-12-14
- **Confirmed:** 2026-12-18
- **Rule:** Automated backend tests use dedicated isolated PostgreSQL infrastructure and separate test database credentials without development database access. Before RefreshDatabase or any destructive database test operation, verify the resolved Laravel connection and actual PostgreSQL database and user identities. If identity cannot be verified or differs from the approved test target, fail closed before mutation.
- **Why:** An inherited Compose development database environment caused PHPUnit to reset the local development database.
- **Evidence:** Project owner's explicit approval of the database safety plan and these four requirements on 2026-12-14.
- **Source:** user · confidence high

## D-073 · Same-date shift assignments activate qualified substitution
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-19
- **Rule:** Before generation or during roster validation, the designated Head Nurse or Registrar is unavailable for a target shift when either a C/L/E mark is recorded for that roster date or that employee is assigned to a different shift-pattern occurrence on the same roster date. A same-date assignment activates substitution only for a different occurrence/shift; merely being unassigned does not. The substitute must hold the matching fixed qualification, be available, and satisfy all other approved scheduling constraints. This applies in every selected month. Preserve D-065's post-publication emergency replacement chain, offer order, assignment history and final Head Nurse approval.
- **Why:** The project owner confirmed that another same-date shift counts as unavailability for S1 and permits the qualified substitute, then clarified that the Head Nurse's assigned night shift covers the regular nurse place instead of creating a vacancy.
- **Evidence:** Project owner's explicit same-date unavailability answer and Dec 11 clarification on 2026-12-19.
- **Source:** user · confidence high

## D-074 · Temporary overstaffing during manual roster editing
- **Status:** approved
- **Date:** 2026-12-19
- **Rule:** Configured staffing counts are targets during manual draft and published-revision editing. The Head Nurse may add a manual assignment above a target without automatic displacement, a delete-first step or an additional confirmation dialog. Show the staffing count and retain the excess assignment as a manual assignment that contributes to scheduled hours, validation and audit history. Do not create additional configured staffing places. Automatic generation enforces configured capacity. Publication and republication display scheduling warnings and staffing discrepancies, including unresolved overages, and require explicit acknowledgement of the current warning and vacancy fingerprints; acknowledgement does not permit invalid structure, assignments, authorization or lifecycle state. Regeneration may reconsider eligible generated assignments to resolve excess staffing, but never discards manual, imported or otherwise protected assignments. Block generation only when protected assignments alone exceed their eligible configured capacity. Reconcile an eligible manual overage assignment into a newly vacant configured place when possible, preserving its manual provenance and audit history; do not report an overage and vacancy together when the target is met.
- **Why:** The Head Nurse must be able to correct staffing incrementally while automatic generation retains strict staffing capacity, and must be able to publish or republish after reviewing and acknowledging reported scheduling warnings and staffing discrepancies.
- **Evidence:** Project owner's explicit approval of the revised assisted-roster plan and regeneration reconciliation on 2026-12-19, and approved publication and republication acknowledgement amendment on 2026-12-20.
- **Source:** user · confidence high

## D-075 · Availability marks remove future assignments without confirmation
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-19
- **Rule:** Applying `C`, `L` or `E` to a future assigned roster cell directly removes the assignment and applies the mark as one validated, atomic manual operation; do not show a confirmation dialog. The operation follows the applicable staged or automatic saving behavior and supports undo. Manual removability is independent of assignment provenance: future manual, generated and imported assignments may be edited. A shift that has started or ended is protected against manual removal, subject to roster cutoff. This protection rule does not change which assignments regeneration or reset preserves. Preserve the existing explicitly confirmed override when assigning an employee who has `C`, `L` or `E`; that operation removes the contradictory mark atomically and records audit history.
- **Why:** Availability markings and manual edits must work as direct cell operations while honoring the time-based protection rule.
- **Evidence:** Project owner's explicit confirmation of the no-confirmation mark operation, provenance distinction and shift-time protection on 2026-12-19.
- **Source:** user · confidence high

## D-076 · Roster freshness, preparation saving and reset results
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-19
- **Rule:** Validated ordinary manual edits do not stale a roster, require regeneration or prevent further editing and publication. External configuration changes require revalidation; if the roster remains valid, they do not automatically require regeneration. `Salvează marcajele` is available only during initial preparation and saves staged availability, preferences and manual shifts together. Generation saves pending preparation changes automatically. After generation and during published revisions, successful edits save automatically with concise saving, saved and error feedback. Reset clears eligible generated assignments and obsolete generation-result messages while preserving preparation inputs and assignments protected under D-071.
- **Why:** Ordinary edits and preparation saves must not trigger the current overbroad stale-state lockout; reset must return a clean generation-ready result state.
- **Evidence:** Project owner's explicit approval of the amended lifecycle and preparation-saving behavior on 2026-12-19.
- **Source:** user · confidence high

## D-077 · Published roster revisions
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-21
- **Rule:** For any published roster with an unstarted shift before its cutoff, regardless of the selected month, `Editează graficul` opens a separate editable revision. Employees continue seeing the published roster until republication succeeds. The revision supports the approved direct editing, automatic saving, undo, temporary overstaffing and validation behavior. The instruments panel is visible only in revision mode for a published roster. Individual valid corrections apply without a confirmation popup; validation errors appear inline. An unavailable employee still requires an inline explicit availability override before that mark is removed. Only shifts whose start time is still in the future in Europe/Bucharest are editable, including later shifts on the current day; started and completed shifts remain protected. Recheck editability at republication. `Republică graficul` validates and atomically applies the revision with the existing publication acknowledgement and adjacent-month conflict rules. Failed republication leaves the published roster unchanged. `Renunță la modificări` discards only the revision. Do not expose generation or reset while revising a published roster. Notify affected employees only through notification infrastructure already supported by the application; do not add a notification subsystem. Preserve D-067's month ownership, cutoff, protected-assignment generation rules, boundary context and atomic adjacent-month resolution except for the published-edit workflow specified here.
- **Why:** Published changes need an auditable, validated revision boundary while the last published roster remains visible to employees.
- **Evidence:** Project owner's explicit approval of the published revision workflow and its shift-start protection on 2026-12-19, and future-month revision amendment on 2026-12-20.
## D-079 · Range-based absences and bulk replacement searches
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-19
- **Rule:** The Head Nurse may record an employee absence for a date range, including one day. Before confirmation, P47 identifies and displays all affected published shift assignments; one save records those assignments together and groups them under the same absence. Employees cannot record their own absences. Recording an absence never starts replacement searches automatically. The Head Nurse may select multiple affected shifts, review and reorder an independent eligible candidate list for each shift before launching all selected searches in one action. Each list starts in ascending order of scheduled monthly hours under the existing candidate-order rule. Each shift retains an independent emergency replacement chain; the Head Nurse monitors the chains together under the absence and approves each accepted replacement individually. Concurrent chains recheck current eligibility and scheduling constraints. Preserve the 10-minute offer window, shift-start cutoff and existing declined, expired, invalid and unfilled behavior (D-025, D-041, D-065).
- **Why:** The Head Nurse needs to record the full absence before deciding which affected shifts require replacement searches, while each shift remains independently eligible and approvable.
- **Evidence:** Project owner's explicit approval of the DS-010 absence-recording and bulk-replacement decisions on 2026-12-19.
- **Source:** user · confidence high

## D-080 · Responses to approved exchanges that later become invalid
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-19
- **Rule:** If an approved exchange later becomes invalid, notify every original exchange participant and the Head Nurse. Preserve the approved exchange and its assignment history; never automatically reverse it or silently override scheduling constraints. If subsequent illness affects an approved assignment, treat it as a new absence and use the standard emergency replacement workflow. Unaffected original participants keep their assignments and do not need to consent again. The replacement candidate must accept, and the Head Nurse must approve the replacement individually. If no replacement is found, preserve the existing unfilled-chain behavior and notify the Head Nurse. A fresh chain exchange may be explored separately, subject to normal scheduling validation, fresh consent from every participant and Head Nurse approval; never start it automatically. If a later invalidation is caused by another scheduling conflict, notify the same recipients and flag the issue for authorized review without inventing an automatic resolution procedure.
- **Why:** An already approved exchange must retain its history and assignments while a later illness or conflict is handled explicitly without bypassing consent or scheduling validation.
- **Evidence:** Project owner's Q-015 resolution and explicit DS-010 approval on 2026-12-19.
- **Source:** user · confidence high


## D-081 · Estimated attendance records and correction history
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-25
- **Rule:** When clock-out is missing, estimate it at the scheduled shift end and flag the record for review. The Head Nurse may correct clock-in and clock-out, preserving the original timestamps and correction audit history. Hospital staff confirmed the estimate, review flag and audit-preserving Head Nurse correction. Additional project-approved prototype details are to distinguish estimated from confirmed hours, preview elapsed worked duration before saving, support overnight intervals, recalculate monthly totals after a correction, and not require a correction reason. Compare planned and worked hours over the same elapsed period. Do not treat incomplete records as zero, classify differences automatically as payable overtime or deductions, classify future shifts as missing attendance, or combine CO and CM with worked hours. Shift premium eligibility is based on the published roster and documented rules. Payroll reporting conventions and reconciliation remain unresolved under Q-014.
- **Why:** The attendance review needs transparent estimated records and auditable corrections while payroll treatment remains unresolved.
- **Evidence:** Project owner's DS-011 requirements on 2026-12-19 and confirmation with hospital staff on 2026-12-19 that missing clock-outs use the scheduled shift end, are flagged for review, and may be corrected by the Head Nurse with audit history preserved.
- **Source:** user-confirmed hospital behavior for the estimate, review flag and correction audit; other listed details are project-approved prototype behavior · confidence high

## D-082 · Attendance export and 12-hour payroll reporting
- **Status:** approved
- **Date:** 2026-12-19
- **Rule:** Record a scheduled 12-hour shift as 12 hours in attendance and shift information prepared for accounting. Retain the roster's 8+4 representation for planning; it does not mean four hours of overtime in payroll reporting. Grafic Smart prepares and exports attendance and shift information for accounting; it does not calculate salaries, financial compensation, deductions or compensatory-time balances. This does not claim that full reconciliation with the hospital timesheet has been completed.
- **Why:** The hospital timesheet records scheduled 12-hour shifts as 12 hours, while the roster's 8+4 marking is a planning representation; financial calculations remain outside Grafic Smart.
- **Evidence:** Project owner's inspection of the hospital timesheet and explicit clarification on 2026-12-19. The confidential timesheet is not stored in the repository.
- **Source:** user · confidence high

## D-083 · Monthly timesheet review and resubmission lifecycle
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-19
- **Rule:** The monthly report lifecycle uses `În pregătire`, `Trimis spre aprobare`, `Returnat pentru corectare`, `Retrimis spre aprobare`, and `Aprobat`. The Head Nurse submits a report for review and may export its PDF. The Head Doctor reviews a submitted or resubmitted report and either approves it or returns it for correction. A returned report goes back to the Head Nurse, who corrects attendance through DS-011 and resubmits it as `Retrimis spre aprobare`; it then returns to Head Doctor review and may be approved or returned again. Approval completes the review lifecycle. DS-012 remains a read-only report; attendance corrections happen in DS-011. This lifecycle does not define whether estimated or incomplete attendance, or reported differences, block submission or approval; those conditions remain unresolved under Q-014. Approval does not calculate pay or claim full reconciliation with the hospital timesheet.
- **Why:** The monthly report needs a clear owner handoff, review outcome, correction path and resubmission state while unresolved accounting and approval-eligibility rules remain open.
- **Evidence:** Project owner's explicit approval of the DS-012 workflow and D-083 on 2026-12-19.

## D-088 · Logical removal of non-admin accounts without application restoration
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-21
- **Rule:** Admin may logically remove active employees with the `employee`, `head_nurse` or `head_doctor` application role through the shared employee removal workflow. Administrator (`admin`) accounts cannot be removed through the application. Do not remove the last active Head Nurse or Head Doctor until a successor has been assigned both the corresponding professional role and application role. Removal automatically disables account access, revokes all existing sessions and excludes the employee from future roster generation. Preserve historical rosters, attendance records, timesheets, shift exchanges, qualifications and contract history. Do not silently delete existing future assignments; flag them for Head Nurse review. Removed employees are excluded from Personal and Conturi. Application restoration remains out of scope; no independent account activation/deactivation workflow exists.
- **Why:** Leadership accounts must use the same history-preserving removal process while retaining an active successor for each department leadership function.
- **Evidence:** Project owner's approval and amendment on 2026-12-21, superseding D-086.
- **Source:** user · confidence high

## D-089 · Leadership professional roles determine application roles
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-21
- **Rule:** Professional and application roles remain distinct data fields. When Admin changes an employee's professional role in the existing DS-007 profile editor, the application role is automatically derived as follows: `Medic șef` → `head_doctor`; `Asistentă șefă` → `head_nurse`; all other ordinary professions → `employee`. The update to both role fields is atomic. Only Admin may make professional-role changes that grant or revoke `head_nurse` or `head_doctor`; Head Nurse retains existing professional-role editing permissions for changes among ordinary professions and qualification management. Prevent a change that would leave the department without an active Head Nurse or Head Doctor; a successor counts only after both corresponding roles are assigned. The `admin` application role is exclusively server-managed and cannot be granted or modified through the application. Preserve server-administrator Artisan provisioning for the first Head Doctor account; subsequent leadership changes are Admin-managed through the existing profile editor. Do not add a separate role selector or role-management screen.
- **Why:** Leadership responsibilities require matching professional and application roles while preserving distinct fields and limiting privileged role changes to Admin.
- **Evidence:** Project owner's explicit approval and revised leadership-transfer rule on 2026-12-21.
- **Source:** user · confidence high

## D-090 · Admin edits employee names and login email addresses
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-21
- **Rule:** Admin may edit employee names and email addresses through employee profile management. A changed email address also changes the associated account's login identifier and must remain unique across accounts. Preserve the existing employee and user identities and all relationships and history when either field changes. This resolves the corresponding scope previously left open under Q-011 and supersedes only D-085 and D-087's statements that name/email editing is unresolved or out of scope. Professional-role changes continue to derive application roles under D-089.
- **Why:** Admin needs to maintain staff identity and login contact information while preserving the same employee/account records and their history.
- **Evidence:** Project owner's explicit approval of the revised Account Management plan on 2026-12-21.
- **Source:** user · confidence high

## D-091 · Employee and account provisioning is atomic
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-21
- **Rule:** Create each employee record and its associated user account together in one database transaction. An employee without an account is not a supported state. Do not provide separate account-linking, standalone account creation, or independent employee creation workflows. Preserve the existing unique employee-to-user relationship. The application role is derived from the professional role under D-093.
- **Why:** Staff identity and application access must be provisioned as one consistent unit without duplicate or partially linked records.
- **Evidence:** Project owner's explicit approval of the revised Account Management plan on 2026-12-21.
- **Source:** user · confidence high

## D-092 · Password management remains Admin-only
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-21
- **Rule:** Password management for application accounts is performed by Admin through the approved reset workflow, for eligible `employee`, `head_nurse` and `head_doctor` accounts. Do not provide self-service password change or require a password change after account creation or Admin reset. Preserve D-035 server-administrator-only recovery for `admin` accounts, D-051 password policy and hashing, and D-087 identity verification, session revocation, private credential handoff and audit requirements.
- **Why:** Keep account credential management within the approved Admin reset process and preserve the established direct handoff policy.
- **Evidence:** Project owner's explicit approval of the revised Account Management plan on 2026-12-21.
- **Source:** user · confidence high

## D-093 · Derive application roles during employee creation
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-21
- **Rule:** During Admin employee creation, derive the associated account's application role from the selected professional role using the same mapping as subsequent Admin professional-role edits: `Medic șef` → `head_doctor`, `Asistentă șefă` → `head_nurse`, and all other ordinary professional roles → `employee`. Create the employee and account with those consistent roles in one transaction. Do not require a separate promotion operation. Preserve leadership coverage protections and server-side authorization; `admin` accounts and application roles remain server-managed. The first Head Doctor remains provisioned by a server administrator through Artisan (D-040); the application must not create the first `head_doctor`. This supersedes D-085's fixed `employee` role at creation only when the selected professional role is `Medic șef` or `Asistentă șefă`.
- **Why:** Newly created leadership employees must have application access consistent with their professional role from the start.
- **Evidence:** Project owner's explicit Q-020 resolution on 2026-12-21.
- **Source:** user · confidence high

## D-094 · Revoke sessions when login email changes
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-21
- **Rule:** When Admin changes an employee's login email, update the existing user's login identifier and revoke all existing sessions belonging to that account in the same transaction. Preserve the existing employee and user identities and enforce unique email addresses. Do not store or log credentials.
- **Why:** A change to the account's login identifier must take effect consistently across active sessions while retaining the existing account and employee history.
- **Evidence:** Project owner's explicit approval of the revised Account Management plan on 2026-12-21.
- **Source:** user · confidence high

## D-099 · Rotate and administer the shared attendance code
- **Status:** approved
- **Date:** 2026-12-23
- **Confirmed:** 2026-12-23
- **Rule:** The shared department attendance code is rotated automatically at the Europe/Bucharest calendar-day boundary. Admin alone may view and manually set the active six-digit code. Signed-in employees use the active code for clock-in and clock-out. The code is not returned to other roles or written to application logs. This is project-approved prototype behavior; hospital confirmation remains open under Q-013.
- **Why:** Provide a manageable, rotating shared code for the approved attendance prototype while keeping code access restricted to Admin.
- **Evidence:** Project owner's approval of the Prezență backend plan on 2026-12-23.
- **Source:** user · confidence high

## D-085 · Shared employee provisioning and administrator password resets
- **Status:** approved
- **Date:** 2026-12-20
- **Confirmed:** 2026-12-20
- **Rule:** Employee creation is available from Personal (DS-007) and Conturi (DS-014) through one shared employee creation workflow and provisioning process. Do not create an account independently of an employee record. Admin supplies the initial password and communicates it directly to the employee, subject to existing privileged-account provisioning restrictions. Creating an employee creates the associated account with the fixed `employee` application role; there is no application-role selector. Admin may reset passwords for `employee`, `head_nurse` and `head_doctor` accounts, but not `admin` accounts, subject to existing reset restrictions. Preserve the minimum 15-character password length, passphrase support and Argon2id hashing requirements (D-051), and do not require a password change at first sign-in or after reset (D-036, D-039). Do not add email invitations. Name/email editing remains unresolved under Q-011 and is not authorized.
- **Why:** Employee and account records need one consistent provisioning path, while the existing fixed role and credential safeguards remain in force.
- **Evidence:** Project owner's explicit approval of the shared creation and password-management workflows on 2026-12-20.
- **Source:** user · confidence high

## D-087 · Password reset procedure, audit and session revocation
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-21
- **Rule:** Before resetting an eligible employee, Head Nurse or Head Doctor password, Admin verifies the account holder's identity in person. This is an administrative procedure outside the application; do not add automated identity verification. After a successful password reset, invalidate every existing session for that account. Admin communicates the replacement password directly and privately to the verified account holder. Record each password reset event in audit history without storing or logging plaintext passwords. Employee removal also revokes every existing session belonging to the removed employee. Preserve the existing reset permissions in D-027, D-034 and D-035, the 15-character minimum, passphrase support and Argon2id hashing in D-051, and the no-mandatory-change behavior in D-036. Name and email editing remain out of scope under Q-011.
- **Why:** Password changes must follow a clear in-person identity check and private handoff while leaving an audit trail that does not expose credentials; removed employees must lose access through existing sessions as well.
- **Evidence:** Project owner's explicit Q-011 resolution on 2026-12-21.
- **Source:** user · confidence high
- **Source:** user · confidence high

## D-095 · Marketplace request consent, cancellation and atomic approval
- **Status:** approved
- **Date:** 2026-12-21
- **Confirmed:** 2026-12-22
- **Rule:** A named exchange requires explicit acceptance by the selected colleague before Head Nurse review. Rejection closes it; assignments remain unchanged until Head Nurse approval. An open swap or illness-only transfer has at most one active proposal; the first eligible valid proposer reserves it. The offer owner accepts or rejects that proposal. Rejection or proposer withdrawal reopens a still-valid offer before its deadline. Acceptance sends it to Head Nurse approval; Head Nurse rejection closes the request and a new offer may be published. Offer owners may cancel offers, including while a proposal is pending. Proposers may withdraw before owner acceptance. Either participant may cancel an exchange awaiting Head Nurse approval. Any participant in a three-person exchange may cancel before approval. Employees cannot cancel approved exchanges. Notify affected participants of cancellation and withdrawal; cancellation never changes assignments. Three-person exchanges require every participant's consent and are validated and applied as one all-or-nothing transaction. At final approval, revalidation failure closes the request as invalid, notifies all participants and preserves all assignments. If an approved exchange later becomes invalid, retain the approved exchange and history, notify all original participants and the Head Nurse, and require manual review; never reverse automatically or bypass constraints. The submission cutoff is 24 hours before the earliest affected shift and applies to the actual proposal, not merely its offer. Participant consent and Head Nurse approval may occur inside the final 24 hours, but unapproved exchanges expire at the earliest affected shift start. Enforce both boundaries in backend mutations. Approved changes immediately update the published roster atomically and retain per-place assignment history. Illness transfers do not record leave, absence or payroll adjustments. Emergency replacement chains remain Head Nurse-initiated and managed and are outside this marketplace implementation.
- **Why:** The project owner approved a complete consent, cancellation, deadline and transaction lifecycle for direct, open, illness-transfer and three-person marketplace exchanges.
- **Evidence:** Project owner's explicit Shift Marketplace approval and clarifications on 2026-12-21, retaining D-023, D-025, D-041, D-079 and D-080.
- **Source:** user · confidence high

## D-097 · Marketplace exchanges stay within one calendar month
- **Status:** approved
- **Date:** 2026-12-22
- **Confirmed:** 2026-12-22
- **Rule:** Every direct two-person exchange and every three-person exchange must affect shifts in one calendar month. For an open offer, all exchange legs must be in the offered shift's month; for a named exchange, all legs must be in the same month as the first affected shift. This limits the exchange legs only. Continue validating rest periods, consecutive work, scheduled-hour limits, availability and other applicable constraints against assignments across month boundaries using the existing whole-roster validator and its boundary context. Do not reset those constraints at month boundaries.
- **Why:** The project owner approved a same-month exchange boundary to keep marketplace searches and exchange transactions scoped to one monthly roster while preserving existing cross-month scheduling validation.
- **Evidence:** Project owner's explicit marketplace follow-up clarification on 2026-12-22.
- **Source:** user · confidence high

## D-098 · Defer marketplace eligibility validation until employee action
- **Status:** approved
- **Date:** 2026-12-22
- **Confirmed:** 2026-12-22
- **Rule:** Return all active future offers from published rosters to non-owner employees without running per-employee offered-position or exchange validation in the offers listing endpoint. Keep the existing `eligible_for_offered_place` response field as `null` for shape compatibility. Employees may open direct search for an offer; validate the offered position and reciprocal candidates then. Search for a three-person chain only after direct search returns no valid exchange. Validate illness-transfer eligibility on proposal submission. Always revalidate proposals and Head Nurse approvals with the existing participant-scoped whole-roster validator; an ineligible employee cannot create a valid proposal. Do not weaken role, qualification, availability, cutoff, rest, boundary or other applicable checks.
- **Why:** Marketplace refreshes were invoking whole-roster eligibility validation once per active offer before the employee expressed interest, multiplying backend work and producing eligibility state the employee did not request.
- **Evidence:** Project owner's explicit instruction on 2026-12-22 to verify and remove all initial-load per-offer eligibility calculations, with populated offer and validator invocation counts.
- **Source:** user · confidence high

## D-100 · Premium-aware roster generation and current attainment
- **Status:** approved
- **Date:** 2026-12-23
- **Confirmed:** 2026-12-25
- **Rule:** Each employee has an unchecked-by-default premium eligibility flag, editable only by the Head Nurse. Changing eligibility does not rewrite generated or published rosters; future generation uses the saved value. The roster hides `Ore` and `Ture` during initial planning and mark saving, then shows both from generation onward and refreshes them after each roster change. `Ture` is `DA` only when the current roster meets the eligible employee's monthly pattern; all other employees or unmet patterns show `NU`. `Ore` is based on current assignments and the existing configured-hour accounting.
- **Why:** The Head Nurse needs to include eligible staff in premium-aware generation and see current roster attainment without changing hard constraints.
- **Evidence:** Project-owner-approved [premium-aware roster generation plan](plans/premium-aware-roster-generation.md).
- **Source:** user · confidence high

## D-102 · Employee dashboard greeting follows Bucharest time
- **Status:** approved
- **Date:** 2026-12-25
- **Confirmed:** 2026-12-25
- **Rule:** DS-003 selects its time-of-day greeting from the current time in Europe/Bucharest, independent of the employee's shift start: 05:00–11:59 uses “Bună dimineața”, 12:00–17:59 uses “Bună ziua”, and 18:00–04:59 uses “Bună seara”.
- **Why:** The project owner requested the greeting reflect the actual local time when the dashboard is opened and confirmed these ranges.
- **Evidence:** Project owner's explicit selection in the DS-003/DS-004 manual-review follow-up plan on 2026-12-25.
- **Source:** user · confidence high

## D-103 · Remove schedule-colleague names from the Employee dashboard
- **Status:** approved
- **Date:** 2026-12-25
- **Confirmed:** 2026-12-25
- **Rule:** DS-003 does not display names or initials for scheduled colleagues anywhere on the dashboard. Names of employees involved in marketplace requests remain visible as request partner names. Preserve D-101's remaining scope: personalized greeting and date, current/upcoming shift, shared numeric-code attendance actions, weekly personal calendar, supported marketplace request activity, no leave-balance card or general recent activity feed, existing shell, visual tokens and all five approved papercraft hero illustrations; reflow remaining cards without empty grid space.
- **Why:** The project owner requested all schedule-colleague names be removed from DS-003 and confirmed that marketplace request partner names remain.
- **Evidence:** Project owner's explicit approval of the dashboard visual-refinement plan on 2026-12-25.
- **Source:** user · confidence high

## D-104 · Classify and report leave and absence separately from worked time
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** Attendance and monthly Pontaj distinguish `CO` (concediu de odihnă), `CM` (concediu medical), `E` (eveniment) and `Ab.` (reported absence). Absence records may span calendar-month boundaries, affect roster availability for their dates, and remain visible in attendance and Pontaj. Report CO and CM separately from worked hours and never include them in worked hours; report each CO or CM leave date as a fixed 8 leave hours. Only explicit CO marks count toward D-012's leave threshold for shift-premium eligibility. Do not infer worked hours from CO or CM leave hours.
- **Why:** Attendance and Pontaj must preserve leave and absence categories without inflating worked time or changing the approved CO-only premium threshold.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope and fixed 8-hour CO/CM leave-day convention on 2026-12-26; existing D-012, D-015, D-029, D-061/D-062 and D-079.
- **Source:** user · confidence high

## D-105 · Attribute planned and worked hours to the shift start date
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** Attribute all planned and actual worked hours for a shift to the calendar date on which the shift starts, including overnight shifts and shifts crossing a calendar-month boundary. This reporting rule does not change roster ownership or the solver's weekly/monthly scheduling-limit calculations.
- **Why:** A shift remains one attendance and reporting unit on its start date even when its elapsed interval crosses midnight or a month boundary.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope on 2026-12-26; D-067 and D-069 remain unchanged for roster ownership and scheduling-limit accounting.
- **Source:** user · confidence high

## D-106 · Calculate shift-premium eligibility from the effective published roster
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** Calculate Pontaj shift-premium eligibility using the effective published roster, including approved assignment changes, and the existing D-012 rules. Do not recalculate eligibility from attendance timestamps or actual worked time.
- **Why:** The optional shift premium is a roster-pattern eligibility result, separate from worked-hour reporting.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope on 2026-12-26; D-012 and D-100.
- **Source:** user · confidence high

## D-107 · Resolve missing attendance through manual entry or classified absence
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** The Head Nurse may enter and verify missing attendance timestamps, including when neither punch was recorded; preserve the prior state, actor, time and replacement values in correction history. An assignment may instead be resolved through a classified absence. Never automatically infer worked hours when both punches are missing.
- **Why:** Missing punches need an auditable resolution path while protecting against invented attendance.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope on 2026-12-26; D-028 and D-081.
- **Source:** user · confidence high

## D-108 · Treat an approved replacement as a normal shift assignment
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** After Head Nurse approval, a replacement is the normal assignment for that shift and the replacement employee records attendance against that assignment. Do not create a special replacement shift type or separate Pontaj treatment. Preserve the original employee's classified absence and the replacement/assignment history.
- **Why:** Attendance and Pontaj follow the effective assignment while retaining the reason and history of the change.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope on 2026-12-26; D-025, D-065, D-079 and D-080.
- **Source:** user · confidence high

## D-109 · Submit Pontaj only after month-end attendance is resolved
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** The Head Nurse may preview Pontaj during the month but may submit it only after the month ends and every relevant shift has ended. Missing attendance, incomplete attendance and unverified estimated attendance block submission. Verified estimates, resolved classified absences and differences between planned and actual hours do not block submission.
- **Why:** Review can begin during the month while submission waits for a complete and resolved reporting period.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope on 2026-12-26; D-081 and D-083.
- **Source:** user · confidence high

## D-110 · Keep Pontaj submissions immutable and version resubmissions
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** Follow D-083's Head Nurse submission and Head Doctor approval/return lifecycle. Returning a report requires a reason visible to the Head Nurse; corrections happen in Prezență. Preserve immutable submission snapshots and create a new report version for each resubmission. While a report is submitted, lock attendance corrections and any classified-absence or relevant roster mutation that would alter its report sources; allow these changes again only after the Head Doctor returns the report. Approval is final; there is no reopening workflow. Block attendance, classified-absence and relevant roster changes that would affect an approved report. Snapshot attendance, absence and roster source versions at submission and compare them before approval; if any relevant source has changed despite the submitted-state locks, prevent approval and leave the report submitted. The Head Doctor must return it with a reason before the Head Nurse can correct and resubmit.
- **Why:** A reviewed report must remain a faithful snapshot of the attendance data submitted for approval.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope, submitted-report attendance lock and source mutation locks on 2026-12-26; D-081 and D-083.
- **Source:** user · confidence high

## D-111 · Allow both leadership roles to export a clearly identified Pontaj PDF
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** Both Head Nurse and Head Doctor may export Pontaj as a printable landscape PDF. Use one continuous table with employee information at left, calendar days in the middle and monthly totals at right; repeat table headers across pages. Include department, month, report status and version, preparation/approval details, planned and worked hours, differences, absence totals, relevant shift counts and roster-based premium eligibility. Clearly mark exports from reports that are not approved. Do not calculate salary or compensation.
- **Why:** The Head Nurse prepares and exports the report, and the Head Doctor needs the same report while reviewing it.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope on 2026-12-26; D-022, D-082 and D-083.
- **Source:** user · confidence high

## D-112 · Classified absence lifecycle and effective roster integration
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** Reject any overlapping active classified absence periods for one employee, regardless of category. The Head Nurse may edit or cancel classified absences with append-only history; dates affected by a launched replacement search are protected from modification, while other dates remain editable. Reflect active classified periods in Planificare, reject conflicting manual assignment/mark overrides, and count a date only once when classified CO and an existing manual `C` refer to the same employee/date. A classified absence without an approved replacement makes the affected shift uncovered in the effective roster. An approved replacement becomes the ordinary effective assignment while the original absence and all assignment/replacement history remain preserved. A change affecting draft Pontaj is allowed; a submitted Pontaj must be returned and resubmitted before approval; an approved Pontaj blocks source changes. Select affected shifts by roster start date. For equal scheduled-month candidate hours, order by employee ID. The Head Nurse may reject an accepted replacement; preserve the rejected offer and history and advance according to the existing offer order. Launching selected independent searches is atomic. Existing offer duration, expiry, shift-start cutoff and eligibility/revalidation rules remain in force.
- **Why:** Classified absences must remain distinct and auditable across scheduling, attendance, replacement and Pontaj while the existing manual planning and offer rules remain predictable.
- **Evidence:** Project owner's explicit Stage A decisions on 2026-12-26; D-025, D-029, D-041, D-075, D-079 and D-104–D-110.
- **Source:** user · confidence high

## D-113 · Do not restore roster assignments after absence cancellation
- **Status:** approved
- **Date:** 2026-12-26
- **Confirmed:** 2026-12-26
- **Rule:** Editing or cancelling a classified absence makes the employee available again for the affected dates, but does not restore the former roster assignment. Any uncovered shift remains unassigned until the Head Nurse makes a fresh manual assignment. Preserve the original assignment and absence history.
- **Why:** Availability restoration must not silently reinstate an assignment that may be stale or conflict with changes made while the absence was active.
- **Evidence:** Project owner's explicit approval of the Stage A recommendation on 2026-12-26; D-075 and D-112.
- **Source:** user · confidence high
