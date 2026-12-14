# Plan — Slice 3C: DS-008 Roster Workspace Foundation

**Approved and confirmed: 2026-12-13. Implemented, deployed and accepted: 2026-12-14.** This plan narrows the frontend work to the original Slice 3 objective: a usable monthly roster workspace integrated with the approved 3A/3B APIs. The approved DS-008 mock remains the final design target. This revision hides its out-of-scope controls and adds no fake persistence. It relies on current D-060, C-014 and C-012; the initially approved D-058/C-011 rules were amended through D-059/C-013 and D-060/C-014.

## Size

**L.** The current frontend has no roster workspace; this slice must build its screen foundation and integrate four related API surfaces while preserving the approved application shell and design system.

## Approach

Add a Head Nurse roster screen to the existing application shell. Load employees for roster rows, month occurrences and calendar metadata from `GET /api/shifts?month=YYYY-MM`, and use the existing shift-definition and closure APIs in separate accessible dialogs. Use backend calendar classification as the only source for weekday, weekend, public-holiday and closure styling. Populate employee cells only from real API assignee data; keep unassigned cells empty and do not infer or persist employee assignments.

Keep DS-008's approved monthly calendar layout, roster hierarchy, fixed shift labels and times, tokens, and responsive behavior. Do not add a staffing summary, temporary UI, or other layout element. Hide controls and copy for availability, preferences, generation, generated-roster editing and publication. Reuse the existing application shell, employee API, theme tokens, and dialog/accessibility idioms; add no dependencies or backend changes.

## Scope and behavior

- Add previous/next month navigation and load employees plus the selected month's shift occurrences and calendar metadata. Show loading, empty, retryable error and unavailable-calendar states. If classification is unavailable, show an explicit error and do not render those dates as ordinary weekdays.
- Render employee rows with names and professional roles from the employee directory. Populate a shift cell only when the shift API returns a real assignee matching that employee; otherwise leave the cell empty. Render no date-level staffing summary or temporary substitute UI.
- The current `ShiftOccurrenceController` serializes every place as vacant with `assignee: null`. Therefore current data leaves employee shift cells empty, even when the month response contains vacant occurrences. Do not infer assignments, surface vacancies in a different layout, or add an assignment API/backend change in this plan.
- Use only backend calendar metadata. Public holidays use the weekend surface plus visible marker and accessible provider/translated name. Closures use `color.accent.lilac` plus visible label/icon. Preserve both holiday and closure information when they overlap. Retain the provider-name fallback and fail-closed behavior in C-011/C-012.
- Keep **Configurează ture** and **Perioade de închidere** as separate dialogs. Shift configuration loads all five fixed patterns and saves editable counts and qualification requirements through `GET/PUT /api/shift-definitions`; show server validation and save/error/success states, then refresh persisted data. Show the returned `effective_from` date in the dialog's existing save-status area. Check `GET /api/shifts?month=<effective_from month>` after saving. If that month has no occurrences, state in the existing save-status area that the configuration is saved for that date and no shifts were created or changed. If calendar data prevents the occurrence check, confirm the save and effective date without claiming whether shifts were affected. Add no toast, staffing summary, roster cell or temporary UI for this case.
- Closure management loads periods for the visible calendar years and supports adding, editing and removing inclusive date ranges through the existing closure endpoints. Show invalid-range and overlap validation. When create/edit returns occurrence warnings, identify the affected occurrences and state that they remain unchanged. Refresh closure and calendar data after successful changes; do not mutate occurrences locally.
- Preserve joined two-color 8+4 rendering for 12-hour shifts where those occurrences are returned. Keep Romanian labels, keyboard access, visible focus, modal focus return, compact/wide responsiveness, and light/dark token behavior.

## Files

