# P47 relational database architecture

**Status:** approved architecture. Slice 1 foundation, roster lifecycle, and Prezență backend tables are implemented by their approved plans. Remaining tables and workflows belong to later approved implementation plans. This document describes the approved design; it does not itself authorize additional migrations.

This document describes one hospital department. It introduces no teams, department hierarchy, configurable application roles, generic rule engine, qualification expiry, certificate files or proficiency levels. Application-role permissions remain in fixed server-side authorization logic; a relational permission/configuration system is out of scope.

## Conceptual overview

```mermaid
flowchart LR
    A[Accounts and staff] --> B[Shift configuration]
    B --> C[Monthly rosters]
    A --> C
    C --> D[Swaps and replacements]
    C --> E[Attendance and payroll]
    D --> E
    C --> F[Notifications]
    D --> F
```

## Decision status

### Supported by approved decisions

- PostgreSQL stores application records and Laravel queues (D-003). Application users authenticate through same-origin Sanctum sessions (D-002).
- Laravel remains the authoritative scheduling backend and independently validates proposed rosters; private, containerized OR-Tools CP-SAT performs month-wide optimization and is accessible only by Laravel (D-066). Solver run/provenance persistence and API details are assigned to Slice 5C and require that slice's plan.
- An employee has one professional role; that role, qualifications and application role are separate (D-024, D-037; `CONTEXT.md`).
- One dated shift may contain multiple professional-role staffing requirements. Each count expands to independent staffing places. The D-010 schedule and counts are initial configuration records, not hardcoded count logic (D-010, D-048).
- A reusable shift definition is versioned. An occurrence holds the exact definition version it was created from. A Head Nurse configuration save creates a version effective next month and atomically updates affected drafts, retaining matching place IDs; published and earlier occurrences remain unchanged (D-058).
- Unless a `Concediu`, `Liber`, `Eveniment` or declared-unavailability input recorded before generation makes them unavailable for the applicable shift, the designated Head Nurse and designated registrar occupy their day-shift places. Only then may a substitute with the matching qualification fill the place. An unassigned employee is not absent. If no available, qualified substitute satisfies the other approved constraints, the place is a shortage (D-048).
- The Brancardier fallback is separate: recorded `Concediu` for an assigned Brancardier place replaces that place with one Infirmier/Îngrijitor place and preserves the configured shared-care count for new versions. Historical versions retain their role-specific behavior. An unassigned place is a shortage and does not activate fallback (D-060).
- `Concediu`, `Liber` and `Eveniment` are mutually exclusive per employee/calendar date; declared unavailability remains separate (D-049). Preserve the distinct input categories for their existing payroll and working-hour treatment; this document does not invent a category formula.
- The Brancardier and registrar have 40-hour weekly contracts, separate from D-044's 48-hour scheduled-hours limit (D-050). No other role contract hours or payroll behavior is inferred.
- Leave and availability are planning inputs, not an employee leave-request or leave-approval workflow (D-015–D-019).
- The Head Nurse maintains per-shift qualification requirements; the shared qualification catalogue is fixed to the two replacement responsibilities; Admin and Head Nurse may maintain employee qualification records and professional-role assignments (D-032, D-037, D-056).
- Shift edits, swaps, transfers, chains and replacements use the whole-roster constraints and preserve assignment history (D-023–D-025, D-041, D-044).

### Approved physical design

Table names, normalization, row versioning, constraints and the historical-record strategy below are the approved relational design. Slice 1, Subplan 1 implements the account role and the eight-table initial subset listed in its plan; later tables remain planned work and require their own approved subplans. Q-entries below remain unresolved and continue to bound implementation behavior.

### Blocked or provisional under open questions

| Question | Schema boundary |
|---|---|
| Q-003 | Answered for roster ownership by D-067: an occurrence belongs to the roster month containing its start date. This does not resolve payroll/accounting treatment. |
| Q-006 | Missed clock-out estimation and correction audit details are not defined here. Basic clock-in/out records are modeled; estimated-punch behavior remains blocked. |
| Q-008 | Answered 2026-12-15: the 48-hour cap uses Monday–Sunday calendar weeks in Europe/Bucharest (D-044); hospital staff confirmed the Head Doctor approves leave requests through the existing process, and the Head Nurse records approved leave in P47 (D-015); qualified substitutes may fill unexpected post-publication Head Nurse or registrar vacancies through the existing emergency replacement chain (D-065). Leave-category exclusivity is recorded in D-049. |
| Q-019 | Additional application permissions beyond approved decisions remain unresolved. Do not grant any role extra permissions by inference. |
| Q-013 | The shared numeric code is selected, but code issuance, storage, presentation, rotation and validation are unsettled. No code-storage table is proposed yet. |
| Q-014 | Brancardier and registrar 40-hour weekly contracts are resolved in D-050, separately from D-044's 48 scheduled-hour limit. Other employees' contract hours, overtime, 12-hour payroll treatment, payment adjustments and the real-month benchmark remain open. |
| Q-015 | Persist chain participants and their consent. Warning recipients and renewed consent/approval after later invalidation remain open. |
| Q-016 | Store in-app notifications when their recipients are known. General publication-notice recipients and contents remain open. |
| Q-017 | Head Doctor rule validation and live swap trials are evidence actions, not schema behavior. |

## Role and department relationships

`users.application_role` is constrained to exactly `employee`, `head_nurse`, `head_doctor` or `admin`. There is no `application_roles` table and no permission matrix table. An account may be an Admin without an employee profile. Each roster employee has one linked user account and one `professional_roles` record. Professional roles are data such as assistant, nurse aide/care worker, Brancardier, registrar or Head Nurse; they are not the application role.

`qualifications` are independent records. `employee_qualifications` is the many-to-many link from employees to qualifications. The initial data is fixed to `head_nurse_substitute` (`Înlocuitor asistentă șefă`) and `registrar_substitute` (`Înlocuitor registrator`) under D-056; those strings are not enum values, professional roles or application roles. Assigning either qualification does not change the employee's other roles or permissions.

The system serves one department and has no separate teams. A `departments` table would add multi-department behavior the project does not require. Roster, shared qualification, holiday and notification records are scoped to this one department.

```mermaid
erDiagram
    USER ||--o| EMPLOYEE : profile
    PROF_ROLE ||--o{ EMPLOYEE : role
    EMPLOYEE ||--o{ EMP_QUAL : holds
    QUAL ||--o{ EMP_QUAL : qualification
    EMPLOYEE ||--o{ CONTRACT : contract
```

Diagram labels: `USER` = `users`; `EMPLOYEE` = `employees`; `PROF_ROLE` = `professional_roles`; `EMP_QUAL` = `employee_qualifications`; `QUAL` = `qualifications`; `CONTRACT` = `employee_contracts`. It omits account and record audit-user foreign keys. A user has zero or one employee profile; each employee has exactly one professional role and may have zero or more qualification and contract rows.

## Proposed tables

Conventions: `bigint generated by default as identity` is abbreviated `bigint PK`; foreign keys use `ON DELETE RESTRICT` unless noted. Timestamps are `timestamp with time zone` (`timestamptz`). In Laravel, standard `created_at` and `updated_at` are nullable `timestamptz` columns unless a table says otherwise. Historical and referenced records are not hard-deleted. Fields marked “proposed” are subject to review.

### Accounts and staff — Slice 1 / Slice 2

#### `users` — sign-in accounts

- Columns: `id bigint PK`; `name text NOT NULL`; `email varchar(255) NOT NULL`; `password varchar(255) NOT NULL` (Laravel password hash); `application_role varchar(32) NOT NULL`; `created_at`, `updated_at`.
- Keys/constraints: `UNIQUE (email)`; `CHECK application_role IN ('employee','head_nurse','head_doctor','admin')`.
- Relationships: each non-Admin user has exactly one employee profile; an Admin account may have none. Each employee belongs to exactly one user. The unique, non-null employee `user_id` foreign key enforces the employee side; user-to-employee role consistency is enforced by provisioning and role-update transactions (D-089, D-091, D-093). User audit references elsewhere are many-to-one.
- Indexes: unique email supports authentication; role index is not required for normal lookup but may support fixed-role account lists.
- Lifecycle: preserve user and employee identities and all business references. Admin name/email edits retain both IDs; email remains unique and is the login identifier, and changing it revokes all existing sessions (D-090, D-094). Logical removal applies to non-Admin employee accounts without deleting history or supporting application restoration (D-088). Password reset revokes existing sessions; Admin-only reset and no forced password change follow D-087/D-092. No personal access token table is needed for cookie sessions.
- Knowledge: D-002, D-024, D-026–D-040; C-010; COM-06, FUN-23, HOSP-02. Slice 1.

#### `professional_roles` — roster roles

- Columns: `id bigint PK`; `code varchar(64) NOT NULL`; `name text NOT NULL`; `created_at`, `updated_at`.
- Keys/constraints: `UNIQUE (code)`; referenced role labels cannot be deleted while used.
- Initial catalogue: `medic-sef` / Medic șef, `asistenta-sefa` / Asistentă șefă, `asistent-medical` / Asistent medical, `ingrijitor` / Îngrijitor, `brancardier` / Brancardier, `registrator` / Registrator, and `infirmier` / Infirmier. Codes are stable lowercase ASCII slugs of the Romanian labels.
- Relationships: one role has many employees and staffing requirements.
- Indexes: unique code and FK indexes.
- Lifecycle: initial role records are configuration data. Permission to maintain this catalogue is not inferred under Q-019. Historical assignment rows retain the role code used at assignment time.
- Knowledge: D-010, D-037; C-010; FUN-01, FUN-05, TW-07. Slice 2 / Slice 3.

