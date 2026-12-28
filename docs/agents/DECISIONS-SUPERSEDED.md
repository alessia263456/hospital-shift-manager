# Decisions superseded — proiect2

<!-- graffino-agentic:begin v1 -->
> Decisions that no longer apply. **Never obeyed**; read only to explain old code or a
> past choice. Each points to the entry that replaced it. `ledger-lint.py --fix`
> keeps this file in sync: superseded entries move here from `DECISIONS.md`, and
> their index lines move here from its index.
<!-- graffino-agentic:end -->

## Index
- D-005 · Rule-based scheduling and roster presentation · _superseded-by D-066_
- D-011 · Human approval for swaps and emergency cover · _superseded-by D-025_
- D-020 · Rest and consecutive-work limits · _superseded-by D-044_
- D-010 · Department shift patterns and staffing baseline · _superseded-by D-055_
- D-048 · Configurable versioned multi-role shift staffing and conditional substitution · _superseded-by D-055_
- D-050 · Porter and registrar contracted weekly hours · _superseded-by D-055_
- D-031 · Admin maintains the shared qualification list · _superseded-by D-056_
- D-055 · Brancardier professional role naming · _superseded-by D-058_
- D-032 · Head Nurse maintains shift qualification requirements · _superseded-by D-059_
- D-058 · Configurable shift staffing and hospital closure periods · _superseded-by D-059_
- D-059 · Exclude Head Doctor from roster staffing and use employee substitute qualifications · _superseded-by D-060_
- D-018 · Monthly date-specific availability · _superseded-by D-062_
- D-019 · Unavailable dates block assignments · _superseded-by D-063_
- D-049 · Mutually exclusive planned leave categories · _superseded-by D-061_
- D-065 · Use qualified substitutes for unexpected post-publication Head Nurse and Registrar vacancies · _superseded-by D-073_
- D-067 · Monthly roster ownership, cutoff and safe assignment lifecycle · _superseded-by D-077_
- D-084 · Employee removal and restoration lifecycle · _superseded-by D-086_
- D-037 · Admin and Head Nurse maintain employee professional roles and qualifications · _superseded-by D-089_
- D-086 · Logical employee removal without application restoration · _superseded-by D-088_
- D-023 · Shared marketplace for swaps and illness transfers · _superseded-by D-096_
- D-096 · Marketplace visibility and participant-scoped validation · _superseded-by D-098_
- D-078 · Employee dashboard mock scope and visual treatment · _superseded-by D-101_
- D-101 · Employee dashboard scope correction · _superseded-by D-103_
- D-081 · Estimated attendance records and correction history · _superseded-by D-114_
- D-107 · Resolve missing attendance through manual entry or classified absence · _superseded-by D-114_

---

## D-005 · Rule-based scheduling and roster presentation
- **Status:** superseded-by D-066
- **Date:** 2026-12-05
- **Rule:** Generate proposed assignments using PHP rules. Build a custom React grid with employees in rows and days in columns.
- **Why:** Managers review generated schedules and unfilled places. The owner later replaced PHP generation with approved OR-Tools CP-SAT month-wide optimization while retaining the React grid.
- **Evidence:** Project owner's stack interview, recorded in ARCHITECTURE.md; D-066 approved on 2026-12-15.
- **Source:** user · confidence high

