# Hospital Shift Manager REST API

The standalone React client will call Laravel on the same HTTPS origin. Application endpoints use the `/api` prefix. The repository currently contains no route implementations. The endpoints and payloads below are proposals for the first implementation.

## Operational health

`GET /health` is a public operational check outside the `/api` application namespace. It returns `200` with `{"status":"ok"}` when PostgreSQL accepts a query, and `503` with `{"status":"unavailable"}` when it does not. The response never includes database error details.

## Employee access

Keep the four fixed application roles Employee, Shift Lead, Manager and Admin. The Head Nurse is Shift Lead and may generate, edit and publish the roster, approve shift changes and export payroll. The Head Doctor is Manager and may view the roster, review and approve payroll, and approve shift changes. Either role may approve a shift change; one approval is sufficient. Admin may create employee accounts; other Admin permissions and unlisted responsibilities remain unresolved under Q-011. Do not add role inheritance or configurable permissions (D-024–D-026).

Each employee has exactly one professional role, which the roster displays. Track qualifications separately. P47 does not track expiry dates. The application role authorized to maintain employee qualifications and shift requirements remains unresolved under Q-011; do not infer it from Manager. Employee qualifications and shift requirements reference entries from a shared department list. Scheduling checks those references. An employee must hold every qualification listed for a shift. Every shift must specify exactly one required professional role, and the assigned employee's role must match it, even when the qualification list is empty. P47 access permissions are assigned independently from professional roles.

Only a server administrator may grant the Manager application role to the Head Doctor through Laravel Artisan. The Admin application role may create standard employee accounts (D-026).

Access to the complete employee directory and employee-management endpoints remains unresolved under Q-011. Do not infer it from the Shift Lead or Manager role. Employee-facing roster and marketplace responses expose only colleague names, professional roles and relevant scheduling information.

Through the team roster and shift swap workflows, employees may see colleagues’ names, professional roles and scheduling information relevant to the workflow. These responses must explicitly select the permitted fields and exclude confidential employment records.

PHPUnit feature tests must cover authorized management access, denial of direct employee access, and the exact colleague fields exposed by roster and swap responses.

## Department roster

P47 serves one small hospital department. Every signed-in employee may view all published shifts across the department. The Head Nurse (Shift Lead) can view and edit drafts, unfilled places and missing staff counts needed to generate and publish the roster. The Head Doctor (Manager) can view the roster. Other draft and vacancy visibility remains unresolved under Q-011. Apply visibility rules to roster lists and direct shift lookups. Employees see assigned colleagues, including on shifts with no assignees, but do not see vacancy indicators or missing staff counts.

The roster requires no team entities, memberships or team-based access checks. PHPUnit coverage must verify department-wide published visibility and prevent employees from reading draft shifts.

### Scheduling constraints

Apply the same whole-roster constraints during assisted generation, manual draft edits, swap and transfer submission and approval, emergency replacement eligibility and approval, and every link in a proposed multi-person chain. Enforce one shift per roster day; 24 hours between start times after an 8-hour shift; 24 hours of rest from the end of any 12-hour shift; and no more than five consecutive working days followed by 48 hours from the last shift's end. The five-day rule applies across calendar-week and month boundaries. Do not assume a 40-hour weekly cap or a five-shift calendar-week limit; no explicit weekly-hour maximum is confirmed (D-020, Q-008).

### Monthly publication

Display shifts in the Europe/Bucharest time zone. Determine calendar-month boundaries using local midnight in Europe/Bucharest and the applicable daylight-saving offset.
Which month publishes a shift that spans two months awaits hospital confirmation (Q-003).

The Head Nurse (Shift Lead) publishes the department roster for one entire calendar month in a single action. Publication applies atomically to the month’s draft shifts. If it fails, those shifts remain drafts. Shifts in other months retain their publication state.

If any staffing places are unfilled, pause publication and return the shortages. The React client displays a Romanian confirmation dialog with one row per affected shift, showing its department-local date, shift, required professional role and missing staff count. Cancel keeps the roster in draft so the Head Nurse can resolve the shortages. Explicit confirmation by the Head Nurse publishes the entire month with the listed vacancies. If the shortage list changes while confirmation is open, invalidate the previous confirmation, return the latest shortage list, and require a new explicit confirmation before publication (D-014).

