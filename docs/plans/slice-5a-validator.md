# Slice 5A plan — Complete scheduling rules and PHP validator

**Status: Approved · implemented**
**Approval:** Project owner, 2026-12-15. The fallback-place representation amendment was approved on 2026-12-15. Implementation followed `/build` on `feat/slice-5a-validator`.

## Size

**L.** The validator evaluates whole-roster constraints and interactions across configured shifts, employees, qualifications, planning marks, local calendar boundaries, actual-time rest, and incomplete historical context.

## Approach

Add one shared PHP whole-roster validator over a normalized, versioned roster snapshot. It is the independent acceptance boundary for solver output and the reusable validator for later roster changes. Findings use stable identifiers and deterministic ordering. Return hard violations, staffing shortages, soft preference observations, and context completeness separately.

Use the configured shift duration for weekly and monthly scheduled-hour limits. Partition configured hours at local Europe/Bucharest week/month boundaries according to the local scheduled interval; the split pieces must sum exactly to the configured duration, regardless of daylight-saving changes. Use actual timestamps and elapsed time for mandatory rest and overlap detection. Validate assignments on all supplied occurrences normally, including manually created closure-date occurrences. Automatic occurrence creation skips closure dates in 5B.

The validator consumes occurrence-specific versions, requirements, places and calendar classifications. It does not hardcode D-010 default counts as universal staffing rules. It does not persist data, call the solver, create occurrences, or implement roster lifecycle APIs.

## Normalized validator contract

The validator accepts one normalized snapshot:

```text
RosterSnapshot
- schema_version
- target_month: YYYY-MM
- timezone: "Europe/Bucharest"
- employees[]:
    employee_id
    professional_role_code
    qualification_codes[]
    planning_marks[]: { date, mark: C|L|E|PD|PA|PN }
- occurrences[]:
    occurrence_id
    roster_date
    starts_at: ISO-8601 instant
    ends_at: ISO-8601 instant
    scheduled_start_local: local date-time
    scheduled_end_local: local date-time
    configured_duration_hours: 8|12
    day_class: weekday|weekend_holiday
    shift_period: morning|afternoon|night
    is_night
    staffing_requirements[]:
        requirement_id
        required_count
        eligible_role_codes[]
        required_qualification_codes[]
        designated_employee_id|null
        substitute_qualification_code|null
    staffing_places[]:
        place_id
        requirement_id
        eligible_role_codes[]
        required_qualification_codes[]
        designated_employee_id|null
        substitute_qualification_code|null
        assigned_employee_id|null
        replaced_by_place_id|null
        fallback_kind|null                 # brancardier_concediu for a fallback place
        fallback_source_requirement_id|null
        fallback_source_place_id|null
- calendar[]:
    local_date
    is_weekend
    is_legal_holiday
    is_closure
- boundary_context:
    before: { state: complete|unavailable, assignments[] }
    after:  { state: complete|unavailable, assignments[] }
```

`complete` with an empty assignment list means that the relevant boundary was checked and no assignments exist. `unavailable` means the context could not be obtained; it must not be interpreted as confirmed empty history. Supplied before/after assignments participate in applicable rest, streak, night and hour checks. The caller supplies canonical occurrence classifications and current planning marks.

Each occurrence includes its versioned `staffing_requirements` with the configured count and its stable configured place records. A replaced source place remains in `staffing_places` with its assignment evidence and `replaced_by_place_id`; it is not an active coverage place. An added fallback place has its own stable `place_id`, uses the shared-care requirement, and carries `fallback_kind: brancardier_concediu`, `fallback_source_requirement_id` naming the original Brancardier requirement, and `fallback_source_place_id` naming the replaced place. The validator never creates or repairs places. It verifies that a designated assigned Brancardier with a `C` mark has exactly one correctly linked active fallback place, that no fallback is activated without that trigger, that source places are replaced correctly, and that fallback IDs and source references are unique. A merely unassigned Brancardier place does not activate fallback. This occurrence-level representation is reused by the solver request in 5B and roster persistence in 5C.

