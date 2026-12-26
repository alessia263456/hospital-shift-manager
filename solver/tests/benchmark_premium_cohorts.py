"""Compare premium-aware roster cohorts without changing production solver policy."""

from __future__ import annotations

import json
from pathlib import Path
import sys
from time import perf_counter

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app.solver import OBJECTIVE_ORDER, _premium_contribution, _premium_target, _solve_with_objective_order
from benchmark_shared_care_roles import build_request


def build_scenario(nurse_count: int, shared_care_count: int) -> tuple[dict, list[dict]]:
    payload = build_request()
    if shared_care_count == 5:
        payload["employees"] = [
            employee for employee in payload["employees"]
            if employee["professional_role_code"] != "infirmier"
        ]

    nurses = [employee for employee in payload["employees"]
              if employee["professional_role_code"] == "asistent-medical"]
    shared_care = [employee for employee in payload["employees"]
                   if employee["professional_role_code"] in ("infirmier", "ingrijitor")]
    head_nurse = next(employee for employee in payload["employees"]
                      if employee["professional_role_code"] == "asistenta-sefa")
    if len(shared_care) != shared_care_count or nurse_count > len(nurses):
        raise ValueError("benchmark cohort does not match the available employees")

    eligible = nurses[:nurse_count] + shared_care
    eligible_ids = {str(employee["employee_id"]) for employee in eligible}
    for employee in payload["employees"]:
        employee["shift_premium_eligible"] = str(employee["employee_id"]) in eligible_ids
        employee["planning_marks"] = []
    if eligible:
        eligible[0]["planning_marks"] = [
            {"date": f"2027-01-{day:02d}", "mark": "C"} for day in range(1, 6)
        ]

    head_nurse_id = head_nurse["employee_id"]
    for occurrence in payload["occurrences"]:
        if occurrence["shift_period"] != "morning" or occurrence["day_class"] != "weekday":
            continue
        for place in occurrence["staffing_places"]:
            if place["requirement_id"].endswith("-asistenta-sefa"):
                place["designated_role_code"] = "asistenta-sefa"
                place["designated_employee_id"] = head_nurse_id
    return payload, eligible


def summarize(payload: dict, eligible: list[dict], result: dict, phases: list[dict], mode: str,
              end_to_end_ms: float) -> dict:
    occurrence_by_place = {
        str(place["place_id"]): occurrence
        for occurrence in payload["occurrences"]
        for place in occurrence["staffing_places"]
    }
    counts = {
        str(employee["employee_id"]): {"morning": 0.0, "afternoon": 0.0, "night": 0.0}
        for employee in eligible
    }
    for assignment in result["assignments"]:
        employee_id = str(assignment["employee_id"])
        if employee_id not in counts:
            continue
        occurrence = occurrence_by_place[str(assignment["place_id"])]
        for period, units in zip(("morning", "afternoon", "night"), _premium_contribution(occurrence)):
            counts[employee_id][period] += units / 2

    attainment = []
    for employee in eligible:
        employee_id = str(employee["employee_id"])
        target = _premium_target(employee, payload["target_month"])
        period_counts = counts[employee_id]
        attained = all(period_counts[period] >= target for period in ("morning", "afternoon", "night"))
        attainment.append({
            "id": employee["employee_id"],
            "role": employee["professional_role_code"],
            "target": target,
            "m": period_counts["morning"],
            "a": period_counts["afternoon"],
            "n": period_counts["night"],
            "attained": attained,
        })

    actual_attainment = sum(row["attained"] for row in attainment)
    if actual_attainment != result["objective_values"]["completed_eligible_premium_patterns"]:
        raise AssertionError("benchmark premium tally disagrees with the solver objective")
    coverage_phase = next(phase for phase in phases if phase["objective"] == "coverage")
    return {
        "mode": mode,
        "employees": len(payload["employees"]),
        "nurse_eligibles": sum(row["role"] == "asistent-medical" for row in attainment),
        "shared_care_eligibles": sum(row["role"] in ("infirmier", "ingrijitor") for row in attainment),
        "eligible_premium_attainment": attainment,
        "coverage": f"{result['objective_values']['filled_places']}/{len(occurrence_by_place)}",
        "exact_vacancies": [row["place_id"] for row in result["unfilled_places"]],
        "head_nurse_morning_places": result["objective_values"]["head_nurse_morning_places"],
        "premium_patterns": result["objective_values"]["completed_eligible_premium_patterns"],
        "status": result["status"],
        "optimality_proven": result["optimality_proven"],
        "coverage_status": coverage_phase["status"],
        "coverage_best_bound": coverage_phase["best_bound"],
        "elapsed_ms": result["elapsed_ms"],
        "end_to_end_ms": round(end_to_end_ms, 1),
        "phase_proofs": [
            {"objective": phase["objective"], "status": phase["status"], "proof": phase["proof"]}
            for phase in phases
        ],
    }


def main() -> None:
    reports = []
    for shared_care_count in (5, 7):
        for nurse_count in (3, 6, 9):
            payload, eligible = build_scenario(nurse_count, shared_care_count)
            started = perf_counter()
            first, first_phases = _solve_with_objective_order(payload, OBJECTIVE_ORDER)
            first_ms = (perf_counter() - started) * 1000
            reports.append(summarize(payload, eligible, first, first_phases, "unseeded", first_ms))

            started = perf_counter()
            seeded, seeded_phases = _solve_with_objective_order(
                payload, OBJECTIVE_ORDER, initial_assignments=first["assignments"]
            )
            seeded_ms = (perf_counter() - started) * 1000
            reports.append(summarize(payload, eligible, seeded, seeded_phases, "prior-result-hint", seeded_ms))

    print(json.dumps(reports, ensure_ascii=False, separators=(",", ":")))


if __name__ == "__main__":
    main()
