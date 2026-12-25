"""One-off January 2027 diagnostic with both shared-care employee roles."""

from datetime import date, timedelta
from pathlib import Path
import sys
from time import perf_counter

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app import solver as solver_module
from app.solver import solve


ROLE_COUNTS = {
    "asistent-medical": 11,
    "ingrijitor": 5,
    "brancardier": 2,
    "asistenta-sefa": 1,
    "registrator": 1,
    "infirmier": 2,
}
PATTERNS = {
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


def build_request():
    employees = []
    employee_id = 1
    for role, count in ROLE_COUNTS.items():
        for _ in range(count):
            employees.append({
                "employee_id": employee_id,
                "professional_role_code": role,
                "qualification_codes": [],
                "planning_marks": [],
            })
            employee_id += 1

    occurrences = []
    for day in range(1, 32):
        roster_date = f"2027-01-{day:02d}"
        weekend = date.fromisoformat(roster_date).weekday() >= 5 or day == 1
        pattern_codes = ("weekend_morning", "weekend_night") if weekend else (
            "weekday_morning", "weekday_afternoon", "weekday_night",
        )
        for pattern_code in pattern_codes:
            start, end, duration, period, night, counts = PATTERNS[pattern_code]
            overnight = end == "07:00:00"
            end_date = (date.fromisoformat(roster_date) + timedelta(days=1)).isoformat() if overnight else roster_date
            requirements = []
            places = []
            for role, count in counts.items():
                requirement_id = f"r-{day}-{pattern_code}-{role}"
                eligible_roles = ["infirmier", "ingrijitor"] if role == "ingrijitor" else [role]
                requirements.append({
                    "requirement_id": requirement_id,
                    "required_count": count,
                    "eligible_role_codes": eligible_roles,
                    "required_qualification_codes": [],
                })
                for index in range(1, count + 1):
                    places.append({
                        "place_id": f"p-{day}-{pattern_code}-{role}-{index}",
                        "requirement_id": requirement_id,
                        "eligible_role_codes": eligible_roles,
                        "required_qualification_codes": [],
                        "assigned_employee_id": None,
                    })
            occurrences.append({
                "occurrence_id": f"o-{day}-{pattern_code}",
                "roster_date": roster_date,
                "starts_at": f"{roster_date}T{start}+02:00",
                "ends_at": f"{end_date}T{end}+02:00",
                "scheduled_start_local": f"{roster_date}T{start}",
                "scheduled_end_local": f"{end_date}T{end}",
                "configured_duration_hours": duration,
                "day_class": "weekend_holiday" if weekend else "weekday",
                "shift_period": period,
                "is_night": night,
                "staffing_requirements": requirements,
                "staffing_places": places,
            })

    payload = {
        "schema_version": 5,
        "target_month": "2027-01",
        "timezone": "Europe/Bucharest",
        "employees": employees,
        "occurrences": occurrences,
        "calendar": [{
            "local_date": f"2027-01-{day:02d}",
            "is_weekend": date(2027, 1, day).weekday() >= 5 or day == 1,
            "is_legal_holiday": day == 1,
            "is_closure": False,
        } for day in range(1, 32)],
        "boundary_context": {
            "before": {"state": "complete", "assignments": []},
            "after": {"state": "complete", "assignments": []},
        },
        "configuration": {"max_time_seconds": 10, "random_seed": 0},
        "rules": solver_module.APPROVED_RULES,
        "preserved_assignments": [],
        "input_fingerprint": "shared-care-diagnostic",
    }
    return payload


class RecordingCpSolver(solver_module.cp_model.CpSolver):
    latest = None

    def __init__(self):
        super().__init__()
        RecordingCpSolver.latest = self


def main():
    solver_module.cp_model.CpSolver = RecordingCpSolver
    payload = build_request()
    start = perf_counter()
    result = solve(payload)
    end_to_end_ms = (perf_counter() - start) * 1000
    place_by_id = {
        str(place["place_id"]): (occurrence, place)
        for occurrence in payload["occurrences"]
        for place in occurrence["staffing_places"]
    }
    shared_night_place_ids = {
        place_id for place_id, (occurrence, place) in place_by_id.items()
        if occurrence["is_night"] and "ingrijitor" in place["eligible_role_codes"]
    }
    filled_shared_nights = sum(
        str(assignment["place_id"]) in shared_night_place_ids
        for assignment in result["assignments"]
    )
    print({
        "employees": len(payload["employees"]),
        "infirmier_employees": sum(employee["professional_role_code"] == "infirmier" for employee in payload["employees"]),
        "ingrijitor_employees": sum(employee["professional_role_code"] == "ingrijitor" for employee in payload["employees"]),
        "occurrences": len(payload["occurrences"]),
        "places": len(place_by_id),
        "shared_care_night_places": len(shared_night_place_ids),
        "filled_shared_care_nights": filled_shared_nights,
        "assignments": len(result["assignments"]),
        "vacancies": len(result["unfilled_places"]),
        "status": result["status"],
        "optimality_proven": result["optimality_proven"],
        "objective_value": RecordingCpSolver.latest.objective_value,
        "best_objective_bound": RecordingCpSolver.latest.best_objective_bound,
        "cp_sat_elapsed_ms": result["elapsed_ms"],
        "end_to_end_elapsed_ms": round(end_to_end_ms, 1),
    })


if __name__ == "__main__":
    main()