| Action | Path | What |
|---|---|---|
| Update | `frontend/src/App.tsx` | Render the roster screen for the Head Nurse's Planificare navigation item without changing the existing shell. |
| Add | `frontend/src/RosterPlanning.tsx` | Month navigation, employee rows, occurrence and calendar rendering, state handling, and API orchestration. |
| Update | `frontend/src/types.ts` | Handwritten types for shift definitions, occurrences, staffing places, calendar metadata and closure periods/warnings. |
| Update | `frontend/src/index.css` | DS-008 workspace, date classifications, roster marks and responsive styles using existing design tokens. |
| Add | `frontend/tests/shift-configuration.spec.ts` | Playwright coverage for the scoped roster workspace and API-backed dialogs. |
| Update after evidence exists | `docs/design/registry.yaml` | Record the Slice 3C foundation and deferred workflows in the notes; keep DS-008 `status: approved` until its major workflows are implemented. |
| Update after evidence exists | `docs/REQUIREMENTS.md` | Record only executed tests and observed browser evidence. |

No backend files, API contract, ledger entry, mock, or dependency change is planned.

## Tests

| # | Behavior | Test (file · kind) | Not automated? why |
|---|---|---|---|
| 1 | Head Nurse opens Planificare and sees employee rows. A cell displays a shift only if the shift API returns that employee as its assignee; when places are vacant, employee cells remain empty and no staffing summary appears. | `frontend/tests/shift-configuration.spec.ts` · Playwright | — |
| 2 | Previous/next month requests the matching `YYYY-MM`, handles month/year boundaries and refreshes the visible rows, occurrences and metadata. | Same · Playwright | — |
| 3 | Weekends, weekday holidays, closures and overlapping holiday/closure dates use backend metadata, distinct accessible labels and the approved surfaces. | Same · Playwright | — |
| 4 | Missing/unavailable calendar classification shows an explicit error and never silently renders an ordinary weekday. | Same · Playwright | — |
| 5 | Shift configuration loads, validates, saves and reloads all five patterns; server errors remain actionable. | Same · Playwright | — |
| 6 | With no occurrences in the returned effective month, saving retains the configuration and effective date, creates no shifts, leaves employee cells empty, and explains this inline in the configuration dialog. | Same · Playwright | — |
| 7 | Configuration uses the next-month effective date and after reload displays the latest saved version. | `backend/tests/Feature/ShiftConfigurationTest.php` (`test_repeated_saves_preserve_version_history_and_select_latest_month_version`) · existing PHPUnit regression; run without backend changes | — |
| 8 | Configuration updates affected draft occurrences, preserves matching place IDs, and leaves published and out-of-period occurrences on their prior version. | `backend/tests/Feature/ShiftConfigurationTest.php` (`test_configuration_save_updates_affected_drafts_and_preserves_matching_place_ids`) · existing PHPUnit regression; run without backend changes | — |
| 9 | Closure create/edit/delete persists after reload; invalid and overlapping ranges show validation; returned occurrence warnings say existing shifts remain unchanged. | `frontend/tests/shift-configuration.spec.ts` · Playwright | — |
| 10 | Shift and closure dialogs open separately, support keyboard focus and focus return, and remain usable at compact and wide viewports. | Same · Playwright | — |
| 11 | Out-of-scope controls and copy for availability, preferences, generation, generated-roster editing and publication are absent. | Same · Playwright | — |
| 12 | Capture and inspect the scoped screen in light and dark at compact and wide sizes against DS-008 and the design tokens. | Playwright artifacts at `docs/design/screens/implementation/DS-008.<theme>.<small|large>.png` | Visual comparison requires human inspection during build. |

## Design

- **DS-008** — approved mock `docs/design/mocks/DS-008.html`; approval confirmed 2026-12-13. Keep it as the final target; do not amend it in this plan.
- Use the approved tokens in `docs/design/DESIGN.md`, including `color.accent.lilac`, weekend/holiday surface, and existing roster colors. Add no token.
- Cover default, loading, empty month, API error, unavailable calendar, validation, overlap warning, saving and success; long employee names and dense months; light/dark; compact/wide; keyboard focus and modal focus return.
- Hide the mock's out-of-scope palette controls and actions instead of rendering disabled or fake workflows.

