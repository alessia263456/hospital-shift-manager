# Plan — DS-003 and DS-004 visual and loading refinements

**Status:** Done; owner manually inspected and approved the DS-003 and DS-004 changes on 2026-12-26.
**Base:** local `main` at `9663c20`

## Size

M — two dashboard views, shared date formatting, a small additive marketplace response field, and responsive light/dark regression coverage.

## Audit findings

- DS-003 currently renders schedule colleagues in the hero. The owner now wants schedule-colleague names removed from the dashboard, while marketplace request partner names remain visible. D-101 currently requires colleagues in the Employee dashboard, so this needs the D-103 proposal below.
- The Employee requests API already returns `participants[].name` and `state`. The request model and database already store `decided_at`, but `ShiftMarketplaceService::requestData()` omits it from JSON. No schema migration is needed; the only missing API field for the requested approved date is this existing timestamp.
- The offer count is rendered twice: once as a count with a generic noun and again as a sentence. The request card shows only kind and status, despite the API already providing participant names.
- Romanian date strings from `toLocaleDateString('ro-RO')` begin with lowercase weekday or month names. The seven-day weekday abbreviations use the same lowercase formatting.
- During loading, DS-003 derives the no-data `dayoff` hero class and displays its coffee illustration; weekly dates appear as unassigned, and the two dashboards render some content before their requests settle. There is no existing shared skeleton component.
- `DS-003-dayoff.png` is an opaque full-canvas image with a turquoise background, while `.hero-dayoff` uses a green background. The color mismatch and image bounds create the visible rectangle and abrupt edge; keep the original PNG and correct its presentation in CSS.
- The week legend has text only. Today’s blue fill is also overwritten by the work-day fill when both states apply, so it needs an independent today marker.

## Approach

Keep the existing dashboard card geometry, approved illustrations and token set. Remove schedule-colleague names, remove the redundant copy, and show each recent marketplace request as a named exchange with its current status and, when approved, the decision date. Add the already-persisted decision timestamp to the request response, document it, and cover it with a backend response test. Use a shared capitalization/date formatter and neutral token-based skeletons that preserve each card’s dimensions until all dashboard reads settle; adjust the free-day image treatment without changing its PNG.

## Files

| Action | Path | What |
|---|---|---|
| Change | `frontend/src/EmployeeDashboard.tsx` | Remove schedule-colleague names and redundant copy; render one correctly pluralized offer count; show marketplace request partner, status and approved date; capitalize all displayed weekday/month labels; withhold data-driven content until loading completes. |
| Change | `frontend/src/HeadNurseDashboard.tsx` | Capitalize displayed weekday/month labels and render neutral skeletons in the existing hero, summary and coverage cards while requests are pending. |
| Change | `frontend/src/dashboardAttendance.ts` | Reuse the existing Bucharest date helper and add the shared Romanian date capitalization formatter. |
| Change | `frontend/src/employee-dashboard.css`, `frontend/src/head-nurse-dashboard.css` | Add responsive token-based skeleton states, week legend markers and a persistent today outline; fix the day-off illustration edge with CSS while retaining the source PNG. |
| Change | `backend/app/Services/ShiftMarketplaceService.php` | Serialize nullable ISO-8601 `decided_at` from the existing column. |
| Change | `docs/API.md` | Document `participants[].name` and nullable `decided_at` on marketplace request responses. |
| Change | `backend/tests/Feature/ShiftMarketplaceTest.php` | Assert participant names and decision timestamp on the authenticated request history response after approval. |
| Change | `frontend/tests/employee-dashboard.spec.ts`, `frontend/tests/head-nurse-dashboard.spec.ts` | Cover content, pluralization, date capitalization, loading skeletons and the schedule states in both themes and responsive sizes. |
| Change | `docs/design/mocks/DS-003.html`, `docs/design/registry.yaml` | Align the DS-003 mock with the owner-approved copy and colleague placement, and record visual versus functional evidence separately. |
| Change | `docs/design/screens/implementation/DS-003.*.png`, `docs/design/screens/implementation/DS-004.*.png` | Refresh 390px, 768px and 1440px light/dark captures after implementation, including DS-003 free-day state. |
| Change | `docs/agents/DECISIONS.md`, `docs/agents/DECISIONS-SUPERSEDED.md`, `docs/agents/CONTRACTS.md` | Record the approved D-103 and C-027 entries using ledger lint; preserve superseded entries. |
| Add | `docs/agents/plans/dashboard-visual-refinement.md` | This plan and verification evidence. |

