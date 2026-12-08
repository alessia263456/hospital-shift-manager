# Hospital Shift Manager (P47)

Hospital Shift Manager is a web application foundation for staff, the Head Nurse and the Head Doctor in one hospital department. It supports shift planning, eligibility checks, shift changes, attendance and payroll reporting. The four planned interviews are complete; remaining hospital confirmations and live validation actions are tracked in the project ledgers. Project-owner prototype decisions are identified separately from hospital-confirmed procedures.

## Project status

The repository contains the React frontend and Laravel API foundation, local Docker Compose setup, GitHub Actions CI, and the M1 production deployment pipeline. Hospital workflows are documented, but most application features remain unimplemented; the interview questionnaire is paused after answer 111.

| Area | Status |
|---|---|
| Project scope and selected technical direction | Documented; see [the project brief](docs/brief.md) and [decision ledger](docs/agents/DECISIONS.md) |
| Hospital interviews and validation of department rules | Four interviews complete; Head Doctor validation of implemented rules remains pending (Q-017) |
| Application foundation | Backend, frontend tooling, local Compose services and CI initialized; hospital features remain pending |
| Local installation instructions | See [Installation and development](#installation-and-development); Compose startup verified during Milestone 0 |
| Production deployment pipeline | M1 deployed from `main`; CI, GHCR publication and production deployment run automatically after passing checks on `main`. The owner retains release control by reviewing and merging PRs. |
| Production live URL | [https://grafic-smart.me](https://grafic-smart.me) — M1 homepage and database-aware health are live; login and authenticated workflows remain unimplemented. |
| Anonymized December 2026 roster | Transcribed in [ROSTER.md](ROSTER.md); project owner confirmed permission and sufficient anonymization for live use. Loading the roster and validating it remain pending. |

The [requirements matrix](docs/REQUIREMENTS.md) tracks course, functional, technical and live-delivery criteria. `TODO` and `PARTIAL` there are not claims of completed implementation.

## Planned capabilities

The project brief calls for:

- Employee accounts, one professional role per employee, separately maintained qualifications, contracted weekly hours, declared availability and leave.
- Department roster planning by day, with required roles and staffing places; assisted proposals, manual editing, publication and notifications.
- Shift swap and transfer requests, colleague proposals, eligibility validation, Head Nurse review, deadlines and assignment history.
- Emergency replacement chains for absences, managed and approved by the Head Nurse.
- Clock-in and clock-out, planned-versus-worked hours, overtime reporting and payroll export.
- Personal and department calendars and a view of who is currently on shift.
- Short swap chains of up to three participants, with validation of each change and detection of a later-invalidated approved exchange.

These are planned requirements, not implemented features. Some workflow details and acceptance criteria remain open in the [question ledger](docs/agents/OPEN-QUESTIONS.md).

## Confirmed rules and unresolved requirements

The rules below are project-owner-approved behavior or interview-derived requirements. A project-owner decision is not, by itself, a hospital-confirmed procedure. See the [business rules](docs/agents/BUSINESS-RULES.md) and [open questions](docs/agents/OPEN-QUESTIONS.md) for the evidence and status of each item.

- The application serves one department. The team roster covers the whole department; there are no separate teams.
- Each employee has one professional role. Qualifications are tracked separately, and application permissions are independent of professional role.
- The interface is Romanian. Notifications are in-app, and payroll receives a printed PDF.
- The Head Nurse publishes a whole calendar month at a time. If staffing places are unfilled, publication shows the affected dates, shifts, roles and missing counts and requires explicit Head Nurse confirmation.
- Swap and transfer requests are checked when submitted and checked again before Head Nurse approval. A conflict at approval blocks the change and leaves assignments intact.
- Employees clock in and out for their own assignments. The Head Nurse may correct attendance records; the exact missed-clock-out procedure remains pending hospital confirmation under Q-006. Payroll reports planned roster hours and actual attendance hours.
- Schedule validation applies a 48-hour weekly cap and a monthly cap of eight hours per workday, excluding weekends and legal holidays (20 workdays = 160 hours; D-044). The exact weekly boundary and payroll treatment of 12-hour shifts and compensatory time remain open.
- An absence is reported to the Head Nurse or Head Doctor. The Head Nurse records it against the shift assignment; starting a replacement chain is a separate action by the Head Nurse.
- Published department shifts are visible to employees. Employees see assigned colleagues; the Head Nurse can edit drafts, and the Head Nurse, Head Doctor and Admin can view the full employee directory (D-033). Other draft and vacancy visibility remains under Q-011.

Other requirements remain open for incremental resolution, including shift-chain warning recipients, code-attendance hospital confirmation, missed-clock-out handling, payroll rules and the manual benchmark, and remaining Admin permissions. Manager rule validation and live swap trials are planned but not complete. See [Q-003 through Q-017](docs/agents/OPEN-QUESTIONS.md) and [business rules](docs/agents/BUSINESS-RULES.md) for the current record. Do not infer unresolved hospital procedures from this README.

## Technical direction

The approved project decisions specify:

- **Frontend:** standalone React application using TypeScript, Vite and Tailwind CSS.
- **Backend:** Laravel REST API, with handwritten TypeScript API types and documented endpoints.
- **Authentication:** Laravel Sanctum session cookies on a same-origin HTTPS deployment.
- **Data and real-time updates:** PostgreSQL, PostgreSQL-backed Laravel queues and Laravel Reverb for in-app notifications.
- **Scheduling:** PHP rules propose assignments; a custom React roster grid presents employees in rows and days in columns.
- **Local orchestration:** Docker Compose.
- **Verification:** PHPUnit for backend tests and Playwright with Chromium for end-to-end tests, locally and on GitHub-hosted Ubuntu runners.
- **Release pipeline:** GitHub Actions builds commit-SHA images, publishes them to GHCR and deploys them to AWS Lightsail automatically after passing CI on `main`.

The local foundation runs the standalone frontend, Laravel API and PostgreSQL through Docker Compose. CI checks the API against a real PostgreSQL service. Milestone 1 adds production images, persistent PostgreSQL, Caddy routing and a GHCR-to-Lightsail deployment pipeline. The first M1 release is live; see [deployment evidence and operations](docs/DEPLOY.md). CI, GHCR publication and deployment run automatically for eligible pushes to `main`; the owner controls releases through PR review and merge. Login and authenticated workflows remain unimplemented; live login is required for the December 13 checkpoint.

```text
Browser
  └── Caddy · same-origin HTTPS
       ├── React / TypeScript / Vite frontend
       ├── Laravel REST API · Sanctum sessions
       └── Laravel Reverb · in-app real-time updates
                    │
              PostgreSQL
       (application data and queued jobs)

GitHub Actions ── CI ──> private GHCR (commit-SHA images)
                             │
                             └── deploy after green CI to AWS Lightsail
```

The deployment uses a single Lightsail instance with Docker Compose and a persistent PostgreSQL volume. Manual `pg_dump` backups are planned; off-instance backups are deferred. See [the architecture notes](docs/agents/ARCHITECTURE.md) and the approved [decisions](docs/agents/DECISIONS.md).

## Installation and development

### Requirements

- Docker Desktop with Docker Compose

### Start locally

1. Copy the environment template and set a private password for the local PostgreSQL container:

   ```bash
   cp .env.example .env
   ```

   Edit `POSTGRES_PASSWORD` in `.env` before starting the services. This file is ignored by Git.

2. Install the locked PHP dependencies, then generate an application key:

   ```bash
   docker compose run --build --rm backend composer install --no-interaction
   docker compose run --build --rm backend php artisan key:generate --show
   ```

   Copy the printed `base64:...` value into `APP_KEY` in `.env`.

3. Start the frontend, Laravel API and PostgreSQL:

   ```bash
   docker compose up --build
   ```

   Open the frontend at <http://localhost:5173>. The API listens at <http://localhost:8000>; its database-aware health check is <http://localhost:8000/health>.

Compose installs locked Composer and npm dependencies when the services start. PostgreSQL data stays in the `postgres_data` Docker volume.

### Checks

Run the backend tests against the PostgreSQL service on the Compose network. PHPUnit uses `DB_HOST` from the runner environment (`postgres` in Compose; `127.0.0.1` in GitHub Actions).

```bash
docker compose run --rm backend sh -c 'composer install --no-interaction && vendor/bin/phpunit'
```

Run backend formatting, frontend checks/build, and ledger validation:

```bash
docker compose exec backend composer lint
docker compose exec frontend npm run typecheck
docker compose exec frontend npm run lint
docker compose exec frontend npm run build
python3 docs/agents/tools/ledger-lint.py
```

If the ignored `frontend/dist` output is not writable by the current user, keep
its existing permissions and direct Vite output to a user-writable directory:
`docker compose exec frontend npm run build -- --outDir /tmp/proiect2-frontend-dist`.

CI runs the same checks with a PostgreSQL service on GitHub Actions.

## Deployment

The production deployment pipeline and manual setup steps are documented in [docs/DEPLOY.md](docs/DEPLOY.md). M1 is deployed to Lightsail; the live site serves the application and database-aware `/health` over HTTPS. M1 also implements CSP/HSTS headers and a separate non-superuser database runtime account. Login and hospital-specific workflows remain unimplemented; login is due at the December 13 checkpoint.

## Project records

- [Project brief](docs/brief.md)
- [Requirements and delivery traceability](docs/REQUIREMENTS.md)
- [Confirmed business rules and interview evidence status](docs/agents/BUSINESS-RULES.md)
- [Open questions](docs/agents/OPEN-QUESTIONS.md)
- [Approved technical decisions](docs/agents/DECISIONS.md)
- [Anonymized December 2026 roster](ROSTER.md)