## D-011 · Human approval for swaps and emergency cover
- **Status:** superseded-by D-025
- **Date:** 2026-12-07
- **Rule:** A shift swap must be requested at least 24 hours before the shift and approved by the assistant head. Never approve a swap automatically. Every participant must consent to a multi-person chain. Keep each emergency replacement offer open for 10 minutes. If no candidate accepts, the assistant head covers the shift.
- **Why:** The department requires manager oversight for swaps and a defined fallback for urgent vacancies.
- **Evidence:** Hospital manager interview, `INTERVIEW.md:120-138,160-174,192-198`; approved by the project owner on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-020 · Rest and consecutive-work limits
- **Status:** superseded-by D-044
- **Date:** 2026-12-07
- **Rule:** After an 8-hour shift, at least 24 hours must pass between consecutive shift start times. After any 12-hour shift, including a night shift, require at least 24 hours of rest from the shift's end. An employee may work at most one shift per roster day and at most five consecutive working days; after the fifth day, require at least 48 hours of rest from the end of the last shift. Apply the consecutive-days rule across calendar-week and calendar-month boundaries. Do not impose a 40-hour weekly cap or a five-shift calendar-week limit without confirmation; the explicit weekly-hour maximum remains unresolved. Apply these constraints to assisted generation, manual editing, swaps, transfers, emergency replacements and every link in a proposed chain.
- **Why:** The department's confirmed rest and consecutive-day constraints must be applied consistently to every way a roster assignment can be created or changed.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:75-90`; project-owner clarifications on 2026-12-07. The project owner reports that the supplied roster includes weeks exceeding 40 worked hours (`ROSTER.md:18-62`).
- **Source:** user-confirmed requirements · confidence high

## D-010 · Department shift patterns and staffing baseline
- **Status:** superseded-by D-055
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-07
- **Rule:** Use three 8-hour shifts on weekdays (07:00–15:00, 15:00–23:00, 23:00–07:00) and two 12-hour shifts on weekends and public holidays (07:00–19:00, 19:00–07:00). Apply the department's stated minimum coverage: weekday shift 1 has three assistants plus a Head Nurse, one nurse aide/care worker, one porter and one registrar; weekday shifts 2 and 3 each have one assistant and one nurse aide/care worker; each weekend/holiday shift has one assistant and one nurse aide/care worker. The weekday morning shift requires Head Nurse coverage (the Head Nurse or one substitute) and registrar coverage (the registrar or one substitute). If no porter is assigned on weekday shift 1, assign two nurse aides/care workers. The Head Doctor stated that the listed scheduling rules are mandatory.
- **Why:** The department's real shift pattern and minimum coverage are inputs to assisted scheduling and validation.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:17-19,45-57,96-102`; the 19:00–07:00 end time was clarified by the project owner on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-048 · Configurable versioned multi-role shift staffing and conditional substitution
- **Status:** superseded-by D-055
- **Date:** 2026-12-09
- **Confirmed:** 2026-12-09
- **Rule:** Represent one dated shift occurrence as one time interval with one or more staffing requirements. Each requirement identifies one professional role, required count, required qualifications and applicable substitute qualifications, and expands into independently assignable places. Store reusable shift definitions as immutable versions. D-010's patterns and counts are initial configuration data, not hardcoded staffing logic. A dated occurrence remains tied to the version used when created; changing configuration creates a new version for future occurrences and does not silently alter existing or published rosters. A change to an existing draft occurrence must be explicit. The designated Head Nurse and designated registrar must each fill their respective day-shift places unless a recorded `Concediu`, `Liber`, `Eveniment` or declared-unavailability input makes that employee unavailable for the applicable shift. Substitution eligibility is represented separately by qualifications: `head_nurse_substitute` and `registrar_substitute`. Only when the corresponding designated employee is unavailable under one of those recorded inputs may an employee with the matching substitute qualification fill that place. Being unassigned is not an activation condition. The substitute must also be available and satisfy all other approved scheduling constraints. If no eligible substitute exists, report a staffing shortage. Preserve the leave/unavailability input category for its existing payroll and working-hour treatment. Do not add a separate absence mechanism for these substitutions. If no porter is assigned on weekday shift 1, require two nurse aides/care workers through a separate staffing fallback, not substitution. Keep exactly four fixed application roles; the roles allowed to edit shift definitions and staffing counts remain subject to Q-011. The Admin maintains the shared qualification list; the Head Nurse maintains per-shift qualification requirements; Admin and Head Nurse may maintain employee qualification records, as already approved. Do not add a generic rule engine, qualification expiry, documents or proficiency levels.
- **Why:** The staffing baseline includes several professional roles in one dated shift. Versioned configuration supports authorized changes while preserving existing roster meaning, and the substitution gate prevents a qualified substitute from displacing a present designated employee.
- **Evidence:** Project owner's explicit clarifications on 2026-12-09, read with D-010, D-015–D-019, D-031–D-032, D-037 and Q-008.
- **Source:** user · confidence high