## Tests

| # | Behaviour | Test |
|---|---|---|
| 1 | Employee request rows display `Schimb cu [Nume angajat]`, mapped lifecycle status and Bucharest-local approval date only for approved requests. | `employee-dashboard.spec.ts` · mocked UI; `ShiftMarketplaceTest.php` · API response |
| 2 | Participant names already present in API are used; approved `decided_at` is serialized as ISO-8601 and remains null before a decision. | `ShiftMarketplaceTest.php` · PHPUnit |
| 3 | Offer count appears once with correct Romanian wording for 0, 1, 2 and 20. | `employee-dashboard.spec.ts` · Playwright |
| 4 | No schedule-colleague name or initials appear on DS-003; marketplace request partners remain named. | `employee-dashboard.spec.ts` · Playwright |
| 5 | Weekday and month names, including abbreviated weekdays, begin with a capital letter in DS-003 and DS-004. | Both dashboard specs · Playwright |
| 6 | While delayed dashboard reads are pending, both layouts show neutral skeletons; DS-003 does not show the free-day asset or false zero/unassigned data. After settling, loaded and error states replace skeletons. | Both dashboard specs · delayed mocked API responses |
| 7 | Week legend indicators match work/free day markers; today remains visibly distinct for both work and free days. | `employee-dashboard.spec.ts` · responsive style assertions |
| 8 | The unchanged free-day PNG blends into its hero without a rectangular background in both themes and compact/wide layouts. | DS-003 screenshots at 390px, 768px and 1440px · light/dark inspection |
| 9 | DS-004’s calendar illustration and approved layout remain unchanged after loading-state and casing updates. | DS-004 screenshots at 390px, 768px and 1440px · light/dark inspection |

## Design

Touch approved DS-003 and DS-004. Keep card arrangement, dimensions, typography, existing tokens, DS-004 calendar illustration and all DS-003 illustration files. Update the DS-003 mock to the approved copy and schedule-colleague removal. Cover initial loading, resource errors, no requests, 0/1/many offers, long participant names, pending and approved requests, free-day art, light/dark themes and compact/medium/wide viewports. No new asset or design token.

## Sequencing

One builder. D-103 and C-027 were confirmed in the ledger when the owner approved the plan. When implementation is authorized: add the API response assertion first, implement and test the dashboard changes, refresh/inspect captures, run ledger lint, then report.

## Risks

- `decided_at` is null for requests without a recorded decision. Render a date only when state is `approved` and the timestamp exists; do not infer a date from submission time.
- Marketplace participant names are already returned only to an authorized request participant or the Head Nurse review role. Keep using that scoped endpoint and do not add a directory lookup.
- Removing schedule-colleague labels changes the approved DS-003 scope; the D-103 proposal below must be approved before implementation.
- The original day-off image is opaque. CSS must remove the visual seam without replacing, regenerating or editing the source PNG.

## Out of scope

No attendance behavior changes, schedule/API queries, new dashboard cards, new design tokens, new image assets, database migration, marketplace lifecycle changes or changes to DS-004’s approved composition.

## Knowledge used

