# Contracts — proiect2

<!-- graffino-agentic:begin v1 -->
> Promises across a boundary. **Provided:** this repo owns the contract; the text
> lives here only. **Consumed:** a link to the provider's entry plus the fields this
> repo relies on. **External:** what we rely on from a third-party service.
> Changing a provided contract is a PROPOSAL (AGENTS.md → The gate) and the plan
> lists the consumers' files too. Status: `approved` · `proposed` · `superseded-by`.
<!-- graffino-agentic:end -->

## Index
- C-001 · Hospital Shift Manager REST API · provided · _superseded-by C-002_
- C-002 · Hospital Shift Manager REST API and directory access · provided · _superseded-by C-003_
- C-003 · Hospital Shift Manager REST API, directory access and privileged password resets · provided · _superseded-by C-004_
- C-004 · Hospital Shift Manager REST API with Admin-account recovery authority · provided · _superseded-by C-005_
- C-005 · Hospital Shift Manager REST API with password-reset behavior · provided · _superseded-by C-006_
- C-006 · Hospital Shift Manager REST API with employee role and qualification editing · provided · _superseded-by C-007_
- C-007 · Hospital Shift Manager REST API with Admin-provided initial employee passwords · provided · _superseded-by C-008_
- C-008 · Hospital Shift Manager REST API without forced first-sign-in password change · provided · _superseded-by C-009_
- C-009 · Hospital Shift Manager API with versioned multi-role staffing · provided · _superseded-by C-010_
- C-010 · Hospital Shift Manager API with Brancardier role naming · provided · _superseded-by C-011_
- C-011 · Hospital Shift Manager API with shift configuration, closures and calendar classification · provided · _superseded-by C-013_
- C-013 · Hospital Shift Manager API with roster staffing exclusions · provided · _superseded-by C-014_
- C-014 · Hospital Shift Manager API with shared care staffing · provided
- C-015 · Monthly roster planning inputs · provided · _superseded-by C-020_
- C-016 · OR-Tools solver service boundary · provided
- C-017 · Monthly roster generation and lifecycle API · provided · _superseded-by C-018_
- C-018 · Monthly roster lifecycle details and scheduled hours · provided · _superseded-by C-019_
- C-019 · Monthly roster lifecycle details and same-date substitutions · provided · _superseded-by C-021_
- C-020 · Atomic preparation inputs and manual assignments · provided
- C-021 · Roster editing, temporary overages and published revisions · provided
- C-012 · Nager.Date v4 Romanian public-holiday source · external

## Provided

### C-001 · Hospital Shift Manager REST API
- **Status:** superseded-by C-002
- **Confirmed:** 2026-12-05
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's API documentation and testing instructions, recorded in `docs/API.md`. Implementation pending.
- **Source:** user · confidence high

### C-002 · Hospital Shift Manager REST API and directory access
- **Status:** superseded-by C-003
- **Confirmed:** 2026-12-08
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authorization:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory, including employee professional roles and qualification records (D-033). This is read access; it does not grant other employee-management permissions. Employees are denied access to the full directory and receive only colleague fields relevant to roster and marketplace workflows. Other employee-management permissions remain unresolved under Q-011.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's approval of the C-001 change proposal on 2026-12-08, based on approved decision D-033.
- **Source:** user · confidence high

### C-003 · Hospital Shift Manager REST API, directory access and privileged password resets
- **Status:** superseded-by C-004
- **Confirmed:** 2026-12-08
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authorization:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory, including employee professional roles and qualification records (D-033). Admin may reset standard employee, Head Nurse and Head Doctor passwords (D-027, D-034). Directory access is read-only and does not grant other employee-management permissions. Employees are denied access to the full directory and receive only colleague fields relevant to roster and marketplace workflows. Admin-account recovery and other employee-management permissions remain unresolved under Q-011.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's approval of the C-002 change proposal on 2026-12-08, based on approved decision D-034.
- **Source:** user · confidence high

### C-004 · Hospital Shift Manager REST API with Admin-account recovery authority
- **Status:** superseded-by C-005
- **Confirmed:** 2026-12-08
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authorization:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory, including employee professional roles and qualification records (D-033). Admin may reset standard employee, Head Nurse and Head Doctor passwords (D-027, D-034). Only a server administrator may reset an Admin account password (D-035). Directory access is read-only and does not grant other employee-management permissions. Employees are denied access to the full directory and receive only colleague fields relevant to roster and marketplace workflows. Password-reset procedures and other employee-management permissions remain unresolved under Q-011.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's approval of the C-003 change proposal on 2026-12-08, based on approved decision D-035.
- **Source:** user · confidence high

### C-005 · Hospital Shift Manager REST API with password-reset behavior
- **Status:** superseded-by C-006
- **Confirmed:** 2026-12-08
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authorization:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory, including employee professional roles and qualification records (D-033). Admin may reset standard employee, Head Nurse and Head Doctor passwords (D-027, D-034); do not require a password change at next sign-in after these resets (D-036). Only a server administrator may reset an Admin account password (D-035). Directory access is read-only and does not grant other employee-management permissions. Employees are denied access to the full directory and receive only colleague fields relevant to roster and marketplace workflows. Other password-reset procedures and employee-management permissions remain unresolved under Q-011.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's approval of the C-004 change proposal on 2026-12-08, based on approved decision D-036.
- **Source:** user · confidence high

### C-006 · Hospital Shift Manager REST API with employee role and qualification editing
- **Status:** superseded-by C-007
- **Confirmed:** 2026-12-08
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authorization:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory (D-033). Admin and Head Nurse may assign or change employee professional roles and qualification records (D-037). Admin may maintain the shared qualification list (D-031); the Head Nurse may maintain requirements for individual shifts (D-032). Admin may reset standard employee, Head Nurse and Head Doctor passwords without requiring a password change at next sign-in (D-027, D-034, D-036). Only a server administrator may reset an Admin account password (D-035). Employees are denied full-directory access and receive only colleague fields relevant to roster and marketplace workflows. Other employee-management and password-reset procedures remain unresolved under Q-011.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's approval of the C-005 change proposal on 2026-12-08, based on approved decision D-037.
- **Source:** user · confidence high

