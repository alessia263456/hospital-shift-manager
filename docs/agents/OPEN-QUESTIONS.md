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
- Q-002 · How will the project capture light and dark screenshots?
- Q-003 · Which month publishes an overnight shift that crosses a month boundary? · _deferred_
- Q-004 · How long does each emergency replacement offer remain open? · _answered_
- Q-005 · Which fields and layout does payroll require on the printed PDF? · _answered_
- Q-006 · How should P47 handle a missing clock-out? · _investigating_
- Q-007 · What happens if shortages change while publication confirmation is open? · _answered_
- Q-008 · Which availability, leave and scheduling constraints does the department use?
- Q-009 · Which additional deliverables and acceptance criteria do the project brief and laboratory instructions require? · _answered_
- Q-010 · How should open marketplace offers and colleague proposals coexist with named-recipient swaps and transfers? · _answered_
- Q-011 · Which permissions belong to shift leads and application admins?
- Q-012 · What deadline and expiry behavior apply to Head Nurse and Head Doctor approvals?
- Q-013 · Which QR or code procedure verifies clock-in and clock-out?
- Q-014 · What contract hours, overtime treatment and manual payroll benchmark will the Head Doctor validate?
- Q-015 · Who must consent to a three-person chain and who receives warnings if an approved exchange later becomes invalid?
- Q-016 · Who receives roster-publication notices, and what should each notice contain?
- Q-017 · What real evidence and permission cover interviews, live trials and public release of exact shift patterns?

## Q-001 · What should proiect2 do and who will use it?
- **Status:** answered 2026-12-05
- **Answer:** Hospital Shift Manager (P47) is a web application for hospital department staff, the Head Nurse and the Head Doctor.
- **Blocks:** Application planning
- **Who answers:** Project owner

## Q-002 · How will the project capture light and dark screenshots?
- **Status:** open
- **Blocks:** Screenshot verification of the first screen
- **Who answers:** Project owner

## Q-003 · Which month publishes an overnight shift that crosses a month boundary?
- **Status:** deferred
- **Blocks:** Publication behavior for shifts spanning two calendar months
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
- **Status:** investigating
- **Proposed answer (project owner, 2026-12-07; pending hospital confirmation):** If an employee forgets to clock out, use the scheduled shift end as an estimate and mark it as automatically estimated. The Head Doctor (Manager) may manually correct the clock-out time if necessary. Record the correction in the existing audit history without requiring a reason. Do not add a separate correction request, additional approval workflow, or payroll export block.
- **Blocks:** Determining payroll hours for an incomplete attendance record
- **Who answers:** Project owner with hospital staff

## Q-007 · What happens if shortages change while publication confirmation is open?
- **Status:** answered 2026-12-07
- **Answer:** Invalidate the previous confirmation, show the latest shortage list, and require a new explicit confirmation before publication. See D-014.
- **Blocks:** Finalizing the confirmation dialog behavior
- **Who answers:** Project owner with the forthcoming materials

