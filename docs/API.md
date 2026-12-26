# Hospital Shift Manager REST API

The standalone React client calls Laravel on the same HTTPS origin. Application API endpoints use the `/api` prefix. Authentication routes use Sanctum's CSRF bootstrap plus Laravel's session middleware.

## Monthly roster lifecycle (C-017, C-020–C-022)

All lifecycle mutation routes require a Sanctum session and are restricted to `head_nurse`; read access is role-specific as described below. They return `401` when unauthenticated and `403` for unauthorized mutations. Month ownership follows the occurrence start date. A roster remains writable until 00:00 on the first day of the following month in `Europe/Bucharest`; after that, generation, corrections, publication, occurrence changes and planning-input replacement return `409`. Published rosters accept assignment-only corrections, not planning-input, shift-definition or occurrence edits. Reads remain available after cutoff.

`GET /api/rosters?month=YYYY-MM` returns the stored roster. An empty month uses `data.status: "empty"`, has no assignments or vacancies, an empty `monthly_scheduled_hours` object and no provenance. A populated response includes the month, status (`draft` or `published`), stale flag and version; assignments with occurrence/place/employee IDs, source (`generated`, `manual`, `preserved`, or `imported`), `requires_review`, and the original source label when imported; per-employee `monthly_scheduled_hours` allocated to the selected month using the same configured-hour splitter as the validator, and current `premium_attainment` counts/status (`eligible`, `attained`, `morning`, `afternoon`, `night`, `target`), including available incoming and outgoing boundary portions; vacancies with stable finding codes, concise Romanian explanations, occurrence/date, shift code/name/times and required role code/name; validator findings, including permitted manual warnings and audit events; generation or source-import provenance; whether both month boundaries were available; and fingerprints for current vacancies and warnings. `requires_review` is true for a future assignment held by a logically removed employee; the Head Nurse sees the marker in the roster. Reassigning the place clears it. Unavailable boundary assignments are not inferred; `context_complete` continues to disclose missing context.

`POST /api/rosters/generate` accepts `{"month":"YYYY-MM"}`. Laravel builds the canonical monthly snapshot, includes available relevant persisted month-boundary assignments, calls the private solver, independently validates its result strictly against all approved scheduling rules and rechecks the input fingerprint under the month lock before writing. Historical-only violations do not make generation infeasible; relevant cross-month constraints remain enforced. Started assignments, imported source assignments and manual corrections are solver locks during regeneration; previously acknowledged manual exceptions may be preserved at their existing extent without extending them. Manual overages are reconciled into configured places first, displacing only eligible generated assignments for solver reconsideration. It persists assignments, vacancies, findings and immutable run provenance only after all checks pass.

`PUT /api/rosters/{month}/preparation` atomically replaces the month’s staged `{entries,manual_assignments}` before the first generation. Marks use the C/L/E/PD/PA/PN allowlist. Manual assignments use `{occurrence_id,employee_id}` and are validated with all other staged inputs. A marked employee requires `confirm_availability:true` before the hard mark is removed. Generation clients save pending preparation inputs through this endpoint before calling the solver.

`POST /api/rosters/{month}/assignments` accepts `{occurrence_id,employee_id}` to apply a shift directly, or `{occurrence_id,employee_id:null,remove_employee_id}` to remove that employee’s assignment. Manual drafts and revisions may temporarily exceed configured targets; extra rows are stored as manual overages, included in hours and employee constraint validation, and returned with `is_overage:true`. Affected findings include `coverage.staffing_overage` with actual and required counts. Publication blocks unresolved overages. Vacating a configured place automatically reconciles an eligible overage into it while retaining manual provenance and append-only history. Successful mutations return refreshed hours and findings. `POST /api/rosters/{month}/undo` validates and restores the previous persisted manual action.

`PATCH /api/rosters/{month}/assignments/{place_id}` accepts `{"employee_id":42}`; `employee_id: null` clears the place. It changes only the assignment to a stable staffing place and validates the complete affected roster. If the selected employee has `C`, `L` or `E` on the shift date, the request must include `"confirm_availability":true`; the mark is removed atomically with the assignment and recorded automatically in audit history. Permitted manual exceptions are returned as warnings; structural, professional eligibility, qualification, designated-employee, overlap and minimum-rest blockers remain `422`. The previous/current holder, actor, timestamp and source are appended to assignment history. No written reason is required or accepted. A dependent draft in the following month is marked stale and cannot be published until regeneration.

`POST /api/rosters/publish` accepts `{"month":"YYYY-MM","confirmed_vacancies_fingerprint":"<sha256>","confirmed_warnings_fingerprint":"<sha256>"}`. The current vacancy and warning lists must match the supplied fingerprints. The existing confirmation workflow displays permitted warnings with affected employees, dates and violations in Romanian; explicit confirmation is required when publishing them. Staffing overages are acknowledged warnings. Missing following-month data is an acknowledgeable context warning and does not require generation or regeneration. Available adjacent assignments still contribute relevant boundary checks; scheduling limits and staffing discrepancies are acknowledgeable at publication, while invalid assignment structure and eligibility remain blocking. A changed warning or vacancy set returns `409`. Acknowledged warnings are recorded automatically in the roster audit history.

`POST /api/rosters/{month}/clear-generated` accepts an empty body. It clears eligible generated assignment holders from the selected unpublished draft before cutoff. It preserves started assignments, imported source assignments, manual assignments, staffing requirements and planning inputs. It clears the active generation-result message and refreshes validation; immutable generation history remains. It returns the updated roster, vacancies and findings. An ungenerated/import-only, published or cutoff-closed month returns `409`; an extra request field returns `422`.

For published rosters containing an unstarted shift before cutoff, `POST /api/rosters/{month}/revisions` opens or returns a separate revision based on the live roster version. `GET /api/rosters/{month}/revisions/{revision}` reads the revision; `POST .../assignments`, `PUT .../inputs` and `POST .../undo` edit, save availability or undo in the revision. `DELETE /api/rosters/{month}/revisions/{revision}` discards it. `POST .../republish` accepts vacancy and warning fingerprints and atomically rechecks version, cutoff, shift start times, staffing discrepancies, blocking structural and assignment validation, scheduling-warning acknowledgements and incomplete-context acknowledgements before applying it to the published roster. Ordinary employee reads remain on the previously published state until this succeeds.

If the following month is already published, `POST /api/rosters/{month}/conflicts/preview` accepts `{"place_id":"...","employee_id":42}` and returns a short-lived preview token plus proposed assignment-only changes for the following month. Laravel optimizes the following month against the proposed current-month assignment and validates both months together. `POST /api/rosters/{month}/conflicts/resolve` accepts `{"preview_token":"<uuid>"}` and atomically applies the previewed adjacent-month resolution. It rechecks both roster versions, validates both months again and commits current and following assignment changes in one transaction. A changed or expired preview returns `409` and leaves both rosters unchanged.