## D-050 · Porter and registrar contracted weekly hours
- **Status:** superseded-by D-055
- **Date:** 2026-12-09
- **Confirmed:** 2026-12-09
- **Rule:** The porter and registrar have 40-hour weekly contracts. Keep contractual hours separate from D-044's maximum of 48 scheduled hours per week. This does not establish contract hours for other roles, an additional scheduling cap, overtime rules, 12-hour shift payroll treatment or payroll reconciliation behavior.
- **Why:** The project owner clarified the two contract values and their relationship to the approved scheduling limit while reviewing the relational schema.
- **Evidence:** Project-owner clarification recorded under Q-014 on 2026-12-09 and explicit approval of the schema and D-050 proposal on 2026-12-09.
- **Source:** user · confidence high

## D-031 · Admin maintains the shared qualification list
- **Status:** superseded-by D-056
- **Date:** 2026-12-08
- **Confirmed:** 2026-12-08
- **Rule:** The `admin` application role may maintain the shared department qualification list used by employee qualification records and shift qualification requirements. This decision does not determine who maintains the qualifications required by individual shifts.
- **Why:** The project owner selected Admin to maintain the shared qualification list, extending the existing Admin permission to maintain employee qualification records (D-030).
- **Evidence:** Project owner's answer A to question 99 on 2026-12-08.
- **Source:** user · confidence high

## D-055 · Brancardier professional role naming
- **Status:** superseded-by D-058
- **Date:** 2026-12-11
- **Confirmed:** 2026-12-11
- **Rule:** Use `Brancardier` as the current professional-role name for the role previously called porter. This is a naming update only: keep the weekday shift 1 staffing place, the two-nurse-aide/care-worker fallback when that place is unfilled, and the 40-hour weekly contract. Contract hours remain separate from D-044's 48-hour scheduled-work limit. All other staffing, substitution, scheduling and payroll behavior in D-010, D-048 and D-050 remains unchanged. Current product data and documentation use `Brancardier`; superseded entries remain as historical records.
- **Why:** The project owner requested consistent current terminology and confirmed the existing role should be renamed without changing staffing or contract behavior.
- **Evidence:** Project owner's explicit approval of the D-055/C-010 naming change on 2026-12-11; the December roster already uses `Brancardier`.
- **Source:** user · confidence high

## D-032 · Head Nurse maintains shift qualification requirements
- **Status:** superseded-by D-059
- **Date:** 2026-12-08
- **Rule:** The `head_nurse` application role may maintain the qualification requirements for individual shifts using the fixed shared qualification catalogue under D-056.
- **Why:** The project owner selected the Head Nurse for this permission, which is tied to operational roster management.
- **Evidence:** Project owner's answer A to question 100 on 2026-12-08.
- **Source:** user · confidence high

