# Plan — Slice 5B: OR-Tools integration and complete month-wide scheduling optimization

## Status

**Approved by the project owner on 2026-12-16.** Slice 5B implementation and verification were completed under separate `/build` instructions. Verification evidence is recorded below. No Slice 5C work is included.

## Size

**L.** This slice adds a private solver service, full-month constraint model and Laravel integration, with pinned runtime/dependencies, CI and deployment updates. It also adds automatic occurrence creation that skips hospital closure dates.

## Approach

Build a versioned solver service that accepts the approved C-016 roster snapshot, creates assignment variables for eligible employee/place pairs across the entire month, applies all approved hard rules, and maximizes filled places. Use the existing PHP `WholeRosterValidator` as the acceptance boundary for complete solver results; invalid results are rejected, and partial valid results carry vacancy findings and Romanian explanations.

Keep assignments and collections in stable canonical order, pin solver/runtime dependencies, and use deterministic solver settings. Preferences may break ties only among equally eligible and equally ranked candidates, after approved rules. Return whether maximum coverage was proven or the best valid result was found without proof. Use the existing calendar classification provider for automatic occurrence creation, skipping closure dates while preserving manual creation during closures.

## Files

| Action | Path | What |
|---|---|---|
| Add | `solver/Dockerfile`, `solver/requirements.txt` | Build the private solver image and pin Python and OR-Tools dependencies. |
| Add | `solver/app/…` | Versioned request/response validation, CP-SAT model, stable serialization, vacancy findings and Romanian explanations. |
| Add | `solver/tests/…` | Solver contract, constraint, optimization, status and determinism tests. |
| Add | `backend/app/Services/…` | Canonical snapshot construction, private solver client, response validation/mapping, and independent whole-roster validation integration. |
| Add/update | `backend/app/Services/…` and occurrence-generation command/service | Create automatic monthly occurrences from configured shift patterns while skipping closure dates; retain the manual closure-date path. |
| Add | `backend/tests/Unit/…`, `backend/tests/Feature/…` | PHP tests for payload mapping, service failures, invalid solver responses, independent validation rejection, and closure-date skipping. |
| Update | `compose.yaml` | Add the private solver service and Laravel connection settings; publish no solver port. |
| Update | `docker-compose.prod.yml` | Add the pinned solver image on the private application network, accessible only to Laravel. |
| Update | `.github/workflows/ci.yml` | Build and test the solver image and include it in SHA-tagged GHCR publication/deployment dependencies. |
| Update | `docs/agents/ARCHITECTURE.md` | Record the implemented solver service and network boundary. |

No C-016 change is planned. C-017 persistence, generation API and lifecycle behavior remain for 5C.

## Tests

| # | Behaviour | Test |
|---|---|---|
| 1 | Contract version, required fields, stable IDs and canonical ordering | Solver contract tests; Laravel client mapping tests |
| 2 | Hard eligibility rules, each place filled at most once, employee conflicts and all approved rest, streak, night and hour limits | Hand-built CP-SAT model tests with expected feasible/infeasible cases |
| 3 | Shared-care staffing, qualifications, designated staff, triggered substitutes and Brancardier fallback places | Solver model tests against the normalized C-016 place representation |
| 4 | Maximum filled places without relaxing hard constraints; valid partial roster when coverage is impossible | Solver optimization tests; PHP validator acceptance tests |
| 5 | PD/PA/PN tie-break behavior without scores or guarantees | Tie-case tests proving preferences only distinguish otherwise equal candidates |
| 6 | Deterministic output for identical canonical input and pinned configuration | Repeated solver invocation tests |
| 7 | Actual timestamps govern rest/overlap; configured durations and local splits govern caps across week/month and DST boundaries | Exact-boundary solver tests, including the Dec 31 19:00–Jan 1 07:00 regression |
| 8 | Historical assignments affect cross-boundary constraints; unavailable context is disclosed | Before/after boundary fixtures; incomplete-context response test |
| 9 | Proven optimum, feasible result without proof, infeasible and timeout/failure handling | Solver status tests; no unproven result reported as maximum |
| 10 | Invalid solver output is rejected by Laravel’s shared validator before any persistence | Laravel integration tests with malformed and rule-violating responses |
| 11 | Automatic occurrence creation skips closure dates while manual closure-date creation remains allowed | Feature tests using the existing calendar provider boundary |
| 12 | Realistic month with approximately 20 employees measures performance | Representative full-month benchmark; report p95 against 10 seconds without weakening correctness |

Run backend/database tests only through the isolated `backend-test` service. Keep any database-dependent suites sequential unless separate test databases are configured.

## Sequencing

One builder: solver contract and focused model tests; implement the solver; add Laravel snapshot/client/validation integration; implement closure-aware occurrence creation; wire Compose, CI and production image flow; then run the full relevant suites and benchmark.

