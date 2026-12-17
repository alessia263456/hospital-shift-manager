# AGENTS.md — proiect2

<!-- graffino-agentic:begin v1 -->
## How we work here

**Before any work:** `git fetch --all --prune`, then `git pull --ff-only`. Stop on a
non-fast-forward or on uncommitted changes you did not make.

**Always load** (indexes; open the entry, or its topic file, before you rely on it):
`docs/agents/DECISIONS.md`, `docs/agents/PATTERNS.md`,
`docs/agents/CONTRACTS.md`, `docs/agents/OPEN-QUESTIONS.md`, `CONTEXT.md`.

## Environment convention

**Git worktrees:** create worktrees under `/home/elena/Work/worktrees` (Windows
path: `\\wsl.localhost\Ubuntu\home\elena\Work\worktrees`). Do not create
project worktrees under `/tmp`.

If GitHub CLI calls fail in the Codex sandbox, retry with elevated network
permissions (request approval when prompted) and reuse the existing login. Request
reauthentication only if auth also fails outside the sandbox. Never expose or log
tokens. Treat network failures separately from missing token scopes (for example,
`read:packages`). Verified here: elevated read-only GitHub requests reused the
existing login; package listing still returned a distinct missing-scope 403.

**Load on demand:**

| When | Load |
|---|---|
| You rely on an entry | the entry, or its topic file under `docs/agents/<kind>/` |
| UI work | `docs/design/DESIGN.md`, `docs/design/registry.yaml` |
| Scheduling, access, attendance or payroll work | `docs/agents/BUSINESS-RULES.md` |
| Structural work | `docs/agents/ARCHITECTURE.md` |
| Old code or a past decision needs explaining | `docs/agents/DECISIONS-SUPERSEDED.md`, `PATTERNS-SUPERSEDED.md` (never obeyed) |

**Flow:** a change to more than a few lines, or one with a design choice, starts with
`/plan`. The approved plan runs with `/build`. Small fixes go straight to build, with
tests first where tests exist.

### The gate
Ask yourself: **does this change something already approved?**
- **Do, then report:** add a `candidate` pattern; add or answer an open question
  (only with an answer the user gave); write a `Proposed answer` the evidence
  supports (the question stays `investigating` until the user confirms it); fix a
  typo, link or moved path; code that follows the approved entries.
- **Propose and wait:** change, supersede or delete an `approved` pattern or
  decision; promote `candidate → approved`; add a decision; code that contradicts an
  entry. Use this shape, then stop:

```text
PROPOSAL: <add-decision | change | supersede | promote | delete>
- Existing: <ID and what it says, or "none">
- Proposed: <the new rule>
- Why now: <what changed>
- Impact: <files that follow the old rule>
- If approved: <old ID> → superseded-by <new ID> (kept, not deleted)
```
Before you propose, check `docs/agents/REJECTED.md`: never re-propose a rejected item
without new evidence. A rejected proposal is added there with the reason.

### Hard rules
- Build only from `approved` entries. Unanswered means out of scope: record a Q-,
  never invent a value, a requirement or a behaviour.
- Add nothing nobody asked for. Note it as a suggestion instead.
- Build the smallest change that meets the approved criteria, reusing existing code.
  A new abstraction, dependency, configuration option, extension point or broad
  refactor needs a concrete reason today. Never at the cost of tests or error handling.
- Tests first where the repo has tests. Never change what an existing test asserts
  to make code pass; an assertion you think is wrong goes to the user.
- Never write a secret, token, password or personal data into a file, commit or log.
- Never print unfiltered production `docker compose config` output or inspect
  production container environment values; use quiet validation and report only
  non-secret status.
- Never push, tag, release, or deploy without the user's go for that action.
- Do not add a `Co-authored-by` commit trailer unless the user explicitly requests one.
- When you cite past work, label the intent: **replicate** (only for an `approved`
  pattern) or **for awareness only**. History is not a template.
- The code wins over any document. When they disagree, say so and fix the document.
- Report honestly: a failed check is reported with its output; a skipped step is
  named with its reason.

