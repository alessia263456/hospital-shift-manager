# Open questions — proiect2

<!-- graffino-agentic:begin v1 -->
> Unknowns. Work that depends on an open question is out of scope until it is
> answered. Only the user answers; an agent never answers by guessing. An agent may
> write a `Proposed answer` the evidence supports; the question stays
> `investigating` until the user confirms it.
> Answered entries stay, with the answer and date, and usually become a D- or PATTERN-.
<!-- graffino-agentic:end -->

## Index
- Q-001 · What should proiect2 do and who will use it? · _answered_
- Q-002 · How will the project capture light and dark screenshots? · _answered_
- Q-003 · Which month publishes an overnight shift that crosses a month boundary? · _answered_
- Q-004 · How long does each emergency replacement offer remain open? · _answered_
- Q-005 · Which fields and layout does payroll require on the printed PDF? · _answered_
- Q-006 · How should P47 handle a missing clock-out? · _answered_
- Q-007 · What happens if shortages change while publication confirmation is open? · _answered_
- Q-008 · Which availability, leave and scheduling constraints does the department use? · _answered_
- Q-009 · Which additional deliverables and acceptance criteria do the project brief and laboratory instructions require? · _answered_
- Q-010 · How should open marketplace offers and colleague proposals coexist with named-recipient swaps and transfers? · _answered_
- Q-011 · Which additional permissions remain for the hospital-specific application roles? · _answered_
- Q-012 · What deadline and expiry behavior apply to Head Nurse shift-change approvals? · _answered_
- Q-013 · Which QR or code procedure verifies clock-in and clock-out?
- Q-014 · Which reporting conventions and reconciliation checks must match the hospital timesheet?
- Q-015 · Who must consent to a three-person chain and who receives warnings if an approved exchange later becomes invalid? · _answered_
- Q-016 · Who receives roster-publication notices, and what should each notice contain?
- Q-017 · What real evidence and permission cover interviews, live trials and public release of exact shift patterns?
- Q-018 · How should one Infirmier/Îngrijitor staffing count map to the existing role-specific API requirements? · _answered_
- Q-019 · Which additional application permissions should be assigned beyond approved decisions?
- Q-020 · How should employee creation handle a leadership professional role? · _answered_

## Q-001 · What should proiect2 do and who will use it?
- **Status:** answered 2026-12-05
- **Answer:** Hospital Shift Manager (P47) is a web application for hospital department staff, the Head Nurse and the Head Doctor.
- **Blocks:** Application planning
- **Who answers:** Project owner

## Q-002 · How will the project capture light and dark screenshots?
- **Status:** answered 2026-12-09
- **Answer:** Use Chromium to capture light and dark screenshots at the smallest and largest supported viewport sizes. Save them under `docs/design/screens/` using the `<DS-id>.<theme>.<size>.png` naming convention.
- **Blocks:** —
- **Who answers:** Project owner

## Q-003 · Which month publishes an overnight shift that crosses a month boundary?
- **Status:** answered 2026-12-15
- **Answer:** The shift belongs to the roster month containing its roster start date, even if it ends in the following month. That month's roster cutoff governs edits. Actual start and end timestamps still govern cross-month scheduling constraints. This resolves roster ownership only; payroll and working-hour accounting remain governed by their own approved rules and open questions.
- **Evidence:** Project owner's explicit resolution on 2026-12-15; see D-067.
- **Blocks:** —
- **Who answers:** Hospital staff

