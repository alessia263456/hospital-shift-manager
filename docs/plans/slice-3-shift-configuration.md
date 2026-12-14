# Coordinating Plan — Slice 3: Shift Configuration

**Approved: 2026-12-13. Slice 3 complete: 2026-12-14.** This file coordinates the three approved implementation plans. The current Slice 3 rules are D-060, C-014 and C-012; the initial D-058/C-011 rules were amended by D-059/C-013 and D-060/C-014. Slice 3A, 3B and the approved 3C foundation are implemented, merged and deployed. Production acceptance evidence and the Head Doctor automated-test limitation are recorded below. Broader roster generation and assignment workflows remain outside Slice 3 and tracked in later requirements/slices.

## Delivery size and sequence

**L — split into three manageable plans:**

1. [Slice 3A — Shift configuration backend](slice-3a-shift-configuration-backend.md)
2. [Slice 3B — Public holidays and hospital closures](slice-3b-holidays-and-closures.md)
3. [Slice 3C — DS-008 mock and frontend](slice-3c-ds008-frontend.md)

3A and 3B are backend parts with separate implementation plans and tests. 3A defines the calendar-classification provider boundary and 3B supplies its holiday/closure implementation. 3C depended on both backend parts and the separately approved DS-008 mock amendment. All three plans are approved and their scoped implementation is complete.

## Shared approved behavior

- Keep the five D-010 shift patterns, categories, and hours fixed. Seed their existing counts. Configure existing professional roles and qualifications only. Count values are nonnegative integers; Head Nurse and Registrar counts are zero or one; zero means no assignable place. Use the existing Infirmier role with the display label **Infirmier/Îngrijitor**.
- Configuration saves take effect on the first day of the next month. They update affected draft occurrences atomically and preserve matching place IDs where possible. Published occurrences and occurrences outside that month retain their staffing requirements and versions.
- Head Nurse and Registrar substitution follows existing approved rules: recorded unavailability is required, the matching existing qualification is required, an unassigned place alone does not activate substitution, and absence of an eligible substitute is a staffing shortage. A zero configured count creates no place to substitute.
- Brancardier fallback is configuration-driven and applies to any shift with a Brancardier place. When the employee assigned to an affected place has recorded `Concediu`, replace that affected Brancardier place with one additional Infirmier/Îngrijitor place and preserve the original configured Infirmier/Îngrijitor count. Do not retain the affected Brancardier place in the resolved staffing requirements. Do not trigger fallback for a merely unassigned place or a zero Brancardier count. Do not create a general two-Infirmier minimum, maximum Brancardier count, new role, or assignment workflow.
- Closure periods use inclusive dates, allow multiple non-overlapping periods per year, and are separate from shift definitions. Closure has priority for automatic generation; future automatic generation must skip closure dates. The Head Nurse may manually create ordinary shifts during any closure date using the underlying weekday/weekend/public-holiday pattern. Cleaning and administrative work use ordinary shifts and existing working-hours rules.
- When a closure period is created or edited and intersects existing dated shift occurrences, warn the Head Nurse. Do not delete, change, or reclassify those occurrences or their staffing requirements. Closure data may change calendar highlighting and future generation eligibility only.
- Use Europe/Bucharest. Calendar/automatic-generation priority is closure → public holiday → weekend → weekday. Nager.Date v4 supplies Romanian national public holidays, stored locally by year. The backend is the source of truth; no per-shift external request and no holiday-management screen.
- Unknown or unavailable holiday data must never silently become an ordinary weekday. Preserve stored data on temporary provider failure. Mock external HTTP requests in tests.
- A missing Romanian translation does not invalidate a valid holiday import or change its classification. Prefer a backend Romanian label when mapped; otherwise return the original provider name as the display-name fallback.
- DS-008 remains the UI source. Preserve its roster workspace, shift drawer, five shift sections, fixed times, Romanian labels, weekend/holiday appearance, and approved tokens. Closure styling is distinct. Do not work on DS-010.

## Approved initial proposals — historical record for all three plans

**PROPOSAL: supersede**

- **Existing:** D-055 preserves D-010 staffing minimums and the previous Brancardier fallback.
- **Proposed:** Keep the five D-010 patterns, categories, and hours fixed as defaults. Allow Head Nurse configuration of existing professional-role counts as nonnegative integers; Head Nurse and Registrar counts are limited to zero or one, and zero creates no place. Use the existing roles and qualifications. Preserve the approved Head Nurse and Registrar substitution rules. For every configured Brancardier place whose assigned employee has recorded `Concediu`, remove that affected Brancardier place and replace it with one Infirmier/Îngrijitor place, preserving the configured Infirmier/Îngrijitor count. A missing Brancardier assignment reports a shortage and does not activate fallback. A zero Brancardier count does not activate fallback. Preserve Brancardier’s role name and 40-hour contract.
- **Proposed, continued:** Configuration versions apply from the first day of the next month. Repeated saves select the latest version for that month and update affected drafts atomically, preserving matching place identities. Published occurrences and occurrences outside the affected month remain unchanged. Hospital closure periods use inclusive dates, may occur multiple times per year, and cannot overlap. Closures have priority for automatic generation, which must skip those dates. Manual ordinary shifts remain allowed during closure dates and use the underlying calendar pattern and existing working-hours rules. When closure create/edit intersects existing occurrences, warn the Head Nurse; closure changes do not modify those occurrences.
- **Why now:** The owner’s Slice 3 clarifications and the closure-period scope.
- **Impact:** D-055 and its downstream business-rule documentation and implementation.
- **If approved:** D-055 → superseded-by D-058 (kept, not deleted).