### C-007 · Hospital Shift Manager REST API with Admin-provided initial employee passwords
- **Status:** superseded-by C-008
- **Confirmed:** 2026-12-08
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory and the Laravel API.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authorization and account creation:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory (D-033). Admin and Head Nurse may assign or change employee professional roles and qualification records (D-037). Admin may maintain the shared qualification list (D-031); the Head Nurse may maintain requirements for individual shifts (D-032). Admin creates employee accounts, sets the initial password and gives it directly to the employee (D-026, D-038). The employee is not required to change this initial password at first sign-in (D-039). Admin may reset standard employee, Head Nurse and Head Doctor passwords without requiring a password change at next sign-in (D-027, D-034, D-036). Only a server administrator may reset an Admin account password (D-035). Employees are denied full-directory access and receive only colleague fields relevant to roster and marketplace workflows. Other employee-management and password-reset procedures remain unresolved under Q-011.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's approval of the C-006 change proposal on 2026-12-08, based on approved decision D-038.
- **Source:** user · confidence high

### C-008 · Hospital Shift Manager REST API without forced first-sign-in password change
- **Status:** superseded-by C-009
- **Confirmed:** 2026-12-08
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in the planned `frontend/` directory and the Laravel API.
- **Shape:** [REST API documentation](../API.md) records endpoint access, payloads, status codes and validation errors. Initial route examples are proposed.
- **Rules:** Maintain handwritten TypeScript types and verify response structures with PHPUnit. Use no OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authorization and account creation:** The `head_nurse`, `head_doctor` and `admin` application roles may view the full employee directory (D-033). Admin and Head Nurse may assign or change employee professional roles and qualification records (D-037). Admin may maintain the shared qualification list (D-031); the Head Nurse may maintain requirements for individual shifts (D-032). Admin creates employee accounts, sets the initial password and gives it directly to the employee (D-026, D-038); a new employee is not required to change it at first sign-in (D-039). Admin may reset standard employee, Head Nurse and Head Doctor passwords without requiring a password change at next sign-in (D-027, D-034, D-036). Only a server administrator may reset an Admin account password (D-035). Employees are denied full-directory access and receive only colleague fields relevant to roster and marketplace workflows. Other employee-management and password-reset procedures remain unresolved under Q-011.
- **Error status:** Scheduling conflicts at submission or final approval return HTTP 409. Invalid request fields return HTTP 422.
- **Business rules:** Enforce the [confirmed department rules](BUSINESS-RULES.md).
- **Evidence:** Project owner's approval of the C-007 change proposal on 2026-12-08, based on approved decision D-039.
- **Source:** user · confidence high

### C-009 · Hospital Shift Manager API with versioned multi-role staffing
- **Status:** superseded-by C-010
- **Confirmed:** 2026-12-09
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in `frontend/` and the Laravel API.
- **Shape:** `docs/API.md` records endpoint access, payloads, status codes and validation errors. The handwritten TypeScript types and PHPUnit response tests follow those shapes. Do not use OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authentication and fixed roles:** Preserve the approved D-002 session model and exactly four fixed application roles: `employee`, `head_nurse`, `head_doctor` and `admin` (D-024). Application roles are independent of each employee's single professional role and qualifications. Preserve the account-creation, initial-password, reset and first-Head-Doctor provisioning rules from D-026–D-040. Other permissions remain unresolved under Q-011.
- **Staffing shape:** A dated shift occurrence represents one time interval and may have multiple staffing requirements. Each requirement names one professional role, required count, required qualifications and applicable substitute qualifications. It expands into independently assignable places. D-010's shift patterns and staffing counts are initial configuration data, not hardcoded staffing logic. Reusable shift definitions are versioned; an occurrence retains the version used when created. A changed definition creates a new version for future occurrences and does not silently alter existing or published rosters. An existing draft occurrence changes only through an explicit edit.
- **Qualification and substitution behavior:** Qualification records are data, not application or professional roles. Employees receive qualifications through the employee-qualification relationship. Unless a recorded `Concediu`, `Liber`, `Eveniment` or declared-unavailability input makes the designated Head Nurse or registrar unavailable for that day shift, that designated employee occupies their respective place. Only on that recorded unavailability may a substitute with the matching `head_nurse_substitute` or `registrar_substitute` qualification fill the place; the substitute must also be available and satisfy all other approved scheduling constraints. Being unassigned does not activate substitution. If no eligible substitute exists, report a staffing shortage. Preserve the input category and its payroll/working-hour treatment. Do not add a separate absence mechanism. The porter fallback remains separate: an unfilled weekday morning porter place requires two nurse aide/care worker places. Shared qualification-list editing, employee qualification editing and per-shift qualification editing follow D-031, D-032 and D-037. Do not infer other configuration permissions under Q-011.
- **Roster and staffing authorization:** Preserve existing directory, published-roster, draft-roster, Head Nurse approval and employee-facing field-selection rules in D-013, D-024–D-025 and D-033. Only approved roles may perform their approved actions; do not introduce configurable application roles or a permission system.
- **Scheduling and change requests:** Apply the same whole-roster constraints to generation, manual edits, swaps, transfers, chains and replacement offers/approval. Every staffing place has one current holder at most. Preserve assignment history. Revalidate each proposal at submission and final approval; scheduling conflicts return HTTP 409, invalid request fields return HTTP 422. Preserve the 24-hour submission cutoff and expiry at shift start (D-041). Multi-person chains require participant consent and remain bounded to three participants per the approved project scope; unresolved post-approval warning recipients and renewed-consent behavior remain under Q-015.
- **Publication:** Preserve atomic monthly publication, shortage confirmation and confirmation invalidation when the shortage list changes (D-014). Responses report shortages per staffing place/requirement. Q-003 is answered for roster ownership by D-067; this does not settle payroll accounting.
- **Attendance and payroll:** Preserve numeric-code entry by signed-in employees (D-042–D-043), planned-versus-actual reporting and the printable report (D-021–D-022). Do not implement unresolved missed-clock-out behavior, attendance-code management, overtime or 12-hour payroll treatment beyond approved rules (Q-006, Q-013, Q-014).
- **Status and errors:** Authentication and authorization follow the existing contract; unauthenticated requests return 401, forbidden actions 403, invalid fields 422 and scheduling conflicts 409. API responses expose only colleague fields approved for the requesting workflow.
- **Evidence:** Project owner's approval of the C-008 update and multi-role/conditional-substitution clarifications on 2026-12-09; see D-048 and Q-008.
- **Source:** user · confidence high

