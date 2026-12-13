# Plan — Slice 3C: DS-008 Mock and Frontend

**Approved: 2026-12-13. Implementation deferred at the project owner's instruction.** This part covers frontend/API integration and browser verification against the DS-008 mock approved by the project owner on 2026-12-13. It follows coordinated D-058, C-011, and C-012 in [the Slice 3 plan](slice-3-shift-configuration.md); it creates no separate decision or contract proposal. The design approval gate is complete.

## Size

**M.** It integrates the approved roster-planning mock with shift-configuration and closure APIs from 3A/3B, then performs browser verification.

## Approved DS-008 design

The [DS-008 mock](../design/mocks/DS-008.html) and its [registry entry](../design/registry.yaml) are approved and are the implementation reference. No additional mock amendment or design approval gate is planned.
- **Confirmed:** 2026-12-13

- Keep **Configurează ture** and **Perioade de închidere** as separate dialogs. The closure dialog supports inclusive start/end dates and adding, editing, and removing multiple periods. Show overlap and invalid-range feedback. Add no period name field or separate management screen.
- Warn the Head Nurse when a closure create/edit intersects existing occurrences, and state that those occurrences will remain unchanged.
- Use backend-provided calendar metadata only. Public holidays use the weekend surface and retain an accessible holiday name and visible marker. Closure dates use `color.accent.lilac`, distinct from weekend/holiday styling; pair the color with a visible label/icon. Preserve both closure and holiday information in accessible text when they overlap.
- Preserve the roster workspace, fixed five shift patterns and times, Romanian labels, staffing counts, qualification notes, and two-color 8+4 presentation for 12-hour shifts.
- Keep the Instrumente palette stage-aware. Before generation, show availability markings C/L/E/I and preferences PZ/PN. During generated-roster editing, show availability markings and actual shift assignment tools grouped by weekday and weekend/holiday; hide preference editing controls without changing the saved planning preferences. Keep erase and undo available in both stages. If a selected shift category does not match the date, do not change the cell and show inline feedback.

The design source is [DESIGN.md](/home/elena/Work/web2_proiecte/proiect2/docs/design/DESIGN.md). No new design token is proposed.

## Frontend behavior

Connect the existing configuration drawer to the Laravel shift-configuration API. Connect the closure controls to the closure API. Refresh and display saved data after reload. Render closure warnings from backend responses and do not alter shifts locally when closure periods change.

Use backend day metadata as the only source of holiday/closure classification. Apply the weekend surface to public holidays, with the holiday marker and Romanian name from the backend, and the distinct lilac token to closures in date headers, columns, and roster cells. If calendar classification is unavailable, show an explicit error and do not render the date as an ordinary weekday. Preserve provider-name fallback if no Romanian translation is available.

Render the 12-hour 8+4 mark as a joined two-color unit. In generated-roster editing, maintain planning preference data separately from generated roster edits. Enforce the date category represented by each selected shift tool; on mismatch, leave the cell unchanged and show the approved inline feedback.

Cover loading, empty, saving, validation, overlap warning, error, and success states. Preserve keyboard access, responsive behavior, and color-plus-text/icon communication in light and dark themes.

## Files when implementation starts

| Action | Files | Scope |
|---|---|---|
| Implement against approved design | `docs/design/mocks/DS-008.html`, `docs/design/registry.yaml` | Approved 2026-12-13; preserve as the source of truth unless a separately approved design change is made. |
| Add/update | `frontend/src/`, `frontend/tests/` | Integrate shift and closure APIs, render backend calendar metadata, preserve accessible labels and warnings. |
| Add | `frontend/tests/shift-configuration.spec.js` or repository’s established Playwright location | Browser persistence, date highlighting, themes, accessibility, and responsive checks. |
| Update after evidence exists | `docs/REQUIREMENTS.md` | Record real code, test, and browser evidence only. |

## Named browser tests

- `test_head_nurse_configuration_and_closures_persist_after_saving_and_refreshing`
- `test_closure_create_and_edit_warns_about_existing_occurrences_without_changing_them`
- `test_closure_calendar_highlighting_is_distinct_from_weekend_and_public_holiday`
- `test_weekday_public_holiday_uses_weekend_surface_visible_marker_and_romanian_accessible_name`
- `test_missing_romanian_holiday_translation_shows_provider_name_and_holiday_highlighting`
- `test_closure_and_holiday_highlighting_work_in_light_and_dark_themes`
- `test_closure_configuration_is_responsive_keyboard_accessible_and_shows_validation_errors`
- `test_closure_management_opens_separately_from_shift_configuration`
- `test_instrument_palette_changes_between_planning_and_generated_roster_editing`
- `test_generated_roster_edits_preserve_planning_preferences`
- `test_shift_tool_category_mismatch_shows_feedback_without_changing_cell`
- `test_12_hour_roster_marking_uses_joined_two_color_8_plus_4_segments`

Compare and inspect DS-008 screenshots in light and dark at compact and wide sizes. After implementation, run frontend checks and Playwright; update requirements traceability only with actual evidence.

## Knowledge and boundaries

Use the shared knowledge calls and proposals in the coordinating plan. Frontend work depends on the approved 3A/3B contracts and the approved DS-008 mock. No backend implementation, automatic generation, or DS-010 work is part of 3C. Frontend implementation and planned tests have not started.