### Ledger rules
- IDs are one sequence per kind in this repo: `D-`, `PATTERN-`, `C-`, `Q-`. Never renumber.
- A provided contract (C-) lives here only; consumers link to it. Changing one is a
  PROPOSAL, and the plan names the consumer files too.
- Superseded entries stay (`status: superseded-by <ID>`) so old code stays explainable.
  Their index lines live in `DECISIONS-SUPERSEDED.md` / `PATTERNS-SUPERSEDED.md`, not
  in the always-loaded indexes; the lint (`--fix`) moves them.
- After any ledger change: `python3 docs/agents/tools/ledger-lint.py --fix` (next free
  ID: `--next D`). It must pass.
- **Confirmed:** when the user confirms an entry in a plan, set `- **Confirmed:** <date>`
  on it. Any edit to an entry removes its Confirmed line.
- A new reusable practice becomes a `candidate` pattern in the same session.
- A settled constraint becomes a decision PROPOSAL in the same session.
<!-- graffino-agentic:end -->

## 1. What this repo is
Hospital Shift Manager (P47) is a web application for hospital department staff, the Head Nurse and the Head Doctor.
It manages employees, qualifications, availability and leave. The Head Nurse uses assisted shift generation and automatic constraint validation.
Staff can request shift swaps and transfers for approval by the Head Nurse.
The scope includes real-time notifications, emergency replacement chains, attendance tracking and payroll export.

## 2. Stack and commands
Selected stack for implementation:
- Standalone React frontend with TypeScript, Vite and Tailwind CSS.
- Laravel REST API with Sanctum session cookies and PostgreSQL.
- PostgreSQL-backed Laravel queue and Laravel Reverb for in-app notifications.
- Docker Compose for local development.
- PHPUnit for backend tests. Playwright with Chromium only for end-to-end tests, locally and on GitHub-hosted Ubuntu runners.

```bash
python3 docs/agents/tools/ledger-lint.py
```

Automated backend tests run only through the isolated `backend-test` Compose service,
which shares an internal network solely with `postgres-test`. The canonical commands are:

```bash
docker compose -p p47-local run --build --rm backend-test composer run test
docker compose -p p47-local run --rm -e MIGRATION_CYCLE_DISPOSABLE=1 backend-test sh tests/migration-cycle.sh
E2E_HEAD_NURSE_PASSWORD="$(openssl rand -base64 32)" docker compose -p p47-local run --build --rm frontend-e2e
```

Never run PHPUnit or migration-cycle commands in the development `backend` service.
The `frontend-e2e` browser and `backend-e2e` API service share only the internal test
network with `postgres-test`; the e2e API clears configuration, runs the database
identity preflight, and then rebuilds only the disposable test schema.
The Laravel test base and migration-cycle preflight verify the effective database
connection and PostgreSQL identity before database-reset operations.
Database-dependent suites using this shared isolated test database must run
sequentially unless separate databases are configured for parallel execution.

## 3. Layout
The planned monorepo contains the React application in `frontend/`, the Laravel API in `backend/`, and shared Docker Compose configuration at the root.
- `.claude/` holds local skills and agents.
- `docs/agents/` holds the project ledger.

## 4. Rules for this repo
Use Romanian for all staff-facing interface text, including Head Nurse and Head Doctor screens, notifications and validation messages.
Use exactly four fixed application role identifiers: `employee`, `head_nurse`, `head_doctor` and `admin`. Their mapping to P47's Employee, Shift Lead, Manager and Admin functions is documented in `CONTEXT.md` and D-024. Do not create additional roles or configurable permissions.
Use /plan and /build for implementation work.

## 5. Release
GitHub Actions must automatically deploy each commit on `main` to Lightsail after CI passes for that commit.
Build production images in GitHub Actions, publish them to GitHub Container Registry (GHCR) with the commit SHA as the tag, and have Lightsail pull that version.

## 6. Setup checks
The [requirements matrix](docs/REQUIREMENTS.md) traces the course Definition of Done and the December 6 live and CI gates.
- The ledger lint passes.
- Compare light and dark screenshots of changed screens with the approved design.
- New practices recorded as candidate patterns; open points recorded as Q- entries.