For cap accounting, split each configured local scheduled interval at local Monday or month-start boundaries and allocate the corresponding scheduled hours to each bucket. The allocations across all buckets must sum to the configured duration. For example, a configured 12-hour overnight occurrence split at local midnight allocates 5 hours before midnight and 7 after midnight, even if an intervening DST change makes the elapsed interval 11 or 13 hours. DST changes do not change the cap total.

The result has separate collections/fields for:

- **Hard violations:** rule-code findings that make assignments invalid.
- **Staffing shortages:** unassigned required places. A partial roster with shortages may still be valid under D-063.
- **Soft preferences:** PD/PA/PN match or mismatch observations; they are not violations and have no numeric score.
- **Context completeness:** complete/incomplete status and unavailable boundaries. Incomplete context prevents a claim of full cross-boundary validation but is not itself an assignment violation.

Centralize stable codes, for example `assignment.role_mismatch`, `planning.hard_mark`, `rest.minimum_interval`, `hours.weekly_cap`, `coverage.place_unfilled`, and `context.boundary_unavailable`. The implementation fixes the complete code list for reuse by C-016/C-017 consumers.

## ROSTER.md rule-by-rule traceability

[`ROSTER.md`](../../ROSTER.md) is confirmed as anonymized historical source data, not a replacement for approved scheduling policy.

| ROSTER.md rule or source note | Corresponding approved rule | Validator enforcement | Planned tests | Cross-check |
|---|---|---|---|---|
| S1 07:00–15:00; S2 15:00–23:00; S3 23:00–07:00 | D-010 shift patterns retained as defaults by D-058/D-060; occurrence versions are authoritative | Consume configured occurrence data and actual instants; do not reconstruct intervals from short codes alone | Each pattern/class combination, including night shift crossing midnight | No contradiction; staffing remains configurable and versioned. |
| D12 07:00–19:00; N12 19:00–07:00 | D-010/D-058; D-044 rest, clarified by D-069 for scheduled hours | Configured 12 hours count as 12 for caps; actual interval controls rest/overlap | DST actual durations of 11/13 hours count as 12; exact actual-time rest boundaries | Hospital confirmation recorded in D-069. |
| Weekend/public-holiday shading and weekend/holiday patterns | D-010/D-017, D-044, C-012 | Use supplied local calendar classification and configured day class | Weekday/weekend-holiday matching; holiday workday-cap case | ROSTER shading is source data; legal-holiday classification uses the approved calendar source. |
| Closure note Dec 31–Jan 4; only morning shift attending Dec 31 | D-058 and D-070 | Validate assignments on every supplied occurrence normally, including a manual closure-date occurrence. Do not filter or reject by closure status. | Manual closure-date occurrence accepted by validator; automatic occurrence skip tested in 5B | The note is source-specific. D-058 manual exception and D-070 boundary are consistent. |
| Assistant, Registrar, Infirmier, Îngrijitor and Brancardier rows | D-010 baseline; D-055 naming; D-059/D-060 role rules | Match assignments against versioned staffing-place eligible role codes; reject `medic-sef` roster participation | Role match/mismatch, shared Infirmier/Îngrijitor eligibility, Head Doctor exclusion | Separate historical care-role rows are compatible with distinct employee roles and historical versions. |
| Staffing places implied by each shift and role | D-010 baseline, D-058 configurable counts, D-060 shared care, C-014 | Validate supplied places; report every unassigned required place as a shortage | Empty, partial, fully covered roster; per-place shortages | Defaults are not hardcoded as universal requirements. |
| Head Nurse / Registrar substitutes | D-056, D-059/D-060; D-065 post-publication qualification eligibility | Require the designated employee unless an approved recorded trigger applies; then require matching qualification and all other eligibility rules | Trigger/no trigger, wrong/missing qualification, otherwise-ineligible substitute | Emergency-chain lifecycle is outside 5A; assignment eligibility is covered. |
| Brancardier place and fallback | D-058/D-060 and business rules | Verify configured counts, the retained replaced source place, and the explicit stable fallback place metadata. Recorded `Concediu` on the designated assigned Brancardier requires exactly one linked shared-care place; an unassigned place alone does not. | Correct activation, missing place, incorrect activation, duplicate place, shared-care eligibility, zero-place case | The validator checks supplied places and reports defects; it does not synthesize staffing places. |
| C/L/E marks | D-061/D-063 | Reject assignment on the employee’s marked roster date | Each hard mark; overnight start-date handling; interactions with eligibility | Consistent with current prototype semantics. |
| PD/PA/PN marks | D-062/D-068 | Report preference outcome separately; do not reject assignments or add scores | Preference match/mismatch; assert validity does not change | Approved semantics even though ROSTER.md does not list these marks. |
| Roster labels and dates | D-067, Q-003 | Use local roster start date for ownership; actual instants for rest and cross-month restrictions | Dec 31 19:00–Jan 1 07:00 with next starts before/at/after Jan 2 07:00 | No contradiction. |
| Rest, hours and night limits are not stated in ROSTER.md | D-017 and D-044, clarified by D-069 | Enforce actual-time rest, overlap, one shift per roster date, five-day streak/48-hour rest, night limits, configured weekly cap and workday-based monthly cap | Exact limits and interactions below | Approved rules included despite ROSTER.md being a schedule rather than its policy source. |

