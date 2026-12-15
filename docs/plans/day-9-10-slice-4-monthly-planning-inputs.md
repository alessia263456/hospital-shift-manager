# Approved plan — Day 9–10 / Slice 4: Monthly planning inputs

**Plan approval:** Approved by the project owner on 2026-12-14. **Implementation and owner review:** Complete on 2026-12-15; see the closeout record below.

## Size

**M — 2–3 coding-agent hours**, plus owner review/acceptance. The work adds a month-scoped storage model and API, then connects the existing DS-008 cell tools to it.

## Approach

Reuse the current roster planning workspace, staff list, month navigation, cell editor, save status, erase, one-step undo and shadcn/ui foundation. Persist at most one mark per employee/date. A selected mark replaces the prior mark; saving atomically replaces the whole selected month's mark set. Slice 4 supplies stable persisted inputs to the Slice 5 shared validator and generator but does not implement either.

## Approved behavior

### Marks and cell interactions

- Allowed marks: `C` (`Concediu`), `L` (`Liber`), `E` (`Eveniment`), `PD` (`Preferință dimineață`), `PA` (`Preferință după-amiază`), and `PN` (`Preferință noapte`). `I` is removed.
- One employee/date can have no mark or exactly one mark. Selecting a mark immediately replaces the existing mark without confirmation. No simultaneous marks, stacked badges, overlap indicators or conflict popups.
- `Șterge` removes the cell's mark. `Anulează` preserves the existing one-step undo behavior.
- Empty means no date-specific restriction or preference.
- `C`, `L`, and `E` are hard restrictions. `L` replaces the hard-unavailability function previously represented by `I`. Generation must never override these marks to fill staffing.
- `PD` applies to morning shifts and 12-hour daytime shifts starting in the morning. `PA` applies to afternoon shifts. `PN` applies to regular night shifts and 12-hour overnight shifts. Preferences are soft constraints, not guaranteed assignments. Do not invent preference weights or tie-breaking.
- If generation cannot fill all staffing places, it must generate as much of the roster as possible, leave remaining places unfilled and explain the reasons. The Head Nurse may update inputs and regenerate. Generation and validator implementation are Slice 5.
- Only the Head Nurse can read or edit monthly planning inputs. Employee, Head Doctor and Admin cannot access them. Head Doctor access to published roster data does not grant access to planning inputs.
- Leave is already approved through the hospital's existing process before the Head Nurse records it. There are no employee leave requests or in-app leave approvals. Do not add payroll calculations.
- These are project-owner-approved prototype directions, not hospital-confirmed policies.

### Design

Reuse `docs/design/mocks/DS-008.html` directly. The owner explicitly approved these minor amendments: remove `I`, rename `PZ` to `PD`, and add `PA`. During implementation, update the existing mock's tools, sample data and JavaScript interactions to reflect those labels. Preserve layout, styling, tokens, terminology except those requested changes, and all existing single-mark, save, erase and undo interactions. Do not regenerate the mock, republish the design board, create another mock, redesign the screen or seek another approval for these three changes. Any additional design changes require owner approval.

Reuse approved tokens in `docs/design/DESIGN.md`; reuse the existing shadcn semantic mapping (D-057, PATTERN-007). Compare the implemented screen with the amended existing mock in light/dark at compact/wide sizes and save the screenshots required by repository design instructions.

## API contract — approved C-015

Routes use the same-origin Sanctum session API. Both routes are Head-Nurse-only.

### Read month

`GET /api/roster-inputs?month=YYYY-MM`

Returns all saved marks in the requested calendar month. Empty months return `{"data":[]}`.

```json
{
  "data": [
    {"employee_id": 42, "date": "2027-01-12", "mark": "C"},
    {"employee_id": 43, "date": "2027-01-13", "mark": "PN"}
  ]
}
```

### Replace month

`PUT /api/roster-inputs?month=YYYY-MM`

The body describes the complete desired set of marks for that month. The backend validates every entry, then replaces that month's stored entries atomically. Omitted entries are deleted; `{"entries":[]}` clears only that month. The response returns the committed set in the read shape.

```json
{
  "entries": [
    {"employee_id": 42, "date": "2027-01-12", "mark": "C"},
    {"employee_id": 43, "date": "2027-01-13", "mark": "PN"}
  ]
}
```