## D-058 · Configurable shift staffing and hospital closure periods
- **Status:** superseded-by D-059
- **Date:** 2026-12-13
- **Rule:** Keep the five D-010 shift patterns, categories and times fixed as defaults. The Head Nurse may configure nonnegative staffing counts for existing professional roles and per-shift qualification requirements, using only existing roles and the fixed qualification catalogue. Head Nurse and Registrar counts are limited to zero or one; zero creates no staffing place. Configuration versions apply from the first day of the next month. Repeated saves for that effective month use the latest version for new and affected draft occurrences, update those drafts atomically, and preserve matching place identities where possible. Published occurrences and occurrences outside the affected configuration period remain unchanged. Preserve the approved Head Nurse and Registrar substitution rule: recorded unavailability is required, the matching substitute qualification is required, an unassigned place alone does not activate substitution, and no eligible substitute means a staffing shortage. A zero configured count creates no place to substitute. For any configured Brancardier place whose assigned employee has recorded `Concediu`, remove that affected Brancardier place and replace it with one additional Infirmier/Îngrijitor place, preserving the original configured Infirmier/Îngrijitor count. Do not retain the affected Brancardier place, trigger fallback for a merely unassigned place, or trigger it when the configured Brancardier count is zero. Do not create a general two-Infirmier minimum, maximum Brancardier count, new role, qualification, assignment type, or assignment workflow. Preserve the Brancardier role name and 40-hour contract. Hospital closure periods use inclusive start/end dates, allow multiple non-overlapping periods per year, and are separate from shift definitions. Closure has priority over public holiday, weekend and weekday classification for automatic generation; future automatic generation must skip closure dates. The Head Nurse may manually create ordinary shifts during closure periods using the underlying date pattern and existing working-hours rules. Cleaning and administrative work are ordinary shifts. When a closure period is created or edited and intersects existing shift occurrences, warn the Head Nurse; do not automatically delete, change, or reclassify those occurrences or their staffing requirements.
- **Why:** The owner approved the Slice 3 configuration, substitution, fallback, closure, and versioning rules on 2026-12-13.
- **Evidence:** Project owner's explicit Slice 3 clarifications and approval on 2026-12-13.
- **Source:** user · confidence high

## D-059 · Exclude Head Doctor from roster staffing and use employee substitute qualifications
- **Status:** superseded-by D-060
- **Date:** 2026-12-13
- **Rule:** Preserve D-058's shift patterns, staffing versioning, substitution, fallback and closure rules. `medic-sef` is never a roster participant: exclude those employees from roster rows, omit that role from shift configuration controls and reject any positive staffing count for it. Keep zero-count historical placeholders and published occurrence history. The fixed `head_nurse_substitute` and `registrar_substitute` qualifications belong to employee records and determine eligibility only when approved recorded unavailability activates substitution. Do not configure these qualifications as general per-shift requirements; new configuration versions carry empty qualification requirements.
- **Why:** The project owner clarified that the Head Doctor never participates in shift planning and that substitute qualifications should not be shift-level checkboxes.
- **Evidence:** Project owner's explicit approval of the amendment proposal on 2026-12-13.
- **Source:** user · confidence high

## D-018 · Monthly date-specific availability
- **Status:** superseded-by D-062
- **Date:** 2026-12-07
- **Rule:** For each roster month, record each employee's available and unavailable dates and any preferred shifts. The Head Nurse enters this information in P47.
- **Why:** The monthly scheduling process needs date-specific availability and preferences as inputs to assisted generation.
- **Evidence:** Project owner's answers to Q-008 on 2026-12-07; Head Nurse entry is D-016.
- **Source:** user · confidence high

## D-019 · Unavailable dates block assignments
- **Status:** superseded-by D-063
- **Date:** 2026-12-07
- **Rule:** Treat a date entered as unavailable as a hard scheduling block. If coverage is short, the Head Nurse may update the availability entry and run generation again; the generator does not override the unavailable status. Keep this rule for the current implementation plan and revisit it if implementation evidence shows a necessary change.
- **Why:** Availability should remain a constraint distinct from preferred shifts, while the Head Nurse retains control of the source data.
- **Evidence:** Project owner's answer to Q-008 on 2026-12-07.
- **Source:** user · confidence high

## D-049 · Mutually exclusive planned leave categories
- **Status:** superseded-by D-061
- **Date:** 2026-12-09
- **Rule:** An employee may have at most one of `Concediu`, `Liber` or `Eveniment` recorded for the same calendar date. Declared unavailability remains a separate input category and is not included in this mutual-exclusion rule. Preserve the categories and their existing payroll and working-hour implications; this decision adds no payroll behavior.
- **Why:** The project owner clarified the relationship between the three planned leave categories while approving the relational schema.
- **Evidence:** Project-owner clarification recorded under Q-008 on 2026-12-09 and explicit approval of the schema and D-049 proposal on 2026-12-09.
- **Source:** user · confidence high