### C-010 · Hospital Shift Manager API with Brancardier role naming
- **Status:** superseded-by C-011
- **Confirmed:** 2026-12-11
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Standalone React frontend in `frontend/` and the Laravel API.
- **Shape:** `docs/API.md` records endpoint access, payloads, status codes and validation errors. The handwritten TypeScript types and PHPUnit response tests follow those shapes. Do not use OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies.
- **Authentication and fixed roles:** Preserve the approved D-002 session model and exactly four fixed application roles: `employee`, `head_nurse`, `head_doctor` and `admin` (D-024). Application roles are independent of each employee's single professional role and qualifications. Preserve the account-creation, initial-password, reset and first-Head-Doctor provisioning rules from D-026–D-040. Other permissions remain unresolved under Q-011.
- **Staffing shape:** A dated shift occurrence represents one time interval and may have multiple staffing requirements. Each requirement names one professional role, required count, required qualifications and applicable substitute qualifications. It expands into independently assignable places. D-010's shift patterns and staffing counts are initial configuration data, not hardcoded staffing logic. Reusable shift definitions are versioned; an occurrence retains the version used when created. A changed definition creates a new version for future occurrences and does not silently alter existing or published rosters. An existing draft occurrence changes only through an explicit edit.
- **Brancardier role and fallback:** Use `Brancardier` as the professional-role name. Preserve the weekday shift 1 Brancardier place and, when it is unfilled, require two nurse aide/care worker places through a separate staffing fallback. This naming update does not change staffing counts or fallback behavior (D-010, D-048, D-055).
- **Qualification and substitution behavior:** Qualification records are data, not application or professional roles. The shared catalogue is read-only and fixed to `head_nurse_substitute` (`Înlocuitor asistentă șefă`) and `registrar_substitute` (`Înlocuitor registrator`) under D-056. Employees receive qualifications through the employee-qualification relationship; Admin and Head Nurse may maintain those employee records under D-037. The Head Nurse may maintain per-shift qualification requirements under D-032. Unless a recorded `Concediu`, `Liber`, `Eveniment` or declared-unavailability input makes the designated Head Nurse or registrar unavailable for that day shift, that designated employee occupies their respective place. Only on that recorded unavailability may a substitute with the matching qualification fill the place; the substitute must also be available and satisfy all other approved scheduling constraints. Being unassigned does not activate substitution. If no eligible substitute exists, report a staffing shortage. Preserve the input category and its payroll/working-hour treatment. Do not add a separate absence mechanism or dynamic qualification catalogue management.
- **Staff profiles:** `GET /api/employees` and `GET /api/employees/{id}` are available to `head_nurse`, `head_doctor` and `admin`; `PATCH /api/employees/{id}` is available to `head_nurse` and `admin` for professional role and fixed qualification assignments (D-033, D-037). `PATCH /api/employee-qualifications` accepts complete assignment sets for multiple employees, is restricted to `head_nurse` and `admin`, and applies all changes in one database transaction. `GET /api/professional-roles` and read-only `GET /api/qualifications` supply those choices. Responses explicitly select employee, professional-role, fixed qualification and effective-dated contract fields. `POST /api/employees/{id}/contracts` is Admin-only under D-054; it closes the current period the day before the new effective date and preserves history. Contract hours are separate from scheduling and payroll behavior (D-044, Q-014).
- **Contract hours:** The Brancardier and registrar have 40-hour weekly contracts, separate from D-044's 48-hour weekly scheduled-work limit (D-050, D-055). Contract hours do not establish another scheduling cap or payroll, overtime, 12-hour-shift, or reconciliation behavior (Q-014).
- **Roster and staffing authorization:** Preserve existing directory, published-roster, draft-roster, Head Nurse approval and employee-facing field-selection rules in D-013, D-024–D-025 and D-033. Only approved roles may perform their approved actions; do not introduce configurable application roles or a permission system.
- **Scheduling and change requests:** Apply the same whole-roster constraints to generation, manual edits, swaps, transfers, chains and replacement offers/approval. Every staffing place has one current holder at most. Preserve assignment history. Revalidate each proposal at submission and final approval; scheduling conflicts return HTTP 409, invalid request fields return HTTP 422. Preserve the 24-hour submission cutoff and expiry at shift start (D-041). Multi-person chains require participant consent and remain bounded to three participants per the approved project scope; unresolved post-approval warning recipients and renewed-consent behavior remain under Q-015.
- **Publication:** Preserve atomic monthly publication, shortage confirmation and confirmation invalidation when the shortage list changes (D-014). Responses report shortages per staffing place/requirement. Q-003 is answered for roster ownership by D-067; this does not settle payroll accounting.
- **Attendance and payroll:** Preserve numeric-code entry by signed-in employees (D-042–D-043), planned-versus-actual reporting and the printable report (D-021–D-022). Do not implement unresolved missed-clock-out behavior, attendance-code management, overtime or 12-hour payroll treatment beyond approved rules (Q-006, Q-013, Q-014).
- **Status and errors:** Authentication and authorization follow the existing contract; unauthenticated requests return 401, forbidden actions 403, invalid fields 422 and scheduling conflicts 409. API responses expose only colleague fields approved for the requesting workflow.
- **Evidence:** Project owner's approval of the C-009 update and Brancardier naming clarification on 2026-12-11; see D-055. The owner confirmed the all-or-nothing bulk employee-qualification endpoint on 2026-12-11.
- **Source:** user · confidence high

