# Plan — Slice 3C: DS-008 Mock and Frontend

**Approved: 2026-12-13. Implementation deferred at the project owner's instruction.** This part covers the DS-008 mock amendment, frontend/API integration, and browser verification. It follows coordinated D-058, C-011, and C-012 in [the Slice 3 plan](slice-3-shift-configuration.md); it creates no separate decision or contract proposal. The mock amendment remains subject to the separate design approval described in this plan.

## Size

**M.** It updates one approved workflow mock after plan approval, then integrates shift configuration and closure controls with the 3A/3B APIs.

## Design gate and amendment proposal

The current [DS-008 mock](../design/mocks/DS-008.html) is approved and remains the source of truth. Do not edit it until the coordinating plan is approved. After that, prepare a draft amendment for separate review and approval before frontend implementation.

Proposed DS-008 changes:

- Add **Perioade de închidere** inside the existing shift-configuration drawer: inclusive start/end date fields and a list to add, edit, and remove multiple periods. Show overlap and invalid-range feedback. Add no period name field or separate screen.
- Warn the Head Nurse when a closure create/edit intersects existing occurrences, and state that those occurrences will remain unchanged.
- Use backend-provided calendar metadata only. Public holidays keep the same background and design tokens as weekends. Closure dates use `color.accent.lilac`, distinct from weekend/holiday styling; pair the color with a visible label/icon. Preserve both closure and holiday information in accessible text when they overlap.
- Preserve the existing roster workspace, five shift sections, fixed times, Romanian labels, counts, qualification notes, and weekend/holiday appearance. No DS-010 work.

The design source is [DESIGN.md](/home/elena/Work/web2_proiecte/proiect2/docs/design/DESIGN.md). No new design token is proposed.

## Frontend behavior

Connect the existing configuration drawer to the Laravel shift-configuration API. Connect the closure controls to the closure API. Refresh and display saved data after reload. Render closure warnings from backend responses and do not alter shifts locally when closure periods change.

Use backend day metadata as the only source of holiday/closure classification. Apply weekend styling to public holidays, and the proposed distinct lilac token to closures in date headers, columns, and roster cells. Show Romanian holiday labels from the backend, including provider-name fallback if no Romanian translation is available. If calendar classification is unavailable, show an explicit error and do not render the date as an ordinary weekday.

Cover loading, empty, saving, validation, overlap warning, error, and success states. Preserve keyboard access, responsive behavior, and color-plus-text/icon communication in light and dark themes.

## Files after mock approval

| Action | Files | Scope |
|---|---|---|
| Draft then confirm | `docs/design/mocks/DS-008.html`, `docs/design/registry.yaml` | Add closure form/list and calendar closure appearance; record approval before implementation. |
| Add/update | `frontend/src/`, `frontend/tests/` | Integrate shift and closure APIs, render backend calendar metadata, preserve accessible labels and warnings. |
| Add | `frontend/tests/shift-configuration.spec.js` or repository’s established Playwright location | Browser persistence, date highlighting, themes, accessibility, and responsive checks. |
| Update after evidence exists | `docs/REQUIREMENTS.md` | Record real code, test, and browser evidence only. |

## Named browser tests

- `test_head_nurse_configuration_and_closures_persist_after_saving_and_refreshing`
- `test_closure_create_and_edit_warns_about_existing_occurrences_without_changing_them`
- `test_closure_calendar_highlighting_is_distinct_from_weekend_and_public_holiday`
- `test_weekday_public_holiday_uses_weekend_background_and_romanian_accessible_name`
- `test_missing_romanian_holiday_translation_shows_provider_name_and_holiday_highlighting`
- `test_closure_and_holiday_highlighting_work_in_light_and_dark_themes`
- `test_closure_configuration_is_responsive_keyboard_accessible_and_shows_validation_errors`

Compare and inspect DS-008 screenshots in light and dark at compact and wide sizes. After implementation, run frontend checks and Playwright; update requirements traceability only with actual evidence.

## Knowledge and boundaries

Use the shared knowledge calls and proposals in the coordinating plan. Frontend work depends on approved 3A/3B contracts and separate DS-008 mock approval. Do not alter the mock before those gates. No backend implementation, automatic generation, or DS-010 work is part of 3C. No implementation or tests have started.
