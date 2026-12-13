# Plan — Slice 3C roster staffing amendment

**Approved:** 2026-12-13, through the project owner's explicit approval of the D-059/C-013 proposal.

## Size
M — one shared configuration payload crosses the frontend, API, ledger, and tests.

## Approach
Keep the five fixed shift patterns and historical versions. Exclude `medic-sef` employees from the roster and its count controls, normalize its next saved count to zero, and reject positive counts server-side. Remove shift-level substitute qualification controls, send empty `qualification_codes` for new versions, and reject nonempty values server-side. Employee qualifications under Personal remain the substitution eligibility source.

## Files
| Action | Path | What |
|---|---|---|
| Update | `frontend/src/RosterPlanning.tsx`, `frontend/src/index.css` | Remove the role and checkboxes from the approved DS-008 scoped UI. |
| Update | `backend/app/Http/Controllers/ShiftDefinitionController.php` | Enforce the new write constraints. |
| Update | `frontend/tests/shift-configuration.spec.ts`, `backend/tests/Feature/ShiftConfigurationTest.php` | Cover absence and rejected writes. |
| Update | `docs/agents/DECISIONS.md`, `docs/agents/CONTRACTS.md`, `docs/agents/BUSINESS-RULES.md`, `CONTEXT.md`, `docs/API.md` | Record approved D-059/C-013 and their consumers. |

## Design
DS-008 is confirmed; its mock already omits Medic șef and the checkboxes. Keep existing tokens and responsive layout.

## Sequencing
One builder; frontend and backend share the configuration payload.

## Risks
Historical configurations may contain Medic șef staffing or shift qualifications. Preserve those versions and published occurrences; a new save clears the obsolete values for future affected drafts.

## Out of scope
Employee qualification editing in Personal and previously published roster history.

## Knowledge used
| Entry | Application | Call |
|---|---|---|
| D-032, D-058, C-011 | Superseded by approved D-059/C-013. | change |
| D-056, D-045 | Fixed employee qualifications and approved screen inventory. | confirm |