`POST /api/rosters/publish` accepts `{"month":"YYYY-MM","confirmed_vacancies_fingerprint":"<sha256>"}`. The fingerprint must match the current vacancy list, so any shortage change requires fresh confirmation. Publication revalidates the full roster and atomically publishes the month and its occurrences. Stale or invalid rosters and changed vacancy lists return `409`; malformed requests return `422`.

Assignment records use a stable text place key so both configured occurrence places and deterministic Slice 5A fallback places can be retained. History rows are append-only.

The December source roster is initialized only through `php artisan roster:seed-december-2026 <mapping.json>`. The JSON object must map every `ROSTER.md` employee label to an existing `employee_id` and its `professional_role_code`; IDs must be unique, and the role is checked against the existing record. The command creates no employees or accounts. Keep the mapping file outside the repository and remove it after the one-time operation. The command imports source assignments and `C`/`L`/`E` marks, keeps imported provenance, prints validator findings, and can be repeated without duplicating data or overwriting manual corrections. For a local correction that changes source planning marks, use `--replace-imported-source --previous-source <previous-mirror.json>` after reviewing a local backup. The previous mirror must match stored source provenance and existing planning marks. It is not a user-facing import API.

## Shift marketplace (C-024–C-025, D-024–D-025, D-041, D-079–D-080, D-095–D-097)

All marketplace routes require a Sanctum session. Employees may create and participate in requests; only the `head_nurse` may approve or reject final review. The Head Doctor and Admin cannot approve shift changes. Employee request detail is visible only to participants; Head Nurse review is visible only to the Head Nurse. Open offer listings return shift and owner details without evaluating employee eligibility; the server checks eligibility during search, proposal submission or approval revalidation as applicable.

`GET /api/marketplace/offers` returns all open offers in the future from currently published months, except the signed-in employee's own offers. The listing has no 200-row cap; the Employee view sorts offers by shift date and start time across months. `eligible_for_offered_place` is `null` in listing responses: the endpoint does not run employee-specific eligibility or whole-roster exchange validation for each offer. After the employee chooses **Caută o tură de schimb**, the client reads the offered month's existing shift endpoint and the eligible-shifts API validates direct candidates; chain discovery runs only if no direct exchange is valid. An illness-transfer proposal is validated when the employee submits it. The server revalidates every proposal and again before Head Nurse approval. `GET /api/marketplace/offers/mine` returns the signed-in employee's own offers and states. `GET /api/marketplace/requests` returns that employee's request history; the Employee UI combines both sources under **Solicitările mele** in chronological order and shows a related offer/request once with the request's current state and permitted actions. The Head Nurse may request the pending approval queue and historical requests through the same endpoint's `view=review` query; other roles receive 403 for review view.

`GET /api/marketplace/context` returns the signed-in employee's `employee_id` for marketplace participant views. It does not change the existing `/api/user` session response.

`POST /api/marketplace/offers` accepts an `open_swap` or `illness_transfer`, plus the owner's assigned `occurrence_id` and stable `place_id`. Illness transfer is the only no-reciprocal-shift transfer and does not record leave, absence or payroll adjustments. The owner remains assigned until approval. The server derives the deadline from the earliest affected shift; clients cannot extend it.

For open swaps, after the employee clicks **Caută o tură de schimb**, the client reads the existing `GET /api/shifts?month=YYYY-MM` calendar for the offered shift's month and passes same-month reciprocal candidates that remain before their 24-hour submission cutoff to `POST /api/marketplace/offers/{offer}/eligible-shifts` as `{"candidates":[{"occurrence_id":41,"place_id":"p-7"}]}`. The endpoint returns only assignments currently held by the employee that pass the actual 24-hour cutoff and complete two-person exchange validation with the offer owner's shift. An empty candidate array returns an empty `data` array. The results are advisory: proposal submission and Head Nurse approval revalidate current assignments, deadlines and constraints.

If no valid direct exchange is returned, the client automatically calls `POST /api/marketplace/chains/discover` with candidates from the offered shift's month. It returns currently valid three-person alternatives in that same calendar month. Candidate pruning must not remove possible valid cycles; every remaining complete candidate is checked by the existing whole-roster validator. If no direct exchange or chain is available, the UI displays `Nu ai ture eligibile pentru acest schimb.` Each chain alternative includes every affected assignment leg and an explanation. To submit a discovered cycle, the client sends its complete legs and originating `offer_id` to `POST /api/marketplace/requests`. The server rotates the cycle so the initiating employee's assigned leg is first, retains the initiator check, verifies that the open offer's owner-to-initiator leg is present, and reserves the offer atomically with the request. All three participants must consent before Head Nurse review. Search and validation follow P47 TW-01 and TW-02; proposal and approval checks still revalidate current roster state, including rest and other constraints across adjacent month boundaries.

`POST /api/marketplace/requests` accepts a `named_swap` or `chain_swap` and a complete list of assignment legs. Every exchange leg must be in the first leg's calendar month (D-097); named and chain requests spanning months return 409. A named swap names the selected colleague and requires that colleague's explicit acceptance. A chain contains at most three participants and requires consent from every participant. The whole proposed assignment set is validated before it becomes actionable. Whole-roster boundary context remains active for adjacent-month rest, consecutive-work and hour rules.

`POST /api/marketplace/offers/{offer}/proposals` submits a complete proposal for the open offer. The actual proposal must be submitted strictly before the instant 24 hours before the earliest affected shift. Publishing an offer earlier does not satisfy this cutoff. At most one active proposal exists per offer; a valid first proposal reserves it. No losing competing proposal is stored as active. The offer owner accepts/rejects the proposal; the proposer may withdraw before owner acceptance. Rejection or withdrawal reopens an offer only if it remains valid and before the cutoff. Owner acceptance advances the proposal to Head Nurse review.

At proposal and final approval, the backend reuses `WholeRosterValidator` over the complete candidate assignments. It applies scheduling findings to affected employees and affected positions only. Existing coverage count/overage findings and violations involving unrelated employees do not block an exchange because assignment counts are preserved. The employee taking each position must still meet its professional-role and required-qualification rules, and all applicable scheduling constraints for affected employees must pass.

Request states are `awaiting_recipient`, `awaiting_participants`, `awaiting_owner`, `pending_approval`, `approved`, `rejected`, `cancelled`, `withdrawn`, `expired`, and `invalid`. Offer states are `open`, `reserved`, `cancelled`, `closed`, and `expired`. Every marketplace request response includes `participants` with each participant's `employee_id`, nullable `name`, `role`, `consent` and nullable `consented_at`, plus nullable ISO-8601 `decided_at` from the persisted decision timestamp. The decision timestamp is null until a request is decided. Named recipient acceptance and open-offer owner acceptance move requests to `pending_approval`; every chain participant must consent before that transition. Head Nurse approval moves a valid request to `approved`; Head Nurse rejection moves it to `rejected`. Offer owners may cancel even while a proposal is pending. Proposers may withdraw before owner acceptance. Either participant may cancel a request awaiting Head Nurse approval; any participant may cancel a three-person chain before approval. Employees cannot cancel approved requests. Cancellations and withdrawals notify affected participants and do not change assignments. Terminal requests are retained and never reopened; a later proposal on a reopened offer is a new request record.

