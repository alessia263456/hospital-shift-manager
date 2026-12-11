# Plan — Slice 2 staff profiles and directory

**Approved:** 2026-12-11. **Completed:** 2026-12-11. This plan combines Days 5 and 6 into one Slice 2 delivery.

## Size

M — combines the profile API contract, authorization and tests, DS-007 interaction approval, and the staff directory interface with browser acceptance.

## Approach

Use the existing employee, qualification, and contract tables; the approved directory mock; Laravel’s authenticated API; and handwritten TypeScript types. Document the directory and profile endpoints in `docs/API.md`, enforce each role’s approved permissions in Laravel, then connect the interface after the DS-007 profile interactions are approved. Admin-only contract-hour editing follows confirmed D-054.

## Files

| Action | Path | What |
|---|---|---|
| Update | `docs/API.md` | Document directory, employee profile, professional-role list, fixed qualification list, bulk qualification assignment, and contract-hour endpoints, payloads, response fields, and 401/403/422 behavior. |
| Update | `backend/routes/api.php` | Register protected staff routes. |
| Add | `backend/app/Models/Employee.php`, `ProfessionalRole.php`, `Qualification.php`, `EmployeeContract.php` | Model the existing schema and relations. |
| Add | `backend/app/Http/Controllers/EmployeeController.php`, `ProfessionalRoleController.php`, `QualificationController.php`, `EmployeeContractController.php`, `EmployeeQualificationAssignmentController.php` | Serve directory and profile/list/contract operations with explicit role checks and validated inputs. |
| Add | `backend/tests/Feature/StaffDirectoryTest.php`, `StaffProfileManagementTest.php`, `QualificationCatalogueTest.php`, `EmployeeContractTest.php` | Cover access, edits, fixed catalogue, response fields, and validation over HTTP. |
| Update | `docs/design/mocks/DS-007.html` | Complete the profile and qualification interactions against the approved directory design; account provisioning remains outside this delivery. |
| Update | `docs/design/registry.yaml` | Record the approved DS-007 interaction scope after mock confirmation. |
| Update | `frontend/src/App.tsx` | Add the staff directory entry to the existing shell and render its approved interface. |
| Add | `frontend/src/types.ts` | Add handwritten response and request types. |
| Add | `frontend/tests/staff-management.spec.ts` | Cover directory access and profile-edit persistence in Chromium. |
| Update | `docs/design/screens/` | Save reviewed implementation screenshots for DS-007 in light and dark themes. |
| Update | `docs/agents/DECISIONS.md`, `docs/agents/OPEN-QUESTIONS.md` | Record D-054 and the partial Q-011 answer. |

No schema migration is planned: the current migration already provides the employee, qualification, employee-qualification, and effective-dated contract tables. If implementation finds a mismatch with the approved schema, stop and propose a separate plan.

## Tests

| # | Behaviour | Test (file · kind) | Not automated? why |
|---|---|---|---|
| 1 | Head Nurse, Head Doctor, and Admin can view the full directory; employee and unauthenticated requests are denied. | `StaffDirectoryTest.php` · PHPUnit | — |
| 2 | Directory responses include only approved staff fields, including professional role, qualifications, and contract records. | `StaffDirectoryTest.php` · PHPUnit | — |
| 3 | Head Nurse and Admin can update professional roles and employee qualifications; Head Doctor and employee cannot. | `StaffProfileManagementTest.php` · PHPUnit | — |
| 4 | Directory roles can read the fixed two-item responsibility list; employees cannot, and no catalogue write route exists. | `QualificationCatalogueTest.php` · PHPUnit | — |
| 5 | Admin can create or change effective-dated weekly contract hours; other application roles cannot. Validate positive hours, effective dates, and non-overlapping periods. | `EmployeeContractTest.php` · PHPUnit | — |
| 6 | Contract hours remain separate from scheduling-hour limits and do not imply payroll or overtime treatment. | `EmployeeContractTest.php` · PHPUnit | — |
| 7 | As Head Nurse, update a staff professional role or qualification and see the saved value; verify read-only Head Doctor, editable Admin, save confirmation, keyboard focus and Escape handling. Employee denial is covered by PHPUnit. | `staff-management.spec.ts` · Playwright/Chromium | — |
| 8 | Review the implemented screen at compact and wide sizes in light and dark themes. | DS-007 screenshots · visual review | Manual comparison against the confirmed mock. |

## Design (UI only)

