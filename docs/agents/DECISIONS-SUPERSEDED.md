# Decisions superseded — proiect2

<!-- graffino-agentic:begin v1 -->
> Decisions that no longer apply. **Never obeyed**; read only to explain old code or a
> past choice. Each points to the entry that replaced it. `ledger-lint.py --fix`
> keeps this file in sync: superseded entries move here from `DECISIONS.md`, and
> their index lines move here from its index.
<!-- graffino-agentic:end -->

## Index
- D-011 · Human approval for swaps and emergency cover · _superseded-by D-025_
- D-020 · Rest and consecutive-work limits · _superseded-by D-044_

---

## D-011 · Human approval for swaps and emergency cover
- **Status:** superseded-by D-025
- **Date:** 2026-12-07
- **Rule:** A shift swap must be requested at least 24 hours before the shift and approved by the assistant head. Never approve a swap automatically. Every participant must consent to a multi-person chain. Keep each emergency replacement offer open for 10 minutes. If no candidate accepts, the assistant head covers the shift.
- **Why:** The department requires manager oversight for swaps and a defined fallback for urgent vacancies.
- **Evidence:** Hospital manager interview, `INTERVIEW.md:120-138,160-174,192-198`; approved by the project owner on 2026-12-07.
- **Source:** user-confirmed hospital requirements · confidence high

## D-020 · Rest and consecutive-work limits
- **Status:** superseded-by D-044
- **Date:** 2026-12-07
- **Rule:** After an 8-hour shift, at least 24 hours must pass between consecutive shift start times. After any 12-hour shift, including a night shift, require at least 24 hours of rest from the shift's end. An employee may work at most one shift per roster day and at most five consecutive working days; after the fifth day, require at least 48 hours of rest from the end of the last shift. Apply the consecutive-days rule across calendar-week and calendar-month boundaries. Do not impose a 40-hour weekly cap or a five-shift calendar-week limit without confirmation; the explicit weekly-hour maximum remains unresolved. Apply these constraints to assisted generation, manual editing, swaps, transfers, emergency replacements and every link in a proposed chain.
- **Why:** The department's confirmed rest and consecutive-day constraints must be applied consistently to every way a roster assignment can be created or changed.
- **Evidence:** Head Doctor interview, `INTERVIEW.md:75-90`; project-owner clarifications on 2026-12-07. The project owner reports that the supplied roster includes weeks exceeding 40 worked hours (`ROSTER.md:18-62`).
- **Source:** user-confirmed requirements · confidence high