## Approved scheduling rules in scope

- **Shift patterns and staffing:** Use the five approved weekday/weekend-holiday patterns as configured defaults. Each occurrence’s versioned staffing requirements expand into independently assignable places. Validate actual supplied places rather than imposing D-010’s default counts on every roster.
- **Professional roles:** Require a matching eligible professional role. Infirmier and Îngrijitor remain distinct employee roles but either may fill a shared care place. `medic-sef` is excluded from staffing.
- **Qualifications and substitution:** Require configured qualifications. A designated Head Nurse or Registrar remains assigned unless an approved recorded unavailability trigger permits the corresponding fixed substitute qualification. Being unassigned alone is not a trigger. The substitute must satisfy all other approved rules. D-065’s chain workflow remains out of scope.
- **Brancardier fallback:** Recorded `Concediu` for the designated assigned Brancardier replaces the affected place with exactly one additional Infirmier/Îngrijitor place and preserves the configured shared-care count. The normalized snapshot retains the replaced source place and links the separately supplied stable fallback place to both the source place and original Brancardier requirement. Validate missing, incorrect, duplicate, or ineligible fallback places without creating them. Unassigned and zero-count cases do not trigger fallback.
- **Planning marks:** C/L/E are hard restrictions. PD/PA/PN are soft observations with the approved shift mappings. Empty cells mean no date-specific restriction or preference. D-062 supersedes the older separate availability representation; no independent current availability mark is invented.
- **Coverage:** Report vacancies per required place. A partial roster with shortages can remain valid. No vacancy may be silently treated as a filled place.
- **Assignment integrity:** Enforce one assignment per place, no overlapping actual intervals, and at most one shift per roster date.
- **Rest:** After an 8-hour shift, require 24 hours between consecutive shift start times. After any 12-hour shift, require 24 hours from its actual end. Use actual instants and elapsed time.
- **Consecutive workdays:** At most five consecutive working days; require 48 hours after the fifth day from the actual end of the last shift. Streaks do not reset at week or month boundaries.
- **Night limits:** Weekday 23:00–07:00 and weekend/holiday 19:00–07:00 are night assignments. Allow at most three consecutive night assignments and five in a roster month; count once on local roster start date.
- **Weekly scheduled hours:** At most 48 configured scheduled hours per Monday–Sunday week in Europe/Bucharest.
- **Monthly scheduled hours:** At most eight configured scheduled hours multiplied by local-month workdays, excluding weekends and legal holidays.
- **DST and allocation:** DST does not change configured scheduled hours. Split configured hours at local week/month boundaries according to the local scheduled interval with no hour added or lost. Actual elapsed timestamps still govern rest and overlap.
- **Cross-month context:** Continue applicable rest, streak, night, weekly and monthly checks across boundaries. Distinguish confirmed empty context (`complete`, no assignments) from unavailable history/context (`unavailable`). An incomplete check is disclosed, not misreported as complete.
- **Closure dates:** The validator checks all supplied occurrences normally. Automatic occurrence creation skips closures in 5B; manual closure-date occurrences are allowed.