## Risks

| Risk | Mitigation |
|---|---|
| Solver model drifts from approved PHP validation rules | Keep Laravel validation authoritative and reject any result with hard violations. |
| Search cannot prove maximum coverage within the time target | Return valid feasible output with honest proof status; correctness takes priority over the 10-second p95 goal. |
| Boundary history is missing or incomplete | Preserve explicit context state and disclose unavailable history in the result. |
| Pinned solver image is unavailable or cannot run in CI/production | Build and exercise the pinned image in CI before adding it to release flow. |
| Closure filtering suppresses manually requested shifts | Apply closure skipping only to automatic occurrence creation; retain existing manual creation behavior. |
| Solver output includes unnecessary staff data | Send only contract fields needed for scheduling; exclude credentials and unrelated personal data. |

## Out of scope

- Persisting generation runs, assignments, vacancies, provenance or fingerprints; generation API and roster lifecycle (5C).
- Frontend or DS-008 generation/result UI and browser journey (5D).
- Cutoff, manual correction, regeneration preservation, downstream staleness and published-month conflict workflow (5C).
- Payroll, overtime and contract-hours reconciliation under Q-014.
- New scheduling rules, preference weights or workload formulas.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-066 | Private, pinned OR-Tools CP-SAT sidecar; Laravel owns business data and independent validation; hard rules remain hard; valid partial results include Romanian vacancy explanations. | Establishes architecture and solver authority boundary. | confirm |
| D-067 | Roster month follows shift start date; historical assignments remain scheduling context; missing history must be disclosed. | Sets month ownership and historical context inputs; lifecycle mutations remain 5C. | confirm |
| D-068 | Deterministic tie-breaks; preferences only after approved rankings; honest proof status; 10-second p95 is subordinate to correctness. | Governs model tie-breaks, reproducibility and status reporting. | confirm |
| D-069 | Configured shift duration governs caps across local DST boundaries; actual timestamps govern rest and overlap. | Required for solver hour and rest constraints. | confirm |
| D-070 | Automatic occurrence creation skips closures; manual closure-date occurrences remain allowed; validator checks all supplied occurrences. | Defines the 5B closure behavior. | confirm |
| D-017, D-044 | Night limits, rest, consecutive workdays, weekly/monthly caps and cross-boundary rules. | Core hard constraints in the solver. | confirm |
| D-056, D-060 | Fixed substitute qualifications and shared Infirmier/Îngrijitor staffing places. | Governs eligibility and place modeling. | confirm |
| D-061–D-063 | One planning mark per employee/date; C/L/E are hard restrictions; PD/PA/PN are soft; partial coverage is valid. | Governs planning inputs, constraints and partial results. | confirm |
| C-014, C-015 | Shared-care staffing representation and monthly planning inputs. | Defines solver input data consumed from Laravel. | confirm |
| C-016 | Versioned private Laravel-to-solver contract, normalized stable place identity, response status and validation boundary. | Implement this existing contract; no contract change planned. | confirm |
| C-012 | Romanian public-holiday calendar source. | Supplies calendar classifications used for workday caps and closure handling. | confirm |
| PATTERN-009 | Independently validate every optimization result; candidate status. | Relevant implementation practice; retain as candidate and do not treat as approved precedent. | confirm |
| Q-014 | Payroll treatment and reconciliation remain unresolved. | Scheduling caps use approved rules only; payroll is outside this slice. | confirm (remains open) |

**Confirmed unchanged before this plan:** D-017, D-044, D-056, D-060–D-064, C-012, C-014 and C-015. Their existing confirmation dates remain unchanged.

### Considered, not applied

- D-010 and D-058 — Earlier shift-pattern and staffing rules; use their current approved successors and versioned occurrence configuration.

### Assumptions (no entry behind them)

- None.

## Verification record — 2026-12-16