#### `employees` — employee profile

- Columns: `id bigint PK`; `user_id bigint NOT NULL`; `professional_role_id bigint NOT NULL`; `removed_at timestamptz NULL`; `removed_by_user_id bigint NULL`; `created_at`, `updated_at`.
- Keys/constraints: `UNIQUE (user_id)`; FKs to `users` and `professional_roles`, `ON DELETE RESTRICT`.
- Relationships: one employee has one user account and one current professional role; employee has many qualifications, contracts and roster inputs.
- Indexes: unique user FK; `professional_role_id` for eligible staff lookup.
- Lifecycle: profiles remain while assignments, attendance or payroll refer to them. Removal sets `removed_at` and `removed_by_user_id`, preserves all relationships, and cannot be reversed in the application. Provisioning and Admin professional-role edits atomically derive `users.application_role` from the professional role (D-089, D-091, D-093). First Head Doctor provisioning remains server-only (D-040).
- Knowledge: D-024, D-033, D-037, D-088–D-094; C-022; FUN-01, FUN-23, FUN-26, FUN-27, FUN-29, HOSP-02. Slice 2 / Account Management.

#### `employee_account_events` — append-only password-reset and removal audit

- Columns: `id bigint PK`; `employee_id bigint NOT NULL`; `actor_user_id bigint NOT NULL`; `event_type varchar(32) NOT NULL`; `created_at timestamptz NOT NULL`.
- Keys/constraints: FKs to `employees` and `users`, both `ON DELETE RESTRICT`; `CHECK event_type IN ('password_reset', 'removed')`.
- Lifecycle: insert only after a successful Admin reset or logical removal. Never store passwords, email values or other credential content. These rows remain with the employee history.
- Knowledge: D-087, D-088, D-092; C-022; FUN-25, FUN-26. Account Management.

#### `qualifications` — fixed two-item department qualification catalogue (D-056)

- Columns: `id bigint PK`; `code varchar(64) NOT NULL`; `name text NOT NULL`; `created_at`, `updated_at`.
- Keys/constraints: `UNIQUE (code)`; seed rows `head_nurse_substitute` and `registrar_substitute` as ordinary rows, not enum values.
- Relationships: many-to-many with employees; referenced by required and substitute qualification links on staffing requirements.
- Indexes: unique code.
- Lifecycle: the two qualification rows are fixed seeder data; catalogue creation, rename and retirement are out of scope. Referenced rows are not hard-deleted. No expiry, evidence file or proficiency fields.
- Knowledge: D-032, D-037, D-048, D-056; C-010; FUN-01, FUN-05, TW-07. Slice 2 / Slice 3.

#### `employee_qualifications` — employee-to-qualification link

- Columns: `employee_id bigint NOT NULL`; `qualification_id bigint NOT NULL`; `assigned_by_user_id bigint NOT NULL`; `assigned_at timestamptz NOT NULL DEFAULT now()`.
- Keys/constraints: composite `PRIMARY KEY (employee_id, qualification_id)`; FKs restrict deletion.
- Relationships: employee↔qualification many-to-many.
- Indexes: composite PK supports employee lookup; add index `(qualification_id, employee_id)` for eligible-candidate lookup.
- Lifecycle: delete a current link only through an authorized qualification edit. No qualification-expiry or separate qualification-history table is proposed; immutable assignment snapshots preserve qualification codes held when each assignment was made.
- Knowledge: D-030, D-037, D-048, D-056; FUN-01, TW-07. Slice 2.

#### `employee_contracts` — contracted weekly hours

- Columns: `id bigint PK`; `employee_id bigint NOT NULL`; `weekly_hours numeric(5,2) NOT NULL`; `effective_from date NOT NULL`; `effective_to date NULL`; `created_at`, `updated_at`.
- Keys/constraints: `CHECK (weekly_hours > 0)`; `CHECK (effective_to IS NULL OR effective_to >= effective_from)`; partial unique index on `employee_id WHERE effective_to IS NULL` for one current contract; PostgreSQL GiST exclusion constraint on `(employee_id WITH =, daterange(effective_from, effective_to, '[]') WITH &&)` prevents any effective-period overlap, including concurrent inserts. This uses `btree_gist`.
- Relationships: employee has dated contract records. The Brancardier and registrar contract records use 40 weekly hours as confirmed by the project owner; these values are contract data, separate from D-044's 48-hour weekly scheduling ceiling.
- Indexes: `(employee_id, effective_from DESC)`; GiST exclusion index for period overlap; partial unique current-contract index.
- Lifecycle: close an old row by setting `effective_to`, then insert a new row; do not overwrite past contract hours. The exclusion constraint also serializes conflicting period inserts at the database level. Do not infer that the scheduler must cap work at contract hours or how any excess affects payroll; those rules remain open under Q-014.
- Knowledge: D-044, D-050, Q-014; FUN-02, COM-03. Slice 2.

### Configurable shift definitions and roster — Slices 3–10

#### `shift_definitions` — reusable shift identity

- Columns: `id bigint PK`; `code varchar(64) NOT NULL`; `name text NOT NULL`; `created_by_user_id bigint NULL`; `created_at`, `updated_at`. The seeded system definitions have no creator; Head Nurse-created definitions record their creator when applicable.
- Keys/constraints: `UNIQUE (code)`; creator FK restricts deletion.
- Relationships: one definition may have zero or more immutable versions; the database does not require the first version to be created in the same transaction.
- Indexes: unique code.
- Lifecycle: do not delete a definition with versions or occurrences. Editing creates a version; it does not mutate referenced rows. Who may edit remains Q-019.
- Knowledge: D-010, D-048; C-010; FUN-05, COM-03. Slice 3.

#### `shift_definition_versions` — versioned schedule template

- Columns: `id bigint PK`; `shift_definition_id bigint NOT NULL`; `version_number integer NOT NULL`; `effective_from date NOT NULL`; `day_class varchar(24) NOT NULL`; `starts_local time NOT NULL`; `ends_local time NOT NULL`; `ends_next_day boolean NOT NULL DEFAULT false`; `shift_period varchar(16) NOT NULL`; `is_night boolean NOT NULL DEFAULT false`; `created_by_user_id bigint NOT NULL`; `created_at timestamptz NOT NULL DEFAULT now()`.
- Keys/constraints: `UNIQUE (shift_definition_id, version_number)`; repeated saves may share `effective_from`, and the highest version number wins; `CHECK (version_number > 0)`; `CHECK (day_class IN ('weekday','weekend_holiday'))`; `CHECK (shift_period IN ('morning','afternoon','night'))`; `CHECK (starts_local <> ends_local)`.
- Relationships: one version may have zero or more staffing requirements and is referenced by zero or more dated occurrences.
- Indexes: `(shift_definition_id, effective_from DESC)` to select the applicable version for a future occurrence.
- Lifecycle: immutable after creation. New versions apply to future occurrences and affected drafts from their effective date. D-010 values seed all five patterns without a creator; Head Nurse-created versions record their creator. The Head Nurse configures counts and qualification requirements (D-058).
- Knowledge: D-010, D-012, D-017, D-058; C-011; FUN-05. Slice 3A.

#### `shift_staffing_requirements` — role-specific requirement in a definition version

- Columns: `id bigint PK`; `shift_definition_version_id bigint NOT NULL`; `professional_role_id bigint NOT NULL`; `required_count smallint NOT NULL`; `designated_employee_id bigint NULL`; `created_at timestamptz NOT NULL DEFAULT now()`.
- Keys/constraints: FKs restrict deletion; `CHECK (required_count >= 0)`; `CHECK (designated_employee_id IS NULL OR required_count = 1)` ensures a designated employee maps to exactly one staffing place; partial unique `(shift_definition_version_id, designated_employee_id) WHERE designated_employee_id IS NOT NULL` prevents the same employee being designated twice in one definition version; `UNIQUE (id, shift_definition_version_id)` supports the staffing-place version-consistency FKs.
- Relationships: one version may have zero or more role requirements; a requirement has `required_count` generated places when an occurrence is materialized. Optional designated employee supports the named Head Nurse/registrar place, and the count check ensures exactly one place, without equating professional and application roles.
- Indexes: `(shift_definition_version_id, professional_role_id)`; `(designated_employee_id)` for schedule validation.
- Lifecycle: immutable with its definition version. Retain the designated employee reference while any occurrence refers to the version. Permission to edit counts/designation remains Q-019.
- Knowledge: D-010, D-032, D-048; C-010; FUN-05, TW-07. Slice 3.

#### `shift_staffing_requirement_qualifications` — mandatory credentials for a requirement

- Columns: `shift_staffing_requirement_id bigint NOT NULL`; `qualification_id bigint NOT NULL`.
- Keys/constraints: composite `PRIMARY KEY (shift_staffing_requirement_id, qualification_id)`; both FKs restrict deletion.
- Relationships: many-to-many between a role-specific staffing requirement and qualifications.
- Indexes: composite PK plus `(qualification_id, shift_staffing_requirement_id)` for candidate validation.
- Lifecycle: immutable with the shift-definition version. An empty set means no additional qualification requirement for that staffing requirement.
- Knowledge: D-032, D-056, D-058; C-011; FUN-05. Slice 3A.

