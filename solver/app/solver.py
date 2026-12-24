"""Deterministic CP-SAT implementation of the private C-016 boundary."""

from __future__ import annotations

from datetime import date, datetime, time, timedelta
from time import perf_counter
from ortools.sat.python import cp_model

VERSION = 5
TIMEZONE = "Europe/Bucharest"
OBJECTIVE_ORDER = ("head_nurse", "premium", "coverage", "preferences")
PHASE_BUDGET_FRACTIONS = (0.08, 0.24, 0.57, 0.03)
APPROVED_RULES = {
    "timezone": TIMEZONE,
    "hard_planning_marks": ["C", "L", "E"],
    "soft_preference_periods": {"PD": "morning", "PA": "afternoon", "PN": "night"},
    "max_shifts_per_roster_date": 1,
    "rest_after_8_hour_start_gap_hours": 24,
    "rest_after_12_hour_end_gap_hours": 24,
    "maximum_consecutive_workdays": 5,
    "rest_after_five_consecutive_days_hours": 48,
    "weekly_scheduled_hours_cap": 48,
    "monthly_scheduled_hours_per_workday": 8,
    "monthly_night_assignment_cap": 5,
    "maximum_consecutive_night_assignments": 3,
    "premium_pattern": {"ordinary": [5, 5, 5], "after_five_concediu": [4, 4, 4], "afternoon_hours_per_shift": 8},
    "objective_order": ["head_nurse_morning_places", "completed_eligible_premium_patterns", "filled_places", "preferences"],
}


def _validate(data: dict) -> None:
    if not isinstance(data, dict) or data.get("schema_version") != VERSION:
        raise ValueError("unsupported solver contract version")
    required = ("target_month", "timezone", "employees", "occurrences", "calendar", "boundary_context", "configuration", "rules", "preserved_assignments", "input_fingerprint")
    if any(field not in data for field in required):
        raise ValueError("solver request is missing a required field")
    if data["timezone"] != TIMEZONE:
        raise ValueError("unsupported timezone")
    if data["rules"] != APPROVED_RULES:
        raise ValueError("unsupported scheduling rule configuration")
    if not isinstance(data["configuration"], dict) or float(data["configuration"].get("max_time_seconds", 10)) <= 0:
        raise ValueError("invalid solver run configuration")
    if not isinstance(data["target_month"], str) or len(data["target_month"]) != 7:
        raise ValueError("invalid target month")
    for collection in ("employees", "occurrences", "calendar"):
        if not isinstance(data[collection], list):
            raise ValueError(f"{collection} must be a list")
    employee_ids = [str(item.get("employee_id", "")) for item in data["employees"]]
    occurrence_ids = [str(item.get("occurrence_id", "")) for item in data["occurrences"]]
    if any(not identifier for identifier in employee_ids + occurrence_ids) or len(employee_ids) != len(set(employee_ids)) or len(occurrence_ids) != len(set(occurrence_ids)):
        raise ValueError("employee and occurrence identifiers must be present and unique")
    place_ids = []
    for occurrence in data["occurrences"]:
        for field in ("occurrence_id", "roster_date", "starts_at", "ends_at", "scheduled_start_local", "scheduled_end_local", "configured_duration_hours", "day_class", "shift_period", "is_night", "staffing_requirements", "staffing_places"):
            if field not in occurrence:
                raise ValueError(f"occurrence is missing {field}")
        if not isinstance(occurrence["staffing_places"], list) or not isinstance(occurrence["staffing_requirements"], list):
            raise ValueError("staffing places and requirements must be lists")
        requirements = {str(item["requirement_id"]): item for item in occurrence["staffing_requirements"]}
        places = {str(item["place_id"]): item for item in occurrence["staffing_places"]}
        requirement_ids = [str(item.get("requirement_id", "")) for item in occurrence["staffing_requirements"]]
        occurrence_place_ids = [str(item.get("place_id", "")) for item in occurrence["staffing_places"]]
        if any(not identifier for identifier in requirement_ids + occurrence_place_ids) or len(requirement_ids) != len(set(requirement_ids)) or len(occurrence_place_ids) != len(set(occurrence_place_ids)):
            raise ValueError("requirement and place identifiers must be present and unique")
        if any(str(place.get("requirement_id", "")) not in requirements for place in occurrence["staffing_places"]):
            raise ValueError("staffing place references an unknown requirement")
        fallback_counts: dict[str, int] = {}
        for place in occurrence["staffing_places"]:
            if place.get("fallback_kind") is not None:
                requirement_id = str(place["requirement_id"])
                fallback_counts[requirement_id] = fallback_counts.get(requirement_id, 0) + 1
        for requirement_id, requirement in requirements.items():
            expected = int(requirement.get("required_count", -1)) + fallback_counts.get(requirement_id, 0)
            actual = sum(1 for place in occurrence["staffing_places"] if str(place["requirement_id"]) == requirement_id)
            if expected < 0 or actual != expected:
                raise ValueError("staffing places do not match configured requirement counts")
        place_ids.extend(occurrence_place_ids)
        employees = {str(item["employee_id"]): item for item in data["employees"]}
        for place in occurrence["staffing_places"]:
            if place.get("fallback_kind") is None:
                continue
            source = places.get(str(place.get("fallback_source_place_id", "")))
            source_requirement = requirements.get(str(source.get("requirement_id", ""))) if source else None
            assigned_id = source.get("assigned_employee_id") if source else None
            assigned_employee = employees.get(str(assigned_id)) if assigned_id is not None else None
            active = (place.get("fallback_kind") == "brancardier_concediu" and source is not None
                      and source.get("replaced_by_place_id") == place.get("place_id")
                      and str(place.get("fallback_source_requirement_id")) == str(source.get("requirement_id"))
                      and str(place.get("fallback_source_requirement_id")) == str(source_requirement.get("requirement_id") if source_requirement else "")
                      and assigned_employee is not None and assigned_employee.get("professional_role_code") == "brancardier"
                      and _mark(assigned_employee, occurrence["roster_date"]) == "C")
            if not active:
                raise ValueError("invalid or inactive normalized fallback place")
        for place in occurrence["staffing_places"]:
            replacement_id = place.get("replaced_by_place_id")
            if replacement_id is not None:
                replacement = places.get(str(replacement_id))
                if replacement is None or replacement.get("fallback_kind") != "brancardier_concediu" or replacement.get("fallback_source_place_id") != place["place_id"]:
                    raise ValueError("replaced staffing place has no matching fallback place")
    if len(place_ids) != len(set(place_ids)):
        raise ValueError("place identifiers must be unique across the roster")