## D-065 · Use qualified substitutes for unexpected post-publication Head Nurse and Registrar vacancies
- **Status:** superseded-by D-073
- **Date:** 2026-12-15
- **Rule:** When the designated Head Nurse or Registrar has an unexpected absence from an assignment on the published roster, the Head Nurse may start the existing emergency replacement chain. An employee with the matching fixed substitute qualification (`head_nurse_substitute` or `registrar_substitute`) may fill that place through the chain. Preserve D-025's offer order, eligibility validation, assignment history and final Head Nurse approval. Revalidate all approved scheduling constraints before approval. This rule applies only to unexpected post-publication absences; it does not change the pre-generation substitution trigger, which still requires recorded unavailability, and being unassigned is not an activation condition.
- **Why:** The project owner resolved the post-publication substitute-eligibility case under Q-008.
- **Evidence:** Project owner's answer to Q-008 and explicit approval of the D-065 proposal on 2026-12-15.
- **Source:** project-owner-approved prototype decision; not a hospital-confirmed policy · confidence high

## D-067 · Monthly roster ownership, cutoff and safe assignment lifecycle
- **Status:** superseded-by D-077
- **Date:** 2026-12-15
- **Rule:** A shift belongs to the roster month containing its start date, including an overnight shift that ends in the next month. Its month is editable until 00:00 on the first day of the following month in Europe/Bucharest, after which that month's roster is permanently read-only. The Head Nurse may correct assignment-to-place relationships in a current-month roster, including a published roster, before cutoff; manual corrections do not alter shift definitions or staffing places. Historical locked assignments remain readable as scheduling context and are preserved as historical facts without retrospective validation. Only relevant assignments at the month boundary constrain target assignments; historical-only violations never block later month generation. Boundary rest, working-day streaks, night restrictions and applicable hour calculations continue across month transitions. Automatic regeneration preserves assignments for shifts already started, imported source assignments and manual corrections, including their existing acknowledged warnings; it must not add violations or extend an exception. If current-month changes invalidate a subsequent draft's context, mark that draft stale and prevent publication until regeneration. Never silently change a published subsequent month: show proposed assignment-only corrections, validate both months together, and commit explicitly and atomically; when no valid resolution exists, leave both rosters unchanged and report the conflict. If prior-month assignments are absent, disclose that boundary context is incomplete.
- **Why:** The project owner resolved Q-003 roster ownership and specified cutoff, correction, historical context and downstream conflict behavior for safe month-to-month scheduling.
- **Evidence:** Project-owner answers and explicit approvals recorded in the Slice 5 planning conversation on 2026-12-15.
- **Source:** project-owner-approved prototype decision; not a hospital-confirmed payroll policy · confidence high

## D-084 · Employee removal and restoration lifecycle
- **Status:** superseded-by D-086
- **Date:** 2026-12-20
- **Rule:** Removing a standard employee is a logical deletion. It automatically disables account access and removes the employee from future roster generation while preserving historical rosters, attendance records, timesheets, shift exchanges, qualifications and contract history. Existing future assignments are retained and flagged for Head Nurse review; they are never silently deleted. Restoration automatically restores account access and eligibility for future planning. There is no separate account activation/deactivation workflow. Removed employees remain available through the active/removed/all personnel filter in DS-007 and are excluded from DS-014. Only standard employees may be removed or restored; do not extend these actions to privileged accounts without separate approval.
- **Why:** Employee lifecycle changes must preserve operational history, keep account access in step with employee status, and make existing assignments visible for authorized review.
- **Evidence:** Project owner's explicit approval of the employee removal/restoration workflow on 2026-12-20.
- **Source:** user · confidence high
## D-037 · Admin and Head Nurse maintain employee professional roles and qualifications
- **Status:** superseded-by D-089
- **Date:** 2026-12-08
- **Rule:** Both the `admin` and `head_nurse` application roles may assign or change an employee's professional role and qualification records. Assignments use the fixed shared catalogue under D-056; the Head Nurse may maintain qualification requirements for individual shifts under D-032.
- **Why:** The project owner selected both roles to maintain these employee records.
- **Evidence:** Project owner's answer to question 105 and clarification on 2026-12-08.
- **Source:** user · confidence high