#### `shift_requirement_substitute_qualifications` — eligibility, separate from activation

- Columns: `shift_staffing_requirement_id bigint NOT NULL`; `qualification_id bigint NOT NULL`.
- Keys/constraints: composite `PRIMARY KEY (shift_staffing_requirement_id, qualification_id)`; both FKs restrict deletion.
- Relationships: each staffing requirement may list qualifications that make an employee eligible to substitute for its designated place.
- Indexes: composite PK plus reverse `(qualification_id, shift_staffing_requirement_id)`.
- Lifecycle: immutable with the definition version. The link proves eligibility only. Activation is computed from the designated employee's existing planned inputs: `Concediu`, `Liber`, `Eveniment` or declared unavailability for the applicable date. Without such an input, the designated employee occupies the place. Activation is not stored as a separate absence record and does not follow from the employee being unassigned. Both designated roles use this same activation rule (D-048).
- Knowledge: D-032, D-048; C-010; Q-008; TW-07. Slice 3.

#### `shift_requirement_fallbacks` — superseded proposal, not implemented

- Columns: `source_requirement_id bigint NOT NULL`; `fallback_requirement_id bigint NOT NULL`; `shift_definition_version_id bigint NOT NULL`; `minimum_required_count smallint NOT NULL DEFAULT 2`.
- Keys/constraints: `PRIMARY KEY (source_requirement_id)`; composite FKs `(source_requirement_id, shift_definition_version_id)` and `(fallback_requirement_id, shift_definition_version_id)` reference `shift_staffing_requirements (id, shift_definition_version_id)`, ensuring source and target belong to the same definition version; `CHECK (source_requirement_id <> fallback_requirement_id)`; `CHECK (minimum_required_count > 0)`.
- Relationships: a designated Brancardier with recorded `Concediu` can cause the affected Brancardier place to be replaced by one additional shared-care place. An unfilled Brancardier place remains a shortage and does not trigger fallback (D-060).
- Indexes: PK supports lookup by source; `(fallback_requirement_id, shift_definition_version_id)` supports target lookup.
- Lifecycle: this relation describes the earlier D-055 design and is not part of the current schema. D-058 supersedes its unfilled-place minimum. Implemented behavior is recorded in the Slice 3A section below.
- Knowledge: historical D-010, D-048, D-055. Superseded by D-058.

```mermaid
erDiagram
    SHIFT_DEF ||--o{ SHIFT_VERSION : versions
    SHIFT_VERSION ||--o{ REQ : configures
    PROF_ROLE ||--o{ REQ : required
    REQ ||--o{ REQ_QUAL : needs
    QUAL ||--o{ REQ_QUAL : qualifies
    REQ ||--o{ SUB_QUAL : permits
    QUAL ||--o{ SUB_QUAL : qualifies
    REQ ||--o| FALLBACK : source
    REQ ||--o{ FALLBACK : target
    SHIFT_VERSION ||--o{ FALLBACK : version
    EMPLOYEE o|--o{ REQ : designated
```

Diagram labels: `SHIFT_DEF` = `shift_definitions`; `SHIFT_VERSION` = `shift_definition_versions`; `REQ` = `shift_staffing_requirements`; `PROF_ROLE` = `professional_roles`; `REQ_QUAL` = `shift_requirement_qualifications`; `QUAL` = `qualifications`; `SUB_QUAL` = `shift_requirement_substitute_qualifications`; `FALLBACK` = `shift_requirement_fallbacks`; `EMPLOYEE` = `employees`. It omits `created_by_user_id` foreign keys. Composite source/version and target/version FKs make both fallback requirements belong to the same referenced version. Requirement counts and the designated-employee check determine place cardinality; the database does not require every definition to have a version or every version to have a requirement.

#### `roster_months` — monthly team roster state

- Columns: `id bigint PK`; `month_start date NOT NULL`; `status varchar(16) NOT NULL DEFAULT 'draft'`; `revision integer NOT NULL DEFAULT 1`; `published_at timestamptz NULL`; `published_by_user_id bigint NULL`; `created_at`, `updated_at`.
- Keys/constraints: `UNIQUE (month_start)`; `CHECK (month_start = date_trunc('month', month_start)::date)`; `CHECK (status IN ('draft','published'))`; `CHECK (revision > 0)`; publisher FK restricts deletion.
- Relationships: one roster month may have zero or more dated shifts and employee planning inputs.
- Indexes: unique month lookup; `(status, month_start)` for management lists.
- Lifecycle: publish the month atomically; increment `revision` when roster content changes so stale shortage confirmation or generation input can be rejected. A month remains editable through 00:00 on the first following month in Europe/Bucharest, then is permanently read-only. Historical rows remain available as scheduling context. Roster ownership follows the occurrence start date (D-067); Q-003 does not settle payroll accounting.
- Knowledge: D-013, D-014, D-048; C-010; FUN-08, FUN-20–22. Slice 10.

#### `shift_occurrences` — dated shift interval

- Columns: `id bigint PK`; `roster_month_id bigint NOT NULL`; `shift_definition_version_id bigint NOT NULL`; `starts_at timestamptz NOT NULL`; `ends_at timestamptz NOT NULL`; `created_at`, `updated_at`.
- Keys/constraints: FKs restrict deletion; `CHECK (ends_at > starts_at)`; `UNIQUE (id, shift_definition_version_id)` supports the staffing-place version-consistency FKs; proposed `UNIQUE (roster_month_id, starts_at, shift_definition_version_id)`.
- Relationships: one occurrence belongs to one roster and one immutable definition version; it may have zero or more materialized staffing places.
- Indexes: `(roster_month_id, starts_at)`; `(starts_at, ends_at)` for time-window queries.
- Lifecycle: interval is stored as timezone-aware instants; local display and calendar calculations use Europe/Bucharest. It keeps its original definition version. `roster_month_id` refers to the month containing `starts_at`'s local roster date; actual start/end instants govern rest and overlap. Weekly/monthly cap accounting uses configured duration, unaffected by DST. Split configured hours at local week/month boundaries according to the local scheduled interval, preserving the configured total across all buckets (D-044, D-067, D-069).
- Knowledge: D-010, D-017, D-044, D-048; C-010; FUN-05, FUN-22, TW-03–06. Slice 3 / Slice 10.

#### `shift_occurrence_staffing_requirements` — occurrence-specific required-count snapshot

- Columns: `id bigint PK`; `shift_occurrence_id bigint NOT NULL`; `shift_definition_version_id bigint NOT NULL`; `shift_staffing_requirement_id bigint NOT NULL`; `effective_required_count smallint NOT NULL`; `created_at timestamptz NOT NULL DEFAULT now()`.
- Keys/constraints: composite FKs `(shift_occurrence_id, shift_definition_version_id)` and `(shift_staffing_requirement_id, shift_definition_version_id)` ensure the occurrence and configured requirement use the same version; `UNIQUE (shift_occurrence_id, shift_staffing_requirement_id)`; `CHECK (effective_required_count > 0)`.
- Relationships: one occurrence may snapshot zero or more configured requirements; each snapshot belongs to exactly one occurrence and one requirement from its version. A snapshot has zero or more staffing places.
- Indexes: unique occurrence/requirement index; `(shift_staffing_requirement_id, shift_definition_version_id)` and `(shift_occurrence_id, shift_definition_version_id)` support the composite FKs.
- Lifecycle: initialize `effective_required_count` from the version's configured `required_count`. When a designated Brancardier has recorded `Concediu`, replace the affected Brancardier place with exactly one additional Infirmier/Îngrijitor place, preserving the configured shared-care count. An unassigned Brancardier place remains a shortage and does not activate fallback. Materialize places against this snapshot. Draft edits update the snapshot and places in one roster-revision transaction; publication freezes the resulting count. The fallback changes shared-care staffing and does not create an assignment or add a general minimum.
- Knowledge: D-010, D-014, D-048; C-010; Q-019; FUN-05, FUN-08. Slice 3 / Slice 10.

#### `shift_staffing_places` — independently assignable position

- Columns: `id bigint PK`; `shift_occurrence_staffing_requirement_id bigint NOT NULL`; `place_number smallint NOT NULL`; `created_at timestamptz NOT NULL DEFAULT now()`.
- Keys/constraints: FK to `shift_occurrence_staffing_requirements (id)`; `UNIQUE (shift_occurrence_staffing_requirement_id, place_number)`; `CHECK (place_number > 0)`; a trigger rejects `place_number > effective_required_count` using the occurrence-specific snapshot, so fallback-generated places above the template count are valid when the fallback applies.
- Relationships: each place belongs to exactly one occurrence-specific requirement snapshot; a place has zero or more historical assignment rows and at most one current holder. The generation transaction creates numbered places `1..effective_required_count`.
- Indexes: unique snapshot/place-number index supports coverage counts and the snapshot FK.
- Lifecycle: place rows are generated from the selected version. Reconfiguration does not mutate published places. Current vacancies are represented by no current assignment row.
- Knowledge: D-010, D-023, D-048; C-010; FUN-05–08, FUN-14. Slice 3 / Slice 8.

#### `employee_roster_inputs` — date-specific availability and planned leave