At every state-changing request, the backend enforces the 24-hour submission cutoff for newly submitted exchange proposals and the earliest affected shift-start expiry for all unapproved work, even if a scheduled expiry process has not run. Timely submissions may receive consent and Head Nurse approval inside the final 24 hours. Return 409 after the proposal cutoff or shift start.

Before proposal creation/reservation and again at final approval, re-read current published assignments, employee status/eligibility, staffing-place professional and qualification requirements, availability, and all approved whole-roster constraints. Use `WholeRosterValidator`; do not add another scheduling engine. If final revalidation fails, transition to `invalid`, notify every participant, preserve all original assignments and record the conflict. No assignment changes occur before Head Nurse approval.

Approval locks affected monthly rosters in ascending month order and then request/offer and employee rows deterministically. Recheck request state, versions, deadlines and validator results while locked. In one database transaction, update every affected published place and append one `roster_assignment_history` row per changed place with previous/current employee, actor, source and reason. A chain is all-or-nothing. A failure leaves every assignment and history row unchanged. Successful approval immediately appears through existing employee roster and calendar reads; it does not open a revision or require republication.

If an approved exchange later becomes invalid because of roster, availability or employee changes, preserve its approved record and assignment history, notify all original participants and the Head Nurse, and flag it for manual review. Never reverse it automatically or silently override constraints.

Marketplace mutations broadcast authorized Reverb events after commit. Clients refetch the canonical request/offer representation. Events expose no private illness details. Validation and concurrency conflicts return 409, malformed fields return 422, unauthenticated requests return 401 and forbidden actions return 403.

### Marketplace endpoint summary

| Method and path | Access | Purpose |
|---|---|---|
| GET `/api/marketplace/offers` | Employee | List all open offers with employee-specific position eligibility |
| GET `/api/marketplace/offers/mine` | Employee | List own offers for request history |
| POST `/api/marketplace/offers/{offer}/eligible-shifts` | Eligible Employee | Filter reciprocal shifts by full exchange validity and deadline |
| POST `/api/marketplace/chains/discover` | Eligible Employee | Discover validated three-person exchanges when direct exchange fails |
| GET `/api/marketplace/context` | Employee; Head Nurse | Return marketplace employee identifier (null for Head Nurse) |
| GET `/api/marketplace/requests` | Employee; Head Nurse with `view=review` | Own history or review queue |
| GET `/api/marketplace/requests/{request}` | Participant; Head Nurse | Request details and consent/history |
| POST `/api/marketplace/offers` | Employee | Create open swap or illness transfer |
| POST `/api/marketplace/offers/{offer}/proposals` | Eligible Employee | Submit one validated proposal |
| POST `/api/marketplace/offers/{offer}/cancel` | Offer owner | Cancel offer and pending proposal |
| POST `/api/marketplace/proposals/{proposal}/accept` | Offer owner | Accept and send to Head Nurse |
| POST `/api/marketplace/proposals/{proposal}/reject` | Offer owner | Reject and reopen still-valid offer |
| POST `/api/marketplace/proposals/{proposal}/withdraw` | Proposer | Withdraw before owner acceptance |
| POST `/api/marketplace/requests` | Employee | Create named or three-person request |
| POST `/api/marketplace/requests/{request}/consent` | Named recipient or chain participant | Accept/consent |
| POST `/api/marketplace/requests/{request}/reject` | Named recipient or Head Nurse, by state | Reject request |
| POST `/api/marketplace/requests/{request}/cancel` | Permitted participant | Cancel before approval |
| POST `/api/marketplace/requests/{request}/approve` | Head Nurse | Revalidate and atomically apply all legs |

## Monthly planning inputs (C-015, C-020)

The Head Nurse can read and replace the saved planning marks for one calendar month. Both routes require a Sanctum session and return `401` when unauthenticated or `403` for `employee`, `head_doctor`, and `admin`.

`GET /api/roster-inputs?month=YYYY-MM` returns `{"data":[{"employee_id":42,"date":"2027-01-12","mark":"C"}]}`. Empty months return `{"data":[]}`. `month` is required and must be a valid `YYYY-MM` value.

`PUT /api/roster-inputs?month=YYYY-MM` atomically replaces the complete set of marks for a generated draft. The body is `{"entries":[{"employee_id":42,"date":"2027-01-12","mark":"C"}]}`; the response returns the committed entries in the same `data` shape as GET. An empty entries array clears only the selected month. Applying C/L/E to a future assigned cell removes that assignment in the same transaction and records it for undo. A failure leaves its existing data unchanged. Before first generation, clients use the combined `/api/rosters/{month}/preparation` endpoint above so marks, preferences and manual shifts share one save flow.

Each entry requires an existing `employee_id`, a real ISO `date` within the selected month, and exactly one mark from `C`, `L`, `E`, `PD`, `PA`, or `PN`. Duplicate employee/date pairs, unknown employees, malformed entries, invalid dates/months, and unsupported marks return `422` with validation errors. PostgreSQL also enforces the allowed-mark set and one mark per employee/date. Saving one month never changes another month. Marks and their scheduling meaning follow D-061–D-063; this API does not provide leave requests, approvals, payroll behavior, or roster generation.

The Head Nurse client must wait until the employee directory, selected month's calendar, and that month's input response have all loaded and passed validation before enabling month replacement. Failed or stale loading must not send an empty replacement request.

## Operational health

`GET /health` is a public operational check outside the `/api` application namespace. It returns `200` with `{"status":"ok"}` when PostgreSQL accepts a query, and `503` with `{"status":"unavailable"}` when it does not. The response never includes database error details.

## Employee access

Use exactly four fixed application role identifiers, mapped to P47's required role functions as follows (D-024, D-089):

| Application role | P47 role function | Responsibilities |
|---|---|---|
| `employee` | Employee | Standard employee access. |
| `head_nurse` | Shift Lead plus operational Manager duties | View the full employee directory; generate, edit and publish the roster; assign and change ordinary employee professional roles and qualifications; approve shift changes; manage emergency replacement chains; export payroll (D-033, D-059, D-065, D-089). |
| `head_doctor` | Manager for department oversight | View the roster and full employee directory; review and approve payroll. The Head Doctor does not approve employee shift changes (D-033). |
| `admin` | Admin | View the full employee directory; create employees with associated accounts; edit names and login email; assign and change employee professional roles, which automatically derive corresponding application roles for leadership transitions; assign qualifications; reset employee, Head Nurse and Head Doctor passwords without requiring a password change; logically remove non-admin employees, including Head Nurses and Head Doctors (D-026, D-027, D-030, D-033, D-034, D-036, D-088–D-092). The qualification catalogue is fixed to the two replacement responsibilities in D-056. Admin application-role assignment/modification and Admin-password reset are server-managed (D-035, D-089). Do not infer further permissions. |