## D-086 · Logical employee removal without application restoration
- **Status:** superseded-by D-088
- **Date:** 2026-12-20
- **Rule:** Removing a standard employee is a logical deletion. It automatically disables account access and excludes the employee from future roster generation while preserving historical rosters, attendance records, timesheets, shift exchanges, qualifications and contract history. Existing future assignments are not deleted; flag them for Head Nurse review. The personnel directory and account-management screen do not display removed employees. Do not add a removed-person filter, status badge, account activation control or employee restoration action. Employee restoration through the application is out of scope. Removal applies to standard employees only; do not extend it to privileged accounts without separate approval.
- **Why:** Logical removal preserves operational history and surfaces existing assignments for review while keeping removed records out of the staff-facing management screens.
- **Evidence:** Project owner's explicit workflow clarification on 2026-12-20, superseding D-084.
- **Source:** user · confidence high

## D-023 · Shared marketplace for swaps and illness transfers
- **Status:** superseded-by D-096
- **Date:** 2026-12-07
- **Confirmed:** 2026-12-19
- **Rule:** Employees may submit a named-colleague swap or publish an open swap offer. An open transfer without a reciprocal shift is permitted only for illness. Eligible colleagues may view open offers and submit proposals in real time. Automatically validate every proposal against current scheduling rules and require one approval from the Head Nurse. Use one marketplace for swaps and transfers. Preserve approval deadlines, assignment history, concurrency protection and chain-swap functionality. Deadline behavior follows D-025 and D-041; chain consent and later invalidation behavior follow D-025 and D-080.
- **Why:** The shared marketplace supports P47's open-offer requirements while retaining the hospital's named-swap practice and illness-only transfer exception.
- **Evidence:** Project owner's answer to Q-010 on 2026-12-07 and role-mapping clarification on 2026-12-08.
- **Source:** user · confidence high

## D-096 · Marketplace visibility and participant-scoped validation
- **Status:** superseded-by D-098
- **Date:** 2026-12-21
- **Rule:** Show every currently open marketplace offer to employees other than its owner, with employee-specific eligibility for the offered staffing place; show each employee's own offers under their request history. An ineligible employee may see an offer but cannot submit a proposal. At proposal and final approval, validate the complete exchange using the existing whole-roster validator, but enforce scheduling findings only for affected employees and their eligibility for affected positions. Ignore pre-existing staffing-count discrepancies and violations involving unrelated employees because exchanges preserve staffing counts. Preserve each affected position's required professional-role and qualification coverage. Keep Head Nurse final approval, whole-exchange atomicity, and the C-024 lifecycle and concurrency rules. Three-person chain discovery follows P47 TW-01 and TW-02: search valid cycles of at most three participants when no direct exchange works, show the full candidate and validation before collecting all participant consent.
- **Why:** Whole-roster findings unrelated to the participants were hiding offers and rejecting exchanges that do not alter staffing counts.
- **Evidence:** Project owner's explicit approval of all-offer visibility and participant-scoped validation on 2026-12-21, and implementation-plan approval for chain discovery on 2026-12-22.
- **Source:** user · confidence high