- Columns: `id bigint PK`; `roster_month_id bigint NOT NULL`; `employee_id bigint NOT NULL`; `input_date date NOT NULL`; `input_kind varchar(32) NOT NULL`; `recorded_by_user_id bigint NOT NULL`; `created_at timestamptz NOT NULL DEFAULT now()`.
- Keys/constraints: FKs restrict deletion; `UNIQUE (roster_month_id, employee_id, input_date, input_kind)` allows distinct kinds to be recorded on one employee/date while preventing duplicate same-kind entries; partial unique `(employee_id, input_date) WHERE input_kind IN ('concediu','liber','eveniment')` ensures at most one of the three mutually exclusive leave categories per calendar date across roster months; `CHECK (input_kind IN ('available','declared_unavailability','concediu','liber','eveniment'))`.
- Relationships: employee has zero or more date-specific input rows in a roster month; each row is one typed planning input recorded by the Head Nurse.
- Indexes: `(roster_month_id, input_date, input_kind)` for generation; `(employee_id, input_date)` for eligibility and monthly payroll calculations.
- Lifecycle: rows are inputs before monthly generation. `Concediu`, `Liber` and `Eveniment` are mutually exclusive per employee/calendar date at both database and application validation levels. `declared_unavailability` remains a separate input category and is excluded from that leave-category uniqueness rule. Any one of these four conditions activates the approved designated-role substitution rule. Preserve the categories separately; no new payroll or working-hour behavior is inferred. These are the existing planned leave/availability concepts, not a separate substitute-absence mechanism. Availability edit permissions follow D-016/D-018; no new permission is granted.
- Knowledge: D-015–D-019, D-048–D-049; C-010; Q-008; FUN-03/04, HOSP-03/04. Slice 4.

#### `employee_shift_preferences` — preferred shift types

- Columns: `id bigint PK`; `roster_month_id bigint NOT NULL`; `employee_id bigint NOT NULL`; `preference_date date NOT NULL`; `shift_definition_id bigint NOT NULL`; `created_by_user_id bigint NOT NULL`; `created_at timestamptz NOT NULL DEFAULT now()`.
- Keys/constraints: FKs restrict deletion; `UNIQUE (employee_id, preference_date, shift_definition_id)`.
- Relationships: an employee may express preferences for a reusable shift definition on a date; a later definition version retains the same preference target.
- Indexes: `(roster_month_id, preference_date, employee_id)` for generation; `(shift_definition_id, preference_date)` for definition-based preference lookup and FK actions.
- Lifecycle: update/remove as planning input before generation. Preferences refer to the stable reusable definition, not an implementation version; no priority or scoring is stored because preference weighting is not specified.
- Knowledge: D-016, D-018; C-010; FUN-03/06. Slice 4.

#### `assignment_history` — current and past holders for each place

- Columns: `id bigint PK`; `shift_staffing_place_id bigint NOT NULL`; `employee_id bigint NOT NULL`; `eligibility_snapshot jsonb NOT NULL`; `shift_starts_at timestamptz NOT NULL`; `shift_ends_at timestamptz NOT NULL`; `change_kind varchar(24) NOT NULL`; `reason text NULL`; `changed_by_user_id bigint NULL`; `valid_from timestamptz NOT NULL DEFAULT now()`; `valid_to timestamptz NULL`.
- Keys/constraints: FKs restrict deletion; `CHECK (shift_ends_at > shift_starts_at)`; `CHECK (valid_to IS NULL OR valid_to >= valid_from)`; `CHECK (jsonb_typeof(eligibility_snapshot) = 'object')`; `CHECK (change_kind IN ('initial','manual','swap','transfer','replacement'))`; `CHECK (change_kind = 'initial' OR reason IS NOT NULL)`; partial unique index on `shift_staffing_place_id WHERE valid_to IS NULL` ensures one current holder per place; GiST exclusion constraint `EXCLUDE USING gist (employee_id WITH =, tstzrange(shift_starts_at, shift_ends_at, '[)') WITH &&) WHERE (valid_to IS NULL)` prevents overlapping current assignments to the same employee, including concurrent writes on different places. The `btree_gist` extension provides equality support. A database trigger copies the immutable occurrence interval into this assignment snapshot.
- Relationships: one staffing place has zero or more chronological holders; an employee can hold many assignments over time. `eligibility_snapshot` has the shape `{"professional_role_code":"...","qualification_codes":["..."]}` and stores the role and qualification codes held at assignment time; it is immutable evidence, not the current source for eligibility checks.
- Indexes: partial current-holder unique index; GiST exclusion index for current interval conflicts; `(employee_id, valid_from DESC)`; `(shift_staffing_place_id, valid_from DESC)`.
- Lifecycle: changes close the current row and insert a new row in one transaction. Historical rows and their eligibility snapshots are append-only and never deleted. The snapshot contains only role and qualification codes, not a second employee profile or permission record. `reason` records why each changed assignment changed; the initial assignment is not a change. Current eligibility uses current employee records.
- Knowledge: D-023–D-025, D-029, D-041, D-048; C-010; FUN-07, FUN-14/15. Slice 8 / Slices 11–13.

```mermaid
erDiagram
    ROSTER ||--o{ OCCURRENCE : contains
    SHIFT_VERSION ||--o{ OCCURRENCE : version
    OCCURRENCE ||--o{ OCC_REQ : snapshots
    SHIFT_VERSION ||--o{ OCC_REQ : version
    REQ ||--o{ OCC_REQ : configured
    OCC_REQ ||--o{ PLACE : has
    ROSTER ||--o{ INPUT : inputs
    EMPLOYEE ||--o{ INPUT : subject
    ROSTER ||--o{ PREFERENCE : preferences
    EMPLOYEE ||--o{ PREFERENCE : prefers
    SHIFT_DEF ||--o{ PREFERENCE : type
    PLACE ||--o{ ASSIGNMENT : history
    EMPLOYEE ||--o{ ASSIGNMENT : assigned
```

Diagram labels: `ROSTER` = `roster_months`; `OCCURRENCE` = `shift_occurrences`; `SHIFT_VERSION` = `shift_definition_versions`; `OCC_REQ` = `shift_occurrence_staffing_requirements`; `REQ` = `shift_staffing_requirements`; `PLACE` = `shift_staffing_places`; `INPUT` = `employee_roster_inputs`; `EMPLOYEE` = `employees`; `PREFERENCE` = `employee_shift_preferences`; `SHIFT_DEF` = `shift_definitions`; `ASSIGNMENT` = `assignment_history`. It omits roster publisher, input recorder, preference recorder and assignment changer foreign keys. Composite FKs on `OCC_REQ` ensure its configured requirement and occurrence share a version. A place may have zero or more history rows; the partial unique current-holder index limits it to at most one open history row.

### Swaps, transfers and chains — Slices 11–13

#### `shift_change_offers` — named/open swap or illness transfer offer

- Columns: `id bigint PK`; `offered_by_employee_id bigint NOT NULL`; `offered_assignment_id bigint NOT NULL`; `offer_kind varchar(16) NOT NULL`; `named_recipient_employee_id bigint NULL`; `status varchar(16) NOT NULL DEFAULT 'open'`; `created_at timestamptz NOT NULL DEFAULT now()`; `closed_at timestamptz NULL`.
- Keys/constraints: FKs restrict deletion; `CHECK (offer_kind IN ('swap','illness_transfer'))`; `CHECK (status IN ('open','closed'))`; illness-only transfer validation is enforced by the application.
- Relationships: one offer references the assignment offered and may receive zero or more proposals.
- Indexes: `(status, created_at)` for the marketplace; `(named_recipient_employee_id, status)`; offered assignment index.
- Lifecycle: an offer never changes the assignment itself. Close on approval, withdrawal, expiry or invalidation; exact lifecycle events remain in the proposal record. D-041 expires unapproved changes at affected shift start.
- Knowledge: D-023, D-025, D-041; C-010; FUN-09–14. Slice 11.

#### `shift_change_proposals` — one candidate response to an offer

- Columns: `id bigint PK`; `offer_id bigint NOT NULL`; `proposed_by_employee_id bigint NOT NULL`; `status varchar(16) NOT NULL`; `submitted_at timestamptz NOT NULL DEFAULT now()`; `reviewed_by_user_id bigint NULL`; `reviewed_at timestamptz NULL`; `decision_note text NULL`.
- Keys/constraints: FKs restrict deletion; status check for `pending`, `approved`, `rejected`, `expired`, `withdrawn`, `invalidated`; proposed partial unique index allows only one pending proposal for an offer/employee.
- Relationships: one offer may have zero or more proposals; a proposal may have zero or more participant, leg and consent rows while being assembled.
- Indexes: `(offer_id, status)`; `(proposed_by_employee_id, submitted_at DESC)`; partial unique pending proposal index.
- Lifecycle: proposal rows retain decisions and cannot be deleted. A well-formed conflict returns 409 and does not create a pending proposal.
- Knowledge: D-023–D-025, D-041; C-010; FUN-09–14, TECH-04. Slice 11.

#### `shift_change_participants` — proposal participants and consent

- Columns: `proposal_id bigint NOT NULL`; `employee_id bigint NOT NULL`; `consented_at timestamptz NULL`.
- Keys/constraints: composite `PRIMARY KEY (proposal_id, employee_id)`; FKs restrict deletion.
- Relationships: proposal↔employee many-to-many; a proposal may have zero or more participants before submission.
- Indexes: employee index for inbox and consent checks.
- Lifecycle: retain consent time with proposal history. Every participant in a chain must consent before Head Nurse approval. Q-015 still governs renewed consent after later invalidation.
- Knowledge: D-025, Q-015; C-010; TW-01/02/09. Slice 12.

