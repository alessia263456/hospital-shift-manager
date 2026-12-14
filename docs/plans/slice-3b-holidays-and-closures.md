# Plan — Slice 3B: Public Holidays and Hospital Closures

**Approved: 2026-12-13. Implementation complete on `feat/slice-3b-holidays-closures`.** This part implements backend holiday data, closure management, and calendar classification. It follows coordinated D-058, C-011, and C-012 in [the Slice 3 plan](slice-3-shift-configuration.md); it creates no separate decision or contract proposal.

## Size

**M.** It adds the yearly holiday cache/client, closure-period storage and CRUD, classification/eligibility logic, and focused tests.

## Approach

Use Nager.Date v4 for Romanian national public holidays. Fetch a year only when local data is absent or during explicit refresh; filter `RO`, `nationalHoliday: true`, and `Public`. Validate a complete response before atomically replacing local year rows. Preserve and use last-successful data if the provider is temporarily unavailable. If no valid year exists, return an explicit unavailable result instead of classifying a date as a weekday. Missing Romanian translation does not reject the import: use the mapped Romanian name where available, otherwise the provider’s original name.

Store multiple closure periods as inclusive start/end dates. Prevent invalid or overlapping ranges in validation and the database. If create/edit dates intersect existing occurrences, return warning details for the Head Nurse; never delete, change, or reclassify those occurrences. Closure is an overlay: automatic generation is disallowed during the period, while manual ordinary shift creation remains allowed using the underlying weekday/weekend/public-holiday pattern.

## API behavior

- `GET /api/hospital-closure-periods?year=YYYY`: list periods intersecting the year.
- `POST /api/hospital-closure-periods`: create `{start_date, end_date}` inclusive.
- `PATCH /api/hospital-closure-periods/{id}`: edit inclusive dates.
- `DELETE /api/hospital-closure-periods/{id}`: remove the period.
- Closure create/edit responses include warnings describing existing dated occurrences intersecting the period. Saving the period does not change those occurrences.
- Calendar metadata includes closure status and period details, underlying day class, public-holiday flag/name, and automatic-generation eligibility. Precedence is closure → public holiday → weekend → weekday.
- The occurrence API from 3A permits manual normal shifts during closures. Future automatic generation must consume the shared eligibility result and skip closure dates; the generator itself is out of scope.
- Nager request: `GET https://nagerholidays.com/api/v4/Holidays/RO/{year}`. Use local rows for shifts; do not make a request per shift. All tests fake the external HTTP response.

## Files

| Action after approval | Files | Scope |
|---|---|---|
| Add/update | `backend/database/migrations/` | Local holidays by year and inclusive non-overlapping closure periods. |
| Add/update | `backend/app/Models/`, `backend/app/Services/`, `backend/app/Http/Controllers/`, `backend/routes/api.php` | Nager client/import/cache, Romanian name mapping and fallback, closure CRUD/warnings, classification and generation eligibility. |
| Add/update | `backend/routes/console.php` or existing scheduler entry point | Explicit per-year refresh command or scheduled invocation. |
| Add | `backend/tests/Feature/HolidayCalendarTest.php`, `backend/tests/Feature/HospitalClosurePeriodTest.php`, `backend/tests/Unit/CalendarClassificationTest.php` | Mocked provider, cache behavior, statutory dates, overlap rules, warning behavior, classification. |
| Update | `docs/API.md` | Record the approved 3B behavior under coordinated C-011/C-012. |

## Named tests

- `test_holiday_import_filters_to_national_public_ro_entries`
- `test_holiday_import_includes_romania_statutory_and_orthodox_movable_dates_for_2026_and_2027`
- `test_missing_romanian_translation_uses_provider_name_without_changing_classification`
- `test_refresh_failure_preserves_last_successful_holiday_year`
- `test_unknown_or_unavailable_holiday_data_never_defaults_to_weekday`
- `test_invalid_holiday_response_does_not_replace_local_year`
- `test_holiday_year_is_loaded_once_and_shift_reads_use_local_data`
- `test_closure_period_uses_inclusive_start_and_end_dates`
- `test_closure_routes_require_an_authenticated_head_nurse`
- `test_multiple_non_overlapping_closure_periods_per_year_are_allowed`
- `test_closure_period_rejects_end_before_start`
- `test_closure_period_rejects_overlaps_including_shared_boundary_date`
- `test_overlapping_closure_update_is_rejected_without_changing_saved_periods`
- `test_closure_create_warns_when_existing_occurrences_intersect`
- `test_closure_edit_warns_when_existing_occurrences_intersect`
- `test_closure_changes_do_not_modify_existing_or_published_occurrences`
- `test_closure_takes_priority_over_holiday_weekend_and_weekday_for_generation`
- `test_closure_date_disallows_automatic_generation`
- `test_manual_shift_remains_allowed_during_closure_and_uses_underlying_day_pattern`
- `test_closure_period_can_be_deleted`
- `test_weekday_and_weekend_dates_select_the_matching_shift_patterns`
- `test_public_holiday_on_a_weekday_selects_weekend_holiday_patterns`

## Knowledge and boundaries

Use the shared approved knowledge entries in the coordinating plan. D-055’s prior Brancardier rule was superseded by approved D-058 before implementation. No holiday-management screen, automatic roster generator, or occurrence mutation workflow is included.

## Implementation evidence · 2026-12-13

- `HolidayCalendarTest`, `HospitalClosurePeriodTest`, and `CalendarClassificationTest` cover the approved import, cache, failure, date-classification, closure CRUD, overlap, warning and occurrence-preservation behavior.
- Full feature PHPUnit: 98 tests, 570 assertions passed. Explicit `tests/Unit/CalendarClassificationTest.php`: 2 tests, 5 assertions passed.
- Pint passed for all 83 backend files; ledger lint and `git diff --check` passed.
- No frontend, DS-008 mock, automatic generation, or DS-010 work was performed.
