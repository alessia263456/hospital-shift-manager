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
- C-008 · Hospital Shift Manager REST API without forced first-sign-in password change · provided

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
- **Status:** approved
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