## Q-008 · Which availability, leave and scheduling constraints does the department use?
- **Status:** open
- **Blocks:** Workflow details and scheduling rules beyond those confirmed
- **Who answers:** Project owner with the forthcoming materials
- **Interview evidence:** The manager specified weekday shifts 07:00–15:00, 15:00–23:00 and 23:00–07:00; weekend/holiday shifts 07:00–19:00 and 19:00–07:00; staffing minima and weekday-morning substitutes; monthly hours as workdays × 8; rest after 8-hour and 12-hour shifts; up to three consecutive night shifts and five night-shift days per month; and 48 hours off after five worked days. The manager said the listed rules are mandatory (`INTERVIEW.md:17-19,45-57,71-102`). The project owner clarified the weekend/holiday 19:00 shift ends at 07:00 on 2026-12-07.
- **Project-owner clarification (2026-12-07):** There is no separate numeric daily-hour cap; an employee may work at most one shift per roster day. The rest and consecutive-work limits in D-020 apply across calendar-week and calendar-month boundaries.
- **Project-owner clarification (2026-12-07):** Do not assume a 40-hour weekly cap or a five-shift calendar-week limit. The supplied roster includes weeks exceeding 40 worked hours, and the explicit weekly-hour maximum remains unresolved.
- **Project-owner clarification (2026-12-07):** Both weekday 23:00–07:00 and weekend/holiday 19:00–07:00 shifts count as night shifts toward the monthly limit, consistent with the manager's terminology.
- **Project-owner clarification (2026-12-07):** Count the five-per-month limit as night-shift assignments, with each overnight assignment attributed once to its roster start date. The limit covers both night-shift types (D-017).
- **Project-owner answer (2026-12-07):** Use the hospital's existing leave-approval process; the Head Nurse enters approved leave in P47, with no employee leave-request workflow (D-015). Hospital confirmation remains pending.
- **Project-owner answer (2026-12-07):** The Head Nurse enters staff availability in P47 based on existing discussions; employees do not enter it directly (D-016).
- **Project-owner answer (2026-12-07):** Record available and unavailable dates and preferred shifts for each roster month (D-018).
- **Project-owner answer (2026-12-07):** Unavailable dates are hard blocks. If coverage is short, the Head Nurse updates the entry and reruns generation; the generator does not override it (D-019). Revisit if implementation evidence shows a necessary change.
- **Project-owner answer (2026-12-07):** After an 8-hour shift, require 24 hours between start times; after any 12-hour shift, require 24 hours from its end; allow at most five consecutive workdays followed by 48 hours from the last shift's end. Apply this across week and month boundaries (D-020).
- **Still open:** The explicit weekly-hour maximum and how monthly hours and compensatory time are counted.

## Q-009 · Which additional deliverables and acceptance criteria do the project brief and laboratory instructions require?
- **Status:** answered 2026-12-05
- **Answer:** The supplied brief, catalog and Lab 2 requirements are mapped in `docs/REQUIREMENTS.md`.
- **Blocks:** Finalizing the project Definition of Done and evaluation checklist
- **Who answers:** Project owner with the forthcoming materials

## Q-010 · How should open marketplace offers and colleague proposals coexist with named-recipient swaps and transfers?
- **Status:** answered 2026-12-07
- **Answer:** Support named-colleague swaps and open swap offers. Permit open transfers without a reciprocal shift only for illness. Eligible colleagues may view open offers in real time and submit proposals; automatically validate each proposal and require authorized-Head Nurse or Head Doctor approval. Use one marketplace for swaps and transfers. Preserve deadlines, assignment history, concurrency protection and chain swaps. See D-023.
- **Evidence:** Project owner's answer to Q-010 on 2026-12-07.
- **Blocks:** Marketplace offer and proposal types
- **Who answers:** Project owner with hospital staff

## Q-011 · Which permissions belong to shift leads and application admins?
- **Status:** open
- **Blocks:** P47 requires both roles alongside employees and managers. Artisan server administration alone does not establish an application admin role.
- **Who answers:** Project owner with hospital staff
- **Project-owner role mapping (2026-12-07):** Head Nurse is Shift Lead, responsible for generating, editing and publishing the roster, approving shift changes and exporting payroll. Head Doctor is Manager, responsible for viewing the roster, reviewing and approving payroll, and approving shift changes. One approval from either role is sufficient. Keep Employee, Shift Lead, Manager and Admin as fixed roles with no automatic permission inheritance or configurable permission system (D-024, D-025).
- **Project-owner answer to question 93 (2026-12-07):** Admin may create employee accounts (D-026).
- **Project-owner answer to question 94 (2026-12-07):** Admin may reset standard employee account passwords (D-027).
- **Still open:** Other Admin permissions; attendance-correction policy confirmation for the Head Doctor proposal in Q-006; emergency replacement and absence-recording permissions; qualification management; password-reset procedure and recovery permissions for Head Nurse, Head Doctor and Admin accounts; and initial-credential procedure. Do not infer these permissions from role titles.

