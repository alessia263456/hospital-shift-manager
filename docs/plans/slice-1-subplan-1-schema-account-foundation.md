# Plan — Slice 1, Subplan 1: Schema and account foundation

**Status:** Complete; accepted as part of Slice 1 on 2026-12-10
**Approved:** 2026-12-09

## Scope

Implement only the schema and account foundation from approved Slice 1. Leave the deployed `create_users_table` migration unchanged. Add `users.application_role`, the eight tables named below, their approved constraints, and initial Head Doctor provisioning. Apply D-051 to account provisioning and application-wide password hashing. Do not begin Subplans 2–4.

## Approach

Add ordered Laravel migrations matching `docs/DATABASE.md`. The role migration has no default and aborts before changing the schema when `users` is nonempty; existing accounts are never deleted or implicitly assigned a role. Enable PostgreSQL `btree_gist` before adding the contract-period exclusion constraint. Use a single server-admin Artisan operation for the initial Head Doctor and Laravel's built-in `Password` validation and `Hash` facade with Argon2id.

## Files

| Action | Path | What |
|---|---|---|
| Add | `backend/database/migrations/` | Role migration and ordered migrations for the eight approved tables, FKs, unique constraints, indexes, checks, `btree_gist`, and contract overlap exclusion constraint. |
| Leave unchanged | `backend/database/migrations/0001_01_01_000000_create_users_table.php` | Already-deployed baseline migration. |
| Edit | `backend/routes/console.php` | Server-admin-only Artisan operation, validated password input, duplicate/repeat protections, explicit `head_doctor` role, and Laravel hash persistence. |
| Reviewed; unchanged | `backend/app/Models/User.php` | Existing Laravel hashed cast persists password hashes; existing fillable attributes exclude `application_role`, so provisioning sets the role explicitly. |
| Edit | `backend/app/Providers/AppServiceProvider.php` | Fail startup if Argon2id is unavailable or the configured default is not Argon2id; never fall back silently. |
| Add | `backend/config/hashing.php` | Default `HASH_DRIVER` to `argon2id` without overriding Laravel's standard Argon2id cost parameters. |
| Edit | `backend/.env.example`, `compose.yaml`, `backend/phpunit.xml`, `.github/workflows/ci.yml`, `docker-compose.prod.yml` | Set `HASH_DRIVER=argon2id` consistently for local, tests, CI and production. |
| Edit | `backend/Dockerfile`, `backend/Dockerfile.production` | Fail image builds if PHP lacks Argon2id support. |
| Edit | `backend/database/factories/UserFactory.php`, `backend/database/seeders/DatabaseSeeder.php` | Use a policy-compliant fixture password; require explicit role fields; remove the implicit placeholder account seed. |
| Add | `backend/database/seeders/QualificationSeeder.php` | Seed the two approved substitute qualification codes as ordinary catalogue records, as specified by `docs/DATABASE.md`. |
| Add | `backend/tests/Feature/DatabaseSchemaTest.php`, `ApplicationRoleMigrationTest.php`, `EmployeeContractConstraintTest.php`, `ProvisionInitialHeadDoctorTest.php`, `PasswordPolicyTest.php` | PostgreSQL schema/migration/provisioning tests and Argon2id/password boundaries. |
| Add | `backend/tests/migration-cycle.sh` | Guarded full migration rollback/reapplication check for an explicitly disposable PostgreSQL test database. |
| Edit | `docs/agents/DECISIONS.md` | Record approved D-051. |
| Edit | `docs/plans/slice-1-auth-schema-protected-shell.md` | Link Subplan 1 and reflect its active implementation state. |
| Add | `docs/plans/slice-1-subplan-1-schema-account-foundation.md` | This approved implementation plan and knowledge calls. |

## Tests

