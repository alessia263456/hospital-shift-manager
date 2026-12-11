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
- C-010 · Hospital Shift Manager API with Brancardier role naming · provided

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
- **Publication:** Preserve atomic monthly publication, shortage confirmation and confirmation invalidation when the shortage list changes (D-014). Responses report shortages per staffing place/requirement. Q-003 remains open for which roster month owns a shift spanning two months.
- **Attendance and payroll:** Preserve numeric-code entry by signed-in employees (D-042–D-043), planned-versus-actual reporting and the printable report (D-021–D-022). Do not implement unresolved missed-clock-out behavior, attendance-code management, overtime or 12-hour payroll treatment beyond approved rules (Q-006, Q-013, Q-014).
- **Status and errors:** Authentication and authorization follow the existing contract; unauthenticated requests return 401, forbidden actions 403, invalid fields 422 and scheduling conflicts 409. API responses expose only colleague fields approved for the requesting workflow.
- **Evidence:** Project owner's approval of the C-008 update and multi-role/conditional-substitution clarifications on 2026-12-09; see D-048 and Q-008.
- **Source:** user · confidence high

### C-010 · Hospital Shift Manager API with Brancardier role naming
- **Status:** approved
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
- **Publication:** Preserve atomic monthly publication, shortage confirmation and confirmation invalidation when the shortage list changes (D-014). Responses report shortages per staffing place/requirement. Q-003 remains open for which roster month owns a shift spanning two months.
- **Attendance and payroll:** Preserve numeric-code entry by signed-in employees (D-042–D-043), planned-versus-actual reporting and the printable report (D-021–D-022). Do not implement unresolved missed-clock-out behavior, attendance-code management, overtime or 12-hour payroll treatment beyond approved rules (Q-006, Q-013, Q-014).
- **Status and errors:** Authentication and authorization follow the existing contract; unauthenticated requests return 401, forbidden actions 403, invalid fields 422 and scheduling conflicts 409. API responses expose only colleague fields approved for the requesting workflow.
- **Evidence:** Project owner's approval of the C-009 update and Brancardier naming clarification on 2026-12-11; see D-055. The owner confirmed the all-or-nothing bulk employee-qualification endpoint on 2026-12-11.
- **Source:** user · confidence high