### C-011 · Hospital Shift Manager API with shift configuration, closures and calendar classification
- **Status:** superseded-by C-013
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** React frontend in `frontend/` and the Laravel API.
- **Shape:** `docs/API.md` records endpoint access, payloads, response fields, status codes and validation errors. Maintain handwritten TypeScript types and verify response structures with PHPUnit. Do not use OpenAPI generators, Swagger UI, generated API clients or additional contract tooling dependencies. Preserve C-010's unrelated approved API behavior unless this contract explicitly changes it.
- **Authentication and authorization:** Only the `head_nurse` application role may read and update shift configuration, manage closure periods, and create or edit draft occurrences. Preserve exactly the four fixed application roles and their unrelated permissions under D-024 and Q-011.
- **Shift definitions:** Keep the five weekday/weekend-holiday patterns, categories and times fixed. D-010 supplies initial counts, not hardcoded staffing logic. The Head Nurse may set nonnegative integer counts for existing professional roles and maintain per-shift qualification requirements using the fixed catalogue. Head Nurse and Registrar counts are limited to zero or one; zero creates no staffing place. Unknown roles or qualifications and invalid values return `422`.
- **Versioning and occurrences:** A configuration save creates versions effective on the first day of the next month. Repeated saves for that effective month select the latest version. In one transaction, update affected draft occurrences, preserving matching place identities where possible. Published occurrences and occurrences outside the affected configuration period retain their version and staffing requirements. Prevent duplicate dated occurrences. Interpret overnight end dates in Europe/Bucharest.
- **Occurrence endpoints:** `GET /api/shift-definitions` and `PUT /api/shift-definitions` read and atomically save all five definitions. `GET /api/shifts?month=YYYY-MM` returns occurrences, pinned versions, staffing requirements, numbered places and calendar metadata. `POST /api/shifts` is for manual normal shift creation and is allowed during closure periods; the server validates the selected fixed shift against the underlying weekday/weekend/public-holiday pattern. `PATCH /api/shifts/{id}` may change only the date and fixed shift code; the server selects requirements from saved configuration and rejects custom role/count/qualification/version/place data. Published occurrences cannot be edited.
- **Substitution:** Preserve the approved Head Nurse and Registrar substitution conditions. Recorded unavailability, not an unassigned place, permits substitution; the substitute needs the corresponding existing qualification; missing eligible cover is a staffing shortage. Zero configured count means no designated place to substitute.
- **Brancardier fallback:** For any configured Brancardier place whose assigned employee has recorded `Concediu`, remove that affected place and replace it with exactly one additional Infirmier/Îngrijitor place while preserving the original configured Infirmier/Îngrijitor count. Do not retain the affected Brancardier place. A merely unassigned place reports a shortage and does not trigger fallback; zero Brancardier places do not trigger fallback. Do not add a generic two-Infirmier minimum, maximum Brancardier count, new role, qualification, assignment type or assignment workflow.
- **Closure periods:** `GET /api/hospital-closure-periods?year=YYYY`, `POST /api/hospital-closure-periods`, `PATCH /api/hospital-closure-periods/{id}`, and `DELETE /api/hospital-closure-periods/{id}` manage inclusive start/end dates. Multiple non-overlapping periods per year are allowed. Reject invalid or overlapping date ranges. If create/edit intersects existing occurrences, return warning details to the Head Nurse; do not automatically delete, change, or reclassify those occurrences or their staffing requirements.
- **Calendar and generation eligibility:** Use Europe/Bucharest and classification priority closure → public holiday → weekend → weekday. Closure is calendar metadata, not a shift pattern. Calendar data includes underlying day class, closure details, public-holiday information and automatic-generation eligibility. Future automatic generation must skip closure dates. Manual normal shifts remain permitted during closure and use the underlying calendar pattern and existing working-hours rules. Cleaning and administrative work are normal shifts; add no special role, shift or assignment type.
- **Public holidays:** C-012 provides Nager.Date v4. The backend filters Romanian national public holidays, stores data locally by year, avoids per-shift external requests, preserves last successful data on temporary provider failure, and never silently treats unknown/unavailable holiday data as an ordinary weekday. If a Romanian translation is unavailable, the original provider name is the display fallback and holiday classification remains valid. Mock external HTTP requests in tests.
- **Errors and integrity:** Unauthenticated requests return `401`, unauthorized requests `403`, invalid fields/ranges/overlaps `422`, missing resources `404`, duplicate dated occurrences and edits to published occurrences `409`. Validate server-side and enforce non-overlap/uniqueness in PostgreSQL. Atomic configuration saves and closure edits never modify published occurrences.
- **Evidence:** Project owner's explicit approval of the Slice 3 plans and rules on 2026-12-13.
- **Source:** user · confidence high

### C-013 · Hospital Shift Manager API with roster staffing exclusions
- **Status:** superseded-by C-014
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** React frontend in `frontend/` and the Laravel API.
- **Shape:** Preserve C-011 and `docs/API.md` except for the following approved restrictions.
- **Staffing:** Reject positive `medic-sef` staffing counts; zero-count placeholders in historical versions may remain. New configuration versions use empty per-shift `qualification_codes`. Reject nonempty per-shift substitute qualifications. Employee qualification records and recorded unavailability determine substitute eligibility under D-059. Preserve existing published occurrences and historical versions.
- **Evidence:** Project owner's explicit amendment approval on 2026-12-13.
- **Source:** user · confidence high

