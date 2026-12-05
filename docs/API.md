# Hospital Shift Manager REST API

The standalone React client will call Laravel on the same HTTPS origin. Application endpoints use the `/api` prefix. The repository currently contains no route implementations. The endpoints and payloads below are proposals for the first implementation.

## Operational health

`GET /health` is a public operational check outside the `/api` application namespace. It returns `200` with `{"status":"ok"}` when PostgreSQL accepts a query, and `503` with `{"status":"unavailable"}` when it does not. The response never includes database error details.

## Employee access

Each employee has exactly one professional role, which the roster displays. Track qualifications separately. Managers maintain each employee’s current qualifications by adding or removing them. P47 does not track expiry dates. Managers define each qualification once in a shared department list. Employee qualifications and shift requirements reference entries from that list. Scheduling checks match those references. An employee must hold every qualification listed for a shift. Every shift must specify exactly one required professional role, and the assigned employee’s role must match it. This role check applies even when the qualification list is empty. PHPUnit tests must cover a missing required role and a role mismatch despite matching qualifications. A manager may leave the shift’s qualification list empty. In that case every employee passes the qualification check, while all other scheduling constraints still apply. PHPUnit tests must cover an empty list and an otherwise ineligible employee. Apply this rule during assisted scheduling and when validating swaps and transfers. PHPUnit tests must cover an employee who holds all required qualifications and one who is missing a single requirement. P47 access permissions are assigned independently. Changing a professional role must preserve access permissions, and granting manager access through Artisan must preserve the roster role. Cover both cases in PHPUnit.

Only a server administrator may grant manager access, using Laravel Artisan. Managers may create standard employee accounts through P47. The HTTP API must prevent granting manager access on both account creation and update. PHPUnit tests must verify that a manager cannot create a manager account or promote an existing employee through the API.

Only authorized management roles may access the complete employee directory and employee management endpoints. Laravel must enforce this on every directory and management request, including requests for individual records. A signed-in employee calling those endpoints receives HTTP 403.

Through the team roster and shift swap workflows, employees may see colleagues’ names, professional roles and scheduling information relevant to the workflow. These responses must explicitly select the permitted fields and exclude confidential employment records.

PHPUnit feature tests must cover authorized management access, denial of direct employee access, and the exact colleague fields exposed by roster and swap responses.

## Department roster

P47 serves one small hospital department. Every signed-in employee may view all published shifts across the department. Draft shifts are visible only to authorized managers. Apply the same visibility rules to roster lists and direct shift lookups. The colleague field limits above apply throughout the roster. After publication, managers can see unfilled places and missing staff counts. Employees can see every published shift and its assigned colleagues, including a shift with no assignees. Omit empty-place records, vacancy indicators and missing staff counts from employee-facing responses. PHPUnit tests must compare manager and employee responses for the same understaffed shift.

The roster requires no team entities, memberships or team-based access checks. PHPUnit coverage must verify department-wide published visibility and prevent employees from reading draft shifts.

### Monthly publication

Display shifts in the Europe/Bucharest time zone. Determine calendar-month boundaries using local midnight in Europe/Bucharest and the applicable daylight-saving offset.
Which month publishes a shift that spans two months awaits hospital confirmation (Q-003).

An authorized manager publishes the department roster for one entire calendar month in a single action. Publication applies atomically to the month’s draft shifts. If it fails, those shifts remain drafts. Shifts in other months retain their publication state.

If any staffing places are unfilled, pause publication and return the shortages. The React client displays a Romanian confirmation dialog with one row per affected shift, showing its department-local date, shift, required professional role and missing staff count. Cancel keeps the roster in draft so the manager can resolve the shortages. Explicit confirmation publishes the entire month with the listed vacancies. Handling of a changed shortage list while the dialog is open awaits review (Q-007).

PHPUnit tests must cover manager authorization, visibility before and after publication, failure without partial publication, and isolation from adjacent months. For incomplete coverage, verify the shortage details, that an unconfirmed attempt preserves draft status, and that explicit confirmation permits publication. Cover cancel and confirm through the manager dialog in Playwright.

### Approved swaps on a published roster

