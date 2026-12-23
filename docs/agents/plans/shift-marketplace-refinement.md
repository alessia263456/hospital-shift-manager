# Plan — Shift Marketplace refinement

**Status:** Complete · owner approved; commit and local `main` merge requested.
**Approved:** 2026-12-23, including clarification that illness-related transfer initiation belongs to the Head Nurse's future absence-management workflow. Preserve backend support; do not build that workflow in this session.
**Branch:** `feat/shift-marketplace-refinement`
**Project/worktree:** `/home/elena/Work/web2_proiecte/proiect2` (no separate worktree).

## Approved scope

Refine the existing DS-010 marketplace while preserving two-person and automatically discovered three-person exchanges, optimized direct-first search, on-demand eligibility, same-month rules, deadline, consent, Head Nurse approval, real-time updates and backend validation. Remove manual three-person and illness-transfer choices from employee request creation while retaining backend illness transfer support. Do not implement absence management or emergency replacements.

## Implemented so far

- Employee request type choices omit `chain_swap` and `illness_transfer`; automatic chain discovery and chain submission from an open offer remain.
- Employee shift choices and active offers are filtered to future shifts. Named request flow selects a colleague first, then that colleague's future shift with date, type and hours.
- Response section filters to requests requiring an action from the signed-in employee. Three-person requests display participant give/receive legs; offer validation errors render inside their offer card.
- Removed requested explanatory copy and numeric shift badges. Head Nurse history is a compact selectable list with from/to date filters. CTA styles were adjusted for intermediate and mobile widths.
- Added `VITE_CACHE_DIR` override to run Vite with a fresh writable cache when the existing `node_modules/.vite` cache is inaccessible.
- Populated responsive real-API verification exposed a Head Nurse layout overflow at 768px. The approval list and detail pane now stack at medium widths, and comparison rows fit the available panel width.

## Current regression evidence

- `npm run typecheck`, `npm run lint`, and `git diff --check`: passed after the final changes.
- Backend marketplace regressions already passed on this WIP: 24 tests, 202 assertions. No backend code changed during this continuation.
- Mocked marketplace Playwright suite: 13/13 passed. Added coverage for Head Nurse date filters and full chain details, offer-scoped failures, pending-to-approved validation labels, participant names, and coded shift colors. Corrected stale assertions for the removed eligibility copy and old heading.
- Populated isolated real-API marketplace Playwright suite: 4/4 passed. It exercised the retained illness-transfer backend endpoint, employee proposal, owner acceptance, Head Nurse review/rejection and live Reverb refresh. It captured Employee and Head Nurse light/dark screens at 390px, 768px and 1440px; document-width assertions passed at each viewport. The support-only transfer offer is created directly through the backend endpoint because its employee creation choice is intentionally absent.
- Browser runs required network permission for the local Vite server and Docker access for the isolated Compose e2e stack. The last real-API run completed without leftover Playwright, test or Vite processes.

## Acceptance review · 2026-12-23

| Original refinement request | Result | Evidence |
|---|---|---|
| Keep employee creation to named and open two-person exchange flows; hide manual three-person and illness-transfer choices | Complete | Mocked form test verifies both options are absent; backend illness-transfer route remains covered and available for the later Head Nurse absence workflow. |
| Show only future own shifts and active future offers; named flow asks for colleague before their future shift with readable date, type and hours | Complete | Mocked form and search tests; populated real API shift picker and offer flow. |
| Show only requests needing the signed-in employee's response; show participant give/receive legs for three-person requests | Complete | Mocked response-section and chain-history tests. |
| Keep offer/search validation errors inside their offer card | Complete | Focused two-offer error test verifies one card receives the error and the other does not. |
| Keep direct candidates before automatic chain fallback, on-demand eligibility, same-month rules, cutoff, consent, approval, validation and live updates | Complete | 24 backend tests / 202 assertions at the WIP checkpoint; mocked direct-first and full-cycle chain tests; isolated real API proposal/approval and two-session Reverb refresh. |
| Remove stale explanatory copy and numeric shift badges; use compact selectable Head Nurse history with date filters | Complete | Mocked absence assertion, filtered history/detail test, and inspected populated real API screens. |
| Keep profile names, coded shift colors and pending/approved validation wording | Complete | Mocked chain details assert participant names, morning/afternoon/night classes, and status-specific validation labels. |
| Fit employee and Head Nurse screens at 390px, 768px and 1440px in both themes | Complete | Twelve inspected populated real-API screenshots under `docs/design/screens/implementation/DS-010.marketplace-*`; viewport overflow assertions pass. The 768px Head Nurse overflow was fixed. |
| Preserve the approved DS-010 interaction and visual direction | Complete | The approved mock is unchanged; implementation captures were reviewed against it. |
| Record owner-reported manual success and keep scope limits visible | Complete | Owner reports successful normal two-person exchanges and a three-person exchange from Asistent 8 to Asistent 2. Absence management/emergency replacements remain deferred; Q-017/Head Doctor validation and live-trial gates remain pending. |
| Update registry, requirements evidence and daily plan; review diff and whitespace | Complete | All three documents updated; `git diff --check` passes. |