## Files

| Action | Path | What |
|---|---|---|
| Add | `backend/app/Services/WholeRosterValidator.php` | Validate a normalized whole-roster snapshot. |
| Add | `backend/app/Services/RosterValidationResult.php` | Separate hard violations, shortages, preference observations and context completeness. |
| Add | `backend/app/Services/RosterFinding.php` | Stable, ordered findings with affected roster entities. |
| Add | `backend/app/Services/RosterRuleCode.php` | Central rule/finding identifiers for later consumers. |
| Add | `backend/tests/Unit/WholeRosterValidatorTest.php` | Hand-built rule and interaction cases. |
| Possibly add | `backend/tests/Unit/Fixtures/WholeRosterFixtures.php` | Readable test builders if they reduce duplication. |

No migrations, routes, APIs, solver service, frontend, or lifecycle implementation are in 5A.

## Tests

| # | Behaviour | Planned PHPUnit case |
|---|---|---|
| 1 | Each default shift pattern matches configured period, class, local interval and night status | Unit cases for all five patterns and date classes |
| 2 | Role match, shared care eligibility, Head Doctor exclusion and required qualifications | Matching, mismatch, shared-place and excluded-role cases |
| 3 | Designated employee and Head Nurse/Registrar substitution with trigger, matching qualification and all other eligibility | Trigger absent/present, wrong/missing qualification, hard mark/rest failure, and qualified eligible substitute |
| 4 | Brancardier `Concediu` fallback, no fallback on unassigned/zero-place cases, shared count preserved | Correct activation; missing fallback; fallback without trigger; duplicate fallback; shared-care role eligibility; hand-built requirement/place cases |
| 5 | C/L/E independently block; empty marks do not; PD/PA/PN remain informational | Individual marks, preference match/mismatch and unchanged validity |
| 6 | Full, partial and empty coverage produce place-level shortages without hard violations | No vacancies, one vacancy and multiple vacancies |
| 7 | One shift per roster date, place exclusivity and actual-interval overlap | Same-day, duplicate-place and overlapping instant cases |
| 8 | 8-hour start-to-start and 12-hour end-to-start rest immediately before, exactly at and immediately after threshold | Actual timestamp boundary cases |
| 9 | Five consecutive workdays and 48-hour rest across week/month boundaries | Streak boundary and exact rest cases |
| 10 | Three consecutive night limit and five-per-month limit using roster start date | At-limit, over-limit, cross-month and overnight assignment cases |
| 11 | Weekly 48-hour and monthly workday-based caps immediately below, at and above limits | Configured-hour cap cases; holidays excluded from workdays |
| 12 | Configured 8/12-hour duration is unchanged when actual DST elapsed time is 7/9 or 11/13 hours | Spring-forward and fall-back scheduled-hour cases |
| 13 | Split configured hours at local week/month boundaries and preserve exact sum across DST | Week boundary spanning a DST transition; month-midnight split; assert split portions sum to configured total |
| 14 | Known-empty boundary context is complete; unavailable context is incomplete; supplied before/after assignments participate | Empty versus unavailable and cross-boundary rest/streak/night/hour cases |
| 15 | Multiple simultaneous findings are returned in stable order | Hard mark plus role mismatch; rest violation plus weekly cap; shortage alongside violation |
| 16 | Manual closure-date occurrence is validated normally; 5A does not filter by closure status | Valid/invalid assignments on supplied closure occurrence; creation skip tested in 5B only |
| 17 | Soft preference mismatch, shortage, hard violation and incomplete context remain distinct | Result-category combinations and validity assertions |