One employee proposes a swap. The other employee must accept it before a manager can approve it. Both assignments stay in place until manager approval. PHPUnit coverage must verify that premature approval fails and that only the requested colleague can accept.

When a manager approves a shift swap, both assignments change together and are immediately visible on the published roster. The month stays published. A PHPUnit feature test must approve a pending swap and verify both assignments through an employee roster request without a republication step.

### Shift transfers

A transfer moves one staffing-place assignment from its employee to a named colleague. The recipient must accept before an authorized manager can approve the transfer. The original employee keeps the assignment until final approval.

PHPUnit tests must cover acceptance by the named recipient, rejection of premature manager approval, and reassignment of the selected place on final approval.

### Scheduling error responses

Return HTTP 409 Conflict when a well-formed swap or transfer conflicts with the current schedule, at submission or final approval. Return HTTP 422 Unprocessable Content for invalid request fields, such as a missing required shift ID. PHPUnit feature tests must assert these status codes for both workflows.

Example 409 response for an overlapping assignment:

```json
{"message":"The proposed shift overlaps an existing assignment."}
```

### Attendance and payroll

Employees clock in and out for their own shift assignments. Calculate hours worked for payroll from those timestamps, using manager corrections when needed. PHPUnit coverage must verify that employees can record only their own attendance and that payroll reflects corrected timestamps.

When an employee cannot work an assigned shift, they inform a manager. An authorized manager records the absence against the employee’s assignment for attendance and payroll reporting. PHPUnit tests must verify that a manager can record the absence and a standard employee cannot.

### Emergency replacements

At the scheduled shift start, close any still-open replacement chain and notify the manager in-app that coverage remains unresolved. This cutoff applies both to outstanding offers and to accepted offers awaiting approval. Preserve the published assignment. At or after the cutoff, reject late acceptance or approval and stop further offers, even if the timeout worker has yet to run. PHPUnit tests must cover both open states at the shift-start boundary.

When an assigned employee cannot work a published shift, an authorized manager starts the replacement chain for that employee’s staffing place. Learning of the absence does not start the chain automatically. Before the chain starts, suggest eligible employees in ascending order of scheduled hours in the roster month. The manager may reorder the candidates. Use the manager-confirmed order for replacement offers. When a candidate accepts an active offer, pause the chain for manager review. During review, send no further offers and preserve the published assignment. An authorized manager must approve before the replacement is assigned. Recheck the accepted candidate’s eligibility at approval. If eligibility has changed, block approval, show the manager the conflict, preserve the published assignment, and automatically offer the place to the next eligible candidate in the confirmed order. If none remain, close the chain as unfilled and notify the manager. PHPUnit coverage must exercise a conflict introduced after acceptance. If the manager declines, preserve the published assignment and automatically offer the place to the next eligible employee in the confirmed order, if one remains. PHPUnit coverage must verify that decline resumes the chain without a manual restart. PHPUnit tests must verify that an accepted offer cannot advance on timeout and that acceptance alone leaves the roster unchanged. Apply the same fixed response window to every offer across all chains. Hospital staff will confirm its duration (Q-004). If an employee declines an active offer, close that offer immediately and contact the next eligible candidate in the manager-confirmed order. If none remain, follow the chain exhaustion rule. PHPUnit tests must verify that an explicit decline advances the chain before the response window expires. If an offer expires unanswered, close it and advance to the next eligible candidate in the confirmed order, if one remains. When no eligible candidates remain, close the chain as unfilled and notify the manager in-app. The manager may start a new chain later. Closing the chain does not change the published assignment. PHPUnit coverage must verify closure and notification after the last candidate is exhausted. PHPUnit tests must cover the suggested ranking and a manager override. PHPUnit coverage must verify that a manager can start the chain and a standard employee cannot.

### Staffing places

When an authorized manager fills a vacant place on a published shift, validate the assignment against current scheduling constraints. On successful save, the new assignee is immediately visible on the published roster. Send an in-app notification only to the newly assigned employee. PHPUnit coverage must verify that the new assignee receives it and existing shift colleagues do not. The month stays published. A PHPUnit test must verify visibility through an employee roster request after the save, without republication.

