# CONTEXT — proiect2 vocabulary

<!-- graffino-agentic:begin v1 -->
> The approved terms for this project. Use each term exactly as defined, in the part
> of speech given. Never swap in a synonym; never use a word on an _Avoid_ line.
<!-- graffino-agentic:end -->

**Qualification** — A credential relevant to assigning an employee to a shift. In the Romanian interface, show an employee's qualifications under **Atribuții suplimentare**. This label does not change their scheduling meaning or grant application permissions.

**Availability** — The times an employee can work.

**Hospital-confirmed procedure** — A workflow or rule explicitly confirmed by hospital staff. An interview observation or project-owner choice alone is not hospital confirmation.

**Prototype decision** — Behavior selected by the project owner for P47 implementation. It guides the prototype but must not be described as established hospital policy unless hospital staff confirm it.

**Shift swap** — A request for employees to exchange assignments.

**Shift transfer** — A request to move an assignment to another employee.

**Emergency replacement chain** — A sequence of attempts to find cover for an urgent vacancy.

**Team roster** — The shift schedule for the entire hospital department. P47 has no separate teams.

**Professional role** — The single clinical or operational role assigned to an employee and shown on the roster. Qualifications are tracked separately. P47 assigns application permissions independently.

**Employee (`employee`)** — The standard hospital staff application role; corresponds to P47's Employee role.

**Head Nurse (`head_nurse`)** — Corresponds to P47's Shift Lead and also fulfills P47's operational manager responsibilities: generate, edit and publish the roster; assign and change employees' ordinary professional roles and qualifications; view the full employee directory; approve shift changes; manage emergency replacement chains; and export payroll (D-033, D-059, D-089). Only Admin may change professional roles that grant or revoke a leadership application role.

**Head Doctor (`head_doctor`)** — Corresponds to P47's Manager for department oversight, roster and full employee-directory viewing, and payroll review and approval. The Head Doctor does not receive shift-approval permissions solely to match P47's generic Manager title; those operational approvals belong to the Head Nurse.

**Admin (`admin`)** — Corresponds to P47's Admin role. May view the full employee directory, create employee accounts and directly provide their initial passwords, edit employee names and login email addresses, manage employee professional roles and qualifications, and reset employee, Head Nurse and Head Doctor passwords (D-026, D-027, D-030, D-033, D-034, D-038, D-089, D-090). Employee and account records are created together; application roles derive from professional roles during creation and edits; email changes update the login identifier, preserve employee/account identities and revoke existing sessions (D-091, D-093, D-094). Admin may logically remove employees, Head Nurses and Head Doctors, but cannot remove Admin accounts (D-088). Password management remains Admin-only through reset; no self-service change or mandatory post-creation/reset password change is required (D-092). The fixed qualification catalogue contains only `Înlocuitor asistentă șefă` and `Înlocuitor registrator`; dynamic catalogue management is out of scope (D-056). Admin application-role assignment/modification and Admin-password reset are server-managed (D-035, D-089).

On a new installation, a server administrator creates the first Head Doctor account through Artisan, sets its initial password and gives it directly to the Head Doctor (D-040).

These are the four application roles. The P47 role names describe required functions and map onto the hospital roles above; they are not additional application roles. Keep permissions fixed and do not infer unlisted responsibilities.