#### `shift_change_legs` — staffing places changed by a proposal

- Columns: `id bigint PK`; `proposal_id bigint NOT NULL`; `leg_number smallint NOT NULL`; `shift_staffing_place_id bigint NOT NULL`; `from_employee_id bigint NOT NULL`; `to_employee_id bigint NOT NULL`.
- Keys/constraints: FKs restrict deletion; `UNIQUE (proposal_id, leg_number)`; `UNIQUE (proposal_id, shift_staffing_place_id)`; `CHECK (leg_number > 0)`.
- Relationships: a proposal may have zero or more assignment legs before submission; a direct swap uses two place changes, a transfer one, and a chain has changes across its participants.
- Indexes: `(shift_staffing_place_id)` for conflict/locking and FK indexes.
- Lifecycle: immutable after submission; approval applies all legs atomically to `assignment_history`. The application enforces the maximum of three participants and validates every link and resulting roster.
- Knowledge: D-023–D-025, D-044; C-010; TW-01–07, TECH-01/04. Slice 11 / Slice 12.

#### `reported_absences` — reported inability to work an assignment

- Columns: `id bigint PK`; `assignment_history_id bigint NOT NULL`; `recorded_by_user_id bigint NOT NULL`; `recorded_at timestamptz NOT NULL DEFAULT now()`.
- Keys/constraints: FKs restrict deletion; unique assignment reference to avoid duplicate active reports for the same holder record.
- Relationships: one assignment holder can have a reported absence; a report may have replacement chains.
- Indexes: unique assignment FK; `(recorded_at DESC)` for review.
- Lifecycle: record the report for attendance/payroll. It does not start a replacement chain automatically. This table is not used to activate Head Nurse/registrar substitution; those use pre-generation roster inputs.
- Knowledge: D-025, D-029; C-010; FUN-15. Slice 13.

#### `replacement_chains` — persistent ordered search for emergency cover

- Columns: `id bigint PK`; `reported_absence_id bigint NOT NULL`; `chain_number integer NOT NULL`; `started_by_user_id bigint NOT NULL`; `status varchar(16) NOT NULL`; `started_at timestamptz NOT NULL DEFAULT now()`; `closed_at timestamptz NULL`.
- Keys/constraints: FKs restrict deletion; `UNIQUE (reported_absence_id, chain_number)`; positive chain number; status check for `open`, `paused`, `closed`.
- Relationships: one report may have zero or more sequential chains; one chain may have zero or more ordered offers.
- Indexes: `(status, started_at)` for workers; report FK.
- Lifecycle: persist state across worker restart. A later search is a new chain. The Head Nurse starts it separately from reporting absence.
- Knowledge: D-025; C-010; FUN-15, TECH-05. Slice 13.

#### `replacement_offers` — one ordered candidate offer

- Columns: `id bigint PK`; `replacement_chain_id bigint NOT NULL`; `candidate_employee_id bigint NOT NULL`; `sequence_number integer NOT NULL`; `status varchar(16) NOT NULL`; `offered_at timestamptz NOT NULL`; `deadline_at timestamptz NOT NULL`; `responded_at timestamptz NULL`.
- Keys/constraints: FKs restrict deletion; `UNIQUE (replacement_chain_id, sequence_number)`; `CHECK (deadline_at > offered_at)`; partial unique active offer per chain where status is `offered`.
- Relationships: chain has ordered candidate offers; each candidate may receive multiple offers over time.
- Indexes: `(status, deadline_at)` for timeout processing; `(candidate_employee_id, status)`.
- Lifecycle: unanswered offers expire after 10 minutes; at most one offer is active per chain. A final approval revalidates the candidate before updating assignment history.
- Knowledge: D-025, D-044; C-010; FUN-15, TECH-05. Slice 13.

```mermaid
erDiagram
    ASSIGNMENT ||--o{ OFFER : offered
    EMPLOYEE ||--o{ OFFER : offers
    EMPLOYEE o|--o{ OFFER : recipient
    OFFER ||--o{ PROPOSAL : proposals
    EMPLOYEE ||--o{ PROPOSAL : proposes
    PROPOSAL ||--o{ PARTICIPANT : participants
    EMPLOYEE ||--o{ PARTICIPANT : joins
    PROPOSAL ||--o{ LEG : changes
    PLACE ||--o{ LEG : place
    EMPLOYEE ||--o{ LEG : from
    EMPLOYEE ||--o{ LEG : to
    ASSIGNMENT ||--o| ABSENCE : report
    ABSENCE ||--o{ CHAIN : starts
    CHAIN ||--o{ REPLACEMENT_OFFER : orders
    EMPLOYEE ||--o{ REPLACEMENT_OFFER : candidate
```

Diagram labels: `ASSIGNMENT` = `assignment_history`; `OFFER` = `shift_change_offers`; `EMPLOYEE` = `employees`; `PROPOSAL` = `shift_change_proposals`; `PARTICIPANT` = `shift_change_participants`; `LEG` = `shift_change_legs`; `PLACE` = `shift_staffing_places`; `ABSENCE` = `reported_absences`; `CHAIN` = `replacement_chains`; `REPLACEMENT_OFFER` = `replacement_offers`. It omits the absence reBrancardier, proposal reviewer and chain-starter audit-user foreign keys. Proposal participants, legs and replacement offers may be empty while a workflow is being built; the application validates completeness at submission or approval.

### Attendance, payroll and in-app notification — Slices 14–15

#### `attendances` — actual and estimated clock-in/out timestamps (Slice 14 implemented)

- Columns: `id bigint PK`; `employee_id bigint NOT NULL`; `roster_assignment_id bigint NOT NULL` (stable source identifier without a cascading FK); `monthly_roster_id bigint NOT NULL`; `roster_version integer NOT NULL`; `shift_occurrence_id bigint NOT NULL`; `place_key varchar(128) NOT NULL`; `assignment_snapshot jsonb NOT NULL`; scheduled, actual and verification timestamps; `clock_out_estimated`, `verified`; `version integer`; timestamps.
- Keys/constraints: unique `roster_assignment_id`; employee and verifier FKs restrict deletion. Source assignment and roster IDs/versions are retained even when a roster edit replaces its assignment row.
- Relationships: one employee has many attendance records; a source assignment has zero or one attendance record.
- Indexes: unique source assignment; `(employee_id, scheduled_starts_at)`; scheduled-end and missing-clock-out lookup.
- Lifecycle: clock-in/out uses the signed-in employee's own published assignment. A missing clock-out is estimated at scheduled end and flagged for Head Nurse verification under D-081; no record is created when both timestamps are missing. Head Nurse corrections append before/after values and actor/time/version in `attendance_corrections`. Logical employee removal preserves attendance.
- Knowledge: D-021, D-028, D-042–D-043, D-081, D-099; FUN-16. Q-013 hospital confirmation of code-based attendance remains open; Q-006 missed-clock-out behavior is confirmed.

#### `attendance_codes` — encrypted shared numeric-code state (Slice 14 implemented)

- Columns: singleton `id smallint PK`; `encrypted_code text`; keyed `code_hash char(64)`; `local_date date`; timestamps.
- Lifecycle: code storage is encrypted and code validation compares keyed hashes. A row lock serializes Admin changes, daily Europe/Bucharest rotation and clock requests. Only Admin receives the code in API responses. The code is not written to application logs. This is prototype behavior under Q-013.

#### `attendance_corrections` — append-only correction history (Slice 14 implemented)

- Columns: `id bigint PK`; `attendance_id bigint NOT NULL`; `attendance_version integer NOT NULL`; `previous_values jsonb`; `replacement_values jsonb`; `actor_user_id bigint NOT NULL`; `created_at`.
- Keys/constraints: attendance and actor FKs restrict deletion; index `(attendance_id, id)`.
- Lifecycle: timestamp or verification changes increment attendance version and add a correction row. Pontaj snapshots retain the source version and detect drift before approval; submitted and approved reports lock attendance changes.

#### `attendance_absences` — reported absence against a published assignment (Slice 14 implemented)

- Columns: `id bigint PK`; `employee_id bigint NOT NULL`; `roster_assignment_id bigint NOT NULL`; monthly roster ID/version, shift occurrence ID and place key; `assignment_snapshot jsonb NOT NULL`; `reported_by_user_id bigint NOT NULL`; reported and standard timestamps.
- Keys/constraints: unique `roster_assignment_id`; employee and reporting-user FKs restrict deletion.
- Lifecycle: Head Nurse records the report; this table does not start a replacement chain (D-029).

#### `payroll_reports` — monthly calculation and Head Doctor approval

- Columns: `id bigint PK`; `roster_month_id bigint NOT NULL`; `status varchar(16) NOT NULL`; `generated_by_user_id bigint NOT NULL`; `generated_at timestamptz NOT NULL DEFAULT now()`; `approved_by_user_id bigint NULL`; `approved_at timestamptz NULL`.
- Keys/constraints: FK to roster month; proposed unique `(roster_month_id)` for one approved/current report per month; status check `draft`, `approved`.
- Relationships: one report may have zero or more employee summary lines; Head Doctor approval is recorded on the report.
- Indexes: unique roster month; status/date for workflow list.
- Lifecycle: report values are snapshots used for review; do not overwrite an approved report. Regeneration/version history can be added if approved workflow requires it. This table does not add payment or deduction records.
- Knowledge: D-013, D-021–D-022; C-010; FUN-17–19, HOSP-01/05. Slice 15.