## D-078 · Employee dashboard mock scope and visual treatment
- **Status:** superseded-by D-101
- **Date:** 2026-12-18
- **Rule:** DS-003's mobile-first employee dashboard mock retains its current/upcoming shift, colleagues, clock-in/clock-out actions and shared numeric-code attendance dialog, and adds a personalized greeting and date, weekly personal calendar, remaining leave balance, shift marketplace summary and recent schedule/request activity. Preserve the existing application shell, navigation, typography and design-system foundations. The mock may use a colorful asymmetric bento layout, screen-specific accent surfaces, and distinct papercraft hero illustrations for morning, afternoon, night, day-off and leave states. Theme and hero-state controls are temporary mock-preview controls only. This decision authorizes the design mock and its adjacent illustration assets; implementation in frontend source, routes, runtime assets or backend requires separate explicit approval.
- **Why:** The project owner approved the DS-003 mock scope and expressly limited this task to visual review before any frontend implementation.
- **Evidence:** Project owner's approved scope adjustment on 2026-12-18.
- **Source:** project-owner-approved design scope · confidence high

## D-101 · Employee dashboard scope correction
- **Status:** superseded-by D-103
- **Date:** 2026-12-25
- **Rule:** DS-003 keeps its personalized greeting and date, current/upcoming shift, colleagues, shared numeric-code attendance actions, weekly personal calendar and shift marketplace summary. Do not show an employee leave-balance card or a general recent activity feed. Supported marketplace request activity may remain when clearly labeled as marketplace requests. Preserve the existing application shell, typography, visual tokens and all five approved papercraft hero illustrations. Reflow remaining cards to avoid empty grid space. This supersedes D-078's inclusion of the leave-balance card and general schedule activity in the approved DS-003 mock scope.
- **Why:** The project owner manually reviewed DS-003 and confirmed that leave balance is out of scope and general activity is unsupported; the remaining supported dashboard data should use the existing visual style without leaving layout gaps.
- **Evidence:** Project owner's explicit approval of the dashboard correction plan on 2026-12-25.
- **Source:** user · confidence high

## D-081 · Estimated attendance records and correction history
- **Status:** superseded-by D-114
- **Date:** 2026-12-19
- **Rule:** When clock-out is missing, estimate it at the scheduled shift end and flag the record for review. The Head Nurse may correct clock-in and clock-out, preserving the original timestamps and correction audit history. Hospital staff confirmed the estimate, review flag and audit-preserving Head Nurse correction. Additional project-approved prototype details are to distinguish estimated from confirmed hours, preview elapsed worked duration before saving, support overnight intervals, recalculate monthly totals after a correction, and not require a correction reason. Compare planned and worked hours over the same elapsed period. Do not treat incomplete records as zero, classify differences automatically as payable overtime or deductions, classify future shifts as missing attendance, or combine CO and CM with worked hours. Shift premium eligibility is based on the published roster and documented rules. Payroll reporting conventions and reconciliation remain unresolved under Q-014.
- **Why:** The attendance review needs transparent estimated records and auditable corrections while payroll treatment remains unresolved.
- **Evidence:** Project owner's DS-011 requirements on 2026-12-19 and confirmation with hospital staff on 2026-12-19 that missing clock-outs use the scheduled shift end, are flagged for review, and may be corrected by the Head Nurse with audit history preserved.
- **Source:** user-confirmed hospital behavior for the estimate, review flag and correction audit; other listed details are project-approved prototype behavior · confidence high

## D-107 · Resolve missing attendance through manual entry or classified absence
- **Status:** superseded-by D-114
- **Date:** 2026-12-26
- **Rule:** The Head Nurse may enter and verify missing attendance timestamps, including when neither punch was recorded; preserve the prior state, actor, time and replacement values in correction history. An assignment may instead be resolved through a classified absence. Never automatically infer worked hours when both punches are missing.
- **Why:** Missing punches need an auditable resolution path while protecting against invented attendance.
- **Evidence:** Project owner's explicit approval of the Prezență/Pontaj scope on 2026-12-26; D-028 and D-081.
- **Source:** user · confidence high