### C-014 · Hospital Shift Manager API with shared care staffing
- **Status:** approved
- **Confirmed:** 2026-12-17
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** React staffing configuration and roster in `frontend/`; Laravel shift definitions, occurrences and future assignment eligibility.
- **Shape:** Preserve C-013 except for the shared care requirement. `GET /api/shift-definitions` returns one `ingrijitor` requirement labelled `Infirmier/Îngrijitor`; its `required_count` sums any existing `infirmier` and `ingrijitor` counts. `PUT /api/shift-definitions` accepts one canonical `ingrijitor` count for new versions. An optional legacy `infirmier` requirement must have count zero and is omitted from the new version. Returned requirements and occurrence staffing requirements include `eligible_role_codes`; this is `['infirmier', 'ingrijitor']` for either historical care requirement and `[role_code]` otherwise. Existing occurrence versions and places remain unchanged. The two employee professional roles remain separately listed in the directory. Normalized occurrence snapshots consumed by scheduling include each versioned requirement's `requirement_id` and configured `required_count`, plus stable IDs for its configured places. A replaced Brancardier place remains as source evidence with `replaced_by_place_id`; its separately supplied active shared-care fallback has a stable `place_id`, `fallback_kind: brancardier_concediu`, `fallback_source_requirement_id` and `fallback_source_place_id`. The validator checks this representation but does not create places.
- **Evidence:** Project owner's explicit approval of the shared-count proposal on 2026-12-13 and the normalized fallback-place representation amendment on 2026-12-15.
- **Source:** user · confidence high

### C-015 · Monthly roster planning inputs
- **Status:** superseded-by C-020
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication.
- **Consumers:** Head Nurse roster workspace in `frontend/`; Laravel employee roster-input storage and future Slice 5 validator/generator.
- **Shape:** Preserve C-014 and all unrelated API behavior. Document endpoints in `docs/API.md`; maintain handwritten TypeScript types and verify success/error response structures with PHPUnit. Do not add generated API tooling.
- **Authorization:** Only `head_nurse` may read or replace monthly planning inputs. `employee`, `head_doctor` and `admin` receive `403`; unauthenticated callers receive `401`. The Head Doctor's published-roster access does not expose planning inputs.
- **Month read:** `GET /api/roster-inputs?month=YYYY-MM` returns `{"data":[{"employee_id":42,"date":"2027-01-12","mark":"C"}]}`. Empty months return an empty `data` array. The month is required and must be a valid `YYYY-MM`.
- **Atomic month replacement:** `PUT /api/roster-inputs?month=YYYY-MM` accepts `{"entries":[{"employee_id":42,"date":"2027-01-12","mark":"C"}]}` and returns the saved entries in the same `data` shape. It replaces the full saved set for that month atomically; omitted entries are erased and an empty entries array clears only that month. Validate all entries before changing data. A failure leaves prior data unchanged.
- **Entry integrity:** An entry date must be a valid ISO date inside the selected month; employee IDs must exist; mark must be exactly one of `C`, `L`, `E`, `PD`, `PA`, or `PN`. At most one entry per employee/date is allowed. Malformed requests with multiple entries for one employee/date return `422`, and PostgreSQL enforces uniqueness on `(employee_id, date)`. Saving one month never changes another month.
- **Planning semantics:** Marks follow D-061–D-063. `C`, `L`, and `E` are hard restrictions for automatic generation; manual assignment correction may replace one only after explicit availability confirmation, atomically removes the contradictory mark and creates automatic audit history. `PD`, `PA`, and `PN` remain soft preferences. Empty cells mean no date-specific restriction or preference. The API does not provide leave requests, approval actions, payroll calculations, or generator behavior.
- **UI load safety:** The frontend must disable month saving until all required data for the currently selected month has loaded successfully and passed response validation. Failed, incomplete, or stale month loads must not permit an empty replacement request that could delete saved entries. Preserve the existing single-mark replace, erase and one-step undo interactions.
- **Errors:** Invalid month, entry, mark, unknown employee, or duplicate employee/date entries return `422` with field/request errors. Keep error messages Romanian in staff-facing responses.
- **Evidence:** Project owner's explicit approval of the Slice 4 plan and C-015 on 2026-12-14.
- **Source:** project-owner-approved prototype direction; not a hospital-confirmed policy · confidence high

### C-016 · OR-Tools solver service boundary
- **Status:** approved
- **Confirmed:** 2026-12-18
- **Interface:** Version 2 private backend-to-solver request/response over the Compose private network. The solver has no public port and accepts calls only from Laravel.
- **Consumers:** Laravel solver client and independent whole-roster validator; private OR-Tools service; Compose, CI and production deployment.
- **Request:** Stable, versioned data includes target roster month, timezone, occurrences, staffing requirements and stable places; employee roles, qualifications and planning marks; approved rule configuration; relevant boundary assignments; preserved locks carrying prior manual exception codes and weekly exception baseline hours; deterministic run configuration and input fingerprint. Replaced and fallback places retain their normalized representation. Identifiers and collections are canonically ordered. Do not send credentials or unrelated personal data.
- **Response:** Versioned assignments and unfilled places with stable rule/finding codes and Romanian vacancy explanations, solver status, proof/optimality status, input fingerprint, pinned solver identity and elapsed time. Status distinguishes proven maximum (`OPTIMAL`) from a valid best result without proof (`FEASIBLE`/time-limited); no response may claim proven maximum without solver proof. An unavailable prior-month context is disclosed and is not represented as fully checked.
- **Rules:** Solver generation remains strict across all approved scheduling rules and maximizes filled places subject to those rules; it never relaxes them. Historical-only violations are not constraints on a subsequent month, while relevant boundary assignments continue to constrain target assignments. Existing manual corrections and their acknowledged permitted exceptions may be preserved during regeneration without adding violations or extending an exception. Preferences only break ties among otherwise equally eligible/equally ranked candidates and carry no numeric weights or guarantees. Laravel independently validates strict generated assignments and persists nothing that fails validation. Identical canonical input and pinned deterministic configuration must produce stable output. The 10-second p95 is a target; correctness takes priority.
- **Versioning and failures:** Contract changes are explicit and versioned. Malformed input, incompatible contract version, solver failure or timeout cannot result in invalid persistence. Logs exclude credentials and unnecessary personal data.
- **Evidence:** Project owner's approval of D-066 and the Slice 5 master plan, including the normalized fallback-place representation amendment, on 2026-12-15.
- **Source:** project-owner-approved architecture · confidence high