| Acceptance criterion | Result and evidence |
|---|---|
| 1. Versioned contract, required fields, stable IDs and canonical ordering | **Pass.** Solver rejects missing required fields and unsupported version. `RosterOptimizationServiceTest` proves collection-order-independent fingerprinting and stable employee, occurrence and calendar ordering. |
| 2. Hard eligibility, unique assignments, employee conflicts, rest, streaks, night and scheduled-hour caps | **Pass.** Solver and validator tests cover hard marks, role/qualification/designation, one shift per date, rest thresholds, consecutive workdays/nights, weekly/monthly caps and year/month boundaries. Exact 8-hour and 12-hour rest thresholds and the spring DST configured-hours split were also exercised. |
| 3. Shared care staffing, designated staff, substitutes and Brancardier fallback | **Pass.** Solver fallback/substitute tests and the snapshot/validator feature test pass. |
| 4. Maximum coverage subject to hard rules; valid partial roster | **Pass.** Solver returns valid partial coverage in constrained fixtures; the complete result is independently checked by Laravel in the live integration test. |
| 5. PD/PA/PN tie-breaks without numeric scores or guarantees | **Pass.** Equal-eligibility tests verify each preference maps to its matching period. Repeated inputs preserve assignments, vacancies, status and proof flag. |
| 6. Deterministic output under pinned configuration | **Pass.** Repeated solver invocation and canonical request fingerprint tests pass. |
| 7. Actual timestamps for rest; configured local hours across week/month/DST boundaries | **Pass.** Exact rest-boundary tests, the Dec 31 19:00–Jan 1 07:00 split regression, and DST elapsed-versus-configured-hours test pass. |
| 8. Historical assignment context and disclosure when unavailable | **Pass.** Solver tests cover before- and after-boundary assignments, cross-month constraints and incomplete-context reporting. |
| 9. Honest OPTIMAL/FEASIBLE, infeasible and timeout/failure handling | **Pass.** A simple fixture proves OPTIMAL; the realistic benchmark returned FEASIBLE with `optimality_proven=false`; conflicting preserved locks fail closed as infeasible. Laravel accepts FEASIBLE without claiming an optimum and maps a client timeout to unavailable. |
| 10. Laravel rejects malformed or rule-violating results before persistence | **Pass.** Fake-response tests reject malformed payloads and a hard-mark violation. A live HTTP integration test also sends a canonical snapshot to the solver and validates the response through `WholeRosterValidator`. No persistence is part of 5B. |
| 11. Automatic creation skips closure dates and manual closure creation remains allowed | **Pass.** `ShiftOccurrenceTest` verifies both behavior paths and preserves manually created closure occurrences. |
| 12. Representative 20-employee month performance; p95 against 10 seconds | **Target missed.** Five repeated solves of January 2027, using all five configured patterns, 82 occurrences and 264 places, produced a latest end-to-end p95 of **12,506 ms** and CP-SAT p95 of **10,319 ms**. The final result was **FEASIBLE**, 256 places filled and 8 vacant, with `optimality_proven=false`. No hard rule was relaxed. |

### Commands and measured outcomes

- `docker compose -p p47-local run --build --rm solver python -m unittest discover -s tests -v` — **21 passed** in 59.170 s. The additional after-boundary rest test added during verification passed separately (**1 passed**). The benchmark in the full run measured 12,506 ms end-to-end p95 / 10,319 ms CP-SAT p95 across five runs, 20 employees, 82 occurrences and 264 staffing places; final status FEASIBLE, 256 assigned and 8 vacant.
- `docker compose -p p47-local run --build --rm backend-test composer run test` — **115 passed**, 686 assertions. A prior run found `fallback.invalid`; the feature failed because PHP converted numeric requirement string keys to integer array keys before a strict string membership check. The redundant check was removed; the focused `ShiftOccurrenceTest` then passed **11/11**, and the subsequent full feature run passed.
- `docker compose -p p47-local run --rm backend-test php artisan test tests/Unit` — **60 passed**, 123 assertions. After adding timeout handling coverage, `RosterOptimizationServiceTest.php` passed **7/7**, 17 assertions.
- `docker compose -p p47-solver-integration run --build --rm solver-integration-test` — **1 passed**, 5 assertions, using the real Laravel HTTP client and solver container over an internal test network. Its dedicated PostgreSQL container provides the `postgres-test` DNS alias needed by Laravel’s database identity guard; the integration test does not migrate or mutate data. The existing `backend-test` service remains attached only to its existing test network.
- Focused solver boundary/DST tests — **3 passed**, then the after-boundary test — **1 passed**. The full solver suite also includes required-field, preference, repeatability, infeasibility and realistic-month cases.
- `docker compose -p p47-local run --rm backend-test composer run lint` — **failed with 3 pre-existing style issues** in `RosterInputController.php`, `RosterInputE2eSeeder.php` and `RosterInputTest.php`. The three Slice 5B style issues found in that run were fixed with Pint; no unrelated files were changed.
- `python3 docs/agents/tools/ledger-lint.py` — passed; it reports the repository’s existing long-ledger warnings for DECISIONS, CONTRACTS and OPEN-QUESTIONS.
- Python compilation, deployment shell syntax, Compose/production/workflow YAML parsing and `git diff --check` — passed.

### Verification changes and remaining items

- The validator’s fallback target check relied on strict comparison of a string requirement ID against PHP’s integer-converted numeric array keys. Removing the redundant membership check preserves target validation through the already-resolved requirement and makes a valid shared-care fallback pass.
- Rest/streak constraints now aggregate candidate variables by employee and occurrence before adding equivalent pairwise constraints. This keeps the approved hard rules intact. The measured 10-second p95 goal is still missed; the benchmark result is reported honestly as FEASIBLE.
- Added a real Laravel-to-solver integration test, its isolated private Compose network/service, and a CI job. The existing `backend-test` network remains limited to the test database.
- The repository-wide PHP style check remains red only for the three listed roster-input files, outside this plan. The 10-second performance target remains the only unmet solver criterion. Slice 5C, merge, push and deploy were not started.