Verification used the isolated backend test service. The focused validator suite passed 51 tests and 101 assertions; the canonical backend suite passed 111 tests and 664 assertions. Assertions changed: 0. Repository-wide Pint reports three pre-existing style issues outside this slice; all six new PHP files pass Pint.

## Sequencing

Hand-built PHPUnit cases were created before the validator, run red because the validator class was absent, and then passed after implementation. Automatic closure-date occurrence skipping remains in 5B.

## Risks

| Risk | Mitigation |
|---|---|
| Solver and validator findings drift | Centralize stable codes and keep PHP validation as the acceptance authority. |
| Confirmed-empty history is confused with unavailable history | Encode boundary state explicitly and test both states. |
| Configurable staffing is confused with fixed defaults | Validate the actual occurrence version and supplied places. |
| DST shifts add or lose scheduled hours | Allocate configured local schedule duration across local calendar buckets and assert the total equals 8 or 12. |
| Closure handling lands in the wrong layer | Validate supplied occurrences normally in 5A; skip closure dates during automatic occurrence creation in 5B. |
| Payroll questions leak into scheduling caps | Keep Q-014 payroll treatment open and use D-069 only for scheduled-hour cap accounting. |

## Out of scope

- OR-Tools service/model, automatic occurrence creation, optimization and solver runtime/deployment changes (5B).
- Persistence, API, cutoff, concurrency, publication, correction and regeneration lifecycle (5C).
- Frontend/UI work (5D).
- Payroll, overtime, contract-hours reconciliation and compensatory-time policy; Q-014 remains open.
- Emergency replacement-chain workflow under D-065.
- New staffing rules, shift patterns, preference weights or workload formulas.

## Knowledge used

| Entry | Application | Call |
|---|---|---|
| `ROSTER.md` | Historical roster legend, assignments, holiday shading and closure note cross-checked above. | Confirm as historical source data, not policy authority. |
| D-010 / D-058 / D-060 | Default patterns, configurable staffing, shared care and fallback evolution. D-010 and D-058 are historical/superseded; use current successors. | Confirm current successor behavior unchanged. |
| D-017 | Night definitions and assignment limits. | Confirm unchanged. |
| D-044 | Rest, streak, weekly/monthly limits and local splitting. | Confirm unchanged; D-069 clarifies configured-hour accounting across DST. |
| D-056 / D-059 / D-065 | Fixed qualifications, substitution and post-publication eligibility. D-059 is superseded; use current rules. | Confirm current rules; chain workflow outside 5A. |
| D-061–D-063 / D-016 | Single-mark planning semantics; C/L/E hard, preferences soft. D-061–D-063 supersede earlier availability representation. | Confirm unchanged. |
| C-012 / C-014 / C-015 | Holiday source, shared-care API semantics, stable configured place identity and planning-input contract. | C-014 amended with owner approval on 2026-12-15; other behavior unchanged. |
| C-016 / C-017 | Solver findings and lifecycle validator consumers, using the same requirement/place/fallback representation. | Amended with owner approval on 2026-12-15; 5B/5C implementation remains out of scope. |
| D-066–D-068 | Laravel validation authority, cross-month behavior and preference semantics. | Confirm unchanged. |
| D-069 | Configured scheduled-hour accounting unaffected by DST; actual time for rest/overlap. | Approved and confirmed 2026-12-15. |
| D-070 | Closure creation belongs to 5B; 5A validates all supplied occurrences. | Approved and confirmed 2026-12-15. |
| Q-014 | Payroll and 12-hour payroll treatment remain open. | Keep open; out of scope. |
| PATTERN-009 | Independent optimization validation practice. | Keep candidate; not an approved dependency. |

All unchanged approved entries listed above are confirmed by the project owner. PATTERN-009 remains candidate. Q-014 remains open.

## Approval and implementation boundary

The project owner approved this 5A plan and its fallback-place amendment on 2026-12-15. Implementation and required checks are complete. No push is authorized by this plan.