### C-017 · Monthly roster generation and lifecycle API
- **Status:** superseded-by C-018
- **Interface:** Laravel REST API under `/api`, using existing same-origin Sanctum session authentication; handwritten TypeScript types and PHPUnit response contract tests remain required.
- **Consumers:** Head Nurse DS-008 workspace, Laravel generation/validator/lifecycle services, persisted monthly roster and downstream month invalidation.
- **Authorization:** Only `head_nurse` may read planning inputs, generate/regenerate, manually correct assignments, clear generated assignments from an eligible draft, publish, or resolve the specified published-next-month conflict. Preserve existing role access for other roster endpoints.
- **Generation result:** Stable month request/response exposes assignments, vacancies and concise Romanian explanations, shared validator findings including permitted manual warnings, provenance, and whether boundary context was complete. Technical solver details are not part of the staff-facing interface.
- **Mutation and lifecycle:** The roster month is determined by the shift roster start date. Persist the stable staffing-place identities required by validation. All mutations honor the cutoff; locked historical rosters are read-only. Manual corrections change assignment-to-place relationships only, may use only the permitted D-044 exceptions, and never permit structural, role, qualification, designated-employee, overlap or minimum-rest violations. `C`, `L`, or `E` replacement requires explicit availability confirmation and atomically removes the mark. No written reason is accepted or required; record actor, transition, timestamp, mark replacement and acknowledged exceptions automatically. Regeneration preserves started, imported and manual assignments and their acknowledged permitted exceptions without adding violations or extending an exception. Historical-only violations never block later month generation, while relevant cross-month constraints remain enforced. The clear-generated and published-downstream conflict behavior remains unchanged.
- **Publication:** Responses include permitted manual warnings with affected employee, date and violation, plus a warning fingerprint. The existing publication confirmation workflow displays these warnings in Romanian and requires an explicit confirmation of the current warning and vacancy fingerprints. A changed warning or vacancy set invalidates its previous confirmation. Record acknowledged exceptions in audit history.
- **Correction request:** `PATCH /api/rosters/{month}/assignments/{place_id}` accepts `employee_id` and optionally `confirm_availability`. No written reason field is accepted. A hard planning mark on the selected employee/date requires `confirm_availability: true`; successful correction removes that mark in the same transaction. Hard blockers return `422`; permitted warning findings are persisted for publication confirmation.
- **Concurrency and errors:** Generation rechecks the input/version fingerprint before commit and serializes conflicting updates. Validation or stale-state conflicts return `409`; malformed requests return `422`; unauthenticated/forbidden requests return `401`/`403`. Staff-facing messages are Romanian.
- **Roster seed:** A dedicated backend seed command imports the December 2026 source in `ROSTER.md` using an explicit complete mapping of source labels to existing employee IDs with matching professional roles. It never creates users or employees. It imports the original shift assignments and `C`, `L`, and `E` planning inputs, records each imported assignment source label plus source-document and mapping fingerprints, and reports validator findings without silently changing the source data. Repeated execution is safe: it creates no duplicates and does not overwrite subsequent manual corrections. Seed and clear operations on one month do not mutate another month.
- **Clear action:** `POST /api/rosters/{month}/clear-generated` is Head Nurse-only and accepts no assignment payload. It clears eligible generated assignment holders for the selected unpublished, editable draft while retaining the protected assignments and inputs above, returns the updated roster, vacancies and findings, increments the roster version, and appends audit records for each holder it clears. A stale/non-draft/published roster or a request at/after cutoff returns `409`; auth errors remain `401`/`403`.
- **Evidence:** Project owner's approval of the lifecycle and Slice 5 plan, including the normalized fallback-place representation amendment, on 2026-12-15; seed and clear amendments approved 2026-12-17.
- **Source:** project-owner-approved prototype contract · confidence high

### C-018 · Monthly roster lifecycle details and scheduled hours
- **Status:** superseded-by C-019
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication; handwritten TypeScript types and PHPUnit response contract tests remain required.
- **Consumers:** Head Nurse DS-008 workspace, Laravel generation/validator/lifecycle services, persisted monthly roster and downstream month invalidation.
- **Shape:** Preserve C-017 in full except for the response additions below.
- **Vacancies:** Every uncovered place returned by `GET /api/rosters?month=YYYY-MM` and lifecycle mutations includes its stable `place_id`, `finding_code` and Romanian `explanation`, plus the associated occurrence ID, local date, shift code and required professional role code. Include the role's Romanian display name and shift time range when available from that occurrence. These fields identify each actual vacancy in the selected month; aggregate vacancy counts may remain summary metadata but do not replace the per-place details.
- **Scheduled hours:** Each roster response includes `monthly_scheduled_hours`, keyed by employee ID, for the selected roster month. Compute it from assignments using exactly the configured scheduled-hour allocation used by the shared validator, including incoming and outgoing shift portions at local month boundaries in `Europe/Bucharest`; daylight-saving changes do not alter configured shift duration (D-069). Recompute after generation, manual correction and clearing. Empty months return an empty collection. Do not infer missing boundary assignments or change `context_complete` behavior.
- **Eligibility:** Apply D-072 consistently to occurrence construction, PHP validation, OR-Tools generation, manual correction and vacancy calculation. A Head Nurse covering a regular assistant place covers that place without creating an additional vacancy. Preserve C-017 substitution activation, qualification, availability, manual-exception, authorization, cutoff, audit and lifecycle behavior.
- **Evidence:** Project owner's approval of the C-017 → C-018 amendment on 2026-12-18.
- **Source:** project-owner-approved prototype contract · confidence high

