# Prezență/Pontaj plan sequence

This delivery is split into two sequential implementation plans in the same worktree:

1. [Plan A — Prezență and Admin daily code](presence-plan-a.md) — approved 2026-12-26. A1 C-028 agreement is complete. Admin card and provider-independent work may start after a separate `/build` instruction; absence-consuming integration and real-API verification require provider implementation.
2. [Plan B — Pontaj](pontaj-plan-b.md) — approved 2026-12-26 as Plan A's successor. Starts only after Plan A verification and provider implementation integration. Report locks cover attendance, provider-owned classified-absence writes, and relevant roster/replacement mutations.

C-028 is accepted by both workstreams and recorded as approved in `docs/agents/CONTRACTS.md`. No production implementation has started. The planning branch is `plan/presence-pontaj`, based on local `main` at `ecae95927c58fea0c8e9bca7cdc94ddf1ec3c413`. Use Compose project `p47-presence-pontaj` for isolated tests in this worktree; database-dependent runs remain sequential. A plan approval does not start implementation; wait for a separate `/build` instruction. Do not merge or push without separate instruction.