## Sequencing

One builder and one implementation slice. The shell integration, roster model, date rendering and dialogs share state and API behavior. Build Playwright coverage first, then implement the screen, run frontend checks and browser tests, capture the required screenshots, inspect them, and update traceability with actual evidence.

## Risks

- The current occurrence API returns vacant places with no assignee, so employee shift cells remain empty. This follows the approved calendar layout and avoids implying assignment data that does not exist.
- Calendar reads fail explicitly with `503` if required holiday data is unavailable. The UI must preserve that failure instead of guessing a date class.
- The approved mock shows workflows deferred from this slice. Rendering any of them as interactive or persisted would imply unsupported behavior, so the scoped UI must omit them.

## Out of scope

- Availability and leave markings, planning preferences, and any persistence for those inputs.
- Automatic roster generation, generated-roster editing, shift assignment editing, and publication.
- Creating or moving shift occurrences in the UI; this slice displays existing occurrences only.
- Backend/API implementation or contract changes, DS-010, and any amendment to the approved DS-008 mock.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-024 | Exactly four fixed application roles; Head Nurse performs operational roster work. | Screen access and existing role navigation. | confirm |
| D-032 | Head Nurse maintains per-shift qualification requirements. | Shift-configuration dialog. | confirm |
| D-033 | Head Nurse may view the full employee directory. | Employee rows use the existing directory API. | confirm |
| D-045 | DS-008 is the confirmed roster-planning screen; management screens are desktop-first and responsive. | Screen scope and viewport behavior. | confirm |
| D-047 | Use the approved Powder Blue & Deep Blue visual identity and existing roster colors. | Styling and theme behavior. | confirm |
| D-056 | Qualification catalogue is fixed to two seeded entries. | Configuration controls must use server-provided existing qualifications only. | confirm |
| D-057 | Use shadcn/ui as the frontend component foundation while retaining custom roster/calendar UI. | Use existing component conventions for dialogs and controls without adding a dependency. | confirm |
| D-058 | Fixed shift patterns; configurable counts/qualifications; versioning; closure warnings; no automatic occurrence changes on closure edits. | Business rules for the configuration and closure dialogs. | confirm |
| C-011 | Approved shift, occurrence, closure and calendar API shapes, validation and error semantics. | Frontend integration contract. | confirm |
| C-012 | Cached Romanian national-holiday source and provider-name fallback. | Holiday labels and failure behavior. | confirm |

### Considered, not applied

- PATTERN-007 — candidate only; the implementation will follow approved D-057 and existing CSS token mappings, not promote or depend on a candidate pattern.

### Assumptions

- The existing employee directory endpoint remains the source for employee rows; rows use only employee name and professional role in this screen.
- This slice is read-only for dated shift occurrences. Although C-011 provides create/edit endpoints, the requested Slice 3C scope names existing shift display and explicitly defers generated-roster editing; no occurrence-edit controls will be exposed here.
- Employee-level assigned-shift cells remain empty unless the API returns an actual assignee. Current backend responses contain no such assignment, and the UI will not invent one.

## Completion evidence · 2026-12-14

The scoped implementation is merged and deployed in PR #18 merge commit
`2d44b09bd8b12a987f134ccaec03cde816dbda3b`. Main CI run `49341601102`, the
reference-data migration, production deployment and smoke checks passed. The
owner reports 3 automated passes, 1 failure and 0 skips: Employee, Head Nurse
(including expanded Slice 3 checks) and Admin passed; automated Head Doctor
sign-in failed because the temporary account password was incorrect. The owner
accepted a separate manual role verification using an authorized account. See
the coordinating Slice 3 plan for the complete acceptance record. Availability,
preferences, generation, assignment editing and publication remain later work,
so DS-008 remains approved rather than fully implemented.