| Behaviour | Test |
|---|---|
| Eight approved tables and account role schema are created; baseline migration stays unchanged | PostgreSQL schema feature tests and migration diff review |
| Role constraint, FK restrictions, uniqueness, indexes, checks, extension and contract overlap exclusion are enforced | PostgreSQL integration tests |
| Existing user rows abort the role migration without deletion, assignment, or partial schema changes | PostgreSQL migration test |
| Role and product migrations roll back and reapply cleanly | `backend/tests/migration-cycle.sh`, invoked in CI's disposable PostgreSQL service; requires the disposable marker and `_test` database name |
| Provisioning succeeds once, hashes password, handles duplicate email, and repeated attempts do not overwrite or create another account | Artisan command feature tests |
| Passwords are required, nonempty, at least 15 characters, accept spaces/no composition rules, and support at least 64 characters | Password policy and command boundary tests |
| 64 multibyte characters exceeding 72 UTF-8 bytes hash and verify; two values differing only after byte 72 do not verify as equivalent | Argon2id hashing feature tests using Laravel `Hash` |
| Local Docker, production Docker, CI PHP and test/local configuration expose Argon2id; unavailable/misconfigured support fails rather than falling back | Docker build checks, CI runtime assertion, and application boot test |
| Fixtures set roles explicitly and no seeder/factory grants an implicit role | Factory/seeder review and test setup assertions |

## Acceptance criteria

- The deployed baseline users migration is byte-for-byte unchanged.
- `application_role` is `NOT NULL`, has no default, and accepts only `employee`, `head_nurse`, `head_doctor`, or `admin`.
- Existing accounts are never deleted or assigned an unapproved role. Migration fails before schema mutation if the users table is nonempty.
- The eight tables, documented columns, FKs, uniqueness, checks, indexes, `btree_gist`, and employee contract-period exclusion constraint match `docs/DATABASE.md` and are tested on PostgreSQL.
- The initial Head Doctor operation creates one `head_doctor`, rejects duplicate email and repeated provisioning, and never overwrites existing accounts.
- Database seeding creates only the two approved substitute qualification records and no placeholder account.
- Password validation requires a nonempty value of at least 15 characters; allows spaces and no composition rules; accepts 64 multibyte characters exceeding 72 bytes; never truncates; and stores only an Argon2id hash.
- `HASH_DRIVER=argon2id` is configured in local development, tests, CI and production. Local and production Docker images verify Argon2id support. Misconfiguration or unavailable support fails explicitly.
- Laravel's standard Argon2id cost parameters are retained.
- Migration rollback/reapplication runs only on a disposable PostgreSQL database.
- PHPUnit tests are written and run failing before corresponding implementation. All unresolved Q-entries remain unchanged.

## Safeguards and risks

- Never delete existing accounts to satisfy the empty-table migration precondition. A populated installation blocks migration until account disposition is separately authorized.
- Explicitly set the role in every test fixture; add no implicit model/factory/default role.
- Check the entire password through the configured Argon2id hasher. Do not use bcrypt, custom pre-hashing, truncation, or fallback behavior.
- Do not overwrite or bypass the first-Head-Doctor operation on repeated calls or duplicate email.
- Run migration cycle tests only against a disposable PostgreSQL database, never the developer's persistent database or production.
- Preserve unresolved Q-008, Q-011 and Q-014 and all other Q-entries; no auth endpoints, frontend work, or later roadmap behavior.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-002, D-003 | Same-origin session model; PostgreSQL application database | Account schema and PostgreSQL-specific migrations | Confirmed |
| D-024 | Exactly four fixed application roles | Role check and no configurable roles | Confirmed |
| D-026–D-040 | Account provisioning/password duties, including first Head Doctor setup by server administrator | Bounds the included provisioning operation | Confirmed |
| D-048 | Versioned shift configuration and multi-role staffing rules | Defines shift-table structures; workflow behavior remains out of scope | Confirmed |
| D-050, Q-014 | Brancardier and registrar have 40-hour contracts; other contract/payroll behavior remains unresolved | Contract schema and preservation of open payroll details | Confirmed; preserve Q-014 |
| D-051 | 15-character minimum; support at least 64 characters/spaces; no composition rules or truncation; hash only with Laravel Argon2id application-wide | Governs provisioning validation and password persistence | Confirmed |
| C-009 | API contract uses fixed roles and Laravel | Ensure role representation stays compatible; API work is out of scope | Confirmed |
| Q-008, Q-011 | Scheduling/leave details and additional permissions remain open | No new workflow or permissions may be inferred | Preserve unchanged |
| `docs/DATABASE.md` | Approved physical schema and lifecycle | Exact table and constraint source | Confirmed |
| Approved Slice 1 plan | Four sequential subplans; this work is subplan 1 | Enforces scope boundary | Confirmed |

## Out of scope

Subplans 2–4, auth endpoints, session behavior, UI, account-management endpoints, shift workflows, future tables/roadmap slices, and any change to an unresolved Q-entry.