The Head Nurse performs P47's operational manager approval function; this is a deliberate responsibility difference from a generic role-title mapping. Keep permissions fixed, without automatic inheritance or a configurable permission system. Do not introduce additional roles or permissions solely to imitate generic job titles.

Each employee has exactly one professional role, which the roster displays. Track qualifications separately; do not track expiry dates. Professional and application roles are distinct data fields. In the existing DS-007 profile editor, Admin changes to professional role automatically update the corresponding application role atomically: `Medic șef` → `head_doctor`, `Asistentă șefă` → `head_nurse`, and other ordinary professions → `employee` (D-089). Only Admin may make professional-role changes that grant or revoke `head_nurse` or `head_doctor`; Head Nurse retains professional-role editing for ordinary professions and qualification management. Do not leave the department without an active Head Nurse or Head Doctor; a successor is assigned only when both the professional role and corresponding application role are set. The `admin` application role is exclusively server-managed and cannot be granted or modified through the application. Preserve server-administrator Artisan provisioning for the first Head Doctor; subsequent leadership changes are Admin-managed through the existing profile editor. Do not add a role selector or separate role-management screen. The fixed qualification catalogue contains only `head_nurse_substitute` (`Înlocuitor asistentă șefă`) and `registrar_substitute` (`Înlocuitor registrator`); do not add catalogue management (D-056). Before generation, recorded unavailability activates substitute eligibility (D-059); for unexpected post-publication Head Nurse or Registrar absences, matching qualifications permit substitution through the emergency replacement chain (D-065).

A dated shift occurrence represents one time interval and may contain several staffing requirements. Each requirement names exactly one professional role, a required count, any required qualifications and applicable substitute qualifications. It expands into independently assignable places. An assignee must match the place's professional role and hold every required qualification. A substitute qualification establishes eligibility only; it does not by itself permit substitution.

The Head Nurse may configure staffing counts for the five fixed D-010 shift patterns. Counts are nonnegative integers; Head Nurse and Registrar counts are limited to zero or one. Zero creates no assignable places. Configuration saves take effect on the first day of the next month and atomically update affected draft occurrences, preserving matching place identities where possible. Repeated saves for the same effective month use the latest saved version for draft and new occurrences; historical versions remain stored. Published occurrences and occurrences outside that configuration period retain their original definitions and staffing requirements. See D-059 and C-013.

The designated Head Nurse and designated registrar must each fill their configured place unless a recorded `Concediu`, `Liber`, `Eveniment` or declared-unavailability input makes that employee unavailable. Only that recorded unavailability permits a substitute with the matching existing qualification; unassignment alone does not. If no eligible substitute exists, report a staffing shortage. A zero configured count has no designated place to substitute. For any shift with a configured Brancardier place, recorded `Concediu` replaces the affected Brancardier place with exactly one additional Infirmier/Îngrijitor place, preserving the original configured Infirmier/Îngrijitor count. Do not activate that fallback for an unassigned place or zero configured Brancardier count. This is not a general two-Infirmier minimum (D-048, D-058).

`GET /api/shift-definitions` returns the five fixed patterns, the selected version, counts (including zero), qualification requirements and numbered template places. The `Infirmier/Îngrijitor` requirement appears once as `role_code: "ingrijitor"`, with the sum of any stored `infirmier` and `ingrijitor` counts and `eligible_role_codes: ["infirmier", "ingrijitor"]`. Other requirements expose their own role code in `eligible_role_codes`. `PUT /api/shift-definitions` accepts all five patterns as `{definitions:[{code,requirements:[{role_code,required_count,qualification_codes}]}]}`. New versions store the shared care count under `ingrijitor`; a legacy `infirmier` entry may be sent only with zero count and is omitted from the new version. Pattern codes, times, categories and shift periods are fixed; only counts for roster-participating professional roles are editable. `medic-sef` must have a zero count, and `qualification_codes` must be empty; substitute qualifications are maintained on employee records. A role may occur once per pattern. Unknown properties, roles and qualifications, negative or non-integer counts, and Head Nurse/Registrar counts above one return `422`. Only `head_nurse` may read or update this configuration.

Each save creates a version effective on the first day of next month. Multiple saves for that effective month are retained and the highest version number is selected. In one transaction, affected draft occurrences are switched to the newest version and matching place IDs are preserved by role and place number. Published and earlier occurrences remain unchanged. A zero count has no occurrence places.

`GET /api/shifts?month=YYYY-MM` returns dated occurrences, pinned versions, staffing requirements, numbered places and per-date calendar metadata to the Head Nurse. Employees and the Head Doctor receive only published occurrences and assigned colleagues for a published month, with no vacancy indicators or missing staff counts; the Head Doctor can read the department view but receives no draft occurrence data. `POST /api/shifts` accepts `{date,shift_code}` and creates a normal shift using the saved configuration for that date. Manual creation is allowed during closures and uses the calendar provider's underlying weekday/weekend/public-holiday day class. `PATCH /api/shifts/{id}` accepts only `{date,shift_code}`; clients cannot override staffing roles, counts, qualifications, versions or places. Published occurrences cannot be edited. Duplicate dated occurrences return `409`; invalid payloads return `422`. The mutation routes require `head_nurse`.

`GET /api/rosters?month=YYYY-MM` returns full roster details to the Head Nurse, including each assignment's stable employee ID, employee name and professional role. The Head Doctor receives only published department assignments, employee names and professional roles, month and version; draft data, planning inputs, findings, vacancies, fingerprints and provenance are omitted. If a month is not published, the Head Doctor receives `status: "unpublished"` and an empty assignment list. Employee reads contain only a published roster with assigned places and colleague names/professional roles, plus that employee's own `C` and `L` planning marks as `personal_marks: [{date,mark}]`; marks for other employees and all draft marks are excluded. The Head Nurse also receives only their own published `C`/`L` marks when their account is associated with an employee record (C-026). Draft rosters, vacancies, warning findings and shortage counts are not exposed to Employees. An unpublished month returns `status: "unpublished"`, an empty assignment list and an empty `personal_marks` array to the Employee. Marketplace approval updates these assignment reads and the Employee `/api/shifts` calendar immediately in the same commit.

The occurrence routes use the configured `CalendarClassificationProvider`. If the required holiday year has no valid local data and the provider cannot supply it, occurrence routes fail explicitly with `503`; they never treat unknown holiday data as an ordinary weekday.

