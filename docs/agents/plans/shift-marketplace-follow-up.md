# Plan — Shift Marketplace follow-up

**Status:** approved and implemented on 2026-12-22 in commit `c9197ae`; focused acceptance review recorded below.
**Branch at planning:** `main`, commit `1451ed7`.
**Scope:** fix the chain-search timeout and inconsistent employee eligibility display; defer expensive direct and chain search until requested; list active future offers across published months; enforce the newly approved same-month exchange boundary; consolidate the Employee request list; correct the action placement and shift illustrations. Absence management and emergency replacements remain deferred.

## Confirmed manual evidence

The project owner manually completed a normal two-person exchange, including Head Nurse approval, and verified the resulting published roster updates. Preserve this working workflow and retain its existing backend proposal-time and approval-time validation.

## Findings and outstanding bugs

- **Chain-search timeout confirmed in local backend logs:** a `POST /api/marketplace/chains/discover` request began at 15:21:48 on 2026-12-22. Laravel logged `Maximum execution time of 30 seconds exceeded` at 15:22:42 in `Illuminate/Database/Eloquent/Builder.php`. This matches the reported server error while Asistent 8 searched for a chain for the December 30 offer. Another chain search completed in about two seconds, so the dense candidate path is the likely performance trigger. The fix is candidate pruning; do not increase PHP's execution timeout or skip whole-roster validation.
- **Asistent 3 eligibility states are inconsistent:** `ShiftMarketplace.tsx` currently calculates reciprocal options for every eligible open offer during every refresh, only against the currently selected month. Repeated refreshes and stale per-offer results can leave the display inconsistent. The full reciprocal and chain calculations will move behind the search action. Keep the existing per-offer offered-position eligibility indicator required by C-024.
- **Cross-month behavior:** existing code can validate and lock exchange legs in more than one published month, and no earlier approved rule prohibited cross-month exchanges. The owner has now explicitly approved a same-month exchange boundary. Constraint validation still evaluates relevant assignments across month boundaries.

## Approved scope and decisions

- **D-095:** preserve consent, cancellation/withdrawal, deadline and expiry semantics, Head Nurse approval, atomic roster updates and history.
- **D-096:** preserve all-offer visibility, employee-specific offered-position eligibility, participant-scoped whole-roster validation and required role/qualification coverage.
- **D-097 (approved):** all legs of a direct exchange or three-person chain must be in one calendar month. For an open offer, that month is the offered shift's month; for a named exchange, all legs share the first leg's month. Continue checking rest, consecutive work, scheduled-hour limits, availability and other applicable constraints across the month boundary.
- **C-025 (approved):** supersedes C-024 and preserves the existing lifecycle and endpoint shapes while specifying same-month search, on-demand direct-first search with automatic chain fallback, future cross-month offer presentation, and the consolidated Employee request list.
- **D-098 (approved during focused review):** offer listing must not run employee-specific offered-position validation. Keep the compatibility field `eligible_for_offered_place` as `null`; evaluate eligibility on explicit direct search, illness-transfer proposal, and the required proposal/approval revalidation paths. D-098 supersedes D-096's eager eligibility-display clause while retaining its participant-scoped validation requirements.
- **Visual direction:** use the approved DS-010 mock, current components, existing design tokens and icons. The owner clarified that no mock redesign is necessary. Leave the DS-010 mock unchanged and compare implementation screenshots against it.
- **Deferred:** absence recording/management and Head Nurse-initiated emergency replacement chains.

## API and implementation decisions

- Do not add a future-calendar endpoint. It was considered in the earlier draft and removed after owner clarification.
- Show active future offers from published months together in chronological shift order and remove the offer-page month selector. Reuse existing marketplace offer reads; ensure the current 200-row listing cap does not hide active future offers.
- On `Caută o tură de schimb`, load the existing employee shift read for the offered shift's month (`GET /api/shifts?month=YYYY-MM`). Filter candidate positions to that month and applicable submission deadline, then call the existing eligible-shifts API.
- The initial offer list returns `eligible_for_offered_place: null` and performs no per-offer whole-roster validation. Keep all offers visible; eligibility is enforced by search or proposal API validation.
- If valid direct candidates exist, show them. Otherwise call the existing chain-discovery API with same-month candidates. If both searches return no valid result, show `Nu ai ture eligibile pentru acest schimb.` Clear prior results before each search.
- Prune candidates that cannot form a distinct-participant same-month cycle before whole-roster validation. Run the existing validator for every remaining complete cycle; preserve cross-month boundary context. Keep proposal and final-approval revalidation unchanged.
- Combine owned offers and requests in one chronological `Solicitările mele` list. An offer with a related request appears once, with its current lifecycle state and applicable existing actions.
- Fix `+ Solicitare nouă` placement at compact, medium and wide widths using the existing responsive navigation geometry, spacing tokens and safe-area insets. Use existing roster color tokens and icon components to distinguish morning, afternoon and night shifts.