Example success response:

```json
{
  "data": [
    {"employee_id": 42, "date": "2027-01-12", "mark": "C"},
    {"employee_id": 43, "date": "2027-01-13", "mark": "PN"}
  ]
}
```

`month` is required and must be `YYYY-MM`. Each date must be a real `YYYY-MM-DD` date inside that month; each employee must exist; each mark must be one of the six values above. More than one entry for the same employee/date is malformed even if entries repeat the same mark. Errors use `401` unauthenticated, `403` for non-Head-Nurse roles, and `422` for invalid month/entries. Validation and database failures preserve existing month data. An update never changes any other month. The response shape and errors are documented in `docs/API.md` during implementation and verified through HTTP in PHPUnit; TypeScript types remain handwritten.

### Month-loading safety

The frontend must disable saving until all required data for the currently selected month has loaded successfully and passed response validation. Required data includes the employee rows and that month's roster marks. Failed, incomplete or stale month loads must not permit an empty replacement request. A failed month load must show the existing screen's error state and keep save disabled. Do not render stale-month data as the newly selected month.

## Database schema and integrity

Add a migration for a roster-mark table with:

- generated primary key;
- `employee_id` foreign key referencing `employees`;
- `roster_date` date;
- `mark` string/check constrained to `C`, `L`, `E`, `PD`, `PA`, `PN`;
- timestamps consistent with existing table conventions;
- unique constraint on `(employee_id, roster_date)` and an index supporting month-range reads.

The unique key enforces the maximum of one mark per employee/date. No separate unavailability row, leave overlap model or multi-mark storage is permitted. The database and controller both reject duplicates. A transaction deletes/replaces only dates within the target month and inserts the validated submitted set; rollback restores the old set on any failure. No special locking for concurrent Head Nurse edits is required. Do not add creator/audit fields, approval status, payroll columns, or employee leave-request entities.

## Authorization and server-side validation

- Place routes behind `auth:sanctum`; explicitly authorize only `head_nurse` in the backend.
- Verify anonymous `401`; `employee`, `head_doctor`, and `admin` `403`; Head Nurse succeeds for both methods.
- Reject malformed request arrays, duplicate employee/date entries, unknown employees, unsupported marks, invalid dates and dates outside the query month with `422` field/request errors.
- Validate the entire month request before mutation. Atomic replacement failures leave existing data intact.
- Do not infer extra role permissions from directory access, role titles or published roster visibility.

## Slice 5 compatibility

Slice 4 establishes the source-of-truth data contract. Slice 5's pure shared validator/generator will read the saved month marks and enforce D-063. Its hand-built cases must cover:

- `C`, `L`, and `E` block assignments and cannot be overridden;
- `PD`: weekday morning and 12-hour morning-start daytime shifts;
- `PA`: weekday afternoon shifts;
- `PN`: weekday night and weekend/holiday overnight shifts;
- preferences remain soft and are not represented as eligibility failures;
- partial generation retains all eligible assignments, leaves uncovered places vacant and supplies reasons;
- changing a hard restriction or preference and regenerating uses the updated month data.

Do not implement preference ranking/weights, the generator, or shared validator in Slice 4.

## Acceptance tests

| Area | Acceptance |
|---|---|
| Schema | Migration rollback/reapply; allowed mark constraint; employee/date uniqueness; month range index. |
| API structure | Exercise GET/PUT through HTTP; assert status, fields, types and empty-month shape. |
| Authorization | Anonymous `401`; employee, Head Doctor and Admin `403`; Head Nurse may read/replace. |
| Validation | Invalid month/date/range/employee/mark and duplicate employee/date entries return `422`. |
| Transaction | Invalid request and forced persistence failure preserve the old month. |
| Replacement/deletion | Save mark and reload; replace mark and reload; omit/erase mark and reload; one-step undo restores prior cell and saved result. |
| Month isolation | Saving/clearing one month does not change marks in adjacent months for the same or another employee. |
| Load safety | Month GET failure, malformed/incomplete response, or stale response leaves save disabled; no empty PUT is sent; prior stored data remains after retry/reload. |
| Playwright | Head Nurse reads, marks, replaces, erases, undoes and reloads through the real API. Other roles cannot access the input endpoint. |
| Design/regression | Existing roster, shift configuration, closure handling, month navigation and theme behavior remain intact; compare light/dark compact/wide screenshots to the amended DS-008. |