## Performance follow-up — 2026-12-16

**Scope:** Continue Slice 5B from local commit `0aeb79b`. No 5C behavior, contract, hard rule, benchmark threshold or solver time limit was changed.

### Investigation and implementation

- The representative benchmark constructs the January 2027 request in Python and times five calls to `solve()`. Its “end-to-end” value includes solver request validation, model construction and CP-SAT; it does **not** include Laravel snapshot construction, the private HTTP hop or PHP whole-roster validation. CP-SAT elapsed time is separately reported from OR-Tools.
- Initial five-run baseline on this branch: **11,265.4 ms end-to-end p95 / 10,005 ms CP-SAT p95**, 82 occurrences, 264 places, 256 filled and 8 vacant; final status FEASIBLE, optimality not proven.
- Model profiling identified repeated parsing and splitting of identical occurrence timestamps/configured hours while constructing employee weekly/monthly constraints. The solver now computes those immutable values once per solve and reuses them. Rest-pair construction now sorts by parsed timestamps and stops scanning once later occurrences are outside the applicable rest window; the constraints inside that window are unchanged.
- CP-SAT automatic branching was tested with one search worker, the same random seed, objective and decision strategy. Preference tie-case and repeatability tests passed. It found 258 assignments versus 256 under fixed branching on this dataset, so automatic branching is retained; results remain FEASIBLE and are not represented as optimal.

### Updated benchmark

Same Docker solver image, request factory, January 2027 dataset, five sequential solves, 10-second per-solve cap, and nearest-rank p95 (`ceil(0.95 * 5)`) were used. The final isolated benchmark reported **10,425.4 ms end-to-end p95 / 10,002 ms CP-SAT p95**, 82 occurrences, 264 places, 258 filled and 6 vacant; final status FEASIBLE, optimality not proven.

| Measurement | End-to-end p95 | CP-SAT p95 | Filled / vacant | Status |
|---|---:|---:|---:|---|
| Previously saved verification | 12,506 ms | 10,319 ms | 256 / 8 | FEASIBLE, not proven |
| Fresh baseline at `0aeb79b` | 11,265.4 ms | 10,005 ms | 256 / 8 | FEASIBLE, not proven |
| Updated implementation | 10,425.4 ms | 10,002 ms | 258 / 6 | FEASIBLE, not proven |

Against the fresh baseline, end-to-end p95 improved by **840.0 ms (7.46%)** and coverage increased by two places; CP-SAT p95 changed by **-3 ms**. Against the previously saved result, end-to-end improved by 2,080.6 ms and CP-SAT by 317 ms. The acceptance target remains **unmet**: the updated run exceeded 10,000 ms by 425.4 ms end-to-end and 2 ms CP-SAT. No threshold or time limit was relaxed, and no optimality claim is made.

### Regression and validation results

- `docker compose -p p47-local run --rm solver python -m unittest discover -s tests -v` — **22 passed**. Its embedded five-run benchmark measured 10,484.3 ms end-to-end p95 / 10,005 ms CP-SAT p95, 258 filled, 6 vacant, FEASIBLE and not proven optimal. Variation from the isolated benchmark is retained as observed evidence; the standalone run above is the comparison measurement.
- `docker compose -p p47-local run --build --rm backend-test composer run test` — **115 passed**, 686 assertions.
- `docker compose -p p47-local run --rm backend-test php artisan test tests/Unit` — **61 passed**, 125 assertions.
- `docker compose -p p47-solver-integration run --build --rm solver-integration-test` — **1 passed**, 5 assertions; real Laravel HTTP client and solver container on the isolated integration network.
- `docker compose -p p47-local run --rm backend-test composer run lint` — **failed only on the same three unrelated legacy files**: `RosterInputController.php`, `RosterInputE2eSeeder.php` and `RosterInputTest.php`. They were not changed.
- `python3 -m py_compile solver/app/solver.py solver/app/server.py solver/tests/test_solver.py` and `git diff --check` — passed.
- `python3 docs/agents/tools/ledger-lint.py` — passed with existing long-ledger warnings for DECISIONS, CONTRACTS and OPEN-QUESTIONS.

### Remaining finding

The realistic-month performance acceptance criterion remains unverified as a pass and is currently missed. CP-SAT uses nearly the full configured 10-second allowance on the representative dataset. Further improvement requires a model/search optimization that preserves the approved maximum-coverage objective, deterministic behavior, every hard constraint and honest proof status. Slice 5C, merge, push and deploy were not started.
