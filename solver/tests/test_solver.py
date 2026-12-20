import unittest
from datetime import date, datetime, timedelta, time
from zoneinfo import ZoneInfo
from time import perf_counter
from math import ceil

from app.solver import _configured_hour_parts, _timestamp, solve


def occurrence(occurrence_id, day, place_id, start="07:00:00", end="15:00:00", duration=8, period="morning", night=False, overnight=False):
    next_day = (date.fromisoformat(day) + timedelta(days=1)).isoformat() if overnight else day
    return {
        "occurrence_id": occurrence_id,
        "roster_date": day,
        "starts_at": f"{day}T{start}+02:00",
        "ends_at": f"{next_day}T{end}+02:00",
        "scheduled_start_local": f"{day}T{start}",
        "scheduled_end_local": f"{next_day}T{end}",
        "configured_duration_hours": duration,
        "day_class": "weekday",
        "shift_period": period,
        "is_night": night,
        "staffing_requirements": [{"requirement_id": "r1", "required_count": 1, "eligible_role_codes": ["asistent-medical"], "required_qualification_codes": []}],
        "staffing_places": [{"place_id": place_id, "requirement_id": "r1", "eligible_role_codes": ["asistent-medical"], "required_qualification_codes": [], "assigned_employee_id": None}],
    }


def request(occurrences, employees=None, target_month="2027-01"):
    month_start = date.fromisoformat(f"{target_month}-01")
    next_month = (month_start.replace(day=28) + timedelta(days=4)).replace(day=1)
    month_days = (next_month - month_start).days
    return {
        "schema_version": 2,
        "target_month": target_month,
        "timezone": "Europe/Bucharest",
        "employees": employees or [{"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": []}],
        "occurrences": occurrences,
        "calendar": [{"local_date": f"{target_month}-{day:02d}", "is_weekend": date.fromisoformat(f"{target_month}-{day:02d}").weekday() >= 5, "is_legal_holiday": day == 1, "is_closure": False} for day in range(1, month_days + 1)],
        "boundary_context": {"before": {"state": "complete", "assignments": []}, "after": {"state": "complete", "assignments": []}},
        "configuration": {"max_time_seconds": 5, "random_seed": 0},
        "rules": {
            "timezone": "Europe/Bucharest", "hard_planning_marks": ["C", "L", "E"],
            "soft_preference_periods": {"PD": "morning", "PA": "afternoon", "PN": "night"},
            "max_shifts_per_roster_date": 1,
            "rest_after_8_hour_start_gap_hours": 24, "rest_after_12_hour_end_gap_hours": 24,
            "maximum_consecutive_workdays": 5, "rest_after_five_consecutive_days_hours": 48,
            "weekly_scheduled_hours_cap": 48, "monthly_scheduled_hours_per_workday": 8,
            "monthly_night_assignment_cap": 5, "maximum_consecutive_night_assignments": 3,
        },
        "preserved_assignments": [],
        "input_fingerprint": "fixture-sha256",
    }