### C-019 · Monthly roster lifecycle details and same-date substitutions
- **Status:** superseded-by C-021
- **Date:** 2026-12-19
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication; handwritten TypeScript types and PHPUnit response contract tests remain required.
- **Consumers:** Head Nurse DS-008 workspace, Laravel generation/validator/lifecycle services, persisted monthly roster and downstream month invalidation.
- **Shape:** Preserve C-018 in full except for the substitution activation clarification below.
- **Substitution activation:** For pre-generation substitution and whole-roster validation, the designated Head Nurse or Registrar is unavailable for a target occurrence when either C/L/E is recorded for the roster date or that employee is assigned to a different shift-pattern occurrence on the same roster date. A same-date assignment only activates substitution for a different occurrence/shift; merely being unassigned does not. The substitute must hold the matching fixed qualification, be available, and satisfy all other approved scheduling constraints. Apply this across selected months and preserve post-publication emergency replacement behavior under D-065/D-073.
- **Vacancies:** Every uncovered place returned by `GET /api/rosters?month=YYYY-MM` and lifecycle mutations includes its stable `place_id`, `finding_code` and Romanian `explanation`, plus the associated occurrence ID, local date, shift code and required professional role code. Include the role's Romanian display name and shift time range when available from that occurrence. These fields identify each actual vacancy in the selected month; aggregate vacancy counts may remain summary metadata but do not replace the per-place details.
- **Scheduled hours:** Each roster response includes `monthly_scheduled_hours`, keyed by employee ID, for the selected roster month. Compute it from assignments using exactly the configured scheduled-hour allocation used by the shared validator, including incoming and outgoing shift portions at local month boundaries in `Europe/Bucharest`; daylight-saving changes do not alter configured shift duration (D-069). Recompute after generation, manual correction and clearing. Empty months return an empty collection. Do not infer missing boundary assignments or change `context_complete` behavior.
- **Eligibility:** Apply D-072 consistently to occurrence construction, PHP validation, OR-Tools generation, manual correction and vacancy calculation. A Head Nurse covering a regular assistant place covers that place without creating an additional vacancy. Preserve C-017 authorization, manual-exception, cutoff, audit and lifecycle behavior.
- **Evidence:** Project owner's same-date substitution clarification and Dec 11 Head Nurse coverage confirmation on 2026-12-19.
- **Source:** project-owner-approved prototype contract · confidence high

### C-020 · Atomic preparation inputs and manual assignments
- **Status:** approved
- **Date:** 2026-12-19
- **Confirmed:** 2026-12-19
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication; maintain handwritten TypeScript types and PHPUnit response contract tests.
- **Consumers:** Head Nurse DS-008 workspace, Laravel planning-input and roster lifecycle services, monthly roster/preparation persistence, and generation.
- **Shape:** Preserve C-014 and all unrelated API behavior. This contract succeeds C-015. Only `head_nurse` may read or change planning inputs and preparation assignments.
- **Preparation save:** `PUT /api/rosters/{month}/preparation` atomically saves the complete staged set of monthly marks and manual assignments, including any manual overage assignments. Validate the complete candidate state before replacing saved preparation data. A failure leaves prior inputs and assignments unchanged. The Head Nurse's **Salvează marcajele** action uses this endpoint. Generation first invokes the same save semantics when preparation changes are pending; it does not call the solver if save fails.
- **Mark integrity and semantics:** Keep one mark per employee/date from C/L/E/PD/PA/PN under D-061/D-062. C/L/E remain hard restrictions for automatic generation. Applying C/L/E to a future assignment removes that assignment and saves the mark atomically without a confirmation dialog; the operation supports undo. Do not remove a shift that has started or ended. Assigning an employee who has C/L/E still requires the existing explicit availability confirmation and atomically removes the contradictory mark. PD/PA/PN remain soft preferences and are retained for regeneration after their tools are hidden.
- **Manual assignment shape:** Manual assignments identify an employee and dated shift occurrence, use configured staffing places when an eligible place is available, and may be represented as temporary manual overages when all applicable places are occupied. Overage rows are not configured staffing places. They count toward hours and manual validation and retain stable audit identity; do not expose the internal overage distinction in the user-facing interface.
- **Saving after generation:** Successful availability-mark and assignment changes save automatically and return refreshed hours and validation. Successful edits in a published revision also save automatically to the revision only; live published data remains unchanged until republication.
- **Load safety and failures:** Preserve C-015's full-month load safety, uniqueness validation, Romanian field errors, 401/403 authorization behavior, cutoff enforcement and all-or-nothing persistence. Keep external configuration changes subject to revalidation, without requiring regeneration if the current roster remains valid.
- **Evidence:** Project owner's explicit approval of the integrated preparation save, assignment-mark behavior, and post-generation saving on 2026-12-19.
- **Source:** user · confidence high