## Files

| Action | Path | Purpose |
|---|---|---|
| Update | `docs/agents/DECISIONS.md` | Record approved D-097 same-month exchange scope. |
| Update | `docs/agents/CONTRACTS.md` | Supersede C-024 with approved C-025; no new API endpoint. |
| Update | `docs/agents/BUSINESS-RULES.md`, `docs/API.md` | State same-month exchange legs, on-demand search, chronological future offers and retained boundary validation. |
| Update | `backend/app/Services/ShiftMarketplaceService.php` | Prune impossible chain candidates and enforce same-month legs for eligible search, chain discovery, request creation and approval validation as appropriate. |
| Update | `backend/tests/Feature/ShiftMarketplaceTest.php` | Timeout regression, same-month direct/chain boundaries, boundary constraint validation and unchanged two-person lifecycle. |
| Update | `frontend/src/ShiftMarketplace.tsx` | On-demand direct-first search/fallback, active future chronological offers, no-result copy and unified request list. |
| Update | `frontend/src/index.css` | Responsive/safe-area action placement and shift-type color/icon treatment. |
| Update | `frontend/tests/shift-marketplace.spec.ts`, `frontend/tests/shift-marketplace-real-api.spec.ts` | Search request behavior, multi-month offers, list uniqueness/actions, role responses and responsive/theme checks. |
| Update | `docs/REQUIREMENTS.md` | Record named tests and verified evidence after implementation. |
| Update | `docs/DAILY-PLAN.md` | Record current progress and remaining follow-up work. |

No database migration, new calendar endpoint, new scheduling engine, mock redesign, absence workflow or emergency replacement UI is in scope.

## Acceptance tests

1. The dense December 30 Asistent 8 chain-search scenario completes without the 30-second timeout and returns only valid same-month alternatives.
2. Cross-month chain candidates are excluded. Boundary rest and other existing scheduling constraints still consider adjacent-month assignments.
3. Proposal and Head Nurse approval still revalidate current assignment, availability, cutoff, qualification, role and scheduling constraints.
4. A normal two-person exchange still reaches approval and updates both published assignments and assignment history atomically.
5. Initial marketplace load does not call reciprocal `eligible-shifts` for every offer. Clicking search checks the offered month's direct candidates first, invokes chain discovery only if direct search returns none, and displays the exact Romanian no-result text when both searches fail.
6. Offers from multiple published months appear in chronological order without a month selector. Search candidate selections are restricted to the offered month and actual 24-hour submission cutoff.
7. Owned offers and associated requests appear once under `Solicitările mele`, with lifecycle states and currently permitted actions intact.
8. Employee and Head Nurse views work against real API responses. Desktop, mobile, light and dark screenshots are reviewed against approved DS-010.
9. Record initial-load request count, wall time and endpoint timings before/after the on-demand change using the same real-API scenario. Record direct and chain search timings separately.

## Sequencing

1. Record the current page-load request and timing baseline using the existing real-API browser scenario.
2. Add/adjust backend regression tests for dense search, same-month rejection and cross-boundary validator context; show each new test failing for the intended reason.
3. Implement candidate pruning and same-month enforcement while retaining the existing validator.
4. Implement on-demand direct-first search with chain fallback and same-month calendar reads.
5. Implement future offer ordering, consolidated request history, responsive action placement and color-coded shift illustrations.
6. Run backend tests, frontend typecheck/lint/build and relevant Playwright checks. Verify both roles against real backend responses and compare performance before/after.
7. Review light/dark screenshots at compact, medium and wide viewports against DS-010; update requirements evidence and ledger lint.

## Proposals requiring approval

None remain for this scoped work. The same-month restriction and C-025 contract are explicitly approved by the project owner. The earlier proposed all-future calendar endpoint is omitted. Do not introduce further product rules; raise a new proposal if an implementation reveals a genuine unresolved decision.

## Focused acceptance review · 2026-12-22