Hospital closure periods are managed through `/api/hospital-closure-periods`: `GET` requires `?year=YYYY` and returns periods intersecting that year; `POST` accepts `{start_date,end_date}`; `PATCH /{id}` accepts the same fields; and `DELETE /{id}` removes a period. Dates are inclusive and periods cannot overlap, including a shared boundary date. Create/edit responses include a `warnings` array with the date, occurrence ID, shift code and draft/published status for existing occurrences in the range. Closure changes leave those occurrences unchanged. Closure dates take precedence for automatic-generation eligibility. No automatic shifts are generated during closures, but the Head Nurse may manually create normal shifts there using the underlying calendar pattern. Future generation must honor closures. See D-059 and C-013.

Calendar classification uses Europe/Bucharest and priority closure > public holiday > weekend > weekday. `GET /api/shifts?month=YYYY-MM` returns per-date `classification`, `underlying_day_class`, `is_public_holiday`, `public_holiday_name`, `closure`, and `automatic_generation_allowed` metadata. National Romanian holidays are imported from Nager.Date v4 and cached locally by year under C-012. Refresh a year explicitly with `php artisan calendar:refresh-holidays YYYY`; shift reads use local rows and never make per-date provider calls. Provider failure preserves cached data; when no valid year data is available, return HTTP 503 rather than silently treating the date as an ordinary weekday. A missing Romanian display translation falls back to the provider name.

Roster and shift responses use `staffing_requirements[]`, each with one professional role, required count, required qualification codes and independently addressable `places[]`. A place identifies its staffing requirement and place number, then includes either its current assignment or vacancy. Substitution qualification codes are included for the designated place; they express eligibility, while the recorded planning input determines activation. Shortage results identify the date, shift occurrence, staffing requirement, role and missing count. Swap, transfer, chain and replacement requests reference place IDs rather than a single role on the whole shift. Employee-facing responses continue to include only the approved colleague fields.

The first Head Doctor account is provisioned by a server administrator through Laravel Artisan. Subsequent `head_doctor` and `head_nurse` role transitions are derived from Admin professional-role changes in the existing employee profile editor (D-040, D-089). The `admin` application role may create standard employee accounts and reset their passwords (D-026, D-027); Admin-role assignment and modification remain exclusively server-managed.

The `head_nurse`, `head_doctor` and `admin` roles may view the full employee directory (D-033). Admin may edit names and login email and may change professional roles that grant or revoke leadership application roles, with automatic role derivation; the Head Nurse may edit ordinary professions and qualifications (D-089, D-090). The fixed qualification catalogue is listed read-only; substitute qualifications are assigned to employees (D-056, D-059). Do not infer further employee-management permissions. Employee-facing roster and marketplace responses expose only colleague names, professional roles and relevant scheduling information.

Through the team roster and shift swap workflows, employees may see colleagues’ names, professional roles and scheduling information relevant to the workflow. These responses must explicitly select the permitted fields and exclude confidential employment records.

PHPUnit feature tests must cover full-directory viewing for Head Nurse, Head Doctor and Admin, employee-role and qualification updates by Admin and Head Nurse, name/email updates by Admin only, denial of those updates to other roles, and the exact colleague fields exposed by roster and swap responses.

## Department roster

P47 serves one small hospital department. Every signed-in employee may view all published shifts across the department. The Head Nurse (`head_nurse`) can view and edit drafts, unfilled places and missing staff counts needed to generate and publish the roster. The Head Doctor (`head_doctor`) can view the roster and review and approve payroll. Other draft and vacancy visibility remains unresolved under Q-019. Apply visibility rules to roster lists and direct shift lookups. Employees see assigned colleagues, including on shifts with no assignees, but do not see vacancy indicators or missing staff counts.

The roster requires no team entities, memberships or team-based access checks. PHPUnit coverage must verify department-wide published visibility and prevent employees from reading draft shifts.

### Scheduling constraints

Apply the same whole-roster constraints during assisted generation, manual draft edits, swap and transfer submission and approval, emergency replacement eligibility and approval, and every link in a proposed multi-person chain. Enforce one shift per roster day; 24 hours between start times after an 8-hour shift; 24 hours of rest from the end of any 12-hour shift; no more than five consecutive working days followed by 48 hours from the last shift's end; 48 scheduled hours per calendar week, Monday through Sunday in Europe/Bucharest; and eight scheduled hours multiplied by the number of workdays in the calendar month, excluding weekends and legal holidays (D-044). Apply the consecutive-days rule across week and month boundaries. Payroll treatment of 12-hour shifts remains open under Q-014.

### Monthly publication

Display shifts in the Europe/Bucharest time zone. Determine calendar-month boundaries using local midnight in Europe/Bucharest and the applicable daylight-saving offset.
For roster ownership, a shift belongs to the month containing its roster start date (D-067); its end timestamp remains relevant to cross-month scheduling constraints. This does not settle payroll/accounting treatment (Q-014).

The Head Nurse (Shift Lead) publishes the department roster for one entire calendar month in a single action. Publication applies atomically to the month’s draft shifts. If it fails, those shifts remain drafts. Shifts in other months retain their publication state.

If any staffing places are unfilled, pause publication and return the shortages. The React client displays a Romanian confirmation dialog with one row per affected staffing requirement, showing its shift date, shift, required professional role and missing place count. Cancel keeps the roster in draft so the Head Nurse can resolve the shortages. Explicit confirmation by the Head Nurse publishes the entire month with the listed vacancies. If the shortage list changes while confirmation is open, invalidate the previous confirmation, return the latest shortage list, and require a new explicit confirmation before publication (D-014).

PHPUnit tests must cover Head Nurse authorization, visibility before and after publication, failure without partial publication, and isolation from adjacent months. For incomplete coverage, verify the shortage details, that an unconfirmed attempt preserves draft status, and that explicit confirmation permits publication. Cover cancel and confirm through the Head Nurse dialog in Playwright.

Marketplace rules are fully specified in the Shift marketplace section above (C-025). The marketplace API reuses the whole-roster validation boundary and assignment-history model; emergency replacement workflows remain governed separately by D-025, D-065 and D-079.

### Attendance and payroll

Attendance routes (all require Sanctum authentication):

