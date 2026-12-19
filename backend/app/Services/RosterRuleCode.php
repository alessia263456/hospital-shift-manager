<?php

namespace App\Services;

final class RosterRuleCode
{
    public const SHIFT_PATTERN_MISMATCH = 'shift.pattern_mismatch';

    public const ROLE_MISMATCH = 'assignment.role_mismatch';

    public const QUALIFICATION_MISSING = 'assignment.qualification_missing';

    public const DESIGNATED_EMPLOYEE_REQUIRED = 'assignment.designated_employee_required';

    public const PLACE_ID_DUPLICATE = 'coverage.place_id_duplicate';

    public const PLACE_UNFILLED = 'coverage.place_unfilled';

    public const PLACE_COUNT_MISMATCH = 'coverage.place_count_mismatch';

    public const STAFFING_OVERAGE = 'coverage.staffing_overage';

    public const SAME_ROSTER_DATE = 'assignment.same_roster_date';

    public const PLACE_ASSIGNED_MORE_THAN_ONCE = 'assignment.place_assigned_more_than_once';

    public const OVERLAP = 'assignment.overlap';

    public const HARD_MARK = 'planning.hard_mark';

    public const PREFERENCE_MATCH = 'preference.match';

    public const PREFERENCE_MISMATCH = 'preference.mismatch';

    public const MINIMUM_REST = 'rest.minimum_interval';

    public const CONSECUTIVE_WORKDAYS = 'rest.consecutive_workdays';

    public const REST_AFTER_FIFTH_DAY = 'rest.after_five_days';

    public const CONSECUTIVE_NIGHTS = 'night.consecutive_limit';

    public const MONTHLY_NIGHTS = 'night.monthly_limit';

    public const WEEKLY_CAP = 'hours.weekly_cap';

    public const MONTHLY_CAP = 'hours.monthly_cap';

    public const BOUNDARY_UNAVAILABLE = 'context.boundary_unavailable';

    public const FALLBACK_MISSING = 'fallback.place_missing';

    public const FALLBACK_UNEXPECTED = 'fallback.unexpected';

    public const FALLBACK_DUPLICATE = 'fallback.duplicate';

    public const FALLBACK_INVALID = 'fallback.invalid';
}