Generator behavior cases above belong to Slice 5, not Slice 4 completion evidence.

## Affected files

| Action | Path | Purpose |
|---|---|---|
| Add | `backend/database/migrations/` | Single-mark schema and constraints. |
| Add | `backend/app/Models/` | Roster mark model and employee relationship. |
| Add | `backend/app/Http/Controllers/` | Month read/replacement, role authorization and validation. |
| Edit | `backend/routes/api.php` | Protected month-scoped routes. |
| Add | `backend/tests/Feature/` | Schema, permissions, malformed requests, rollback, persistence, replacement/deletion, month isolation. |
| Edit | `docs/API.md` | Implemented C-015 route documentation and examples. |
| Edit | `docs/agents/DECISIONS.md` | D-061–D-063 recorded as approved. |
| Edit | `docs/agents/DECISIONS-SUPERSEDED.md` | Preserve D-018/D-019/D-049 history and superseding pointers. |
| Edit | `docs/agents/CONTRACTS.md` | C-015 approved API contract. |
| Edit | `docs/agents/OPEN-QUESTIONS.md` | Historical Q-008 reconciliation; keep unresolved policy and boundary open. |
| Edit | `docs/agents/BUSINESS-RULES.md` | Approved prototype mark and Slice 5 semantics. |
| Edit | `frontend/src/types.ts` | Handwritten request/response types. |
| Edit | `frontend/src/RosterPlanning.tsx` | Load safety and API-backed cell save/replace/erase/undo. |
| Add if needed | `frontend/src/` | Minimal supporting component only if necessary to maintainability. |
| Add | `frontend/tests/` | Persistence, load-safety and role-boundary Playwright acceptance. |
| Edit | `docs/design/mocks/DS-008.html` | Only remove I, rename PZ to PD, add PA; update sample data/JS. |
| Edit | `docs/design/registry.yaml` | Record implemented DS-008 source and evidence after acceptance. |
| Add | `docs/design/screens/implementation/` | Required implementation screenshots. |
| Edit | `docs/REQUIREMENTS.md` | Record named tests/evidence after implementation; keep status honest. |

## Implementation order

1. Write backend tests first for schema, authorization, duplicate validation, rollback, replacement/erase persistence and month isolation.
2. Add migration/model, protected routes, validation and transactional month replacement.
3. Document the implemented endpoints in `docs/API.md` and add handwritten TypeScript types.
4. Update the existing DS-008 HTML with only the three approved mark-tool amendments; connect roster load/save. Track successful load state for the selected month and disable save unless employee data and month marks both loaded and validated for that same month.
5. Connect existing replacement, save status, `Șterge`, and one-step `Anulează` to the month API. Ensure reload reflects replacement and deletion.
6. Add/run backend and Playwright acceptance; capture and inspect required light/dark compact/wide screenshots.
7. Update registry and requirements evidence after checks. Report failures/limitations honestly. Do not mark Slice 5 generator coverage complete in Slice 4.

## Knowledge used