- `GET /api/attendance/code` and `PUT /api/attendance/code` are Admin-only. The response is `{ "data": { "code": "827364", "rotates_at": "..." } }`. `PUT` accepts a six-digit `code`. The shared code rotates at midnight Europe/Bucharest time. Other roles receive `403`; code values are not included in employee responses or application logs. This rotating numeric-code flow is approved prototype behavior; hospital confirmation remains open under Q-013.
- `POST /api/attendance/clock-in` and `POST /api/attendance/clock-out` accept `{ "assignment_id": 123, "code": "827364" }`. Employees can record only their own published roster assignments. Requests are limited to 12 per minute per signed-in account. Clock-in is available during the scheduled shift interval, clock-out requires an existing clock-in, and duplicate/out-of-order actions return `409` or `422` without partial writes.
- `GET /api/attendance?month=YYYY-MM` returns published assignment rows ordered by scheduled start, each with employee name/role, scheduled local timestamps, nullable `attendance`, nullable reported `absence`, nullable `classified_absence` source IDs/classification/versions, `effective_assignment` identity/history, and a `status` of `scheduled`, `awaiting_clock_in`, `not_recorded`, `incomplete`, `requires_verification`, `reported_absence` or `complete`. Future and in-progress shifts are not classified as missing attendance. `not_recorded` is only a roster state after scheduled end and never creates an attendance record. Head Nurses see the department month; employees see only their own assigned rows. `GET /api/attendance/{attendance}` returns a recorded attendance row and uses the same role scope. Head Doctor, Admin and other roles are denied these reads.
- `PATCH /api/attendance/{attendance}` is Head Nurse-only and accepts optional `clocked_in_at`, `clocked_out_at`, and `verified` fields. A reason is not required. Timestamp/verification changes append previous and replacement values, actor, record version and time to correction history.
- `POST /api/attendance/absences` is Head Nurse-only and accepts `{ "assignment_id": 123 }`. It delegates to the classified-absence provider as a one-date `Ab.` record, preserves the existing response fields and adds `absence_id`, `version` and `classification`. Repeating an active report is idempotent; a conflicting active class returns `409`.

Classified absence routes (all require Sanctum authentication):

- `GET /api/absences/preview?employee_id={id}&start_date=YYYY-MM-DD&end_date=YYYY-MM-DD` is Head Nurse-only. It returns the employee, inclusive range, opaque `preview_version` and published assignments selected by roster start date. Create must echo the preview version; changed roster sources return `409`.
- `POST /api/absences` is Head Nurse-only and accepts `{employee_id,classification,start_date,end_date,preview_version}`, where classification is `CO`, `CM`, `E` or `Ab.`. It returns `201` with a stable group ID, group version, per-date IDs/versions/status, assignment snapshots/history IDs and roster versions. Overlap returns `409`; invalid fields return `422`. Creating a group does not launch a replacement search.
- `GET /api/absences?month=YYYY-MM` returns each active group once, with only that month's active day rows and linked assignment snapshots. Head Nurses see the department; employees see their own records; Head Doctor/Admin receive `403`.
- `GET /api/absences/{absence}` returns the complete retained date history, including cancelled days, for Head Nurse or the owning Employee.
- `PATCH /api/absences/{absence}` accepts `expected_version`, optional `changes:[{date,classification}]` and/or `remove_dates:[date]`. `POST /api/absences/{absence}/cancel` accepts `expected_version` and optional `dates`; omitted dates cancel every currently mutable active date. Mutations append history and increment the group version once and changed day versions once. Stale versions and overlap return `409`; cancellation never restores a former roster assignment.
- `GET /api/roster-inputs?month=YYYY-MM` keeps its existing manual-mark response and fixed mark catalogue. `GET /api/absences?month=YYYY-MM` supplies the separate date/employee/classification/source-version overlay, and roster responses include effective assignment IDs, source versions and classified-absence links. Active classified dates block conflicting roster assignment and planning-mark mutations; a manual `C` may coexist with classified `CO` and is counted once for the premium threshold.

The provider source IDs and versions are stable across reads. Provider-side submitted/approved Pontaj mutation locks and joint stale-snapshot checks remain dependent on the consumer-owned Pontaj lifecycle, which is not yet implemented; no parallel report lifecycle is created by the provider.

Each attendance row retains employee identity, source assignment ID, monthly roster ID/version, shift occurrence/place and a shift-version snapshot. Roster assignment IDs are kept as historical provenance rather than a cascading foreign key, so later roster edits cannot reassign or erase attendance. Logical employee removal preserves the employee row. Corrections increment an attendance version and append a separate immutable history row; this gives a future Pontaj implementation source versions to snapshot and detect later edits. Pontaj, aggregation, submission and approval are not implemented here.

Laravel's scheduler rotates the code daily at 00:00 Europe/Bucharest and estimates eligible missing clock-outs every minute. A dedicated scheduler process runs in local and production Compose. Clock requests also apply date rollover under a row lock so a stale code cannot keep the previous day's value active.

If clock-in exists and clock-out is still missing at scheduled shift end, the scheduled end timestamp is stored as an estimate and flagged for Head Nurse verification. If both timestamps are missing, no attendance is created. Scheduled local datetimes use Europe/Bucharest, including overnight end dates. Attendance instants and scheduled timestamp columns are stored in UTC; API timestamps are serialized in Europe/Bucharest with the applicable daylight-saving offset. This keeps elapsed-time comparisons independent of the application timezone while preserving the local shift time for clients. This estimate and correction procedure is confirmed under Q-006/D-081. Payroll calculations, export and hospital reconciliation remain separate (Q-014).

The Head Nurse (`head_nurse`) may correct attendance records (D-028). The payroll report, when implemented, includes planned hours, actual hours and their difference. Calculate shift premiums from the published roster. Do not automatically convert differences into additional payments or salary deductions; the hospital's exact discrepancy treatment remains open (Q-014).

Produce a simple printable payroll report; there is no existing hospital template to reproduce. Include planned hours, actual hours, their difference and the roster-based shift premium (D-022).

When an employee cannot work an assigned shift, they inform the Head Nurse or Head Doctor. The Head Nurse records the reported absence against the employee's assignment for attendance and payroll reporting (D-029). Recording an absence does not automatically start a replacement chain; the Head Nurse starts that separately under D-025. PHPUnit tests must verify this permission and that absence entry alone does not start a chain.

### Emergency replacements

At the scheduled shift start, close any still-open replacement chain and notify the authorized reviewer that coverage remains unresolved. This cutoff applies both to outstanding offers and to accepted offers awaiting approval. Preserve the published assignment. At or after the cutoff, reject late acceptance or approval and stop further offers, even if the timeout worker has yet to run. PHPUnit tests must cover both open states at the shift-start boundary.

When an assigned employee cannot work a published shift, the Head Nurse (`head_nurse`) starts and manages the replacement chain for that employee’s staffing place. Learning of the absence does not start the chain automatically. Before the chain starts, suggest eligible employees in ascending order of scheduled hours in the roster month. The Head Nurse may reorder candidates and sets the offer order. When a candidate accepts an active offer, pause the chain for Head Nurse review and preserve the published assignment. The Head Nurse must approve before the replacement is assigned. Recheck eligibility at approval; if eligibility has changed, block approval and automatically offer the place to the next eligible employee in the confirmed order. Employee decline or an unanswered offer advances the chain; each offer remains open for 10 minutes (Q-004). When no eligible candidates remain, close the chain as unfilled and notify the Head Nurse; the Head Nurse covers the shift. A later search starts a new chain (D-025).