## Q-012 · What deadline and expiry behavior apply to Head Nurse and Head Doctor approvals?
- **Status:** open
- **Blocks:** Approval timing for requests. The emergency offer window is a separate rule.
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** All three interviewed employees report that swap approval usually takes one day (`INTERVIEW.md:322-324,442-444,562-564`). This is observed timing, not a confirmed deadline or expiry rule.

## Q-013 · Which QR or code procedure verifies clock-in and clock-out?
- **Status:** open
- **Blocks:** Attendance capture and verification.
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** The Head Doctor says QR or numeric-code attendance would be permitted, although no such system is in place. Employee views vary; two employees describe it as a way to record presence rather than calculate hours, and another is unconvinced (`INTERVIEW.md:233-235,377-379,497-499,622-624`).
- **Still open:** The actual check-in/check-out procedure, including how a code is presented and how a missed punch is handled.

## Q-014 · What contract hours, overtime treatment and manual payroll benchmark will the Head Doctor validate?
- **Status:** open
- **Blocks:** Worked-versus-planned reporting and reconciliation on the real month.
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** The manager reports a monthly shift premium with a 5 morning / 5 afternoon / 5 night minimum, reduced to 4 / 4 / 4 when leave reaches at least five days in the calendar-month payroll period; the premium is described as optional (`INTERVIEW.md:266-268`). The project owner confirmed the calendar-month period and exact five-day threshold on 2026-12-07.
- **Project-owner answer (2026-12-07):** Calculate planned hours from the published roster, actual hours from clock-in/out records, and show both plus their differences in the payroll report. Calculate premiums from the roster. Do not automatically convert differences into additional pay or deductions. See D-021.
- **Project-owner answer to question 88 (2026-12-07):** Leave the payroll treatment of a 12-hour shift unresolved pending confirmation from the Head Doctor or payroll staff.
- **Still open:** The hospital's exact treatment of discrepancies, how 12-hour shifts and compensatory time count toward monthly hours, and the contract-hours, overtime and manual payroll reconciliation details.

## Q-015 · Who must consent to a three-person chain and who receives warnings if an approved exchange later becomes invalid?
- **Status:** open
- **Blocks:** The short-chain search and later detection are mandatory. The hospital workflow remains open.
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** The Head Doctor requires agreement from everyone involved before approval. If someone withdraws, or becomes ill after approval, the manager says to find a replacement (`INTERVIEW.md:160-170`; participant consent is recorded in D-011). The manager also welcomes automatic chain proposals (`INTERVIEW.md:172-174`).
- **Still open:** Who receives warnings when an approved exchange later becomes invalid, and whether a replacement after approval requires renewed consent and Head Nurse or Head Doctor approval.

## Q-016 · Who receives roster-publication notices, and what should each notice contain?
- **Status:** open
- **Blocks:** Publication notifications beyond the confirmed published-vacancy notification.
- **Who answers:** Project owner with hospital staff
- **Interview evidence:** The manager requests notifications for swap requests, while employees mention notification when the roster is displayed (`INTERVIEW.md:245-247,373-375,493-495,613-615`).
- **Still open:** Which employees receive roster-publication notices and what information each notice contains.

## Q-017 · What real evidence and permission cover interviews, live trials and public release of exact shift patterns?
- **Status:** open
- **Blocks:** Head Doctor and three staff interviews, Head Doctor validation, five live participants and residual identifiability of unique roles.
- **Who answers:** Project owner with hospital staff
- **Interview-consent clarification:** The project owner confirms that all four interviewees' consent included using the identifying details in their interview records in the project; this was covered by the existing agreement but omitted from the original metadata (clarified 2026-12-07). This does not establish permission for the separate roster's shift patterns. Manager rule validation, five live participants, and roster permission/identifiability review remain open.

## Interview checkpoint

Paused after answer 79. Question 80 remains unanswered (Q-006). The supplied course documents and roster have been reviewed. Interview notes and confirmed hospital thresholds remain pending. Implementation awaits approval.