PHPUnit tests must cover Head Nurse authorization, visibility before and after publication, failure without partial publication, and isolation from adjacent months. For incomplete coverage, verify the shortage details, that an unconfirmed attempt preserves draft status, and that explicit confirmation permits publication. Cover cancel and confirm through the Head Nurse dialog in Playwright.

### Approved swaps on a published roster

An employee may submit a swap request to a named colleague or publish an open swap offer when they have not identified a colleague. Eligible colleagues can view open offers in real time and submit proposals. Automatically validate every proposal against current scheduling constraints before review by the Head Nurse or Head Doctor. Every valid proposal requires one approval from either role. Both assignments stay in place until approval. Preserve assignment history and prevent concurrent proposals from both changing the same staffing place. The approval deadline remains open under Q-012.

When the Head Nurse or Head Doctor approves a shift swap, both assignments change together and are immediately visible on the published roster. The month stays published. A PHPUnit feature test must approve a pending swap and verify both assignments through an employee roster request without a republication step.

### Shift transfers

A transfer without a reciprocal shift is permitted only in illness cases. Publish it as an open offer in the shared shift marketplace; eligible colleagues can view it in real time and submit proposals. Automatically validate each proposal and require approval by the Head Nurse or Head Doctor. The original employee keeps the assignment until approval. Preserve assignment history and prevent concurrent proposals from both changing the same staffing place.

PHPUnit tests must cover acceptance by the named recipient, rejection of premature Head Nurse or Head Doctor approval, and reassignment of the selected place on final approval.

### Scheduling error responses

Return HTTP 409 Conflict when a well-formed swap or transfer conflicts with the current schedule, at submission or final approval. Return HTTP 422 Unprocessable Content for invalid request fields, such as a missing required shift ID. PHPUnit feature tests must assert these status codes for both workflows.

Example 409 response for an overlapping assignment:

```json
{"message":"The proposed shift overlaps an existing assignment."}
```

### Attendance and payroll

Employees clock in and out for their own shift assignments. Calculate planned hours from the published roster and actual hours worked from attendance timestamps. Who may correct attendance remains unresolved under Q-011. The payroll report includes both values and their difference. Calculate shift premiums from the published roster. Do not automatically convert differences into additional payments or salary deductions; the hospital's exact discrepancy treatment remains open (Q-014). A missing clock-out may use an automatically estimated scheduled end under the proposed rule in Q-006, pending hospital confirmation.

Produce a simple printable payroll report; there is no existing hospital template to reproduce. Include planned hours, actual hours, their difference and the roster-based shift premium (D-022).

When an employee cannot work an assigned shift, they inform the Head Nurse or Head Doctor. The application role authorized to record the absence against the employee’s assignment for attendance and payroll reporting remains unresolved under Q-011. Do not infer recording permission from either role. PHPUnit tests must verify access once that responsibility is confirmed.

### Emergency replacements

At the scheduled shift start, close any still-open replacement chain and notify the authorized reviewer that coverage remains unresolved. This cutoff applies both to outstanding offers and to accepted offers awaiting approval. Preserve the published assignment. At or after the cutoff, reject late acceptance or approval and stop further offers, even if the timeout worker has yet to run. PHPUnit tests must cover both open states at the shift-start boundary.

When an assigned employee cannot work a published shift, a role authorized under Q-011 starts the replacement chain for that employee’s staffing place. Learning of the absence does not start the chain automatically. Before the chain starts, suggest eligible employees in ascending order of scheduled hours in the roster month. The authorized role holder may reorder candidates and sets the offer order. When a candidate accepts an active offer, pause the chain for review and preserve the published assignment. An authorized role holder must approve before the replacement is assigned. Recheck eligibility at approval; if eligibility has changed, block approval and automatically offer the place to the next eligible employee in the confirmed order. Employee decline or an unanswered offer advances the chain; each offer remains open for 10 minutes (Q-004). When no eligible candidates remain, close the chain as unfilled and notify the reviewer; the Head Nurse covers the shift. A later search starts a new chain. The role permissions for this workflow remain unresolved under Q-011.

### Staffing places