## Q-004 · How long does each emergency replacement offer remain open?
- **Status:** answered 2026-12-07
- **Answer:** Each emergency replacement offer remains open for 10 minutes. If nobody accepts the chain, the Head Nurse covers the shift. See D-011.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:192-198`; confirmed by the project owner on 2026-12-07.
- **Blocks:** Setting the fixed response window for emergency replacement offers
- **Who answers:** Hospital staff

## Q-005 · Which fields and layout does payroll require on the printed PDF?
- **Status:** answered 2026-12-07
- **Answer:** There is no existing hospital template to reproduce. Use a simple printable report showing planned hours from the published roster, actual hours from attendance, their difference, and the roster-based shift premium. See D-021 and D-022.
- **Evidence:** Project owner's answers to Q-014 and Q-005 on 2026-12-07.
- **Blocks:** Finalizing the printable payroll report layout
- **Who answers:** Hospital staff

## Q-006 · How should P47 handle a missing clock-out?
- **Status:** answered 2026-12-19
- **Answer:** Estimate a missing clock-out at the scheduled shift end, flag the record for review, and allow the Head Nurse to correct it while preserving audit history (D-114). Keep estimated hours identifiable in attendance review. The later approved prototype behavior for other missing timestamps, per-timestamp provenance and explicit individual/bulk verification is recorded in D-114; it does not change this hospital-confirmed clock-out procedure.
- **Evidence:** Project owner confirmed with hospital staff on 2026-12-19 that the clock-out estimate uses the scheduled shift end, the record is flagged for review, and Head Nurse correction preserves audit history. Additional correction-preview and monthly-recalculation details remain project-approved prototype behavior, not hospital-confirmed policy.
- **Blocks:** —
- **Who answers:** Project owner with hospital staff

## Q-007 · What happens if shortages change while publication confirmation is open?
- **Status:** answered 2026-12-07
- **Answer:** Invalidate the previous confirmation, show the latest shortage list, and require a new explicit confirmation before publication. See D-014.
- **Blocks:** Finalizing the confirmation dialog behavior
- **Who answers:** Project owner with the forthcoming materials

## Q-008 · Which availability, leave and scheduling constraints does the department use?
- **Status:** answered 2026-12-15
- **Answer:** Apply the 48-hour scheduled-hours limit per Monday–Sunday calendar week in Europe/Bucharest (D-044). Hospital staff confirmed that the Head Doctor approves leave requests through the hospital's existing process; the Head Nurse records approved leave in P47, which does not provide an employee leave-request or approval workflow (D-015). For an unexpected post-publication Head Nurse or Registrar vacancy, a qualified substitute may fill the place through the existing emergency replacement chain (D-065).
- **Blocks:** —
- **Who answers:** Project owner with the forthcoming materials
- **Interview evidence:** The manager specified weekday shifts 07:00–15:00, 15:00–23:00 and 23:00–07:00; weekend/holiday shifts 07:00–19:00 and 19:00–07:00; staffing minima and weekday-morning substitutes; monthly hours as workdays × 8; rest after 8-hour and 12-hour shifts; up to three consecutive night shifts and five night-shift days per month; and 48 hours off after five worked days. The manager said the listed rules are mandatory (`INTERVIEW.md:17-19,45-57,71-102`). The project owner clarified the weekend/holiday 19:00 shift ends at 07:00 on 2026-12-07.
- **Project-owner clarification (2026-12-07):** There is no separate numeric daily-hour cap; an employee may work at most one shift per roster day. The rest and consecutive-work limits in D-044 apply across calendar-week and calendar-month boundaries (D-044 supersedes D-020).
- **Project-owner clarification (2026-12-07):** Do not assume a 40-hour weekly cap or a five-shift calendar-week limit. The supplied roster includes weeks exceeding 40 worked hours.
- **Project-owner clarification (2026-12-07):** Both weekday 23:00–07:00 and weekend/holiday 19:00–07:00 shifts count as night shifts toward the monthly limit, consistent with the manager's terminology.
- **Project-owner clarification (2026-12-07):** Count the five-per-month limit as night-shift assignments, with each overnight assignment attributed once to its roster start date. The limit covers both night-shift types (D-017).
- **Project-owner answer (2026-12-07):** Use the hospital's existing leave-approval process; the Head Nurse enters approved leave in P47, with no employee leave-request workflow (D-015).
- **Project-owner answer (2026-12-07):** The Head Nurse enters staff availability in P47 based on existing discussions; employees do not enter it directly (D-016).
- **Project-owner answer (2026-12-07):** Record available and unavailable dates and preferred shifts for each roster month (D-018).
- **Project-owner answer (2026-12-07):** Unavailable dates are hard blocks. If coverage is short, the Head Nurse updates the entry and reruns generation; the generator does not override it (D-019). Revisit if implementation evidence shows a necessary change.
- **Project-owner answer (2026-12-07):** After an 8-hour shift, require 24 hours between start times; after any 12-hour shift, require 24 hours from its end; allow at most five consecutive workdays followed by 48 hours from the last shift's end. Apply this across week and month boundaries (D-044, superseding D-020).
- **Project-owner answer (2026-12-08):** Limit scheduled work to 48 hours per week. In a calendar month, the maximum is eight hours multiplied by the number of workdays, excluding Saturdays, Sundays and legal holidays; 20 workdays therefore gives a 160-hour maximum. Recorded in D-044, which supersedes D-020.
- **Project-owner clarification (2026-12-15):** Count the 48-hour weekly limit by calendar week, Monday through Sunday in Europe/Bucharest. The Head Doctor approves leave requests through the hospital's existing process; the Head Nurse records approved leave in P47. P47 does not add an employee leave-request or approval workflow (D-015, D-044).
- **Project-owner answer (2026-12-15):** A qualified substitute may fill an unexpected Head Nurse or Registrar vacancy after publication through the existing emergency replacement chain (D-065).
- **Project-owner clarification (2026-12-19):** For pre-generation substitution, a designated Head Nurse or Registrar assigned to a different shift-pattern occurrence on the same roster date is unavailable for the target shift, and a substitute with the corresponding fixed qualification may cover it. The Head Nurse assigned on Dec 11 S3 also covers the regular assistant requirement without creating a vacancy. A same-date assignment only activates substitution for a different occurrence/shift; merely being unassigned does not. See D-073.
- **Project-owner clarification (2026-12-09; resolved for substitution activation, recorded in D-048):** Before monthly roster generation, the Head Nurse records `Concediu`, `Liber`, `Eveniment` and declared unavailability for a day. For the designated Head Nurse and designated registrar day-shift places, any one of these recorded inputs makes that employee unavailable for that shift and permits only a substitute with the corresponding qualification (`head_nurse_substitute` or `registrar_substitute`). Without one of those recorded unavailability inputs, the designated employee must occupy the place. An unassigned employee is not thereby absent. The substitute must also be available and satisfy all other approved scheduling constraints. If no eligible substitute exists, report a staffing shortage. These input categories remain distinct for payroll and working-hour treatment. Do not add a separate absence mechanism for qualification substitution.
- **Project-owner clarification (2026-12-09; recorded in D-049):** `Concediu`, `Liber` and `Eveniment` are mutually exclusive for one employee on one calendar date. Declared unavailability remains a separate input category and is not included in that leave-category exclusivity rule. All four recorded conditions continue to activate Head Nurse and registrar substitution as described above.
- **Superseded prototype clarification (2026-12-09):** The preceding D-049 direction is retained as historical evidence and is no longer the current P47 prototype rule; see D-061–D-063, approved on 2026-12-14.
- **Project-owner prototype direction (2026-12-14; D-061–D-063):** Keep one mark maximum per employee/date: `C`, `L`, `E`, `PD`, `PA`, or `PN`; selecting replaces the current mark, erase removes it, and an empty cell has no date-specific restriction or preference. `C`, `L`, and `E` are hard restrictions; `L` replaces the former `I` availability mark. `PD` maps to morning and 12-hour daytime shifts starting in the morning, `PA` to afternoon shifts, and `PN` to regular and 12-hour overnight shifts; preferences are soft. Only the Head Nurse can read or edit monthly planning inputs. Generation and shared validation remain Slice 5; generation must preserve hard restrictions, return partial coverage with reasons, and allow the Head Nurse to update inputs and regenerate. These are owner-approved prototype directions, not hospital-confirmed policy.
- **Still open:** No unanswered Q-008 items. Payroll treatment of 12-hour shifts and compensatory time remains open under Q-014.

## Q-009 · Which additional deliverables and acceptance criteria do the project brief and laboratory instructions require?
- **Status:** answered 2026-12-05
- **Answer:** The supplied brief, catalog and Lab 2 requirements are mapped in `docs/REQUIREMENTS.md`.
- **Blocks:** Finalizing the project Definition of Done and evaluation checklist
- **Who answers:** Project owner with the forthcoming materials

## Q-010 · How should open marketplace offers and colleague proposals coexist with named-recipient swaps and transfers?
- **Status:** answered 2026-12-07
- **Answer:** Support named-colleague swaps and open swap offers. Permit open transfers without a reciprocal shift only for illness. Eligible colleagues may view open offers in real time and submit proposals; automatically validate each proposal and require one Head Nurse approval. Use one marketplace for swaps and transfers. Preserve deadlines, assignment history, concurrency protection and chain swaps. See D-023 and D-025.
- **Evidence:** Project owner's answer to Q-010 on 2026-12-07.
- **Blocks:** Marketplace offer and proposal types
- **Who answers:** Project owner with hospital staff

## Q-011 · Which additional permissions remain for the hospital-specific application roles?
- **Status:** answered 2026-12-21
- **Blocks:** —
- **Who answers:** Project owner with hospital staff
- **Project-owner role mapping (2026-12-08):** Use exactly four fixed application roles: `employee`, `head_nurse`, `head_doctor` and `admin`. They fulfill the P47 Employee, Shift Lead, Manager and Admin role requirements, with the Head Nurse carrying P47's operational manager duties for shift approvals and replacement chains. The Head Doctor handles oversight, roster viewing, and payroll review and approval. See D-024 and D-025.
- **Project-owner answer to question 93 (2026-12-07):** Admin may create employee accounts (D-026).
- **Project-owner answer to question 94 (2026-12-07):** Admin may reset standard employee account passwords (D-027).
- **Project-owner answer to question 95 (2026-12-08):** The Head Nurse manages emergency replacement chains, including shift approvals and replacement actions (D-025).
- **Project-owner answer to question 96 (2026-12-08):** The Head Nurse may correct attendance records, including estimated clock-outs (D-028). The hospital-confirmed missed-clock-out procedure is recorded under answered Q-006 and D-081.
- **Project-owner answer to question 97 (2026-12-08):** The Head Nurse records a reported absence against the employee's shift assignment for attendance and payroll reporting (D-029). This does not start the replacement chain automatically; the Head Nurse starts it separately under D-025.
- **Project-owner answer to question 98 (2026-12-08):** Admin may maintain employee qualification records (D-030). This does not decide who maintains the shared qualification list or shift qualification requirements.
- **Project-owner answer to question 99 (2026-12-08):** Admin may maintain the shared department qualification list (D-031). This does not decide who maintains the qualification requirements for individual shifts.
- **Project-owner answer to question 100 (2026-12-08):** The Head Nurse may maintain the qualification requirements for individual shifts (D-032; approved by the project owner on 2026-12-08).
- **Project-owner answer to question 101 (2026-12-08):** The Head Nurse, Head Doctor and Admin may view the full employee directory, including professional roles and qualification records (D-033; approved by the project owner on 2026-12-08). This does not grant additional editing or employee-management permissions.
- **Project-owner answer to question 102 (2026-12-08):** Admin may reset Head Nurse and Head Doctor account passwords (D-034; approved by the project owner on 2026-12-08). This does not decide Admin-account recovery or the reset procedure.
- **Project-owner answer to question 103 (2026-12-08):** Only a server administrator may reset an Admin account password (D-035; approved by the project owner on 2026-12-08). The recovery procedure remains open.
- **Project-owner answer to question 104 (2026-12-08):** Do not require a password change at the next sign-in after an Admin resets a standard employee, Head Nurse or Head Doctor password (D-036; approved by the project owner on 2026-12-08). Other reset steps remain unresolved.
- **Project-owner answer to question 105 (2026-12-08):** Both Admin and the Head Nurse may assign or change employees' professional roles and qualification records (D-037; approved by the project owner on 2026-12-08). The qualification concepts identified by the project owner are Head Nurse replacement and registrator replacement; the project owner did not specify whether those exhaust the shared list.
- **Project-owner clarification (2026-12-11):** Keep the shared qualification catalogue fixed to `Înlocuitor asistentă șefă` and `Înlocuitor registrator`; dynamic catalogue management is out of scope (D-056). This resolves catalogue scope; any remaining unlisted role permissions are tracked under Q-019.
- **Project-owner answer to question 106 (2026-12-08):** Admin sets an employee's initial password and gives it directly to the employee (D-038; approved by the project owner on 2026-12-08).
- **Project-owner answer to question 107 (2026-12-08):** Do not require a new employee to change the Admin-provided initial password at first sign-in (D-039; approved by the project owner on 2026-12-08).
- **Project-owner answer to question 108 (2026-12-08):** A server administrator sets the first Head Doctor account's initial password and gives it directly to the Head Doctor (D-040; approved by the project owner on 2026-12-08).
- **Project-owner answer (2026-12-11):** Only Admin may create or change employees’ contracted weekly hours (D-054; approved by the project owner on 2026-12-11).
- **Project-owner answer (2026-12-13):** The Head Nurse may configure per-shift staffing counts, including zero places for any professional role; Head Nurse and Registrar counts are limited to zero or one (D-058). This answers only shift-staffing configuration authority.
- **Project-owner resolution (2026-12-20; D-085, D-086 superseded by D-088):** Employee creation is shared between Personal (DS-007) and Conturi (DS-014), creates an associated `employee` account, and requires the Admin-set initial password to be handed directly to the employee. Admin may logically remove employees, Head Nurses and Head Doctors but not Admin accounts. Removal disables access and future-planning eligibility, revokes sessions, preserves history, and flags existing future assignments for Head Nurse review. Removed employees are hidden from Personal and Conturi. Application restoration is out of scope. Admin may reset `employee`, `head_nurse` and `head_doctor` passwords but not `admin` passwords. Preserve the 15-character minimum, passphrase support, Argon2id hashing, and no mandatory password change at first sign-in or after reset. No email invitations or independent account activation controls. Name/email editing is not approved.
- **Project-owner password reset resolution (2026-12-21; D-087):** Admin verifies the account holder in person before resetting a password; this is outside the application and requires no automated identity check. A successful reset invalidates all existing sessions for that account. Admin gives the replacement password directly and privately to the verified account holder. Record reset events in audit history without storing or logging plaintext passwords. Employee removal also revokes existing sessions. Existing role permissions and password policies remain in force.
- **Project-owner answer (2026-12-21; D-090):** Admin may edit employee names and email addresses. An email change updates the login identifier, enforces uniqueness, and preserves the existing employee and account identities. Independent activation/deactivation and self-service password change are rejected; approved logical removal without restoration and Admin-only password reset remain the account lifecycle and password workflows.
- **Project-owner leadership-transfer resolution (2026-12-21; D-089 supersedes D-037):** Professional and application roles are distinct fields, but Admin professional-role changes automatically derive `Medic șef` → `head_doctor`, `Asistentă șefă` → `head_nurse`, and other ordinary professions → `employee`. Only Admin may make professional-role changes granting or revoking leadership application roles. Head Nurse retains editing among ordinary professions and qualifications. Both corresponding roles must be assigned for a successor to count. The `admin` application role remains exclusively server-managed. The first Head Doctor remains provisioned by server administrator through Artisan; later leadership changes are Admin-managed in the DS-007 profile editor.
- **Resolution:** The remaining name/email editing and login-identifier question was resolved by D-090. Password-reset identity verification, session revocation and credential handoff are resolved by D-087. Employee/account transactionality and Admin-only password management are recorded in D-091 and D-092.

## Q-012 · What deadline and expiry behavior apply to Head Nurse shift-change approvals?
- **Status:** answered 2026-12-08
- **Blocks:** —
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** All three interviewed employees report that swap approval usually takes one day (`INTERVIEW.md:322-324,442-444,562-564`). This is observed practice, not a separate approval deadline.
- **Project-owner answer to question 109 (2026-12-08):** Automatically expire a shift-change request if it has not been approved by the shift start (D-041; approved by the project owner on 2026-12-08). The existing 24-hour submission cutoff remains in force (D-025).

## Q-013 · Which QR or code procedure verifies clock-in and clock-out?
- **Status:** open
- **Blocks:** Hospital confirmation of the numeric-code attendance procedure; the project-approved prototype can be implemented and demonstrated while confirmation is pending.
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** The Head Doctor says QR or numeric-code attendance would be permitted, although no such system is in place. Employee views vary; two employees describe it as a way to record presence rather than calculate hours, and another is unconvinced (`INTERVIEW.md:233-235,377-379,497-499,622-624`).
- **Project-owner answer to question 110 (2026-12-08):** Use numeric-code entry to record clock-in and clock-out (D-042; approved by the project owner on 2026-12-08). This is the selected project behavior, not confirmation of current hospital policy.
- **Project-owner answer to question 111 (2026-12-08):** Use one shared department code, entered by signed-in employees (D-043; approved by the project owner on 2026-12-08). This is a prototype decision, not a confirmed hospital procedure.
- **Still open:** Hospital confirmation of numeric-code attendance capture remains open. Missed-clock-out handling is answered under Q-006. The code's implementation details can be settled during attendance feature work without resuming the interview.

## Q-014 · Which reporting conventions and reconciliation checks must match the hospital timesheet?
- **Status:** open
- **Blocks:** Finalizing attendance and shift export conventions and verifying the report against the hospital's actual timesheet.
- **Who answers:** Project owner with hospital staff
- **Evidence:** The project owner has inspected the hospital timesheet, but its confidential contents are not stored in this repository. Full reconciliation has not been completed.
- **Implementation evidence (2026-12-26):** Plan B report lifecycle, report export and technical checks are recorded in `docs/agents/plans/pontaj-plan-b.md`. No hospital timesheet benchmark or accountant-format acceptance was performed. Owner manual acceptance is scheduled on local `main` after both workstreams are integrated; Q-014 remains open until hospital reconciliation is completed.
- **Project-owner clarification (2026-12-19; D-082):** A scheduled 12-hour shift is recorded as 12 hours. The roster's 8+4 representation is for planning and does not imply four hours of overtime in payroll reporting. Grafic Smart prepares and exports attendance and shift information for accounting; it does not calculate salaries, financial compensation, deductions or compensatory-time balances.
- **Project-owner decisions (2026-12-26; D-104–D-111):** Report each CO and CM leave date as 8 leave hours, separately from worked hours; only CO affects the D-012 premium threshold. Attribute planned and actual worked shift hours to the shift start date. Use the effective published roster for premium eligibility. Pontaj preview is allowed during the month, but submission is after month-end once attendance is resolved; missing, incomplete and unverified estimated attendance block submission, while verified estimates, resolved absences and hour differences do not. Return reasons, immutable submission snapshots, versioned resubmissions, final approval and PDF scope/permission are approved. Report versions must detect attendance source changes and prevent approval of a stale snapshot.
- **Still open:** Reconcile the exported attendance and shift information against the hospital's actual timesheet; do not claim full reconciliation or add the confidential source timesheet to the repository. A submitted report locks attendance corrections; stale source data blocks approval and remains submitted until the Head Doctor returns it with a reason (D-110).

## Q-015 · Who must consent to a three-person chain and who receives warnings if an approved exchange later becomes invalid?
- **Status:** answered 2026-12-19
- **Blocks:** —
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** The Head Doctor requires agreement from everyone involved before approval. If someone withdraws, or becomes ill after approval, the manager says to find a replacement (`INTERVIEW.md:160-170`; participant consent is recorded in D-011). The manager also welcomes automatic chain proposals (`INTERVIEW.md:172-174`).
- **Answer (project-owner decision):** Every participant in a proposed chain must consent before Head Nurse approval. If an approved exchange later becomes invalid, notify all original participants and the Head Nurse and preserve the approved exchange and its assignment history. Subsequent illness affecting an approved assignment is a new absence handled through the standard emergency replacement workflow. Unaffected original participants retain their assignments and do not need to consent again; the replacement must accept and the Head Nurse must approve. If no replacement is found, preserve the existing unfilled-chain behavior and notify the Head Nurse. A fresh chain may be explored separately with normal validation, fresh consent from all participants and Head Nurse approval; do not initiate it automatically or reverse the original exchange. For another scheduling conflict, notify the same recipients and flag the issue for authorized review; do not invent an automatic resolution. Never silently override scheduling constraints. See D-025 and D-080.
- **Evidence:** Project owner's explicit Q-015 resolution on 2026-12-19.

## Q-016 · Who receives roster-publication notices, and what should each notice contain?
- **Status:** open
- **Blocks:** Publication notifications beyond the confirmed published-vacancy notification.
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** The manager requests notifications for swap requests, while employees mention notification when the roster is displayed (`INTERVIEW.md:245-247,373-375,493-495,613-615`).
- **Still open:** Which employees receive roster-publication notices and what information each notice contains.

## Q-017 · What real evidence and permission cover interviews, live trials and public release of exact shift patterns?
- **Status:** open
- **Blocks:** Head Doctor validation and completion of five live swap participants; both remain pending delivery actions.
- **Who answers:** Project owner with hospital staff
- **Interview-consent clarification:** The project owner confirms that all four interviewees' consent included using the identifying details in their interview records in the project; this was covered by the existing agreement but omitted from the original metadata (clarified 2026-12-07).
- **Project-owner confirmation (2026-12-08):** Permission to use the anonymized December roster on the live application is confirmed, and the roster is sufficiently anonymized. No further roster-permission or anonymization clarification is required at this stage.
- **Project-owner delivery plan (2026-12-08):** Live swap trials with at least five employees or colleagues in role and Head Doctor validation of implemented rules are planned. Keep both pending until the actions are completed and evidence is recorded.

## Q-018 · How should one Infirmier/Îngrijitor staffing count map to the existing role-specific API requirements?
- **Status:** answered 2026-12-13
- **Answer:** Use one shared count and let either professional role fill each place. Keep employee roles distinct, store new shared requirements under `ingrijitor`, combine existing counts for editing, and preserve historical occurrences (D-060, C-014).
- **Project-owner direction (2026-12-13):** Infirmier and Îngrijitor are interchangeable for shift planning; show one `Infirmier/Îngrijitor` control in staffing configuration, rather than two options.
- **Blocks:** —
- **Who answers:** Project owner

## Q-019 · Which additional application permissions should be assigned beyond approved decisions?
- **Status:** open
- **Blocks:** Any application permission not already granted by an approved decision. Do not infer additional responsibilities for any role.
- **Who answers:** Project owner
- **Evidence:** Q-011 role-permission interview history and the explicit fixed-permission rule in D-024.
- **Scope note:** This question does not block the approved Account Management workflows in D-026–D-030, D-033–D-039, D-085, D-087–D-094. It preserves the rule that no other permission is added by inference.

## Q-020 · How should employee creation handle a leadership professional role?
- **Status:** answered 2026-12-21
- **Blocks:** —
- **Who answers:** Project owner
- **Evidence:** D-085 assigns `employee` to new accounts; D-089 derives leadership application roles when Admin changes professional role. The current DS-007 shared creation mock permits selecting leadership professional roles.
- **Project-owner answer:** At creation, derive application role from the selected professional role using the same D-089 mapping. Create both records atomically with consistent roles and do not require a separate promotion operation (D-093).

## Interview checkpoint

The interview questionnaire is paused after answer 111 at the project owner's request. Do not resume it. The shared attendance-code approach (D-043) and 48-hour weekly/monthly hour limits (D-044) are approved project decisions, while hospital confirmation of attendance and payroll handling remains open. Live swap trials and Head Doctor rule validation are planned but pending. Resolve other open questions incrementally when the relevant feature is implemented; do not infer hospital procedures.