**PROPOSAL: change**

- **Existing:** C-010 is the approved API contract; it does not specify the Slice 3 configuration, occurrence, and closure APIs.
- **Proposed:** C-011 documents the 3A/3B internal APIs, validation, version selection, atomic draft synchronization, closure warnings, manual shift creation during closures, and published-occurrence protection.
- **Why now:** The three Slice 3 parts need one consistent internal API contract.
- **Impact:** C-010, `docs/API.md`, Laravel routes/controllers/services/tests, and frontend API types and consumers.
- **If approved:** C-010 → superseded-by C-011 (kept, not deleted).

**PROPOSAL: add**

- **Existing:** none.
- **Proposed:** C-012 defines Nager.Date Community API v4 at `GET https://nagerholidays.com/api/v4/Holidays/RO/{year}` as the backend’s source for Romanian national public holidays. Import only `RO` records marked `nationalHoliday: true` and containing `Public` in `holidayTypes`. Store valid data locally by year; do not call the provider for each shift; retain last successful data on temporary failure; and fail closed if no usable year exists. Keep holiday classification valid if Romanian translation is absent, using the provider’s original name as display fallback. Mock external HTTP requests in automated tests.
- **Why now:** Slice 3 needs deterministic, cached public-holiday classification and Romanian calendar metadata.
- **Impact:** `docs/agents/CONTRACTS.md`, `docs/API.md`, holiday client/cache/service and migrations, backend tests, and DS-008 API/types and Playwright coverage.
- **If approved:** Create C-012 as the provided repository contract’s external-source dependency entry.

**DS-008 mock amendment (approved 2026-12-12):** Add closure-period management to the existing shift-configuration drawer and distinct closure styling in the calendar, as detailed in 3C. The owner approved the roster-planning workspace and shift-configuration drawer; the design registry records the approved mock used by the implementation.

## Knowledge used

- **D-010, D-048, D-055 and D-058:** historical, superseded decisions for shift patterns, staffing and substitution context; D-060 is current.
- **D-059:** historical roster-staffing amendment, superseded by D-060's shared Infirmier/Îngrijitor places.
- **D-032, D-056, and D-037:** confirmed qualification requirements, fixed qualification catalogue, and employee role/qualification management.
- **D-044:** existing working-hours rules remain applicable to manual normal shifts.
- **D-045 and D-047:** confirmed screen inventory/responsive direction and visual identity.
- **D-057:** approved shadcn/ui frontend foundation; no changes proposed.
- **C-011 and C-013:** historical Slice 3 API contracts, superseded by C-014's shared care staffing contract.
- **C-014:** current approved Slice 3 API contract.
- **C-012:** approved Romanian public-holiday source and fallback behavior.
- **Q-011:** partially answered for Head Nurse staffing configuration; unrelated permission questions remain open.
- **PATTERN-006:** retain candidate status.
- **Public-holiday source:** Nager.Date v4 documents the endpoint and national/public fields; its documented response `name` is English. Romanian label fallback follows this plan. The provider’s Romanian 2026/2027 national lists include Orthodox Good Friday, Easter Sunday/Monday, and Pentecost Sunday/Monday, matching Romanian Labour Code Article 139.

## Scope and verification

3A does not implement roster generation, assignments, availability/leave screens, absence reporting, publication, exchanges, marketplace, emergency replacements, or DS-010. 3B does not implement the roster generator or a holiday-management screen. 3C implements only the separately approved DS-008 amendment; the mock does not authorize work on DS-010.

Slice 3A ran the full PHPUnit suite, Pint, ledger lint and whitespace checks; its backend evidence is recorded in `docs/REQUIREMENTS.md`. Slice 3B ran the full feature PHPUnit suite, its separately configured Unit test file, Pint, ledger lint and whitespace checks; see the Slice 3B plan and `docs/REQUIREMENTS.md`. Slice 3C implementation, browser tests, screenshots, review, merge, CI, production migration and smoke checks are complete. PR #18 merged as `2d44b09bd8b12a987f134ccaec03cde816dbda3b`; main CI run `49341601102` passed.

Automated production acceptance result: 3 passed, 1 failed, 0 skipped. The
accepted manual Head Doctor verification is not counted as an automated pass.

### Production acceptance · 2026-12-14

- Employee acceptance passed.
- Head Nurse acceptance passed, including the expanded Slice 3 configuration, calendar and endpoint checks.
- Admin acceptance passed.
- The temporary Head Doctor account's automated acceptance failed at sign-in because its password was incorrect. The owner verified the Head Doctor role manually using an existing authorized account and explicitly accepts that manual verification. The automated test remains recorded as failed, not passed.
- The four temporary acceptance accounts remain in production pending guarded cleanup; account cleanup is an operational follow-up and does not change the recorded test results.

The owner accepts the manual Head Doctor verification for Slice 3 completion. This does not convert or erase the failed automated case.

External references: [Nager.Date v4 API documentation](https://github.com/nager/Nager.Date/blob/main/doc/examples/rest-api.md), [Nager’s Romanian public-holiday list](https://nagerholidays.com/ro/publicholiday/romania), and [Romanian Labour Code](https://reges.inspectiamuncii.ro/informatii-utile/codul-muncii/).
