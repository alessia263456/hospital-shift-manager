# Plan — Slice 5B: OR-Tools integration and complete month-wide scheduling optimization

## Status

**Approved by the project owner on 2026-12-16.** This plan authorizes Slice 5B implementation only after a separate `/build` instruction. It does not authorize implementation now.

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