A manager sets the number of staff needed on a shift. For example, a shift requiring two nurses has two places that share the shift hours, required role and qualifications. Each place has its own assignment. A transfer changes one place, and a swap exchanges the employees assigned to the two selected places. PHPUnit tests must verify that other places on either shift keep their assignments.

### Submission checks

When an employee submits a swap or transfer, Laravel checks the proposed assignments against current scheduling constraints. If a constraint fails, explain the conflict to the requester before creating a request or notifying the colleague. A valid submission starts the recipient acceptance workflow.

For each workflow, PHPUnit tests must verify that a conflicting submission returns the constraint failure, creates no pending request, sends no recipient notification and leaves assignments unchanged.

### Final approval checks

At final approval of a swap or transfer, recheck the proposed assignments against current scheduling constraints. If a constraint fails, block approval, tell the manager which constraint failed, and preserve the existing assignments. Apply the check and assignment changes atomically so concurrent approvals cannot introduce a conflict.

Close the request as invalid and record the reason. Notify both employees in-app. The closed request is final. If circumstances change, an employee must submit a new request.

For both workflows, PHPUnit tests must verify the terminal status, recorded reason, and in-app notification to each employee. Tests must cover a conflict introduced after recipient acceptance and verify that approval fails and all original assignments remain in place.

## Proposed endpoints

| Method and path | Access | Request | Success | Expected errors |
|---|---|---|---|---|
| GET /sanctum/csrf-cookie | Public | Empty | 204, sets CSRF cookie | — |
| POST /login | Public, CSRF required | Email and password | 204, establishes session | 419 expired CSRF token, 422 invalid input or credentials |
| GET /api/employees | Authenticated manager | Empty | 200, employee list | 401 unauthenticated, 403 forbidden |
| POST /api/employees | Authenticated manager, CSRF required | Employee name | 201, created employee | 401, 403, 419, 422 |
| POST /logout | Authenticated, CSRF required | Empty | 204, ends session | 401, 419 |

## Authentication

For a new installation, a server administrator runs a Laravel Artisan command to create the first manager account. The command issues a temporary password valid for 24 hours for in-person handoff. The manager must replace it at first sign-in.

Each browser session expires after 30 minutes of inactivity. There is no fixed maximum session duration. An authenticated background API request received before expiry restarts the 30-minute timer for that session. Receiving a Reverb message alone does not make an API request. PHPUnit coverage must verify that a background request before expiry extends the session and one after expiry receives HTTP 401. The next protected request requires a new sign-in. PHPUnit tests must verify that a protected API request from an idle session returns HTTP 401 at the 30-minute boundary.

Only a server administrator may reset a manager’s forgotten password, using Laravel Artisan. The HTTP recovery endpoint must deny a manager’s attempt to reset another manager’s password. PHPUnit tests must verify that denial leaves the target account and its sessions unchanged.

For a forgotten password on an activated standard employee account, an authorized manager verifies the employee’s identity in person and issues a new temporary password valid for 24 hours. The employee must replace it at the next sign-in. At reset, revoke every existing session for that employee. PHPUnit coverage must verify that two previously signed-in browsers both lose access immediately, while another employee’s session remains valid. PHPUnit tests must cover manager authorization and the required password change after recovery.

An authorized manager creates each employee account. P47 generates a temporary password valid for 24 hours from issuance. The manager gives it to the employee in person. At first sign-in, the employee must replace it before accessing application data. PHPUnit tests must cover expiry and the required password change. Account provisioning is restricted to managers. PHPUnit coverage must verify this restriction and the first-sign-in password setup. If it expires before first sign-in, an authorized manager can issue a fresh temporary password for the same account and hand it to the employee in person. The new 24-hour period starts at reissue.

Request the CSRF cookie before signing in. Send the session cookie with subsequent calls. For state-changing requests, send the URL-decoded XSRF-TOKEN cookie value in the X-XSRF-TOKEN header. Request JSON using Accept: application/json. Send JSON bodies using Content-Type: application/json.

## Example exchange

A manager sends POST /api/employees with this JSON body.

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