No additional API contracts, approved decisions, or ledger entries were introduced. At this acceptance checkpoint, the branch awaited owner review; final approval and merge authorization are recorded below.

## Scope and knowledge

No API contract or approved decision changes are planned. Preserve D-025, D-080, D-095, D-097 and D-098 and C-025. Q-017 remains pending; this session records user-reported manual testing but does not claim that separate Head Doctor validation or live trial gates are complete. Backend illness-transfer support and historical records remain available for the future Head Nurse absence-management workflow.

## Final frontend refinements · 2026-12-23

- Employee request rows use individualized response status copy, consistent grid columns, a subtle warning-token accent for requests awaiting the current employee, and a visible Details affordance. Requests needing employee action sort first. Accept, reject and cancel actions remain available inline in `Necesită răspuns` and in the details dialog.
- The employee new-request action follows the compact DS-010 floating pill treatment at mobile and intermediate widths, with space reserved in the content. The original desktop header placement remains at wide widths.
- Approved Head Nurse history omits the redundant success checklist. Pending validation and actual manual-review conflict information remain visible. Head Nurse date filters use styled `dd.mm.yyyy` text fields with native calendar pickers.
- Mocked marketplace Playwright: 13/13 passed, including direct response actions, ordering/highlight, per-person response labels and approved-history checklist absence. Typecheck, lint and whitespace checks passed.
- Populated isolated real-API responsive test: 1/1 passed. It exercised an actual request and approval workflow, refreshed Employee and Head Nurse screenshots in light and dark themes at 390px, 768px and 1440px, and added populated Head Nurse history captures with Romanian date fields in both themes. Both roles were checked for overflow at 12 viewport widths (390, 630, 639, 640, 700, 720, 721, 768, 960, 961, 1024 and 1440px). Employee CTA containment within the main area and reserved bottom clearance passed. All fourteen refreshed screenshots were visually inspected against DS-010.
- No backend, validation rules, scheduling rules, API contract, merge or commit changes were made.

## Final owner refinements · 2026-12-23

- **Owner approval:** The owner manually tested and approved the completed implementation on 2026-12-23, including commit and merge to local `main`.

- Response-needed request cards now use an amber border only; the red vertical accent and warning fill are removed. Hover and focus keep the surface fill. Each card places the participant-based title at top left, its status at top right, the compact shift comparison and Details affordance beneath, all applicable actions inside the same card, and the Details control aligned to the card’s bottom right. Multi-person response labels name each pending participant.
- Named exchange submission failures stay in the creation form and clear when relevant input changes. Offer-card failures clear when the offered-shift input changes. Failures from inline and details-card actions stay with their originating card. The redundant `PIAȚA SCHIMBURILOR` dialog eyebrow was removed.
- Added regression coverage for participant title/status alignment, border-only response treatment and form-local named exchange errors. `npm run typecheck`, `npm run lint`, and `git diff --check` pass. Mocked marketplace Playwright passes 14/14.
- Populated isolated marketplace checks pass 4/4 after rerunning one employee page-load case that initially raced backend startup. The real-API responsive flow captured both roles in light/dark at compact, medium and wide widths; the live Reverb workflow also passed. A full 76-test E2E run passed 69 and exposed three failures: a pre-existing roster generation 503 and two cases affected by backend readiness / a stale less-than-24-hour fixture. The marketplace page-load check passed after adding a readiness wait; the Reverb test passed with a shift that satisfies its 24-hour rule.
- No backend rules or workflow code changed. Commit and local merge were pending owner review at this checkpoint.