- Confirmed and unchanged: D-045 (role-responsive screen inventory), D-047 (Powder Blue & Deep Blue visual identity), D-102 (Bucharest greeting ranges), and C-026 (Head Nurse session employee association).
- D-101 (DS-003 scope including colleagues): superseded by the approved D-103 proposal below because schedule-colleague names will be removed from the dashboard. All other D-101 rules remain.
- C-025 (marketplace response contract): superseded by the approved C-027 proposal below to include the already-persisted decision timestamp.
- PATTERN-016 remains a candidate and is not treated as an approved rule. Existing per-resource failures remain handled by the current dashboard behavior.
- Q-006, Q-013 and Q-014 are unrelated and remain unchanged.
- No matching D-101 or C-025 proposal was found in `docs/agents/REJECTED.md`.

### Approved proposal: D-101 → D-103

- **Existing:** D-101 requires colleagues in the Employee dashboard.
- **Proposed:** D-103 removes schedule-colleague names and initials from DS-003. Names of employees involved in marketplace requests remain visible as request partner names. Preserve D-101’s remaining scope, illustrations, tokens and layout requirements.
- **Why now:** The owner explicitly requested removal of colleague names from the dashboard and clarified that marketplace request partner names should remain.
- **Impact:** `docs/agents/DECISIONS.md`, `docs/agents/DECISIONS-SUPERSEDED.md`, `docs/design/mocks/DS-003.html`, `docs/design/registry.yaml`, `frontend/src/EmployeeDashboard.tsx`, `frontend/src/employee-dashboard.css`, `frontend/tests/employee-dashboard.spec.ts`.
- **If approved:** D-101 → superseded-by D-103 (kept, not deleted).

### Approved proposal: C-025 → C-027

- **Existing:** C-025 requires documented marketplace response shapes and participant-scoped request history; it does not expose the persisted decision timestamp in the request-history response.
- **Proposed:** C-027 keeps C-025’s existing rules and adds nullable ISO-8601 `decided_at` to marketplace request responses, sourced from the existing database column. DS-003 displays its Bucharest-local calendar date for approved requests only.
- **Why now:** The dashboard requires the approval date. The database and model already persist and cast `decided_at`, but the response serializer omits it.
- **Impact:** `docs/agents/CONTRACTS.md`, `docs/agents/CONTRACTS-SUPERSEDED.md`, `docs/API.md`, `backend/app/Services/ShiftMarketplaceService.php`, `backend/tests/Feature/ShiftMarketplaceTest.php`, `frontend/src/EmployeeDashboard.tsx`, `frontend/tests/employee-dashboard.spec.ts`.
- **If approved:** C-025 → superseded-by C-027 (kept, not deleted).

## Gate

The owner approved this plan and both proposals on 2026-12-25. D-103 and C-027 were already recorded as confirmed before implementation.

## Implementation and verification

- Removed scheduled-colleague labels from DS-003 while keeping marketplace partner names. The request response now includes nullable ISO-8601 `decided_at`, sourced from the persisted model field; no migration was added.
- Updated dashboard copy, marketplace count wording, request status/date display, Romanian date capitalization, loading skeletons, week legend markers and persistent today outline. The unchanged day-off PNG is fit without cropping and blended at its top/left edges in CSS.
- Refreshed DS-003 and DS-004 captures at 390px, 768px and 1440px in light and dark themes. Added six DS-003 free-day captures. Visual inspection confirmed the free-day image edge blends into the hero and the DS-004 calendar illustration remains present.
- Focused Chromium dashboard specs: 14 passed. The day-off screenshot refresh spec: 1 passed after the final edge treatment.
- Focused isolated PHPUnit marketplace approval test: 1 passed, 25 assertions.
- `npm run typecheck`, `npm run lint`, and `npm run build` passed after the final CSS edge adjustment. Oxlint reported React purity warnings in the existing attendance action render code.
- `python3 docs/agents/tools/ledger-lint.py` and `git diff --check` passed. Full backend and end-to-end suites were not run.
- On 2026-12-26, the owner manually inspected the updated DS-003 and DS-004 dashboard screens and captures and approved the completed changes.