#### `payroll_report_lines` — planned/actual employee totals

- Columns: `id bigint PK`; `payroll_report_id bigint NOT NULL`; `employee_id bigint NOT NULL`; `planned_hours numeric(7,2) NOT NULL`; `actual_hours numeric(7,2) NOT NULL`; `difference_hours numeric(7,2) NOT NULL`; `morning_shifts integer NOT NULL DEFAULT 0`; `afternoon_shifts integer NOT NULL DEFAULT 0`; `night_shifts integer NOT NULL DEFAULT 0`; `shift_premium_eligible boolean NOT NULL`.
- Keys/constraints: FKs restrict deletion; `UNIQUE (payroll_report_id, employee_id)`; nonnegative shift counts; `CHECK (difference_hours = actual_hours - planned_hours)`.
- Relationships: one report has one line per included employee.
- Indexes: report FK; employee FK.
- Lifecycle: snapshot preserves reviewed values. No premium amount, overtime total, 12-hour payroll conversion or payment/deduction field is proposed while Q-014 remains open. Leave input categories remain available to approved calculations.
- Knowledge: D-012, D-021–D-022; C-010; FUN-17–19, HOSP-01/05. Slice 15.

#### `user_notifications` — persisted in-app notifications

- Columns: `id bigint PK`; `recipient_user_id bigint NOT NULL`; `notification_type varchar(64) NOT NULL`; `payload jsonb NOT NULL`; `created_at timestamptz NOT NULL DEFAULT now()`; `read_at timestamptz NULL`.
- Keys/constraints: recipient FK restricts deletion.
- Relationships: one user has many notifications.
- Indexes: `(recipient_user_id, read_at, created_at DESC)` for inbox retrieval.
- Lifecycle: Reverb delivers changes in real time; this table stores in-app records. Only notifications with approved recipients/content are emitted. Q-015/Q-016 still restrict unspecified warning/publication notifications.
- Knowledge: D-003, D-023–D-025; C-010; FUN-08/11/15, TECH-03, Q-015/Q-016. Slices 10–13.

#### `holiday_calendar_years` — successful yearly holiday imports

- Columns: `year smallint PK`; `refreshed_at timestamptz NOT NULL`.
- Keys/constraints: one marker per year, including a valid year with no public holiday rows.
- Relationships: one imported year has many `legal_holidays`.
- Lifecycle: refresh explicitly through the backend Artisan command; replace a year and its dates atomically only after the complete provider response validates. Failed refreshes preserve the last successful import.
- Knowledge: C-011, C-012. Slice 3B.

#### `legal_holidays` — imported Romanian public holidays

- Columns: `holiday_date date PK`; `year smallint NOT NULL`; `name varchar NOT NULL`; `provider_name varchar NOT NULL`.
- Keys/constraints: holiday date is unique; year references `holiday_calendar_years` with cascade delete.
- Relationships: read by calendar classification and roster calculations; no employee or shift FK.
- Indexes: primary key supports date lookup; `year` supports atomic year refresh.
- Lifecycle: populated from the validated national/public records under C-012. `name` is a Romanian mapping where available; `provider_name` preserves the source label for fallback/display.
- Knowledge: D-044, D-058; C-011, C-012. Slice 3B.

#### `hospital_closure_periods` — inclusive hospital closure ranges

- Columns: `id bigint PK`; `start_date date NOT NULL`; `end_date date NOT NULL`; `created_by_user_id bigint NOT NULL`; timestamps.
- Keys/constraints: creator FK restricts deletion; `CHECK (end_date >= start_date)`; GiST exclusion constraint over the inclusive `daterange(start_date, end_date, '[]')` prevents overlap, including concurrent writes and shared boundaries.
- Relationships: created by one Head Nurse; dates overlay calendar metadata but have no shift FK.
- Indexes: GiST range index supports overlap exclusion.
- Lifecycle: creation/edit warns when dated occurrences intersect; closure changes never mutate occurrences. Delete removes only the overlay.
- Knowledge: D-058; C-011. Slice 3B.

```mermaid
erDiagram
    ASSIGNMENT ||--o| ATTENDANCE : attendance
    ROSTER ||--o| PAYROLL : report
    PAYROLL ||--o{ PAYROLL_LINE : lines
    EMPLOYEE ||--o{ PAYROLL_LINE : employee
    USER ||--o{ NOTIFICATION : receives
```

Diagram labels: `ASSIGNMENT` = `assignment_history`; `ATTENDANCE` = `attendance_records`; `ROSTER` = `roster_months`; `PAYROLL` = `payroll_reports`; `PAYROLL_LINE` = `payroll_report_lines`; `EMPLOYEE` = `employees`; `USER` = `users`; `NOTIFICATION` = `user_notifications`. It omits payroll audit-user foreign keys. A report may have zero or more lines because the proposed constraints do not require it to be populated before approval.

### Existing framework tables (not product tables)

The deployed `create_users_table` migration remains unchanged. A subsequent migration adds `users.application_role` with a fixed-role check and no default, after checking that the users table is empty. On rollback, Laravel reverts the dependent product-table migration first; the application-role migration then takes an exclusive table lock and refuses rollback if accounts remain, preserving their role assignments. The product migrations create `professional_roles`, `qualifications`, `employees`, `employee_qualifications`, `employee_contracts`, `shift_definitions`, `shift_definition_versions`, `shift_staffing_requirements`, `shift_staffing_requirement_qualifications`, `shift_occurrences` and `shift_occurrence_places`. D-010 defaults are seeded without an account; their creator fields are nullable only for those seeded system records. User-created versions record their Head Nurse. Version uniqueness is `(shift_definition_id, version_number)`, so repeated saves may share `effective_from`. The migrations also provide Laravel's `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches` and `failed_jobs` tables. Only `users` and `sessions` are reused for product authentication. Product tables do not count framework tables toward COM-03. `password_reset_tokens` is retained only if the eventual approved recovery workflow uses it; no reset flow is proposed by this schema. PostgreSQL-backed Laravel queue tables remain framework infrastructure (D-003).

## How the model supports the workflows

### Configuration and dated shifts

The weekday/weekend shift definitions are reusable. Each definition version stores fixed local times, day class and reporting classification, plus configurable role/count and qualification requirements. D-010 values seed the five fixed patterns. Zero-count requirement rows have no assignable places. Each dated occurrence references one exact version; `shift_occurrence_places` rows are generated from that version and point to the source role requirement. A later version does not rewrite published or earlier occurrences. Saving configuration switches affected future draft occurrences atomically and preserves place IDs for matching role/place-number pairs. The calendar provider is a separate dependency; without it, occurrence creation and calendar reads return `503` rather than guessing a weekday.

### Substitution, availability and fallback

The approved substitution behavior remains independent of configuration: recorded unavailability and the matching fixed qualification are required before the designated Head Nurse or registrar may be replaced; an unassigned place alone never enables substitution. The Slice 3A staffing resolver consumes recorded-state inputs and reports a shortage when eligible cover is missing. It creates neither assignments nor absence records. Automatic occurrence creation skips closure dates; manual occurrences on closure dates are allowed. The 5A shared validator checks all supplied occurrences normally, while automatic closure filtering belongs to 5B (D-058, D-070).

If no eligible substitute exists, the place remains a shortage. When an assigned Brancardier has recorded `Concediu`, the Slice 3A staffing resolver removes that affected Brancardier place and adds exactly one Infirmier/Îngrijitor place for new versions, preserving the configured shared-care count. Historical versions retain their role-specific behavior. Unassigned Brancardier places remain shortages and do not activate fallback; a zero configured count has no place to replace. This is not a two-Infirmier minimum.

An unexpected Head Nurse or registrar absence reported after publication is not a new pre-generation activation input under D-048. An employee with the matching fixed substitute qualification may fill the place through the existing emergency replacement chain (D-065). This does not change pre-generation activation conditions or add any other trigger or fallback behavior.

### Assignments, exchanges and the twist

Each assignment belongs to exactly one `shift_staffing_place`; a shift with several role requirements therefore remains one dated interval with separate assignments by role. `assignment_history` holds one current row per place and keeps prior holders, change type and reason. Swap/transfer proposals have participants and one or more place-specific legs. Approval applies every leg atomically. A chain can contain up to three participants and is validated as a whole roster; candidate role, qualification, availability, rest, consecutive-day and hour constraints are evaluated for each changed place and all affected assignments. Emergency offers are persisted and ordered so timeout/restart behavior survives a worker restart.

### API responses

Roster and shift responses should represent `staffing_requirements[]`; each configured requirement includes one professional role, configured count, required qualification names and its occurrence-specific `effective_required_count` and `places[]`. A place reports its assignment or vacancy and its eligible substitute qualifications. When the Brancardier `Concediu` fallback applies, the affected Brancardier place is replaced by one additional shared-care place and the configured shared-care count is preserved. An unassigned Brancardier place remains a vacancy and does not activate fallback. Generation, publication shortages, manual staffing edits, swaps, transfers, chains and emergency replacements refer to place IDs. Employee-facing payloads still expose only the approved colleague fields. No `shift.required_professional_role` singular field should represent an entire multi-role shift.