### Staffing places

When the Head Nurse fills a vacant place on a published shift, validate the assignment against current scheduling constraints. On successful save, the new assignee is immediately visible on the published roster. Send an in-app notification only to the newly assigned employee. PHPUnit coverage must verify that the new assignee receives it and existing shift colleagues do not. The month stays published. A PHPUnit test must verify visibility through an employee roster request after the save, without republication.

Staffing requirements define the configured number of places for one professional role on a reusable shift definition version, except the shared `Infirmier/Îngrijitor` requirement. Its `ingrijitor` places are eligible for employees with either `infirmier` or `ingrijitor` professional role; occurrence responses include `eligible_role_codes` for this and all other requirements. A dated shift occurrence copies places from the selected version. A transfer changes one place, and a swap exchanges employees assigned to selected places. New configuration versions update affected drafts as documented above and preserve published and out-of-period occurrences. Historical care requirements and their place identities remain stored without migration.

### Submission checks

When an employee submits a named or open swap/transfer proposal, Laravel checks it against current scheduling constraints for affected employees and positions, preserving required skill coverage while ignoring unrelated roster findings. If an applicable constraint fails, explain the conflict before creating a request or notifying the other party. Valid proposals require one Head Nurse approval (D-024–D-025, D-096).

For each workflow, PHPUnit tests must verify that a conflicting submission returns the constraint failure, creates no pending request, sends no recipient notification and leaves assignments unchanged.

### Final approval checks

At final approval of a swap or transfer, recheck the proposed assignments against current scheduling constraints. If a constraint fails, block approval, tell the Head Nurse which constraint failed, and preserve the existing assignments. Apply the check and assignment changes atomically so concurrent approvals cannot introduce a conflict.

Close the request as invalid and record the reason. Notify both employees in-app. The closed request is final. If circumstances change, an employee must submit a new request.

For both workflows, PHPUnit tests must verify the terminal status, recorded reason, and in-app notification to each employee. Tests must cover a conflict introduced after recipient acceptance and verify that approval fails and all original assignments remain in place.

## Staff directory and profiles (C-022)

`GET /api/employees` and `GET /api/employees/{id}` return the same explicit profile shape, including the associated account's fixed `application_role` (`employee`, `head_nurse`, or `head_doctor`) for directory and account-management views. Every employee has exactly one associated user account; Admin accounts have no employee profile. Removed employees are excluded, and a direct lookup for one returns `404`. `contracts` are ordered newest first; contract hours are represented as decimal strings. The current effective contract has a null `effective_to`.

```json
{"data":[{"id":42,"name":"Maria Popescu","email":"maria@example.test","application_role":"employee","shift_premium_eligible":false,"professional_role":{"id":3,"code":"asistent-medical","name":"Asistent medical"},"qualifications":[{"id":1,"code":"head_nurse_substitute","name":"Înlocuitor asistentă șefă"}],"contracts":[{"id":9,"weekly_hours":"40.00","effective_from":"2026-01-01","effective_to":null}]}]}
```

`PATCH /api/employees/{id}` updates the employee's name, email, professional role and full qualification assignment set. The profile includes `shift_premium_eligible`, defaulting to `false`; only the Head Nurse can update it through `PATCH /api/employees/{id}/shift-premium` with `{"shift_premium_eligible":true|false}`. This does not rewrite existing rosters. `qualification_ids` must be present, even when the employee has no additional responsibilities. Only the two seeded qualification IDs are accepted. Name and email changes preserve the employee and associated user IDs. Email is the login identifier and must remain unique across users. A successful email change revokes all existing sessions for that account in the same transaction (D-094). An Admin professional-role change atomically derives the application role under D-089; the Head Nurse may only change ordinary professional roles and qualifications.

```json
{"name":"Maria Popescu","email":"maria@example.test","professional_role_id":3,"qualification_ids":[1]}
```

`PATCH /api/employee-qualifications` replaces the fixed qualification assignments for each employee included in `assignments`. Employees omitted from the request are unchanged. The server validates every employee and qualification first, then applies all sets in one database transaction; a failure leaves every employee unchanged.

```json
{"assignments":[{"employee_id":42,"qualification_ids":[1,2]},{"employee_id":43,"qualification_ids":[]}]}
```

The response contains the saved employee IDs and qualification IDs. The endpoint is restricted to Admin and Head Nurse under D-089.

`GET /api/professional-roles` returns the seeded role IDs, stable lowercase ASCII codes and Romanian names. `GET /api/qualifications` returns the fixed two-item list; there is no catalogue write endpoint.

Admin creates a contract period through `POST /api/employees/{id}/contracts`:

```json
{"weekly_hours":32,"effective_from":"2026-07-01"}
```

The endpoint returns `201` and the new contract object. Hours must be positive with at most two decimal places. `effective_from` must be a valid, non-overlapping date. If an open current period exists, the server closes it on the preceding day and retains its row. Validation failures return `422` with field-specific `errors`.

## Authentication endpoints

| Method and path | Access | Request | Success | Expected errors |
|---|---|---|---|---|
| GET /sanctum/csrf-cookie | Public | Empty | 204, sets CSRF cookie | — |
| POST /login | Public, CSRF required | Email and password | 204, establishes session | 419 expired CSRF token, 422 invalid input or credentials |
| GET /api/user | Authenticated | Empty | 200, current account ID, nullable associated employee ID, name, email and application role; Head Nurse receives their own associated employee ID when present | 401 unauthenticated |
| GET /api/employees | Head Nurse, Head Doctor or Admin (D-033) | Empty | 200, employee directory with IDs, names, login email, application role, professional role, fixed qualification assignments, and contract periods | 401 unauthenticated, 403 forbidden |
| GET /api/employees/{id} | Head Nurse, Head Doctor or Admin (D-033) | Empty | 200, one profile with the same fields as a directory item | 401, 403, 404 |
| PATCH /api/employees/{id}/shift-premium | Head Nurse only | `shift_premium_eligible` boolean | 200, updated employee profile; existing rosters unchanged | 401, 403, 404, 422 |
| PATCH /api/employees/{id} | Admin (name, email and all fields); Head Nurse (ordinary professional role and qualifications) | `name`, `email`, `professional_role_id`, `qualification_ids[]` | 200, updated profile; email change updates login identifier and revokes existing sessions; Admin professional-role changes atomically derive `employee`, `head_nurse` or `head_doctor` application role as specified in D-089 | 401, 403, 404, 409 if leadership coverage/successor rule would be violated, 422 for field validation/duplicate email |
| PATCH /api/employee-qualifications | Head Nurse or Admin (D-089) | `assignments: [{employee_id, qualification_ids[]}]` | 200, saved qualification assignments | 401, 403, 404, 422; all updates roll back together on failure |
| GET /api/professional-roles | Head Nurse, Head Doctor or Admin | Empty | 200, seeded professional-role IDs, codes and Romanian names | 401, 403 |
| GET /api/qualifications | Head Nurse, Head Doctor or Admin | Empty | 200, the two seeded qualification IDs, codes and Romanian names (D-056) | 401, 403 |
| POST /api/employees/{id}/contracts | Admin only (D-054), CSRF required | `weekly_hours`, `effective_from` | 201, new effective-dated contract period | 401, 403, 404, 419, 422 |
| POST /api/employees | Admin, CSRF required | `name`, unique `email`, `professional_role_id`, `qualification_ids[]`, initial `password`, `password_confirmation`; optional contract fields | 201, employee and account created atomically; application role derives from professional role under D-093 | 401, 403, 409 first Head Doctor application creation, 419, 422; duplicate email is rejected |
| POST /api/employees/{id}/password-reset | Admin, CSRF required | `password`, `password_confirmation` | 204, password reset audited and all target sessions revoked | 401, 403, 404, 409 ineligible/inactive target, 419, 422 |
| DELETE /api/employees/{id} | Admin, CSRF required | Empty | 204, logical removal; history and future assignments preserved, sessions revoked | 401, 403, 404, 409 if leadership coverage would be lost, 419 |
| POST /logout | Authenticated, CSRF required | Empty | 204, ends session | 401, 419 |

