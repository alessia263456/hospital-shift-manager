import unittest
from datetime import date, timedelta
from time import perf_counter
from math import ceil

from app.solver import _configured_hour_parts, solve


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


def request(occurrences, employees=None):
    return {
        "schema_version": 1,
        "target_month": "2027-01",
        "timezone": "Europe/Bucharest",
        "employees": employees or [{"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": []}],
        "occurrences": occurrences,
        "calendar": [{"local_date": f"2027-01-{day:02d}", "is_weekend": day in (2, 3, 9, 10, 16, 17, 23, 24, 30, 31), "is_legal_holiday": day == 1, "is_closure": False} for day in range(1, 32)],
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
            solve({"schema_version": 2})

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
        self.assertEqual("fixture-sha256", first["input_fingerprint"])

    def test_qualification_and_designated_substitution_are_hard_eligibility_rules(self):
        designated = {"employee_id": 8, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": [{"date": "2027-01-04", "mark": "L"}]}
        substitute = {"employee_id": 7, "professional_role_code": "asistent-medical", "qualification_codes": ["head_nurse_substitute"], "planning_marks": []}
        shift = occurrence("a", "2027-01-04", "p1")
        shift["staffing_requirements"][0].update({"designated_employee_id": 8, "substitute_qualification_code": "head_nurse_substitute", "required_qualification_codes": ["head_nurse_substitute"]})
        shift["staffing_places"][0].update({"designated_employee_id": 8, "substitute_qualification_code": "head_nurse_substitute", "required_qualification_codes": ["head_nurse_substitute"]})
        result = solve(request([shift], [designated, substitute]))
        self.assertEqual([{"place_id": "p1", "employee_id": 7}], result["assignments"])

    def test_eight_hour_shifts_need_twenty_four_hours_between_starts(self):
        first = occurrence("a", "2027-01-04", "p1", start="07:00:00", end="15:00:00")
        second = occurrence("b", "2027-01-05", "p2", start="06:59:00", end="14:59:00")
        result = solve(request([first, second]))
        self.assertEqual(1, len(result["assignments"]))
        self.assertEqual(1, len(result["unfilled_places"]))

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

    def test_configured_hours_split_at_local_month_boundary(self):
        overnight = occurrence("a", "2026-12-31", "p1", start="19:00:00", end="07:00:00", duration=12, period="night", night=True, overnight=True)
        overnight["scheduled_end_local"] = "2027-01-01T07:00:00"
        parts = _configured_hour_parts(overnight)
        self.assertEqual([("2026-12-31", 5), ("2027-01-01", 7)], [(day, hours) for day, hours, _, _ in parts])

    def test_realistic_twenty_employee_month_benchmark_reports_p95(self):
        employees = [{"employee_id": employee_id, "professional_role_code": "asistent-medical", "qualification_codes": [], "planning_marks": []} for employee_id in range(1, 21)]
        shifts = []
        for day in range(1, 32):
            roster_date = f"2027-01-{day:02d}"
            weekend = date.fromisoformat(roster_date).weekday() >= 5 or day == 1
            shifts.append(occurrence(str(day), roster_date, f"p{day}", end="19:00:00" if weekend else "15:00:00", duration=12 if weekend else 8))
            shifts[-1]["day_class"] = "weekend_holiday" if weekend else "weekday"
        payload = request(shifts, employees)
        payload["configuration"]["max_time_seconds"] = 2
        elapsed = []
        for _ in range(5):
            start = perf_counter()
            result = solve(payload)
            elapsed.append((perf_counter() - start) * 1000)
            self.assertEqual(31, len(result["assignments"]))
        p95 = sorted(elapsed)[ceil(0.95 * len(elapsed)) - 1]
        print(f"20-employee January 2027 solver p95: {p95:.1f} ms (target: 10000 ms)")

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

    def test_six_consecutive_workdays_leave_one_place_unfilled(self):
        shifts = [occurrence(str(day), f"2027-01-0{day}", f"p{day}") for day in range(4, 10)]
        result = solve(request(shifts))
        self.assertEqual(5, len(result["assignments"]))
        self.assertEqual(1, len(result["unfilled_places"]))


if __name__ == "__main__":
    unittest.main()