### C-021 · Roster editing, temporary overages and published revisions
- **Status:** approved
- **Date:** 2026-12-19
- **Interface:** Laravel REST API under `/api`, using same-origin Sanctum session authentication; handwritten TypeScript types and PHPUnit response contract tests remain required.
- **Consumers:** Head Nurse DS-008 workspace, employee/Head Doctor published-roster reads, Laravel generation/validator/lifecycle/revision services, and monthly roster persistence.
- **Shape:** Preserve C-019 in full except for the approved lifecycle and editing amendments in this contract. Only `head_nurse` may mutate drafts, clear generated assignments, create/edit/discard a published revision, or publish/re-publish. Existing read authorization remains unchanged.
- **Assignment representation:** Keep configured staffing places unchanged. An eligible Head Nurse substitute fills the designated Head Nurse place, so three regular nurses and one eligible substitute satisfy weekday S1 nursing coverage. Apply D-072 and D-073 eligibility consistently in generation, editing and validation. Store an additional manual overage assignment against its shift occurrence with a stable identity separate from configured places. It counts toward scheduled hours and employee-level hard constraints, but does not cover a configured place unless it is reconciled into an eligible vacant place. When a matching place becomes vacant, reconcile an eligible overage assignment automatically, preserving manual provenance and audit history. Do not return simultaneous vacancy and overage findings when reconciliation satisfies the target.
- **Manual draft editing:** Configured counts are targets during manual draft and revision editing. Permit temporary overages without automatic displacement, delete-first operations, or additional confirmation. Responses expose current staffing counts and overage findings. A valid manual edit persists atomically, refreshes hours/findings, and does not stale the roster. Hard employee eligibility, rest, overlap, night and scheduled-hour rules remain enforced during edits and automatic generation. Individual valid edits save automatically without a confirmation popup, support undo, and report failures inline. A contradictory availability mark still requires an inline explicit override. Publication and republication display scheduling warnings and staffing discrepancies, including unresolved overages, and require explicit acknowledgement of the current warning and vacancy fingerprints under D-014. Scheduling limit findings, staffing discrepancies and incomplete boundary context are acknowledgeable for publication; structural, assignment eligibility, overlap, authorization and lifecycle protections remain enforced.
- **Generation and reset:** Automatic generation remains strict about configured capacity and all approved constraints. Reconciliation promotes eligible protected manual overages into places before solving. Regeneration may reconsider eligible generated assignments but never discards manual, imported or otherwise protected assignments. Block generation only if protected assignments alone exceed their eligible configured capacity. Reset clears eligible generated assignments and active generation-result warnings while preserving preparation inputs and assignments protected under D-071. Ordinary edits do not require regeneration; external configuration changes require revalidation and require regeneration only if the resulting roster is invalid or its assignment structure cannot be reconciled.
- **Undo and audit:** Persist one grouped action record for each successful manual operation, including assignment and mark changes. `POST /api/rosters/{month}/undo` reverses the latest applicable manual action only when the inverse still validates; failed undo leaves state unchanged. Record assignment source transitions, actor, time, mark changes, overage reconciliation and revision actions in append-only audit history.
- **Published revision:** `POST /api/rosters/{month}/revisions` opens one separate revision for a published roster containing an unstarted shift under D-077 and before cutoff. A revision has a base published version, its own assignments/inputs, findings and action history. Head Nurse revision reads may include revision data; employee and ordinary published reads continue to return only the live published roster. Hide the instruments panel in the published view, reveal it upon entering revision mode, and hide it after republication or discard. Revision edits save automatically. `DELETE /api/rosters/{month}/revisions/{id}` discards the revision without changing published data. Do not expose generation or reset within a revision.
- **Shift editability:** Manual removal or change is permitted for future, not-yet-started shifts irrespective of assignment source. Compare the shift start instant in `Europe/Bucharest` with current time; upcoming shifts later today remain editable. Started and completed shifts are protected. Recheck all changed shifts at each mutation and again at republication.
- **Republication:** `POST /api/rosters/{month}/revisions/{id}/republish` validates current revision, blocking structural and assignment constraints, cutoff, base published version, latest warning/vacancy fingerprints, and shift editability. Require explicit confirmation of current warning and vacancy fingerprints for publication and republication, with acknowledged scheduling warnings recorded in audit history. Recompute the findings and fingerprints from the same current validation. Missing following-month data is an acknowledgeable context warning and does not block publication or require regeneration. Preserve previous-month boundary checks and validate relevant conflicts from available following-month assignments. Preserve adjacent-month preview and atomic resolution under D-067/D-077. Individual manual corrections use direct saving without a confirmation popup; a failed boundary validation is reported inline. An adjacent-month resolution, when invoked, applies both months in one transaction. Any validation, time, version, or conflict failure leaves the live published roster unchanged and retains the revision. Employees see the previous published roster until success. Notify affected employees only through notification infrastructure already supported; do not add a notification subsystem.
- **Concurrency and errors:** Serialize changes by roster/revision version and revalidate under transaction locks. Return specific Romanian validation errors. Validation/cutoff/version conflicts return 409; malformed fields return 422; unauthenticated/forbidden requests return 401/403.
- **Evidence:** Project owner's explicit approval of D-074–D-077 and the C-020/C-021 successor contracts on 2026-12-19, and the approved [assisted roster workflow fixes](../plans/assisted-roster-workflow-fixes.md) on 2026-12-20.
- **Source:** user · confidence high

## External

### C-012 · Nager.Date v4 Romanian public-holiday source
- **Status:** approved
- **Confirmed:** 2026-12-13
- **Interface:** External HTTPS GET request to the documented Nager.Date v4 endpoint.
- **Provider:** Nager.Date Community REST API v4.
- **Endpoint:** `GET https://nagerholidays.com/api/v4/Holidays/RO/{year}`.
- **Consumer:** Laravel backend calendar-classification and holiday-cache services.
- **Fields used:** `date`, `name`, `countryCode`, `nationalHoliday`, and `holidayTypes`.
- **Filter:** Import only records with `countryCode = RO`, `nationalHoliday = true`, and `Public` included in `holidayTypes`. Ignore regional, bank-only, school-only, authorities-only, optional, and observance-only entries.
- **Storage and calls:** Store validated holiday data locally by year. Do not make a provider request for every shift. Replace a year atomically only after validating the complete response. On temporary provider failure, preserve and use the last successful stored year. If no valid year exists, return an explicit unavailable result and do not classify an unknown date as an ordinary weekday.
- **Display names:** The documented v4 field `name` is English. Use a mapped Romanian label when available; otherwise preserve classification and use the original provider name as display fallback. Missing Romanian translation does not invalidate an otherwise valid import.
- **Testing:** Mock external HTTP requests in automated tests. Verify national filtering and Romanian statutory and Orthodox movable holiday dates.
- **Evidence:** Project owner's explicit selection and confirmation of this source behavior on 2026-12-13; see [Nager.Date v4 REST API documentation](https://github.com/nager/Nager.Date/blob/main/doc/examples/rest-api.md).
- **Source:** user · confidence high