## Dec 13 minimum coherent product subset

The checkpoint needs working authentication/protected access and at least six related product tables; the Laravel `users` table is reused for authentication but is not counted toward the product-table minimum. A focused first subset is:

1. `professional_roles` — roster-role catalogue.
2. `employees` — staff profiles linked to user accounts and professional roles.
3. `qualifications` — shared qualification catalogue.
4. `employee_qualifications` — many-to-many employee qualification link.
5. `employee_contracts` — contracted weekly hours, with non-overlapping effective periods.
6. `shift_definitions` — reusable shift identity, linked to the account that created it.
7. `shift_definition_versions` — versioned shift times and classifications.
8. `shift_staffing_requirements` — role-specific counts linked to those versions.

The December 13 checkpoint initially used these eight product tables. Slice 3A has since added the approved requirement-qualification link and dated shift occurrence/place tables, without adding roster generation, assignments or publication workflows. The additional schema and its current lifecycles are documented above and in D-058/C-011.

## Migration dependency order

1. `users` and the existing framework auth/session tables (reuse; do not recreate framework tables).
2. `professional_roles`, then `employees`.
3. Enable PostgreSQL `btree_gist` before creating contract-period or current-assignment exclusion constraints.
4. `qualifications`, then `employee_qualifications` and `employee_contracts`.
5. `shift_definitions`, `shift_definition_versions`, `shift_staffing_requirements`, requirement-qualification links, then dated `shift_occurrences` and `shift_occurrence_places` (Slice 3A).
6. `roster_months`, occurrence-specific requirement snapshots and later assignment/place workflows.
7. `employee_roster_inputs`, `employee_shift_preferences`.
8. `holiday_calendar_years`, then `legal_holidays`, and `hospital_closure_periods` (Slice 3B).
9. `assignment_history`.
10. `shift_change_offers`, `shift_change_proposals`, `shift_change_participants`, `shift_change_legs`.
11. `reported_absences`, `replacement_chains`, `replacement_offers`.
12. `attendance_records`.
13. `payroll_reports`, `payroll_report_lines`, `user_notifications`.

Each implementation slice should add only the migrations it needs, in this dependency order. This list is not authorization to create migrations.

## Integrity, concurrency, security and historical-data risks

- A database FK cannot by itself enforce that an employee satisfies a requirement's professional role, substitute qualification, availability, rest or whole-roster hours. One shared validator must enforce these on generation, manual changes, swaps, chains and replacements. Lock affected employee rows during validation so rest and one-shift-per-day rules cannot race across places. The GiST exclusion constraint blocks overlapping current intervals even under concurrent operations; the place partial unique index blocks two current holders for one place.
- Concurrent approvals can race. Lock roster/revision, offer/proposal, affected staffing-place and employee rows in one transaction; exclusion and uniqueness constraints are backstops, not a substitute for whole-roster revalidation.
- A config version must be immutable after use. Mutating a referenced requirement would silently alter historical roster meaning. New versions plus occurrence references avoid that; published place requirements remain frozen.
- `employee_roster_inputs` retains `Concediu`, `Liber`, `Eveniment` and declared unavailability separately. Collapsing them would lose payroll/working-hour meaning. The exact category formulas remain governed by approved rules and Q-014, not inferred here.
- Employee professional-role and qualification edits change current eligibility but do not rewrite historical assignments. The proposed immutable `eligibility_snapshot` on each assignment records role and qualification codes at that moment without adding temporal profile/qualification-history tables. It is not used for current validation.
- Never cascade-delete account, employee, qualification, shift-version, staffing-place or assignment-history rows referenced by published schedules, swaps, attendance or payroll. Restrict deletion and retain business history.
- Validate all client-provided IDs and fields server-side. Do not serialize contract hours, leave categories, password hashes, or other employment data into employee-facing roster/marketplace payloads.
- `Q-003` is answered for roster ownership by D-067; it does not resolve payroll accounting. `Q-006` affects attendance correction history. `Q-013` affects attendance-code handling. `Q-014` affects payroll/overtime semantics. Keep unresolved behavior out of migrations.

## Future acceptance tests

These tests belong with the relevant implementation slices; they are design acceptance criteria, not present tests.

### Configuration and history — Slice 3 / Slice 10

- Seed a weekday morning definition with several role/count requirements and verify one dated occurrence has one time interval and separate places for each role.
- Reject a designated-employee requirement with a count other than one; confirm it generates exactly place number 1.
- Reject a staffing place whose occurrence and requirement use different definition versions, and reject a place number greater than its requirement count.
- Change a definition to a new version. A newly created occurrence uses the new version; an already-created draft and a published occurrence retain their old version and place counts. An existing draft changes only after an explicit edit.
- Confirm D-010 counts live in seed/config rows. Editing those rows through an unauthorized role is denied; do not grant any other role count/definition editing permissions by inference (Q-019).
- Confirm the Brancardier fallback replaces an assigned Brancardier place when recorded `Concediu` with exactly one additional shared Infirmier/Îngrijitor place, preserving the configured shared-care count. An unassigned place remains a shortage and does not trigger fallback.
- Reject a fallback whose Brancardier source and aide target requirements belong to different shift-definition versions.
- With the Brancardier assigned but on recorded `Concediu`, verify the affected place is replaced by one additional shared-care place. Verify that an unassigned Brancardier place remains a shortage and does not trigger that replacement; publication shortage confirmation follows D-014.
- Seed 40-hour weekly contracts for the Brancardier and registrar, and verify those contract values remain distinct from the 48-hour scheduled-hours limit. Do not infer that contract hours are an additional schedule cap or determine payroll treatment.
- Concurrently insert overlapping employee contracts and confirm the PostgreSQL exclusion constraint rejects the overlap; allow adjacent non-overlapping periods.

### Designated-role substitution — Slice 4 / Slice 5 / Slice 8 / Slices 11–13

For **each** of the two designated roles—Head Nurse and registrar—test all four activation inputs independently:

| Input on designated employee/date | Expected behavior |
|---|---|
| `concediu` | The designated employee is unavailable; only an available employee with the matching substitute qualification may fill the place. |
| `liber` | Same activation and eligibility checks. |
| `eveniment` | Same activation and eligibility checks. |
| `declared_unavailability` | Same activation and eligibility checks. |

For both roles also verify:

- Without one of the recorded unavailability inputs, the designated employee must fill the place even if other employees have the substitute qualification.
- The designated employee being unassigned does not activate substitution.
- A substitute without the matching qualification is rejected; a qualified substitute who is unavailable or violates any other approved schedule rule is also rejected.
- If the designated employee is unavailable and no eligible substitute exists, generation/publication reports a staffing shortage; manual edits, swaps, chains and replacements cannot assign an unqualified employee to clear it.
- The qualification link does not change professional role or application role.
- The same conditions run through generation, manual assignment, direct swap/transfer, every chain leg, and emergency offer acceptance plus final approval.
- The four input categories remain distinguishable in stored data and downstream calculations.
- Store multiple distinct availability/leave input kinds on the same employee/date without collapsing their categories; duplicate same-kind rows are rejected.
- Reject every pair among `concediu`, `liber` and `eveniment` for one employee/calendar date at both the database-index and application-validation levels, including dates referenced through different roster months. Keep `declared_unavailability` separately representable and outside this leave-category exclusion; do not add payroll behavior.
- Confirm `declared_unavailability` remains a separate input, is not included in the three-category exclusivity check, and independently activates substitution.
- Permit post-publication qualification substitution for an unexpected Head Nurse or registrar absence only through the existing emergency replacement chain, subject to D-025 and D-065.

### Brancardier fallback — Slice 3 / Slice 5

- When the designated Brancardier has recorded `Concediu`, replace the affected Brancardier place with one additional Infirmier/Îngrijitor place and preserve the configured shared-care count.
- A merely unassigned Brancardier place remains a shortage and does not trigger fallback; a zero-count configuration has no place to replace.
- The fallback applies only to the affected Brancardier place and does not establish a general two-Infirmier minimum or use either substitute qualification.

### Other boundaries

- Swap/chain approval is atomic under concurrent requests, and only one current holder exists per staffing place.
- Concurrent operations assigning one employee to overlapping shifts on different staffing places are rejected by the database exclusion constraint. Non-overlap rest and one-shift-per-day rules are revalidated while locking the employee's affected roster assignments.
- Changing a professional role or qualification after assignment leaves that assignment's immutable eligibility snapshot unchanged.
- A preferred shift remains attached to its reusable definition after a new definition version is created.
- Attendance rejects a clock-out earlier than its clock-in and permits an open record with a clock-in and no clock-out.
- Availability, rest, night, weekly/monthly limits and qualifications are rechecked against the entire affected roster.
- Published employee views expose assigned colleagues but do not expose draft/vacancy details to unauthorized roles.
- Attendance schema and behavior are implemented under the approved Prezență backend plan. `AttendanceTest.php` and schema coverage include code rotation, overnight/month boundaries, daylight-saving offsets, provenance, estimates and authorization; PHPUnit execution remains unverified because Composer dependencies were unavailable in this worktree. Q-013 remains open for hospital confirmation, while Q-006's missed-clock-out behavior is confirmed under D-081. Payroll and Pontaj remain out of scope.

## Knowledge used