class SolverTests(unittest.TestCase):
    def test_contract_version_is_required(self):
        with self.assertRaises(ValueError):
            solve({"schema_version": 1})

    def test_contract_required_fields_are_validated(self):
        for field in ("employees", "occurrences", "calendar", "boundary_context", "configuration", "rules", "preserved_assignments", "input_fingerprint"):
            with self.subTest(field=field):
                payload = request([occurrence("a", "2027-01-04", "p1")])
                del payload[field]
                with self.assertRaises(ValueError):
                    solve(payload)

    def test_maximizes_coverage_without_double_booking_employee(self):
        result = solve(request([occurrence("a", "2027-01-04", "p1"), occurrence("b", "2027-01-04", "p2")] ))
        self.assertEqual("OPTIMAL", result["status"])
        self.assertTrue(result["optimality_proven"])
        self.assertEqual(1, len(result["assignments"]))
        self.assertEqual(1, len(result["unfilled_places"]))

    def test_hard_planning_mark_is_never_overridden(self):
        employee = {"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": [{"date": "2027-01-04", "mark": "L"}]}
        result = solve(request([occurrence("a", "2027-01-04", "p1")], [employee]))
        self.assertEqual([], result["assignments"])
        self.assertEqual(["p1"], [item["place_id"] for item in result["unfilled_places"]])

    def test_preferences_do_not_reduce_coverage_and_output_is_repeatable(self):
        employee = {"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": [{"date": "2027-01-04", "mark": "PD"}]}
        data = request([occurrence("a", "2027-01-04", "p1")], [employee])
        first = solve(data)
        second = solve(data)
        self.assertEqual(first["assignments"], second["assignments"])
        self.assertEqual(first["unfilled_places"], second["unfilled_places"])
        self.assertEqual(first["status"], second["status"])
        self.assertEqual(first["optimality_proven"], second["optimality_proven"])
        self.assertEqual("fixture-sha256", first["input_fingerprint"])

    def test_pd_pa_and_pn_preferences_break_equal_eligibility_ties(self):
        periods = {
            "PD": ("morning", "07:00:00", "15:00:00", False),
            "PA": ("afternoon", "15:00:00", "23:00:00", False),
            "PN": ("night", "23:00:00", "07:00:00", True),
        }
        for mark, (period, start, end, night) in periods.items():
            with self.subTest(mark=mark):
                shift = occurrence("a", "2027-01-04", "p1", start=start, end=end, period=period, night=night, overnight=night)
                employees = [
                    {"employee_id": 1, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": []},
                    {"employee_id": 2, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": [{"date": "2027-01-04", "mark": mark}]},
                ]
                result = solve(request([shift], employees))
                self.assertEqual([{"place_id": "p1", "employee_id": 2}], result["assignments"])

    def test_qualification_and_designated_substitution_are_hard_eligibility_rules(self):
        designated = {"employee_id": 8, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": [{"date": "2027-01-04", "mark": "L"}]}
        substitute = {"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": ["head_nurse_substitute"], "planning_marks": []}
        shift = occurrence("a", "2027-01-04", "p1")
        shift["staffing_requirements"][0].update({"designated_employee_id": 8, "substitute_qualification_code": "head_nurse_substitute", "required_qualification_codes": ["head_nurse_substitute"]})
        shift["staffing_places"][0].update({"designated_employee_id": 8, "substitute_qualification_code": "head_nurse_substitute", "required_qualification_codes": ["head_nurse_substitute"]})
        result = solve(request([shift], [designated, substitute]))
        self.assertEqual([{"place_id": "p1", "employee_id": 7}], result["assignments"])

    def test_head_nurse_regular_assistant_eligibility_matches_all_five_shift_patterns(self):
        patterns = {
            "S1": ("weekday_morning", ["asistent-medical"]),
            "S2": ("weekday_afternoon", ["asistent-medical", "asistenta-sefa"]),
            "S3": ("weekday_night", ["asistent-medical", "asistenta-sefa"]),
            "D12": ("weekend_morning", ["asistent-medical", "asistenta-sefa"]),
            "N12": ("weekend_night", ["asistent-medical", "asistenta-sefa"]),
        }
        for label, (code, eligible_roles) in patterns.items():
            with self.subTest(pattern=label):
                shift = occurrence("a", "2027-01-04", f"{label}-place")
                shift["shift_code"] = code
                shift["staffing_requirements"][0]["eligible_role_codes"] = eligible_roles
                shift["staffing_places"][0]["eligible_role_codes"] = eligible_roles
                head_nurse = {"employee_id": 70, "professional_role_code": "asistenta-sefa", "qualification_codes": [], "planning_marks": []}
                result = solve(request([shift], [head_nurse]))
                if label == "S1":
                    self.assertEqual([], result["assignments"])
                    self.assertEqual([f"{label}-place"], [item["place_id"] for item in result["unfilled_places"]])
                else:
                    self.assertEqual([{"place_id": f"{label}-place", "employee_id": 70}], result["assignments"])
                    self.assertEqual([], result["unfilled_places"])

    def test_substitute_role_requires_designated_role_unavailability_and_matching_qualification(self):
        for designated_role, qualification in (("asistenta-sefa", "head_nurse_substitute"), ("registrator", "registrar_substitute")):
            for mark in (None, "C"):
                with self.subTest(role=designated_role, mark=mark):
                    shift = occurrence("a", "2027-01-04", "p1")
                    roles = [designated_role, "asistent-medical"]
                    for target in (shift["staffing_requirements"][0], shift["staffing_places"][0]):
                        target["eligible_role_codes"] = roles
                        target["designated_employee_id"] = 8
                        target["substitute_role_code"] = "asistent-medical"
                        target["substitute_qualification_code"] = qualification
                    designated = {"employee_id": 8, "professional_role_code": designated_role, "qualification_codes": [], "planning_marks": ([{"date": "2027-01-04", "mark": mark}] if mark else [])}
                    substitute = {"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": [qualification], "planning_marks": []}
                    result = solve(request([shift], [designated, substitute]))
                    if mark is None:
                        self.assertEqual([{"place_id": "p1", "employee_id": 8}], result["assignments"])
                    else:
                        self.assertEqual([{"place_id": "p1", "employee_id": 7}], result["assignments"])

            shift = occurrence("a", "2027-01-04", "p1")
            for target in (shift["staffing_requirements"][0], shift["staffing_places"][0]):
                target.update({"eligible_role_codes": [designated_role, "asistent-medical"], "designated_employee_id": 8, "substitute_role_code": "asistent-medical", "substitute_qualification_code": qualification})
            designated = {"employee_id": 8, "professional_role_code": designated_role, "qualification_codes": [], "planning_marks": [{"date": "2027-01-04", "mark": "L"}]}
            unqualified = {"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": []}
            result = solve(request([shift], [designated, unqualified]))
            self.assertEqual([], result["assignments"], designated_role)

    def test_substitute_role_activates_when_designated_employee_is_scheduled_on_another_same_date_shift(self):
        for designated_role, qualification in (("asistenta-sefa", "head_nurse_substitute"), ("registrator", "registrar_substitute")):
            target = occurrence("target", "2027-01-04", "target-place", start="07:00:00", end="15:00:00")
            other = occurrence("other", "2027-01-04", "other-place", start="15:00:00", end="23:00:00", period="afternoon")
            for requirement, place in ((target["staffing_requirements"][0], target["staffing_places"][0]),):
                requirement.update({"eligible_role_codes": [designated_role, "asistent-medical"], "designated_employee_id": 8, "substitute_role_code": "asistent-medical", "substitute_qualification_code": qualification})
                place.update({"eligible_role_codes": [designated_role, "asistent-medical"], "designated_employee_id": 8, "substitute_role_code": "asistent-medical", "substitute_qualification_code": qualification})
            for requirement, place in ((other["staffing_requirements"][0], other["staffing_places"][0]),):
                requirement["eligible_role_codes"] = [designated_role]
                place["eligible_role_codes"] = [designated_role]
            designated = {"employee_id": 8, "professional_role_code": designated_role, "qualification_codes": [], "planning_marks": []}
            substitute = {"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": [qualification], "planning_marks": []}

            result = solve(request([target, other], [designated, substitute]))

            self.assertEqual({("target-place", 7), ("other-place", 8)}, {(item["place_id"], item["employee_id"]) for item in result["assignments"]}, designated_role)

    def test_eight_hour_shifts_need_twenty_four_hours_between_starts(self):
        first = occurrence("a", "2027-01-04", "p1", start="07:00:00", end="15:00:00")
        second = occurrence("b", "2027-01-05", "p2", start="06:59:00", end="14:59:00")
        result = solve(request([first, second]))
        self.assertEqual(1, len(result["assignments"]))
        self.assertEqual(1, len(result["unfilled_places"]))

    def test_eight_hour_shifts_are_allowed_at_exactly_twenty_four_hours_between_starts(self):
        shifts = [
            occurrence("a", "2027-01-04", "p1"),
            occurrence("b", "2027-01-05", "p2"),
        ]
        result = solve(request(shifts))
        self.assertEqual(2, len(result["assignments"]))
        self.assertEqual([], result["unfilled_places"])

    def test_consecutive_night_limit_caps_four_consecutive_nights_at_three(self):
        shifts = [occurrence(str(day), f"2027-01-0{day}", f"p{day}", start="23:00:00", end="07:00:00", period="night", night=True, overnight=True) for day in range(4, 8)]
        result = solve(request(shifts))
        self.assertEqual(3, len(result["assignments"]))
        self.assertEqual(1, len(result["unfilled_places"]))

    def test_monthly_night_limit_caps_six_spaced_nights_at_five(self):
        shifts = [occurrence(str(day), f"2027-01-{day:02d}", f"p{day}", start="23:00:00", end="07:00:00", period="night", night=True, overnight=True) for day in (1, 4, 7, 10, 13, 16)]
        shifts[0].update({"scheduled_start_local": "2027-01-01T19:00:00", "scheduled_end_local": "2027-01-02T07:00:00", "starts_at": "2027-01-01T19:00:00+02:00", "ends_at": "2027-01-02T07:00:00+02:00", "configured_duration_hours": 12, "day_class": "weekend_holiday"})
        result = solve(request(shifts))
        self.assertEqual(5, len(result["assignments"]))
        self.assertEqual(1, len(result["unfilled_places"]))

    def test_normalized_brancardier_leave_fallback_uses_shared_care_roles(self):
        porter = occurrence("a", "2027-01-04", "porter", night=False)
        care_requirement = {"requirement_id": "care", "required_count": 1, "eligible_role_codes": ["infirmier", "ingrijitor"], "required_qualification_codes": []}
        porter["staffing_requirements"] = [
            {"requirement_id": "porter-r", "required_count": 1, "eligible_role_codes": ["brancardier"], "required_qualification_codes": [], "designated_employee_id": None},
            care_requirement,
        ]
        porter["staffing_places"] = [
            {"place_id": "porter", "requirement_id": "porter-r", "eligible_role_codes": ["brancardier"], "designated_employee_id": None, "assigned_employee_id": 3, "replaced_by_place_id": "fallback"},
            {"place_id": "care-1", "requirement_id": "care", "eligible_role_codes": ["infirmier", "ingrijitor"]},
            {"place_id": "fallback", "requirement_id": "care", "eligible_role_codes": ["infirmier", "ingrijitor"], "fallback_kind": "brancardier_concediu", "fallback_source_requirement_id": "porter-r", "fallback_source_place_id": "porter"},
        ]
        employees = [
            {"employee_id": 3, "professional_role_code": "brancardier", "qualification_codes": [], "planning_marks": [{"date": "2027-01-04", "mark": "C"}]},
            {"employee_id": 4, "professional_role_code": "ingrijitor", "qualification_codes": [], "planning_marks": []},
        ]
        result = solve(request([porter], employees))
        self.assertEqual(1, len(result["assignments"]))
        self.assertEqual(4, result["assignments"][0]["employee_id"])

    def test_shared_care_places_accept_either_professional_role(self):
        for role in ("infirmier", "ingrijitor"):
            with self.subTest(role=role):
                shift = occurrence("care", "2027-01-04", "care-place")
                shift["staffing_requirements"][0]["eligible_role_codes"] = ["infirmier", "ingrijitor"]
                shift["staffing_places"][0]["eligible_role_codes"] = ["infirmier", "ingrijitor"]
                employee = {"employee_id": 41, "professional_role_code": role, "qualification_codes": [], "planning_marks": []}

                result = solve(request([shift], [employee]))

                self.assertEqual([{"place_id": "care-place", "employee_id": 41}], result["assignments"])
                self.assertEqual([], result["unfilled_places"])

    def test_shared_care_night_cap_applies_to_both_professional_roles(self):
        roles = ("ingrijitor", "infirmier")
        employees = [
            {"employee_id": index + 1, "professional_role_code": role, "qualification_codes": [], "planning_marks": []}
            for index, role in enumerate(roles)
        ]
        shifts = []
        for index, day in enumerate(range(1, 24, 2)):
            shift = occurrence(
                f"care-night-{index}",
                f"2027-01-{day:02d}",
                f"care-night-place-{index}",
                start="23:00:00",
                end="07:00:00",
                period="night",
                night=True,
                overnight=True,
            )
            shift["staffing_requirements"][0]["eligible_role_codes"] = ["infirmier", "ingrijitor"]
            shift["staffing_places"][0]["eligible_role_codes"] = ["infirmier", "ingrijitor"]
            shifts.append(shift)

        result = solve(request(shifts, employees))
        counts = {employee["employee_id"]: 0 for employee in employees}
        for assignment in result["assignments"]:
            counts[assignment["employee_id"]] += 1

        self.assertEqual(10, len(result["assignments"]))
        self.assertEqual(2, len(result["unfilled_places"]))
        self.assertEqual({1: 5, 2: 5}, counts)

    def test_configured_hours_split_at_local_month_boundary(self):
        overnight = occurrence("a", "2026-12-31", "p1", start="19:00:00", end="07:00:00", duration=12, period="night", night=True, overnight=True)
        overnight["scheduled_end_local"] = "2027-01-01T07:00:00"
        parts = _configured_hour_parts(overnight)
        self.assertEqual([("2026-12-31", 5), ("2027-01-01", 7)], [(day, hours) for day, hours, _, _ in parts])

    def test_dst_elapsed_time_does_not_change_configured_scheduled_hours(self):
        spring_shift = occurrence("spring", "2027-03-27", "spring-place", start="23:00:00", end="07:00:00", duration=8, period="night", night=True, overnight=True)
        spring_shift.update({
            "scheduled_end_local": "2027-03-28T07:00:00",
            "starts_at": "2027-03-27T23:00:00+02:00",
            "ends_at": "2027-03-28T07:00:00+03:00",
        })
        elapsed = (_timestamp(spring_shift["ends_at"]) - _timestamp(spring_shift["starts_at"])).total_seconds() / 3600
        parts = _configured_hour_parts(spring_shift)
        self.assertEqual(7, elapsed)
        self.assertEqual(8, sum(hours for _, hours, _, _ in parts))
        self.assertEqual([("2027-03-27", 1), ("2027-03-28", 7)], [(day, hours) for day, hours, _, _ in parts])

    def test_twelve_hour_shift_is_allowed_at_exactly_twenty_four_hours_after_its_end(self):
        first = occurrence("night", "2027-01-01", "p1", start="19:00:00", end="07:00:00", duration=12, period="night", night=True, overnight=True)
        first["day_class"] = "weekend_holiday"
        second = occurrence("morning", "2027-01-03", "p2", start="07:00:00", end="19:00:00", duration=12)
        second["day_class"] = "weekend_holiday"
        result = solve(request([first, second]))
        self.assertEqual(2, len(result["assignments"]))
        self.assertEqual([], result["unfilled_places"])

    def test_realistic_twenty_employee_month_benchmark_reports_p95(self):
        role_counts = {
            "asistent-medical": 11,
            "ingrijitor": 5,
            "brancardier": 2,
            "asistenta-sefa": 1,
            "registrator": 1,
        }
        employees = []
        employee_id = 1
        for role, count in role_counts.items():
            for _ in range(count):
                employees.append({"employee_id": employee_id, "professional_role_code": role, "qualification_codes": [], "planning_marks": []})
                employee_id += 1

        patterns = {
            "weekday_morning": ("07:00:00", "15:00:00", 8, "morning", False,
                                {"asistent-medical": 3, "asistenta-sefa": 1, "ingrijitor": 1, "brancardier": 1, "registrator": 1}),
            "weekday_afternoon": ("15:00:00", "23:00:00", 8, "afternoon", False,
                                  {"asistent-medical": 1, "ingrijitor": 1}),
            "weekday_night": ("23:00:00", "07:00:00", 8, "night", True,
                              {"asistent-medical": 1, "ingrijitor": 1}),
            "weekend_morning": ("07:00:00", "19:00:00", 12, "morning", False,
                                {"asistent-medical": 1, "ingrijitor": 1}),
            "weekend_night": ("19:00:00", "07:00:00", 12, "night", True,
                              {"asistent-medical": 1, "ingrijitor": 1}),
        }
        shifts = []
        total_places = 0
        for day in range(1, 32):
            roster_date = f"2027-01-{day:02d}"
            weekend = date.fromisoformat(roster_date).weekday() >= 5 or day == 1
            day_class = "weekend_holiday" if weekend else "weekday"
            pattern_codes = ("weekend_morning", "weekend_night") if weekend else ("weekday_morning", "weekday_afternoon", "weekday_night")
            for pattern_code in pattern_codes:
                start, end, duration, period, night, counts = patterns[pattern_code]
                overnight = end == "07:00:00"
                next_date = (date.fromisoformat(roster_date) + timedelta(days=1)).isoformat() if overnight else roster_date
                requirements = []
                places = []
                for role, count in counts.items():
                    requirement_id = f"r-{day}-{pattern_code}-{role}"
                    eligible_roles = ["infirmier", "ingrijitor"] if role == "ingrijitor" else [role]
                    requirements.append({"requirement_id": requirement_id, "required_count": count,
                                         "eligible_role_codes": eligible_roles, "required_qualification_codes": []})
                    for index in range(1, count + 1):
                        places.append({"place_id": f"p-{day}-{pattern_code}-{role}-{index}",
                                       "requirement_id": requirement_id, "eligible_role_codes": eligible_roles,
                                       "required_qualification_codes": [], "assigned_employee_id": None})
                        total_places += 1
                shifts.append({
                    "occurrence_id": f"o-{day}-{pattern_code}",
                    "roster_date": roster_date,
                    "starts_at": f"{roster_date}T{start}+02:00",
                    "ends_at": f"{next_date}T{end}+02:00",
                    "scheduled_start_local": f"{roster_date}T{start}",
                    "scheduled_end_local": f"{next_date}T{end}",
                    "configured_duration_hours": duration,
                    "day_class": day_class,
                    "shift_period": period,
                    "is_night": night,
                    "staffing_requirements": requirements,
                    "staffing_places": places,
                })
        payload = request(shifts, employees)
        payload["configuration"]["max_time_seconds"] = 10
        elapsed = []
        solver_elapsed = []
        best_counts = None
        last_result = None
        for _ in range(5):
            start = perf_counter()
            result = solve(payload)
            elapsed.append((perf_counter() - start) * 1000)
            solver_elapsed.append(result["elapsed_ms"])
            self.assertEqual(total_places, len(result["assignments"]) + len(result["unfilled_places"]))
            best_counts = (len(result["assignments"]), len(result["unfilled_places"]))
            last_result = result
        p95 = sorted(elapsed)[ceil(0.95 * len(elapsed)) - 1]
        solver_p95 = sorted(solver_elapsed)[ceil(0.95 * len(solver_elapsed)) - 1]
        print(f"20-employee January 2027 p95: {p95:.1f} ms end-to-end / {solver_p95} ms CP-SAT (target: 10000 ms; {len(shifts)} occurrences, {total_places} places, {best_counts[0]} filled, {best_counts[1]} vacant; final status {last_result['status']}, optimality proven {last_result['optimality_proven']})")

    def test_twelve_hour_shift_requires_twenty_four_hours_after_its_end_across_months(self):
        candidate = occurrence("jan", "2027-01-01", "p1", start="19:00:00", end="07:00:00", duration=12, period="night", night=True, overnight=True)
        data = request([candidate])
        data["boundary_context"]["before"]["assignments"] = [{
            "employee_id": 7, "occurrence_id": "dec", "roster_date": "2026-12-31",
            "starts_at": "2026-12-31T19:00:00+02:00", "ends_at": "2027-01-01T07:00:00+02:00",
            "scheduled_start_local": "2026-12-31T19:00:00", "scheduled_end_local": "2027-01-01T07:00:00",
            "configured_duration_hours": 12, "is_night": True,
        }]
        result = solve(data)
        self.assertEqual([], result["assignments"])
        self.assertTrue(result["context_complete"])

    def test_incomplete_boundary_context_is_reported(self):
        payload = request([occurrence("a", "2027-01-04", "p1")])
        payload["boundary_context"]["before"]["state"] = "unavailable"
        result = solve(payload)
        self.assertFalse(result["context_complete"])

    def test_after_boundary_assignment_participates_in_rest(self):
        payload = request([occurrence("jan", "2027-01-04", "p1")])
        payload["boundary_context"]["after"]["assignments"] = [{
            "employee_id": 7, "occurrence_id": "feb", "roster_date": "2027-01-05",
            "starts_at": "2027-01-05T06:59:00+02:00", "ends_at": "2027-01-05T14:59:00+02:00",
            "scheduled_start_local": "2027-01-05T06:59:00", "scheduled_end_local": "2027-01-05T14:59:00",
            "configured_duration_hours": 8, "is_night": False,
        }]
        result = solve(payload)
        self.assertEqual([], result["assignments"])
        self.assertTrue(result["context_complete"])

    def test_conflicting_preserved_assignments_fail_as_infeasible(self):
        shifts = [occurrence("a", "2027-01-04", "p1"), occurrence("b", "2027-01-04", "p2")]
        payload = request(shifts)
        payload["preserved_assignments"] = [
            {"place_id": "p1", "employee_id": 7},
            {"place_id": "p2", "employee_id": 7},
        ]
        with self.assertRaisesRegex(RuntimeError, "no feasible"):
            solve(payload)

    def test_empty_legacy_weekly_exception_list_is_treated_as_no_exceptions(self):
        payload = request([occurrence("a", "2027-01-04", "p1")])
        payload["preserved_assignments"] = [{
            "place_id": "p1", "employee_id": 7, "weekly_exception_hours": [],
        }]

        result = solve(payload)

        self.assertEqual([{"place_id": "p1", "employee_id": 7}], result["assignments"])

    def test_six_consecutive_workdays_leave_one_place_unfilled(self):
        shifts = [occurrence(str(day), f"2027-01-0{day}", f"p{day}") for day in range(4, 10)]
        result = solve(request(shifts))
        self.assertEqual(5, len(result["assignments"]))
        self.assertEqual(1, len(result["unfilled_places"]))

    def test_five_consecutive_workdays_require_48_hours_before_returning(self):
        shifts = [occurrence(str(day), f"2027-01-0{day}", f"p{day}") for day in range(4, 9)]
        return_shift = occurrence("return", "2027-01-10", "p-return", start="14:59:00", end="22:59:00")
        shifts.append(return_shift)
        payload = request(shifts)
        payload["preserved_assignments"] = [{"place_id": f"p{day}", "employee_id": 7} for day in range(4, 9)]
        result = solve(payload)
        self.assertEqual(5, len(result["assignments"]))
        self.assertEqual(["p-return"], [item["place_id"] for item in result["unfilled_places"]])

    def test_historical_only_violations_do_not_make_month_transitions_infeasible(self):
        transitions = ["2026-01", "2027-02", "2028-03", "2027-04", "2027-11"]
        for target_month in transitions:
            with self.subTest(target_month=target_month):
                target_date = date.fromisoformat(f"{target_month}-01")
                target = occurrence("target", target_date.isoformat(), "target-place")
                employees = [
                    {"employee_id": employee_id, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": []}
                    for employee_id in (7, 8)
                ]
                payload = request([target], employees, target_month)
                history = []
                first_history_day = target_date - timedelta(days=7)
                timezone = ZoneInfo("Europe/Bucharest")
                for offset in range(7):
                    local_start = datetime.combine(first_history_day + timedelta(days=offset), time(7), timezone)
                    local_end = local_start + timedelta(hours=8)
                    history.append({
                        "employee_id": 7, "occurrence_id": f"history-{offset}", "roster_date": local_start.date().isoformat(),
                        "starts_at": local_start.isoformat(), "ends_at": local_end.isoformat(),
                        "scheduled_start_local": local_start.replace(tzinfo=None).isoformat(), "scheduled_end_local": local_end.replace(tzinfo=None).isoformat(),
                        "configured_duration_hours": 8, "is_night": False,
                    })
                payload["boundary_context"]["before"]["assignments"] = history

                result = solve(payload)

                self.assertEqual([{"place_id": "target-place", "employee_id": 8}], result["assignments"])
                self.assertEqual([], result["unfilled_places"])

    def test_preserved_sixth_day_exception_is_kept_without_extending_the_streak(self):
        shifts = [occurrence(str(day), f"2027-01-{day:02d}", f"p{day}") for day in (*range(4, 10), 11)]
        payload = request(shifts)
        payload["preserved_assignments"] = [
            {"place_id": f"p{day}", "employee_id": 7,
             "roster_date": f"2027-01-{day:02d}",
             "manual_exception_codes": ["rest.consecutive_workdays", "rest.after_five_days"] if day == 9 else []}
            for day in range(4, 10)
        ]

        result = solve(payload)

        self.assertEqual({f"p{day}" for day in range(4, 10)} | {"p11"}, {item["place_id"] for item in result["assignments"]})
        self.assertEqual([], result["unfilled_places"])


if __name__ == "__main__":
    unittest.main()
