# Plan — Slice 3A: Shift Configuration Backend

**Approved: 2026-12-13. Implementation complete on `feat/slice-3a-shift-configuration`.** This part implements the configuration and occurrence backend only. It follows coordinated D-058 and C-011 in [the Slice 3 plan](slice-3-shift-configuration.md); it creates no separate decision or contract proposal.

## Size

**M.** It adds transactional, versioned configuration, dated occurrences and places, plus staffing-rule services and tests.

## Approach

Reuse `shift_definitions`, `shift_definition_versions`, `shift_staffing_requirements`, professional roles, and qualifications. Add only the missing requirement-to-qualification relation and dated-occurrence/place storage. Seed all five fixed D-010 patterns. Configuration saves target the first day of next month, preserve historical versions, and atomically update affected draft occurrences. Published and out-of-period occurrences remain unchanged.

Counts are nonnegative integers; Head Nurse and Registrar counts are 0 or 1. Zero produces no place. All role and qualification references use existing catalogue records. A shared staffing-rule service handles Head Nurse/Registrar substitution and the Brancardier replacement rule using recorded-state inputs; it does not implement assignment, leave, or absence workflows.

## API behavior

- `GET /api/shift-definitions`, `PUT /api/shift-definitions`: read and atomically save all five patterns.
- `GET /api/shifts?month=YYYY-MM`: return date occurrences, pinned versions, requirements, numbered places, and calendar metadata from 3B.
- `POST /api/shifts`: manually create a normal occurrence from a date and fixed shift code. The Head Nurse may use it on closure dates; the server validates against the underlying calendar pattern.
- `PATCH /api/shifts/{id}`: accept only date and fixed shift code; derive all staffing requirements from the applicable saved configuration. Do not permit custom role/count/qualification/place/version edits. Published edits return `409`.

Server validation rejects negative/non-integer counts, Head Nurse/Registrar counts outside 0–1, unknown role/qualification IDs, invalid definitions, and duplicate occurrences. Invalid input returns `422`; authentication errors return `401`/`403`. Lock version rows to make latest-version selection deterministic. A save is atomic across all patterns and affected drafts.

**Approved integration boundary (2026-12-13):** 3A defines `CalendarClassificationProvider` for the occurrence endpoints; 3B supplies the holiday/closure implementation. Until that provider is configured, occurrence reads and writes return explicit `503` and never default unknown dates to weekdays. The boundary exposes the underlying day class so manual normal shifts remain valid during closures.

## Files

| Action after approval | Files | Scope |
|---|---|---|
| Add/update | `backend/database/migrations/` | Requirement qualifications, dated occurrences/places, zero-count constraint, and repeatable same-month versions. |
| Add/update | `backend/app/Models/`, `backend/app/Services/`, `backend/app/Http/Controllers/`, `backend/routes/api.php` | Configuration, occurrence and place APIs; version selection; draft reconciliation; staffing rule resolver. |
| Add/update | `backend/database/seeders/` | Five default patterns and existing role counts. |
| Add | `backend/tests/Feature/ShiftConfigurationTest.php`, `backend/tests/Feature/ShiftOccurrenceTest.php`, `backend/tests/Feature/BrancardierCoverageFallbackTest.php` | API, versioning, place identity and staffing-rule tests. |
| Update | `docs/API.md` | Record the approved part of coordinated C-011. |

## Named tests

- `test_default_configuration_contains_all_five_d010_patterns_with_exact_times_and_counts`
- `test_configuration_returns_existing_roles_qualifications_and_numbered_places`
- `test_zero_count_creates_no_assignable_places`
- `test_head_nurse_and_registrar_counts_are_limited_to_zero_or_one`
- `test_shift_configuration_requires_authenticated_head_nurse`
- `test_unauthenticated_and_unauthorized_configuration_requests_are_rejected`
- `test_invalid_count_role_qualification_or_definition_rolls_back_the_entire_save`
- `test_repeated_saves_preserve_version_history_and_select_latest_month_version`
- `test_configuration_save_updates_affected_drafts_atomically_and_preserves_matching_place_ids`
- `test_configuration_save_preserves_published_and_out_of_period_occurrences`
- `test_duplicate_dated_shift_occurrence_is_rejected`
- `test_overnight_occurrence_ends_on_the_next_local_date`
- `test_patch_shift_cannot_bypass_configuration_with_custom_requirements`
- `test_zero_designated_role_count_creates_no_substitution_place`
- `test_head_nurse_substitution_requires_recorded_unavailability_and_matching_qualification`
- `test_registrar_substitution_requires_recorded_unavailability_and_matching_qualification`
- `test_unassigned_designated_place_does_not_activate_substitution`
- `test_missing_eligible_substitute_reports_a_staffing_shortage`
- `test_concediu_replaces_affected_brancardier_place_with_one_infirmier_place`
- `test_brancardier_fallback_removes_affected_brancardier_place`
- `test_brancardier_fallback_preserves_configured_infirmier_count`
- `test_brancardier_fallback_applies_to_any_pattern_with_a_brancardier_place`
- `test_zero_brancardier_count_does_not_activate_fallback`
- `test_unassigned_brancardier_place_reports_shortage_without_fallback`
- `test_manual_normal_shift_can_be_created_during_a_closure_using_the_underlying_day_pattern`

The fallback tests must assert that the affected Brancardier place is removed and exactly one Infirmier/Îngrijitor place replaces it; they must fail if the aide place is merely added while the Brancardier requirement remains.

## Knowledge and boundaries

Use the shared approved knowledge entries in the coordinating plan. D-010/D-048/D-055 are historical under D-058. Do not implement generation, assignments, availability/leave UI, absence reporting, publication, exchanges, marketplace, emergency replacements, or DS-010. Implementation is complete on `feat/slice-3a-shift-configuration`; 3B, 3C and DS-010 have not started.