| Repository entry | What it contributes |
|---|---|
| `AGENTS.md` | Fixed workflow, role IDs, security/deletion rules, ledger gate and release boundaries. |
| `README.md`, `CONTEXT.md`, `docs/brief.md` | Product scope, one-department vocabulary, separation of professional/application roles and original P47 requirements. |
| `docs/DAILY-PLAN.md`, `docs/agents/plans/p47-implementation-roadmap.md` | Slice boundaries, Dec 13 schema subset, future feature dependencies and evidence requirements. |
| D-002–D-005 | Sanctum sessions, PostgreSQL, REST/types/tests and rule-based scheduling. |
| D-010, D-012–D-019 | Shift patterns, staffing baseline, leave, availability, night limits and hard unavailable dates. |
| D-021–D-025 | Payroll comparisons, publication responsibility, marketplace, approval and emergency chains. |
| D-026–D-040 | Account provisioning, fixed role duties, employee roles and qualification permissions. |
| D-041–D-044 | Expiry, attendance-code prototype and whole-roster rest/hour constraints. |
| D-045–D-048 | Confirmed screen inventory, production roster seed, design identity and versioned multi-role staffing/substitution. |
| C-010 | Current API contract for roles, staffing, substitution, staff profiles, qualifications and contract-hour statuses. |
| Q-006, Q-013–Q-017, Q-019 | Remaining attendance, permission, payroll, chain-notice and evidence boundaries. Q-003 is answered for roster ownership only; Q-008 is answered and D-065 governs post-publication substitution. |
| `INTERVIEW.md:18-58,72-103,118-127,160-198,252-268` | Interviewed shift patterns, staffing, substitutes, Brancardier fallback, time rules, swaps, emergency cover and payroll input. |
| `docs/API.md`, `docs/agents/BUSINESS-RULES.md` | Endpoint visibility, error behavior, assignment history, approval and whole-roster constraints. |
| `backend/database/migrations/` | The deployed users migration, Laravel framework tables, implemented Slice 1 product schema and Slice 5C roster lifecycle persistence. |
| `docs/design/DESIGN.md`, `docs/design/registry.yaml` | Approved screen inventory/visual guardrails; design references do not grant database permissions. |

## Implemented Slice 5C persistence

The implementation adds five lifecycle tables without replacing the existing dated-occurrence and configured-place tables. `monthly_rosters` stores the first local day of the month, `empty`/`draft`/`published` state, a monotonically increasing version, stale flag, latest solver input fingerprint and publication timestamp. A unique month key provides the serialization row used by concurrent lifecycle/input mutations.

`roster_generation_runs` stores append-only run numbers and solver evidence: fingerprint, pinned solver identity, status, proof flag, boundary-context completeness, elapsed time, vacancy list, validator findings, and actor/time provenance. `roster_assignments` links the monthly roster and occurrence to a stable text `place_key`, nullable employee and source (`generated`, `manual`, `preserved`, `imported`). The text key represents both integer configured place IDs and deterministic fallback-place IDs without creating fallback places inside the validator. A response derives `requires_review` from an assigned employee's logical-removal timestamp and whether the occurrence has started; it does not rewrite the assignment or persist a redundant flag. `monthly_rosters.source_provenance` records the source document and fingerprint, mapping fingerprint, and imported source row counts for the December 2026 roster separately from solver-run provenance. Each imported assignment stores its anonymized source roster label in `roster_assignments.source_label`; corresponding history rows retain that source label.

`roster_assignment_history` is append-only and records month, occurrence, stable place key, previous/current employee, optional actor for source imports, source, reason and time for each lifecycle assignment change. A generated-assignment clear adds a history event for each holder it clears and leaves generation runs intact. `roster_conflict_previews` stores one-time, short-lived proposed assignment changes for an already-published following month, together with both roster versions, approver and expiry. Resolution revalidates both rosters and commits atomically. These tables use `ON DELETE RESTRICT` for referenced business records.

The deployed occurrence tables remain the source for shift definitions, requirements and configured places. Monthly roster assignments reference those occurrence IDs and carry the normalized place identity, including solver fallback places. The lifecycle migration is `backend/database/migrations/2026_12_17_000001_create_monthly_roster_lifecycle_tables.php`; imported source provenance is added by `backend/database/migrations/2026_12_17_000002_extend_roster_lifecycle_for_imported_source.php`.

The D-074–D-077 implementation adds `roster_assignments.is_overage` and `overage_requirement_id` for temporary manual draft/revision overages. They refer to an existing staffing requirement and do not create configured places. `monthly_rosters.generation_result_cleared` hides obsolete solver-result information after reset. `roster_revisions` stores a versioned, isolated assignment/input snapshot and validation findings while a published roster remains live; its `actions` JSON supports revision undo. `roster_manual_actions` records before/after state for persisted draft and availability edits, with actor and undo time. `roster_assignment_history` continues to preserve holder changes, including overage reconciliation. These additions are in `backend/database/migrations/2026_12_19_000001_add_roster_overages_and_revisions.php`.

## Current implementation state

This file remains the approved relational architecture and design boundary. Slice 1, Subplan 1 implements the role and eight initial product tables, guarded initial Head Doctor provisioning, and the two approved qualification seed records. Slice 5C and the D-074–D-077 lifecycle implementation now provide monthly lifecycle state, immutable generation-run evidence, stable place-key assignments, temporary overages, append-only holder history, draft undo actions, isolated published revisions and short-lived published-next-month conflict previews. Stage A1 adds classified absence records; Plan A adds attendance review and C-028 integration; Plan B adds immutable Pontaj versions and workflow events. Stage A2 adds persisted emergency replacement chains, timed offers and append-only chain history. Other planned product tables and workflows remain unimplemented, and open questions continue to restrict behavior as described above.

## Pontaj report persistence

`pontaj_reports` is the unique month-level workflow row. It stores `preparation`, `submitted`, `returned` or final `approved` state and the current monotonically increasing version. `pontaj_report_versions` stores each submitted/resubmitted JSONB snapshot, source fingerprint, submitter and submission time. A PostgreSQL trigger rejects update or delete of version rows. `pontaj_report_returns` and `pontaj_report_approvals` append the Head Doctor actor, time and return reason/approval event without changing the saved version.

The immutable snapshot contains employee identities, effective published assignments and assignment-history identities, attendance IDs/versions/statuses and timestamps, classified absence/day/assignment versions, planning inputs, monthly totals, leave/absence counts and D-012 eligibility. The source fingerprint is recalculated at approval. A transaction-scoped PostgreSQL advisory lock keyed by month serializes submit/return/approve operations with attendance, classified-absence, roster-input, published-roster, marketplace replacement and emergency replacement assignment mutations. Submitted and approved report states reject those source mutations; returned state permits correction and a new immutable version. The DS-012 browser print stylesheet exports a continuous landscape table; no PDF package or salary fields are stored.

## Stage A1 classified absence persistence

`classified_absences` is the stable grouped source for one employee's date-range absence, with a monotonically increasing group `version`, actor and active/cancelled status. `classified_absence_days` stores durable inclusive calendar dates, the authoritative `CO`/`CM`/`E`/`Ab.` classification, day version and active/cancelled status. Unique group/date keys retain cancelled history while allowing a cancelled date to be reactivated in the same group.

`classified_absence_assignments` links stable day and group IDs to each affected published assignment. It retains the roster/month/occurrence/place IDs, original employee, nullable effective employee, assignment history ID, source version and immutable assignment snapshot. C-029 adds a default-false `replacement_not_needed` field and nullable current decision actor/time fields. Each decision change also appends to `classified_absence_history`, which remains append-only. The source IDs intentionally do not cascade with later roster rewrites. Creating an absence clears the current assignment and appends `roster_assignment_history`; editing or cancellation does not restore that assignment. The existing unique `attendance_absences.roster_assignment_id` remains the compatibility provenance row and gains nullable group/day links; the legacy endpoint delegates to the grouped provider and does not create a second writer.

The provider schema and API are implemented by `backend/database/migrations/2026_12_26_000001_create_classified_absences.php`. Active date overlays feed whole-roster validation and Planificare reads without adding classified categories to the fixed manual planning-mark enum. The consumer-owned Pontaj lifecycle applies submitted/approved source locks in the provider-owned service boundary and checks snapshot drift before approval; the provider does not define the report schema or state machine.

## Stage A2 emergency replacement persistence

`emergency_replacement_chains` stores one independently advancing search per classified absence assignment, the initiating Head Nurse, status, current offer position and chain version. `emergency_replacement_offers` stores the candidate sequence, current state, offer/deadline/response/review timestamps, invalidation reason and offer version. Chains and offers remain after rejection, expiry, invalidation, exhaustion or a later search.

`emergency_replacement_history` is append-only and records search start, candidate response, expiry, cutoff, Head Nurse decision, revalidation and final assignment. Approval updates the existing `roster_assignments` holder, appends the ordinary `roster_assignment_history`, increments the linked C-028 absence-assignment and monthly-roster versions, and records the effective employee/history ID. It leaves the original classified absence intact. Submitted and approved Pontaj states block approval through the shared month advisory lock; returned state permits correction.

The tables and append-only trigger are created by `backend/database/migrations/2026_12_26_000002_create_emergency_replacement_chains.php`. Laravel's `emergency-replacements:expire-offers` scheduler command advances persisted deadlines after restart and closes accepted offers at shift start. Offer acceptance and Head Nurse approval also enforce the cutoff synchronously.