DS-007’s directory layout, profile editor, pre-save and post-save confirmations, read-only details view, replacement list behavior, fixed responsibility choices and Admin contract column are approved. Use the approved Powder Blue & Deep Blue tokens and Romanian interface text. Cover empty, loading, error, success, long text, keyboard/focus, and many-item states; review light and dark at the smallest and largest supported sizes. Account provisioning and its interaction remain excluded.

## Sequencing

One builder, in order:

1. Complete and confirm the DS-007 profile and qualification interactions. **Confirmed:** 2026-12-11; completed 2026-12-11.
2. Finalize the API contract and add the role and response tests. **Completed:** 2026-12-11.
3. Implement the API using the existing schema, then connect the approved interface. **Completed:** 2026-12-11.
4. Run the planned PHPUnit, frontend, and Playwright checks; review the required screenshots. **Completed:** 2026-12-11.

## Risks

- The effective-dated contract table prevents overlapping periods. Contract updates must close the current period and add a new one without overwriting history.
- D-050 sets 40 weekly hours for Brancardiers and registrars. Do not treat those values—or other contract hours—as scheduling caps or payroll calculations; Q-014 remains open on payroll treatment.
- The existing shell is a placeholder. Keep the directory integration within it rather than introducing a broad routing refactor.

## Out of scope

Shift configuration (Day 7 / Slice 3), account creation and password resets (separate Slice 2B), employee self-service, unapproved profile fields or permissions, and payroll interpretation of contracted hours.

## Local visual-review data

`demo:seed-employees` is an explicit, local-environment-only command for loading the fictional DS-007 directory records into a developer database. It is not called by `db:seed`; it requires an existing Admin account for the qualification audit fields. Fixture employee accounts receive generated random passwords and cannot be used as demo logins. Use the existing acceptance-account command to provision the Admin login separately. It includes the mock’s replacement qualifications and D-055’s 40-hour Brancardier and Registrator contracts, effective from the seed date.

## Approved frontend follow-up — 2026-12-11

The owner approved shell icon and fixed-sidebar refinements, extending the DS-002 login illustration through day 30, removing the redundant Admin “Atribuții suplimentare” navigation item, and adding the DS-007 “Gestionează atribuții suplimentare” bulk editor on Personal. The bulk editor is available to Admin and Head Nurse under D-037 and saves complete fixed-qualification assignment sets through `PATCH /api/employee-qualifications`; the endpoint validates and commits all assignments atomically. The qualification catalogue remains fixed under D-056.

Follow-up refinements aligned the Personal directory with DS-007's profession filter and clarified the bulk editor's empty selection hint and disabled-button cursor. The profession filter combines with name and email search; the result count reflects both filters.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-002 | Same-origin Sanctum session authentication. | All staff endpoints use the existing protected API. | Confirmed |
| D-024 | Exactly four fixed application roles, independent from professional roles. | Staff professional-role edits must not change application access. | Confirmed |
| D-030 | Admin maintains employee qualification records. | Applies to profile authorization. | Confirmed |
| D-056 | The department qualification catalogue is fixed to two seeded replacement responsibilities; catalogue management is out of scope. | Defines the list API and the profile editor choices. | Confirmed |
| D-033 | Head Nurse, Head Doctor, and Admin can read the full directory; employee cannot. | Defines directory access and Head Doctor’s read-only boundary. | Confirmed |
| D-037 | Head Nurse and Admin may change employee professional roles and qualifications. | Defines profile editing access. | Confirmed |
| D-044 | 48 scheduled hours per week is a scheduling limit. | Keep this distinct from contracted weekly hours. | Confirmed |
| D-050 | Brancardier and registrar contracts are 40 hours weekly, separate from D-044. | Applies to contract data; does not determine update authority. | Confirmed |
| D-054 | Only Admin may create or change employees’ contracted weekly hours. | Defines the contract-hour write permission. | Confirmed |
| C-010 | Protected REST API, handwritten types, PHPUnit response checks, explicit role and field selection. | Governs API documentation and consumers. | Confirmed |
| Q-011 | Other employee-management permissions remain open. | Contract-hour authority is now settled; other permissions remain out of scope. | Confirmed, remains open for other permissions |
| Q-014 | Payroll and overtime treatment remains open. | Prevents deriving payroll behavior from contract hours. | Confirmed, remains open |

### Considered, not applied

- PATTERN-001–004 — candidate patterns for health checks, deployment smoke checks, live acceptance, and Compose workers; none governs staff profiles.

### Assumptions (no entry behind them)

- None.