| Entry | Approved meaning relied on | Application to this slice | Call |
|---|---|---|---|
| D-061 | Single mark among C/L/E/PD/PA/PN; replace, erase, one-step undo; empty is unrestricted. | Data model and cell interactions. | Approved 2026-12-14 |
| D-062 | Head Nurse-only monthly inputs; exact preference mappings; preferences soft. | API role boundary and persisted mark semantics. | Approved 2026-12-14 |
| D-063 | C/L/E are hard restrictions; generator returns partial coverage with reasons and never overrides; Head Nurse can update/regenerate. | Persisted handoff contract and Slice 5 acceptance. | Approved 2026-12-14 |
| D-015 | Leave is approved externally and recorded by Head Nurse; no request/approval flow. | Do not add leave workflow. | Confirmed unchanged |
| D-016 | Head Nurse enters availability inputs. | Role remains input owner. | Confirmed unchanged |
| D-024 | Exactly four fixed application roles and approved role mapping. | No new roles or permissions; Head Doctor published-roster access remains separate. | Confirmed unchanged |
| D-018 | Earlier monthly date-specific availability/preference representation. | Superseded by D-062; retained in the superseded ledger. | Superseded |
| D-019 | Earlier unavailable-date hard-block rule. | Superseded by D-063; retained in the superseded ledger. | Superseded |
| D-049 | Earlier leave-only exclusivity with separate declared unavailability. | Superseded by D-061; retained in the superseded ledger. | Superseded |
| D-004 | Handwritten API types, docs/API.md, PHPUnit response checks; no generated API tooling. | Contract, types and HTTP tests. | Confirmed unchanged |
| D-057 / PATTERN-007 | shadcn/ui foundation maps semantic values to approved tokens. | Reuse existing foundation; preserve screen and theme. | Confirmed unchanged |
| C-014 | Current provided API behavior for shared-care staffing. | Preserve it; C-015 adds monthly planning inputs. | Confirmed unchanged |
| C-015 | Head-Nurse-only GET/atomic month PUT; one mark/date; full replacement, `422`, month isolation and load safety. | API and frontend implementation boundary. | Approved 2026-12-14 |
| Q-008 | Weekly boundary and hospital confirmation of existing leave approval remain open. | Keep status open; no interview restart or policy claim. | Open; unchanged |

The project owner confirmed all unchanged Knowledge used entries on 2026-12-14; their existing ledger confirmations remain intact. D-049, D-018, and D-019 remain as superseded history under D-061, D-062, and D-063. Q-008 remains open; its unresolved hospital and weekly-boundary items are not answered by these prototype directions.

## Out of scope

Roster generation/shared validator; manual assignment editing; publication; employee leave requests/approvals; hospital policy confirmation; leave payroll calculations; preference scoring weights; notifications; concurrent-editing mechanism; new screen/mock/board publication; unrelated role permissions.

## Implementation and acceptance record — 2026-12-15

**Slice 4 status:** Implementation and owner review are complete on the local feature branch. The owner previously accepted the functionality and reviewed the final frontend, then requested this closeout. No commit, push, merge, production access, deployment or Slice 5 implementation was performed as part of this closeout.

**Verified implementation:** C-015 month reads and atomic full-month replacement; D-061 single-mark behavior; Head-Nurse-only access; server validation and database constraints; save, replace, erase, undo and reload; month isolation; failed/incomplete/stale-load protection. DS-008 remains approved. The mock contains the three approved mark amendments; subsequent approved frontend refinements and employee ordering are recorded in the design registry. The mock was not modified during those later changes.

**Recorded automated evidence:**

- Isolated backend test suite: `composer test` — 111 passed, 664 assertions, exit 0. `RosterInputTest` — 6 passed, 53 assertions. All database-dependent tests cited here used the D-064 isolated test infrastructure. The owner previously acknowledged the D-064 safety checkpoint; this closeout did not rerun a migration cycle.
- Frontend: `npm run lint`, `npm run typecheck`, and `npm run build` — each exit 0.
- Isolated Chromium Playwright: `tests/shift-configuration.spec.ts` — 20 passed, exit 0; `tests/roster-inputs-real-api.spec.ts` — 2 passed, exit 0. Database-dependent E2E suites ran sequentially against the isolated E2E backend and test PostgreSQL database.
- `git diff --check` — exit 0.
- Final implementation screenshots (390×844 compact and 1440×1000 wide; light and dark) are stored at `docs/design/screens/implementation/DS-008.monthly-inputs.<theme>.<size>.png` and were inspected. The grouping screenshots use an isolated E2E employee fixture; real-API persistence is covered by the separate authenticated suite.

**Owner review:** The owner reports the final frontend looks good and requested Slice 4 closeout on 2026-12-15. This records local implementation acceptance only. Production verification/deployment remains pending and is not claimed.

**Still deferred or open:** Slice 5 generator/shared-validator behavior, hard-constraint enforcement during generation, preference scoring, partial coverage and regeneration; hospital confirmation and weekly-boundary questions under Q-008; Slice 5 generator coverage. The owner confirms an AI_LOG entry was written; it remains owner-authored and was not edited by the coding agent. No generator coverage is counted toward Slice 4.