When a role authorized under Q-011 fills a vacant place on a published shift, validate the assignment against current scheduling constraints. On successful save, the new assignee is immediately visible on the published roster. Send an in-app notification only to the newly assigned employee. PHPUnit coverage must verify that the new assignee receives it and existing shift colleagues do not. The month stays published. A PHPUnit test must verify visibility through an employee roster request after the save, without republication.

The Head Nurse sets the number of staff needed on a shift. For example, a shift requiring two nurses has two places that share the shift hours, required role and qualifications. Each place has its own assignment. A transfer changes one place, and a swap exchanges the employees assigned to the two selected places. PHPUnit tests must verify that other places on either shift keep their assignments.

### Submission checks

When an employee submits a named or open swap/transfer proposal, Laravel checks it against current scheduling constraints. If a constraint fails, explain the conflict before creating a request or notifying the other party. Valid proposals require one approval from either the Head Nurse or Head Doctor; one authorized approval is sufficient (D-023–D-025).

For each workflow, PHPUnit tests must verify that a conflicting submission returns the constraint failure, creates no pending request, sends no recipient notification and leaves assignments unchanged.

### Final approval checks

At final approval of a swap or transfer, recheck the proposed assignments against current scheduling constraints. If a constraint fails, block approval, tell the approving Head Nurse or Head Doctor which constraint failed, and preserve the existing assignments. Apply the check and assignment changes atomically so concurrent approvals cannot introduce a conflict.

Close the request as invalid and record the reason. Notify both employees in-app. The closed request is final. If circumstances change, an employee must submit a new request.

For both workflows, PHPUnit tests must verify the terminal status, recorded reason, and in-app notification to each employee. Tests must cover a conflict introduced after recipient acceptance and verify that approval fails and all original assignments remain in place.

## Proposed endpoints

| Method and path | Access | Request | Success | Expected errors |
|---|---|---|---|---|
| GET /sanctum/csrf-cookie | Public | Empty | 204, sets CSRF cookie | — |
| POST /login | Public, CSRF required | Email and password | 204, establishes session | 419 expired CSRF token, 422 invalid input or credentials |
| GET /api/employees | Role permission unresolved (Q-011) | Empty | 200, employee list | 401 unauthenticated, 403 forbidden |
| POST /api/employees | Admin, CSRF required | Employee name | 201, created employee | 401, 403, 419, 422 |
| POST /logout | Authenticated, CSRF required | Empty | 204, ends session | 401, 419 |

## Authentication

For a new installation, a server administrator runs a Laravel Artisan command to create the first Head Doctor (Manager) account. The command issues a temporary password valid for 24 hours for in-person handoff. The Head Doctor must replace it at first sign-in.

Each browser session expires after 30 minutes of inactivity. There is no fixed maximum session duration. An authenticated background API request received before expiry restarts the 30-minute timer for that session. Receiving a Reverb message alone does not make an API request. PHPUnit coverage must verify that a background request before expiry extends the session and one after expiry receives HTTP 401. The next protected request requires a new sign-in. PHPUnit tests must verify that a protected API request from an idle session returns HTTP 401 at the 30-minute boundary.

Only a server administrator may grant the Head Doctor the Manager application role through Artisan. Forgotten-password recovery for Head Doctor accounts remains a server-administration process; any HTTP recovery permission must follow the approved recovery policy.

For a forgotten password on an activated standard employee account, Admin may perform the reset (D-027). The reset procedure, including identity verification, credential handoff, forced replacement and session revocation, remains unresolved under Q-011.

Admin may create employee accounts (D-026). The account-creation handoff and initial-credential procedure, and who may reset accounts, remain unresolved under Q-011.

Request the CSRF cookie before signing in. Send the session cookie with subsequent calls. For state-changing requests, send the URL-decoded XSRF-TOKEN cookie value in the X-XSRF-TOKEN header. Request JSON using Accept: application/json. Send JSON bodies using Content-Type: application/json.

## Example exchange

An Admin sends POST /api/employees with this JSON body.

```json
{"name":"Alex Morgan"}
```

A successful creation returns 201 with the employee record.

```json
{"data":{"id":42,"name":"Alex Morgan"}}
```

GET /api/employees returns 200 with a collection, including an empty array when there are no employees.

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