- **Chain-search profile:** the 253-assignment valid-chain scenario now returns its first valid alternative in 226ms (42 SQL queries, 10 candidate pairs considered, 6 full `WholeRosterValidator` calls). The 253-assignment no-chain scenario returns empty in 1,198ms (27 SQL queries, 253 candidate pairs, 126 full validations). It reuses the loaded monthly roster and a base snapshot, rejects impossible candidates before whole-roster validation, and stops on the first fully valid chain. The existing test budget and Laravel timeouts are unchanged.
- **Stale searches and refreshes:** frontend search results now carry a refresh generation. A search response arriving after a marketplace refresh is ignored. The targeted Playwright regression delays the month read, triggers a refresh, then releases the old response and checks that no exchange eligibility or chain result is accepted. Automatic offer refresh only reloads listing data; the offers endpoint has 0 validator invocations with multiple active offers, so refresh does not restore eager eligibility work.
- **Reservation race:** a real two-process PostgreSQL test now races two proposals for one offer; one reserves it and the other receives a conflict. The database test passes (1 test, 4 assertions).
- **Live Reverb refresh:** the isolated seed publishes Asistent 4's December roster and gives the test account a future December 24 assignment. The real-API browser test waits for shift options to finish loading, submits that offer in one authenticated employee session, and confirms the second authenticated employee reloads the offer listing on the real Reverb event. Offer listing reads increased from 2 to 6; eager eligibility/chain requests remained 0. The created offer is cancelled at test end to leave the E2E database clean.
- **Discovered chain submission:** the returned cycle starts at the offer owner, while request creation validates that the logged-in searcher owns the first leg. Chain submission now rotates the cycle to put the initiating employee's assigned leg first and retains the backend initiator check. It includes the source offer ID; the server verifies the owner-to-initiator offer leg and reserves the offer under lock in the same transaction. The end-to-end lifecycle regression discovers and submits that result, rejects an outsider and the offer owner as initiators, rejects a second reservation, collects consent from the other two participants, obtains Head Nurse approval and verifies all three assignment changes/history rows.

- The December 30 regression passes against a 253-assignment imported December roster with a known valid chain and a no-chain variant. It took 226ms for the valid case and 1,198ms for the no-chain case; no timeout was increased.
- The valid three-person chain, direct-first/chain-fallback behavior, cutoff, same-month rejection, previous-month boundary rest, consent, cancellation, Head Nurse approval and atomic roster updates pass backend and mocked-browser regression tests. Live Reverb refresh is also covered by the real-API two-session test described above.
- Real-API Employee and Head Nurse checks pass. The isolated API seed contains no active offers or pending requests, so those checks and the 12 screenshots verify empty states/layouts; they do not verify populated shift illustrations or a real-API exchange. Reviewed screenshots cover 390px, 768px and 1440px in light/dark. The compact Employee CTA is visible above bottom navigation; tablet/desktop action placement is visible in the header.
- Initial-load code and tests show no per-offer `eligible-shifts` calls. The saved single-run local comparison is Employee 6,287ms/12 requests → 5,132ms/12 and Head Nurse 3,177ms/5 → 3,014ms/4. A fresh cold-container run measured Employee 11,165ms/11 and Head Nurse 3,926ms/4; startup variance makes this run unsuitable as a direct performance comparison. Search response measurements are test-fixture timings, not production measurements.
- Follow-up fix regression: the backend discovery → submission → consent → approval test passes and verifies source-offer reservation, initiator-first persisted ordering, all three assignment changes and three history rows. A mocked Playwright regression verifies that the UI submits all discovered legs and the source offer ID. The direct two-person proposal/reservation path remains unchanged. No deployment was performed. Absence management and emergency replacements remain deferred.
- Follow-up focused suite: `ShiftMarketplaceTest` plus `ShiftMarketplaceConcurrencyTest` passed 24 tests / 202 assertions; the mocked marketplace Playwright file passed 9/9. Frontend typecheck and lint passed.

## Eager eligibility follow-up · 2026-12-22

- The acceptance review found `offers()` called `eligibleToView()` per listed offer, invoking the whole-roster validator before any search click. The user explicitly directed removal; D-098 records the approved correction.
- With two active offers, backend instrumentation counted 0 validator invocations during `GET /offers`, then 3 for direct search with two candidate shifts (the offered-position check plus two candidate validations). The valid chain fixture separately counted 2 validations for the rejected direct candidate and valid complete chain.
- With three mocked active offers, the frontend issued 0 exchange search requests before a click. Clicking one offer issued one monthly shift read, one direct eligibility request, then one chain request after direct returned no results. The isolated real-API seed publishes a future creator shift so the Reverb regression can submit and broadcast a real offer.