## Authentication

For a new installation, a server administrator runs a Laravel Artisan command to create the first Head Doctor (`head_doctor`) account, sets its initial password and gives it directly to the Head Doctor (D-040).

Each browser session expires after 30 minutes of inactivity. There is no fixed maximum session duration. Login starts the inactivity timer. An authenticated, same-origin API request received before expiry restarts the 30-minute timer for that session; a request at or after the 30-minute boundary receives HTTP 401. Receiving a Reverb message alone does not make an API request. The next protected request requires a new sign-in. Laravel session cookies are HttpOnly and SameSite=Lax, and are Secure in production.

The first Head Doctor account is provisioned by a server administrator through Artisan (D-040). Subsequent leadership role changes are Admin-managed through the employee profile editor: professional-role changes atomically derive `head_doctor`, `head_nurse` or `employee` as specified in D-089. Admin application role (`admin`) remains exclusively server-managed and cannot be granted or modified through the application. Admin may reset Head Nurse and Head Doctor passwords (D-034). Only a server administrator may reset an Admin account password (D-035).

For forgotten passwords on active standard employee, Head Nurse or Head Doctor accounts, Admin may perform the reset without requiring a password change at the next sign-in (D-027, D-034, D-036). Before the reset, Admin verifies the account holder in person. This is an administrative procedure outside the application; there is no automated identity verification flow. After a successful reset, invalidate every existing session for that account. Admin communicates the replacement password directly and privately to the verified account holder. Record the reset event in audit history without storing or logging plaintext passwords (D-087).

Admin may create employee accounts, set the initial password and give it directly to the employee (D-026, D-038). The employee is not required to change this initial password at first sign-in (D-039).

**Approved, not yet implemented:** Employee creation is one workflow reachable from Personal (DS-007) and Conturi (DS-014), and creates the employee record and associated account together in one database transaction (D-091, D-093). Employees without accounts are unsupported. There is no separate account-linking or standalone account creation workflow, application-role selector or email invitation. The application role is derived from the selected professional role at creation using the D-089 mapping. The first Head Doctor remains provisioned by a server administrator through Artisan (D-040); the app rejects creation of that first leadership account. The Admin supplies the initial password and communicates it directly to the employee. The UI collects email, initial password and password confirmation alongside employee information.

Admin password resets apply to `employee`, `head_nurse` and `head_doctor`, never `admin` accounts (D-027, D-034, D-035, D-085). Password management remains Admin-only through this reset workflow; self-service password change is not part of the application (D-092). Preserve the 15-character minimum, passphrase support, Argon2id hashing and no mandatory password change after creation or reset (D-036, D-039, D-051). Identity verification, session invalidation, private direct credential handoff and audit behavior are specified in D-087. Admin may edit names and emails; email updates the unique login identifier while preserving the same employee and account identities and revoking existing sessions (D-090, D-094).

Admin may remove active `employee`, `head_nurse` and `head_doctor` accounts through `DELETE /api/employees/{id}` from the shared DS-007/DS-014 removal workflow (D-088, D-089). The last active Head Nurse or Head Doctor cannot be removed or replaced until a successor has both matching professional and application roles. Admin accounts cannot be removed through the application. Removal disables access and future roster-generation eligibility, revokes sessions, preserves history, and flags future assignments for Head Nurse review. Roster assignment payloads expose `requires_review`; the flag is derived from removal state and clears when the place is reassigned. Removed employees are excluded from both management screens. Application restoration and independent activation/deactivation are out of scope. C-022 contains the API and persistence contract.

Request the CSRF cookie before signing in. Send the session cookie with subsequent calls. For state-changing requests, send the URL-decoded XSRF-TOKEN cookie value in the X-XSRF-TOKEN header. Request JSON using Accept: application/json. Send JSON bodies using Content-Type: application/json. A failed login uses the same generic message for an unknown account and an incorrect password.

## Example exchange

An Admin sends POST /api/employees with the employee name and initial password set by Admin.

```json
{"name":"Alex Morgan","email":"alex.morgan@example.test","professional_role_id":3,"qualification_ids":[],"password":"[Admin-set initial password]","password_confirmation":"[same initial password]"}
```

A successful creation returns 201 with the employee record.

```json
{"data":{"id":42,"name":"Alex Morgan","email":"alex.morgan@example.test","professional_role":{"id":3,"code":"asistent-medical","name":"Asistent medical"},"qualifications":[]}}
```

GET /api/employees returns 200 with a collection, including an empty array when there are no employees. PATCH replaces the employee's qualification assignments with the supplied list. Contract creation closes the current period on the day before the new `effective_from`, preserves historical rows, and rejects overlapping dates. Contract hours are not scheduling limits or payroll calculations (D-044, D-054, Q-014).

```json
{"data":[{"id":42,"name":"Alex Morgan"}]}
```

Sending an empty object to POST /api/employees returns 422. Each invalid field maps to an array of messages.

```json
{"message":"The name field is required.","errors":{"name":["The name field is required."]}}
```

## Maintaining the contract

Document each endpoint here when implementing it. Include authorization, request and response examples, success and error status codes, and field validation errors. Maintain handwritten TypeScript types alongside the React client. Update this document, the affected types, and Laravel PHPUnit feature tests in the same change.

Exercise each route through HTTP in PHPUnit. Assert the status code, JSON structure and field types for successful responses. Cover missing authentication, insufficient permissions and invalid fields where applicable. For empty responses, assert the status and empty body.