def _timestamp(value: str) -> datetime:
    return datetime.fromisoformat(value)


def _local(value: str) -> datetime:
    return datetime.fromisoformat(value).replace(tzinfo=None)


def _mark(employee: dict, roster_date: str) -> str | None:
    for entry in employee.get("planning_marks", []):
        if entry.get("date", entry.get("roster_date")) == roster_date:
            return entry.get("mark")
    return None


def _configured_hour_parts(occurrence: dict) -> list[tuple[str, int, int, int]]:
    """Split configured hours by local wall-time portions, preserving the total."""
    start = _local(occurrence["scheduled_start_local"])
    end = _local(occurrence["scheduled_end_local"])
    configured = int(occurrence["configured_duration_hours"])
    total_minutes = int((end - start).total_seconds() // 60)
    parts = []
    remaining = configured
    cursor = start
    while cursor.date() < end.date():
        midnight = datetime.combine(cursor.date() + timedelta(days=1), time.min)
        part = round(configured * ((midnight - cursor).total_seconds() / 60) / total_minutes)
        parts.append((cursor.date().isoformat(), part, cursor.isocalendar().year, cursor.isocalendar().week))
        remaining -= part
        cursor = midnight
    parts.append((cursor.date().isoformat(), remaining, cursor.isocalendar().year, cursor.isocalendar().week))
    return parts


def _eligible(employee: dict, place: dict, requirement: dict, occurrence: dict, employees: dict) -> bool:
    role = employee.get("professional_role_code")
    if role == "medic-sef":
        return False
    roles = place.get("eligible_role_codes", requirement.get("eligible_role_codes", []))
    qualifications = place.get("required_qualification_codes", requirement.get("required_qualification_codes", []))
    if role not in roles or not set(qualifications).issubset(employee.get("qualification_codes", [])):
        return False
    mark = _mark(employee, occurrence["roster_date"])
    if mark in ("C", "L", "E"):
        return False
    designated = place.get("designated_employee_id", requirement.get("designated_employee_id"))
    designated_role = place.get("designated_role_code", requirement.get("designated_role_code"))
    substitute = place.get("substitute_qualification_code", requirement.get("substitute_qualification_code"))
    if designated_role is not None and role != designated_role and designated is None:
        return False
    if designated is not None and str(employee["employee_id"]) != str(designated):
        if substitute not in employee.get("qualification_codes", []):
            return False
    return True


def _preference_matches(employee: dict, occurrence: dict) -> bool:
    preferred = {"PD": "morning", "PA": "afternoon", "PN": "night"}.get(_mark(employee, occurrence["roster_date"]))
    return preferred is not None and preferred == occurrence["shift_period"]


def _premium_target(employee: dict, target_month: str) -> int:
    qualifying_leave = sum(1 for mark in employee.get("planning_marks", [])
        if mark.get("date", mark.get("roster_date", "")).startswith(target_month) and mark.get("mark") == "C")
    return 4 if qualifying_leave >= 5 else 5


def _premium_contribution(occurrence: dict) -> tuple[int, int, int]:
    period = occurrence["shift_period"]
    if period == "afternoon":
        return (0, 2 if int(occurrence["configured_duration_hours"]) == 8 else 1, 0)
    if period == "morning":
        return (2, 1 if int(occurrence["configured_duration_hours"]) == 12 else 0, 0)
    if period == "night":
        return (0, 1 if int(occurrence["configured_duration_hours"]) == 12 else 0, 2)
    return (0, 0, 0)


def _apply_incumbent_hints(model: cp_model.CpModel, variables: list[cp_model.IntVar], incumbent: dict[int, int]) -> None:
    model.clear_hints()
    for variable in variables:
        model.add_hint(variable, incumbent[variable.index])


def _premium_completion_values(employees: dict, variables: dict, place_occurrence: dict,
                               incumbent: dict[int, int], target_month: str) -> dict[str, int]:
    counts: dict[str, dict[str, int]] = {}
    for (place_id, employee_id), variable in variables.items():
        occurrence = place_occurrence[place_id]
        if not incumbent[variable.index] or not occurrence["roster_date"].startswith(target_month):
            continue
        employee_counts = counts.setdefault(employee_id, {"morning": 0, "afternoon": 0, "night": 0})
        for period, units in zip(("morning", "afternoon", "night"), _premium_contribution(occurrence)):
            employee_counts[period] += units
    completed = {}
    for employee_id, employee in employees.items():
        target = _premium_target(employee, target_month)
        employee_counts = counts.get(employee_id, {})
        completed[employee_id] = int(bool(employee.get("shift_premium_eligible", False)) and all(
            employee_counts.get(period, 0) >= target * 2 for period in ("morning", "afternoon", "night")
        ))
    return completed


def _fixed_assignments(data: dict) -> list[dict]:
    result = []
    for side in ("before", "after"):
        result.extend(data["boundary_context"].get(side, {}).get("assignments", []))
    return result


def solve(data: dict) -> dict:
    result, _ = _solve_with_objective_order(data, OBJECTIVE_ORDER, PHASE_BUDGET_FRACTIONS)
    return result


def _solve_with_objective_order(data: dict, objective_order: tuple[str, ...],
                                phase_budget_fractions: tuple[float, ...] = PHASE_BUDGET_FRACTIONS,
                                initial_assignments: list[dict] | None = None) -> tuple[dict, list[dict]]:
    if len(objective_order) != len(OBJECTIVE_ORDER) or set(objective_order) != set(OBJECTIVE_ORDER):
        raise ValueError("unsupported diagnostic objective order")
    if len(phase_budget_fractions) != len(OBJECTIVE_ORDER) or any(value <= 0 for value in phase_budget_fractions) or sum(phase_budget_fractions) > 1:
        raise ValueError("invalid objective phase budget fractions")
    _validate(data)
    solve_started = perf_counter()
    employees = {str(item["employee_id"]): item for item in sorted(data["employees"], key=lambda item: str(item["employee_id"]))}
    occurrences = sorted(data["occurrences"], key=lambda item: (item["roster_date"], str(item["occurrence_id"])))
    # These immutable values are used repeatedly while assembling weekly and
    # monthly constraints. Parse and split each shift once per solve.
    hour_parts = {
        id(item): _configured_hour_parts(item)
        for item in occurrences + _fixed_assignments(data)
    }
    timestamps = {
        id(item): (_timestamp(item.get("starts_at", item.get("scheduled_start_local"))),
                   _timestamp(item.get("ends_at", item.get("scheduled_end_local"))))
        for item in occurrences + _fixed_assignments(data)
    }
    model = cp_model.CpModel()
    variables: dict[tuple[str, str], cp_model.IntVar] = {}
    place_occurrence: dict[str, dict] = {}
    place_data: dict[str, dict] = {}
    by_employee: dict[str, list[tuple[str, cp_model.IntVar, dict]]] = {}
    variables_by_employee_occurrence: dict[tuple[str, str], list[cp_model.IntVar]] = {}
    occurrences_by_date: dict[str, list[dict]] = {}
    all_vars = []
    decision_order = []

    for occurrence in occurrences:
        occurrences_by_date.setdefault(occurrence["roster_date"], []).append(occurrence)
        requirements = {str(item["requirement_id"]): item for item in occurrence["staffing_requirements"]}
        for place in sorted(occurrence["staffing_places"], key=lambda item: str(item["place_id"])):
            place_id = str(place["place_id"])
            place_data[place_id] = place
            place_occurrence[place_id] = occurrence
            if place.get("replaced_by_place_id"):
                continue
            requirement = requirements.get(str(place["requirement_id"]), {})
            choices = []
            for employee_id, employee in employees.items():
                if not _eligible(employee, place, requirement, occurrence, employees):
                    continue
                variable = model.new_bool_var(f"place_{place_id}_employee_{employee_id}")
                variables[(place_id, employee_id)] = variable
                choices.append((employee_id, variable, _preference_matches(employee, occurrence)))
                by_employee.setdefault(employee_id, []).append((place_id, variable, occurrence))
                variables_by_employee_occurrence.setdefault((employee_id, str(occurrence["occurrence_id"])), []).append(variable)
                all_vars.append(variable)
            if choices:
                choices.sort(key=lambda choice: (not choice[2], choice[0]))
                model.add_at_most_one([variable for _, variable, _ in choices])
                decision_order.extend(variable for _, variable, _ in choices)

    fixed_employee_date_occurrences = set()
    for item in data["preserved_assignments"]:
        locked_occurrence = place_occurrence.get(str(item["place_id"]))
        if locked_occurrence is not None:
            fixed_employee_date_occurrences.add((str(item["employee_id"]), locked_occurrence["roster_date"], str(locked_occurrence["occurrence_id"])))
    for (place_id, employee_id), variable in variables.items():
        place = place_data[place_id]
        occurrence = place_occurrence[place_id]
        designated = place.get("designated_employee_id")
        substitute = place.get("substitute_qualification_code")
        if designated is None or substitute is None or employee_id == str(designated):
            continue
        designated_employee = employees.get(str(designated))
        if designated_employee is None or _mark(designated_employee, occurrence["roster_date"]) in ("C", "L", "E"):
            continue
        if any((str(designated), occurrence["roster_date"], str(other_occurrence["occurrence_id"])) in fixed_employee_date_occurrences
               for other_occurrence in occurrences_by_date.get(occurrence["roster_date"], [])
               if str(other_occurrence["occurrence_id"]) != str(occurrence["occurrence_id"])):
            continue
        triggers = [candidate
                    for other_occurrence in occurrences_by_date.get(occurrence["roster_date"], [])
                    if str(other_occurrence["occurrence_id"]) != str(occurrence["occurrence_id"])
                    for candidate in variables_by_employee_occurrence.get((str(designated), str(other_occurrence["occurrence_id"])), [])]
        model.add(variable <= sum(triggers))

    for locked in data["preserved_assignments"]:
        key = (str(locked["place_id"]), str(locked["employee_id"]))
        if key not in variables:
            raise ValueError("a preserved assignment is no longer eligible")
        model.add(variables[key] == 1)

    manual_exceptions = {
        (str(item["employee_id"]), str(item.get("roster_date", ""))): set(item.get("manual_exception_codes", []))
        for item in data["preserved_assignments"]
    }

    fixed_by_employee: dict[str, list[dict]] = {}
    for fixed in _fixed_assignments(data):
        employee_id = fixed.get("employee_id", fixed.get("assigned_employee_id"))
        if employee_id is not None:
            fixed_by_employee.setdefault(str(employee_id), []).append(fixed)

    for employee_id, entries in by_employee.items():
        fixed_entries = fixed_by_employee.get(employee_id, [])
        date_vars: dict[str, list[cp_model.IntVar]] = {}
        occurrence_groups: dict[str, tuple[dict, list[cp_model.IntVar]]] = {}
        for _, variable, occurrence in entries:
            date_vars.setdefault(occurrence["roster_date"], []).append(variable)
            occurrence_groups.setdefault(str(occurrence["occurrence_id"]), (occurrence, []))[1].append(variable)
        for day, candidates in date_vars.items():
            fixed_count = sum(1 for fixed in fixed_entries if fixed.get("roster_date") == day)
            model.add(sum(candidates) <= 1 - fixed_count)

        # Compare each occurrence pair once per employee, regardless of how many
        # staffing places that employee could fill in either occurrence.
        distinct_occurrences = sorted(occurrence_groups.values(), key=lambda item: (timestamps[id(item[0])][0], str(item[0]["occurrence_id"])))
        for index, (first_occurrence, first_vars) in enumerate(distinct_occurrences):
            first_start, first_end = timestamps[id(first_occurrence)]
            for second_occurrence, second_vars in distinct_occurrences[index + 1:]:
                second_start, second_end = timestamps[id(second_occurrence)]
                # Occurrences are chronological. Once the next start is beyond
                # the largest possible rest window, later pairs cannot conflict.
                actual_hours = (first_end - first_start).total_seconds() / 3600
                rest_window = max(24, actual_hours) if int(first_occurrence["configured_duration_hours"]) == 8 else actual_hours + 24
                if (second_start - first_start).total_seconds() >= rest_window * 3600:
                    break
                violates_rest = False
                if first_start < second_end and second_start < first_end:
                    violates_rest = True
                elif first_start <= second_start:
                    min_start_gap = (second_start - first_start).total_seconds() / 3600
                    min_end_gap = (second_start - first_end).total_seconds() / 3600
                    violates_rest = min_start_gap < 24 if int(first_occurrence["configured_duration_hours"]) == 8 else min_end_gap < 24
                else:
                    min_start_gap = (first_start - second_start).total_seconds() / 3600
                    min_end_gap = (first_start - second_end).total_seconds() / 3600
                    violates_rest = min_start_gap < 24 if int(second_occurrence["configured_duration_hours"]) == 8 else min_end_gap < 24
                if violates_rest:
                    model.add(sum(first_vars) + sum(second_vars) <= 1)

            for fixed in fixed_entries:
                start, end = timestamps[id(fixed)]
                if first_start < end and start < first_end:
                    model.add(sum(first_vars) == 0)
                elif first_start >= end:
                    violates_rest = ((first_start - start).total_seconds() / 3600 < 24 if int(fixed.get("configured_duration_hours", 8)) == 8
                                     else (first_start - end).total_seconds() / 3600 < 24)
                    if violates_rest:
                        model.add(sum(first_vars) == 0)
                else:
                    violates_rest = ((start - first_start).total_seconds() / 3600 < 24 if int(first_occurrence["configured_duration_hours"]) == 8
                                     else (start - first_end).total_seconds() / 3600 < 24)
                    if violates_rest:
                        model.add(sum(first_vars) == 0)

        # At most three consecutive night assignments and five consecutive days.
        night_by_date: dict[str, list[cp_model.IntVar]] = {}
        for _, variable, occurrence in entries:
            if occurrence["is_night"]:
                night_by_date.setdefault(occurrence["roster_date"], []).append(variable)
        month_nights = [variable for _, variable, occurrence in entries if occurrence["is_night"] and occurrence["roster_date"].startswith(data["target_month"])]
        month_nights.extend(1 for fixed in fixed_entries if fixed.get("is_night") and str(fixed.get("roster_date", "")).startswith(data["target_month"]))
        model.add(sum(month_nights) <= 5)
        for fixed in fixed_entries:
            if fixed.get("is_night") and fixed.get("roster_date"):
                night_by_date.setdefault(str(fixed["roster_date"]), []).append(1)
        for night_date in night_by_date:
            first = date.fromisoformat(night_date)
            window = [variable for offset in range(4) for variable in night_by_date.get((first + timedelta(days=offset)).isoformat(), [])]
            if any(not isinstance(variable, int) for variable in window):
                model.add(sum(window) <= 3)
        all_dates = sorted(set(date_vars) | {str(f.get("roster_date")) for f in fixed_entries if f.get("roster_date")})
        for date_text in all_dates:
            first = date.fromisoformat(date_text)
            window_vars = [variable for offset in range(6) for variable in date_vars.get((first + timedelta(days=offset)).isoformat(), [])]
            fixed_count = sum(1 for fixed in fixed_entries if first <= date.fromisoformat(fixed["roster_date"]) <= first + timedelta(days=5))
            sixth_day = (first + timedelta(days=5)).isoformat()
            has_preserved_exception = "rest.consecutive_workdays" in manual_exceptions.get((employee_id, sixth_day), set())
            if window_vars and not has_preserved_exception:
                model.add(sum(window_vars) <= 5 - fixed_count)

        # Weekly configured hours, split across Europe/Bucharest local weeks.
        weeks = sorted(
            {(year, week) for _, _, occurrence in entries for _, _, year, week in hour_parts[id(occurrence)]} |
            {(year, week) for fixed in fixed_entries for _, _, year, week in hour_parts[id(fixed)]}
        )
        for year, week in weeks:
            terms = [variable * hours for _, variable, occurrence in entries for _, hours, part_year, part_week in hour_parts[id(occurrence)] if (part_year, part_week) == (year, week)]
            fixed_hours = sum(hours for fixed in fixed_entries for _, hours, part_year, part_week in hour_parts[id(fixed)] if (part_year, part_week) == (year, week))
            if terms:
                exception_caps = []
                for item in data["preserved_assignments"]:
                    if str(item["employee_id"]) != employee_id:
                        continue
                    weekly_exception_hours = item.get("weekly_exception_hours", {})
                    if weekly_exception_hours == []:
                        weekly_exception_hours = {}
                    if not isinstance(weekly_exception_hours, dict):
                        raise ValueError("weekly_exception_hours must be an object")
                    exception_caps.append(int(round(float(weekly_exception_hours.get(f"{year}-{week:02d}", 48)))))
                exception_cap = max(exception_caps, default=48)
                model.add(sum(terms) + fixed_hours <= max(48, exception_cap))

        # Monthly cap uses workdays excluding weekends and legal holidays.
        calendar = {day["local_date"]: day for day in data["calendar"]}
        workday_count = sum(1 for day, meta in calendar.items() if day.startswith(data["target_month"]) and not meta["is_weekend"] and not meta["is_legal_holiday"])
        month_terms = [variable * hours for _, variable, occurrence in entries for day, hours, _, _ in hour_parts[id(occurrence)] if day.startswith(data["target_month"])]
        fixed_month_hours = sum(hours for fixed in fixed_entries for day, hours, _, _ in hour_parts[id(fixed)] if day.startswith(data["target_month"]))
        model.add(sum(month_terms) + fixed_month_hours <= workday_count * 8)

        # Five consecutive days require 48 hours after the fifth shift.
        for last_date in all_dates:
            last_day = date.fromisoformat(last_date)
            if manual_exceptions.get((employee_id, last_date), set()) & {"rest.after_five_days", "rest.consecutive_workdays"}:
                continue
            five_terms = [variable for offset in range(-4, 1) for variable in date_vars.get((last_day + timedelta(days=offset)).isoformat(), [])]
            fixed_five = [fixed for fixed in fixed_entries if last_day - timedelta(days=4) <= date.fromisoformat(fixed["roster_date"]) <= last_day]
            if len(five_terms) + len(fixed_five) < 5:
                continue
            previous_day = (last_day - timedelta(days=5)).isoformat()
            # A preserved six-day manual exception already waived the rest
            # after day five. Do not invent a second 48-hour rest after day six.
            if any(fixed.get("roster_date") == previous_day for fixed in fixed_entries):
                continue
            last_occurrences = {
                str(occurrence["occurrence_id"]): occurrence
                for _, _, occurrence in entries if occurrence["roster_date"] == last_date
            }
            for later_date in all_dates:
                if later_date <= last_date:
                    continue
                later_occurrences = {
                    str(occurrence["occurrence_id"]): (occurrence, variables)
                    for _, (occurrence, variables) in occurrence_groups.items()
                    if occurrence["roster_date"] == later_date
                }
                for later_occurrence, later_vars in later_occurrences.values():
                    later_exception_codes = manual_exceptions.get((employee_id, later_occurrence["roster_date"]), set())
                    if "rest.after_five_days" in later_exception_codes or "rest.consecutive_workdays" in later_exception_codes:
                        continue
                    for last_occurrence in last_occurrences.values():
                        if (timestamps[id(later_occurrence)][0] - timestamps[id(last_occurrence)][1]).total_seconds() < 48 * 3600:
                            model.add(sum(five_terms) + len(fixed_five) + sum(later_vars) <= 5)
                    for last_occurrence in fixed_five:
                        if "rest.after_five_days" in manual_exceptions.get((employee_id, last_occurrence["roster_date"]), set()):
                            continue
                        if last_occurrence["roster_date"] == last_date and (timestamps[id(later_occurrence)][0] - timestamps[id(last_occurrence)][1]).total_seconds() < 48 * 3600:
                            model.add(sum(five_terms) + len(fixed_five) + sum(later_vars) <= 5)

    coverage = model.new_int_var(0, len(place_data), "filled_places")
    model.add(coverage == sum(all_vars))
    designated_terms = [variable for (place_id, employee_id), variable in variables.items()
        if place_data[place_id].get("designated_role_code") == "asistenta-sefa"
        and place_occurrence[place_id].get("shift_period") == "morning"]
    head_nurse_coverage = model.new_int_var(0, len(designated_terms), "head_nurse_morning_coverage")
    model.add(head_nurse_coverage == sum(designated_terms))

    premium_completion = {}
    for employee_id, employee in employees.items():
        if not employee.get("shift_premium_eligible", False):
            continue
        target = _premium_target(employee, data["target_month"])
        patterns = {"morning": [], "afternoon": [], "night": []}
        for (place_id, candidate_id), variable in variables.items():
            if candidate_id != employee_id:
                continue
            occurrence = place_occurrence[place_id]
            if not occurrence["roster_date"].startswith(data["target_month"]):
                continue
            for period, units in zip(("morning", "afternoon", "night"), _premium_contribution(occurrence)):
                if units:
                    patterns[period].append(variable * units)
        complete = model.new_bool_var(f"premium_complete_{employee_id}")
        for period in ("morning", "afternoon", "night"):
            model.add(sum(patterns[period]) >= target * 2).only_enforce_if(complete)
        premium_completion[employee_id] = complete
    premium_total = model.new_int_var(0, len(premium_completion), "completed_premium_patterns")
    model.add(premium_total == sum(premium_completion.values()))

    preference_terms = [variable for (place_id, employee_id), variable in variables.items()
        if _preference_matches(employees[employee_id], place_occurrence[place_id])]
    preference_total = model.new_int_var(0, len(preference_terms), "preference_matches")
    model.add(preference_total == sum(preference_terms))
    objective_vars = {
        "coverage": coverage,
        "head_nurse": head_nurse_coverage,
        "premium": premium_total,
        "preferences": preference_total,
    }
    objective_upper_bounds = {
        "coverage": len(place_data),
        "head_nurse": len(designated_terms),
        "premium": len(premium_completion),
        "preferences": len(preference_terms),
    }

    if decision_order:
        model.add_decision_strategy(decision_order, cp_model.CHOOSE_FIRST, cp_model.SELECT_MAX_VALUE)
    solver = cp_model.CpSolver()
    max_seconds = float(data["configuration"].get("max_time_seconds", 10))
    solver.parameters.num_search_workers = 1
    solver.parameters.random_seed = int(data["configuration"].get("random_seed", 0))
    solver.parameters.search_branching = cp_model.AUTOMATIC_SEARCH
    incumbent = None
    objective_values = {}
    phase_diagnostics = []
    all_proven = True
    rolled_budget_seconds = 0.0
    initial_selected = {
        (str(item["place_id"]), str(item["employee_id"]))
        for item in (initial_assignments or [])
    }
    if any(key not in variables for key in initial_selected):
        raise ValueError("initial hint contains an ineligible assignment")

    def values_for(assignment: dict[int, int]) -> dict[str, int]:
        premium_values = _premium_completion_values(employees, variables, place_occurrence, assignment, data["target_month"])
        return {
            "coverage": sum(assignment[variable.index] for variable in all_vars),
            "head_nurse": sum(assignment[variable.index] for variable in designated_terms),
            "premium": sum(premium_values.values()),
            "preferences": sum(assignment[variable.index] for variable in preference_terms),
        }

    for phase_index, objective_name in enumerate(objective_order):
        objective = objective_vars[objective_name]
        model.maximize(objective)
        model.clear_hints()
        incumbent_metrics = None
        if incumbent is not None:
            _apply_incumbent_hints(model, all_vars, incumbent)
            incumbent_metrics = values_for(incumbent)
            employee_completion = _premium_completion_values(employees, variables, place_occurrence, incumbent, data["target_month"])
            for name, variable in objective_vars.items():
                model.add_hint(variable, incumbent_metrics[name])
            for employee_id, complete in premium_completion.items():
                model.add_hint(complete, employee_completion[employee_id])
        elif phase_index == 0 and initial_assignments is not None:
            for (place_id, employee_id), variable in variables.items():
                model.add_hint(variable, int((place_id, employee_id) in initial_selected))
        phase_budget = max_seconds * phase_budget_fractions[phase_index] + rolled_budget_seconds
        rolled_budget_seconds = 0.0
        if incumbent_metrics is not None and incumbent_metrics[objective_name] >= objective_upper_bounds[objective_name]:
            objective_value = incumbent_metrics[objective_name]
            phase_diagnostics.append({
                "objective": objective_name,
                "status": "OPTIMAL",
                "elapsed_ms": 0,
                "allocated_ms": round(phase_budget * 1000),
                "objective_value": objective_value,
                "best_bound": objective_upper_bounds[objective_name],
                "proof": "domain_upper_bound",
            })
            rolled_budget_seconds = phase_budget
            model.add(objective == objective_value)
            continue
        solver.parameters.max_time_in_seconds = phase_budget
        status = solver.solve(model)
        phase = {
            "objective": objective_name,
            "status": solver.status_name(status),
            "elapsed_ms": round(solver.wall_time * 1000),
            "allocated_ms": round(phase_budget * 1000),
            "objective_value": None,
            "best_bound": None,
            "proof": "solver" if status == cp_model.OPTIMAL else None,
        }
        if status in (cp_model.OPTIMAL, cp_model.FEASIBLE):
            incumbent = {variable.index: int(solver.value(variable)) for variable in all_vars}
            objective_values = values_for(incumbent)
            phase["objective_value"] = objective_values[objective_name]
            phase["best_bound"] = solver.best_objective_bound
            all_proven = all_proven and status == cp_model.OPTIMAL
        else:
            if incumbent is None:
                raise RuntimeError("no feasible solver result")
            objective_values = values_for(incumbent)
            phase["objective_value"] = objective_values[objective_name]
            all_proven = False
        if status == cp_model.OPTIMAL:
            rolled_budget_seconds = max(0.0, phase_budget - solver.wall_time)
        phase_diagnostics.append(phase)
        model.add(objective == objective_values[objective_name])

    assigned = []
    for (place_id, employee_id), variable in variables.items():
        if incumbent[variable.index]:
            assigned.append({"place_id": place_data[place_id]["place_id"], "employee_id": employees[employee_id]["employee_id"]})
    assigned.sort(key=lambda item: str(item["place_id"]))
    assigned_ids = {str(item["place_id"]) for item in assigned}
    unfilled = []
    for place_id, place in sorted(place_data.items()):
        if place.get("replaced_by_place_id") or place_id in assigned_ids:
            continue
        unfilled.append({"place_id": place["place_id"], "finding_code": "coverage.place_unfilled", "explanation": "Nu există un angajat eligibil disponibil pentru acest loc."})
    boundary_complete = all(data["boundary_context"].get(side, {}).get("state") == "complete" for side in ("before", "after"))
    result = {"schema_version": VERSION, "assignments": assigned, "unfilled_places": unfilled,
              "status": "OPTIMAL" if all_proven else "FEASIBLE", "optimality_proven": all_proven,
              "context_complete": boundary_complete, "input_fingerprint": data["input_fingerprint"],
              "objective_values": {"filled_places": objective_values["coverage"], "head_nurse_morning_places": objective_values["head_nurse"], "completed_eligible_premium_patterns": objective_values["premium"]},
              "solver_identity": "python3.12.16+ortools9.15.6755", "elapsed_ms": round((perf_counter() - solve_started) * 1000)}
    return result, phase_diagnostics
