# Plan — DS-003 calendar visual parity and copy corrections

**Status:** Done; owner manually inspected and approved the DS-003 visual corrections on 2026-12-26.
**Base:** local `main` at `3a34af3`

## Size

S — one existing dashboard week card, its current mock, and focused UI regression coverage.

## Approach

Reuse the shift tone mapping and semantic roster tokens already used by Calendar personal (DS-009). Render personal leave/free markers and public-holiday indicators from the existing shifts and published roster responses, and style today with the calendar's single accent ring. Remove the two redundant copy strings and split the marketplace count into a large numeric value plus a regular-sized descriptor. Label approved request dates explicitly. Preserve existing layout, assets, tokens, responsive behavior and themes.

## Files

| Action | Path | What |
|---|---|---|
| Change | `frontend/src/EmployeeDashboard.tsx` | Use shift type, calendar metadata and personal marks in the week strip; remove redundant copy; split offer number/descriptor; label approval dates. |
| Change | `frontend/src/employee-dashboard.css` | Reuse calendar roster tokens and states, single today ring, compact naturally wrapping legend, and regular-sized offer descriptor. |
| Change | `frontend/tests/employee-dashboard.spec.ts` | Cover shift colors, free/leave styling, holiday marker, single today emphasis, responsive legend wrapping, removed copy, offer count typography and approval-date wording. |
| Change | `docs/design/mocks/DS-003.html` | Align static mock and day-off preview copy with the rendered dashboard. |
| Change | `docs/design/registry.yaml` | Record the DS-003 calendar parity and copy refinements and screenshot evidence. |
| Change | `docs/design/screens/implementation/DS-003.*.png` | Refresh actual frontend desktop/mobile light/dark evidence. |
| Add | `docs/agents/plans/ds003-calendar-visual-parity.md` | Record the authorized focused work and verification. |

## Tests

| # | Behaviour | Test |
|---|---|---|
| 1 | Morning, afternoon and night shifts use DS-009 blue, green and red; leave/free marks use the same neutral inset treatment; holiday days show the same accent star; today has one accent ring. | `employee-dashboard.spec.ts` · Playwright |
| 2 | Legend stays compact and wraps at mobile width; the desktop and mobile layouts remain usable in light and dark themes. | `employee-dashboard.spec.ts` · Playwright screenshots and computed styles |
| 3 | Requested redundant copy is absent; offer number alone is large/bold and its singular/plural descriptor is regular-sized. | `employee-dashboard.spec.ts` · Playwright |
| 4 | Approved recent requests show an explicit `Aprobată pe <date>` label. | `employee-dashboard.spec.ts` · Playwright |

## Design

DS-003 only. Reuse the approved DS-003 mock and DS-009 Calendar personal implementation, semantic roster color tokens, neutral free/leave marker, accent holiday star and accent current-day ring. Capture the actual React frontend at 390px and 1440px in light/dark. Preserve responsive layout and illustrations.

## Sequencing

One builder. Add/update focused assertions and run them first, then implement, update mock/registry, inspect screenshots, and run ledger lint, frontend checks and `git diff --check`.

## Risks

- The dashboard currently reads `/api/shifts` and `/api/rosters` already. Keep the work within those response fields and avoid new requests or schema changes.
- Weekend/holiday metadata may be absent in mocked responses; then show the existing plain free state without inventing a holiday.

## Out of scope

No new tokens, colors, assets, API fields, migrations, cards, or layout changes. No DS-009 changes.

## Knowledge used

- D-047 confirmed: reuse semantic roster colors and preserve layout and typography outside the requested corrections.
- D-103 confirmed: retain DS-003's existing scope and approved illustrations.
- Existing DS-009 Calendar personal shift tone, free/leave, special-day and today styles are the implementation reference; no new decision or contract is introduced.


## Implementation and verification

- The week strip now reads existing `/api/shifts` calendar metadata and published roster personal marks. Morning/day, afternoon and night assignments use Calendar personal blue, green and red tokens; C/L marks use the same neutral inset marker; special calendar dates show the accent star; today has one accent ring.
- The compact legend lists each shift color and the free indicator and uses natural flex wrapping. The redundant welcome and up-to-date copy is removed. Marketplace count typography separates number and regular descriptor, and approved dates say `Aprobată pe <date>`.
- Updated the DS-003 source mock and implementation registry. No new token, endpoint, API field, asset or migration was added.
- Focused Employee dashboard Playwright suite: 10 passed. It refreshed 390px, 768px and 1440px light/dark dashboard captures and 390px/1440px approved-request captures.
- `npm run typecheck`, `npm run lint`, `npm run build`, `python3 docs/agents/tools/ledger-lint.py` and `git diff --check`: passed. Oxlint reports existing React purity warnings in attendance action render code.
- Full backend and end-to-end suites were not run.

- Owner visual review: manually inspected and approved all DS-003 corrections on 2026-12-26.
