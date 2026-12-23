# Plan — Shift Marketplace refinement

**Status:** WIP · implementation in progress; not ready to merge.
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

## Current regression evidence

- `npm run typecheck`: passed after current edits.
- `npm run lint`: passed after current edits.
- Backend: `docker compose -p p47-local run --build --rm backend-test php artisan test tests/Feature/ShiftMarketplaceTest.php tests/Feature/ShiftMarketplaceConcurrencyTest.php` passed: 24 tests, 202 assertions. Includes direct-first/automatic-chain discovery, three-person consent/approval/atomic updates and illness transfer backend support.
- Mocked browser suite: `VITE_CACHE_DIR=/tmp/p47-marketplace-vite-cache npm run test:e2e -- tests/shift-marketplace.spec.ts --output=/tmp/p47-marketplace-playwright` ran 11 tests: 8 passed, 3 failed. The failures are stale assertions expecting removed eligibility copy, the removed duplicate heading, and stale related text. Update these assertions to the approved UI behavior and rerun. The colleague-first test passes after correcting its fixture month and checking the shift label.
- Browser runs required network permission to bind Vite to `127.0.0.1:4173`; use temporary output/cache paths above. Latest process check found no Playwright, test or Vite process still running.

## Outstanding work

1. Update remaining stale assertions in `frontend/tests/shift-marketplace.spec.ts` and rerun the full mocked marketplace suite.
2. Add/verify focused tests for history filtering/details, offer-scoped errors, status-aware validation, profile names and coded shift colors.
3. Run populated real-backend marketplace checks and capture Employee and Head Nurse screens at 390px, 768px and 1440px in light and dark. Inspect all captures.
4. Review the DS-010 mock against the approved refinement. Keep its approved interaction and visual direction; update only if a concrete discrepancy is identified and record the mock change here.
5. Update `docs/design/registry.yaml`, `docs/REQUIREMENTS.md` and `docs/DAILY-PLAN.md` with completed evidence, including the owner's manual success report for Asistent 8 → Asistent 2 three-person exchange and normal two-person exchanges.
6. Review full diff against each original request, run `git diff --check`, and report every acceptance item as complete, failed or blocked. Do not merge before owner review.

## Scope and knowledge

No API contract or approved decision changes are planned. Preserve D-025, D-080, D-095, D-097 and D-098 and C-025. Q-017 remains pending; this session records user-reported manual testing but does not claim that separate Head Doctor validation or live trial gates are complete. Backend illness-transfer support and historical records remain available for the future Head Nurse absence-management workflow.
