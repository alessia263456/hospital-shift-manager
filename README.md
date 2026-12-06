# Hospital Shift Manager (P47)

Hospital Shift Manager is a web application foundation for staff and scheduling managers in one hospital department. It is intended to support shift planning, eligibility checks, shift changes, attendance and payroll reporting. Hospital interviews are still in progress, so department-specific requirements remain subject to confirmation.

## Project status

The repository contains the React frontend and Laravel API foundation, local Docker Compose setup, GitHub Actions CI, and the M1 production deployment pipeline. Hospital-specific workflows remain in planning while interviews continue.

| Area | Status |
|---|---|
| Project scope and selected technical direction | Documented; see [the project brief](docs/brief.md) and [decision ledger](docs/agents/DECISIONS.md) |
| Hospital interviews and validation of department rules | Pending; interviews are not complete |
| Application foundation | Backend, frontend tooling, local Compose services and CI initialized; hospital features remain pending |
| Local installation instructions | See [Installation and development](#installation-and-development); Compose startup verified during Milestone 0 |
| Production deployment pipeline | M1 deployed from `main`; CI and GHCR publication run automatically after passing checks. Every production deploy requires manual approval through the `production` Environment, an intentional security control. |
| Production live URL | [https://grafic-smart.me](https://grafic-smart.me) — M1 homepage and database-aware health are live; login and authenticated workflows remain pending for M2. |
| Anonymized December 2026 roster | Transcribed in [ROSTER.md](ROSTER.md); permission and residual-identification review remain open |

The [requirements matrix](docs/REQUIREMENTS.md) tracks course, functional, technical and live-delivery criteria. `TODO` and `PARTIAL` there are not claims of completed implementation.

## Planned capabilities

The project brief calls for:

- Employee accounts, one professional role per employee, separately maintained qualifications, contracted weekly hours, declared availability and leave.
- Department roster planning by day, with required roles and staffing places; assisted proposals, manual editing, publication and notifications.
- Shift swap and transfer requests, colleague proposals, eligibility validation, manager review, deadlines and assignment history.
- Emergency replacement chains for absences, with ordered offers and manager approval.
- Clock-in and clock-out, planned-versus-worked hours, overtime reporting and payroll export.
- Personal and department calendars and a view of who is currently on shift.
- Short swap chains of up to three participants, with validation of each change and detection of a later-invalidated approved exchange.

These are planned requirements, not implemented features. Some workflow details and acceptance criteria remain open in the [question ledger](docs/agents/OPEN-QUESTIONS.md).

## Confirmed rules and unresolved requirements

The rules below are confirmed by the project owner. The hospital interviews that should validate them are still pending; they should not be read as hospital-verified policy.

- The application serves one department. The team roster covers the whole department; there are no separate teams.
- Each employee has one professional role. Qualifications are tracked separately, and application permissions are independent of professional role.
- The interface is Romanian. Notifications are in-app, and payroll receives a printed PDF.
- Managers publish a whole calendar month at a time. If staffing places are unfilled, publication shows the affected dates, shifts, roles and missing counts and requires explicit manager confirmation.
- Swap and transfer requests are checked when submitted and checked again before final manager approval. A conflict at approval blocks the change and leaves assignments intact.
- Employees clock in and out for their own assignments. Payroll hours come from those timestamps, including corrections by authorized managers.
- An authorized manager records an absence and starts an emergency replacement chain. The manager sets its offer order; an accepted offer pauses the chain until manager approval. Eligibility is checked again at approval.
- Published department shifts are visible to employees. Employees see assigned colleagues; only managers see drafts, vacancies and missing staffing counts.

Other requirements are not yet settled with the hospital. These include the scheduling constraints and thresholds, shift-chain consent and warning recipients, manager approval deadlines, attendance verification procedure, payroll fields and calculations, and permissions for shift leads and application administrators. See [Q-003 through Q-017](docs/agents/OPEN-QUESTIONS.md) and [business rules](docs/agents/BUSINESS-RULES.md) for the current record. No unresolved value or workflow should be inferred from this README.

## Technical direction

The approved project decisions specify:

- **Frontend:** standalone React application using TypeScript, Vite and Tailwind CSS.
- **Backend:** Laravel REST API, with handwritten TypeScript API types and documented endpoints.
- **Authentication:** Laravel Sanctum session cookies on a same-origin HTTPS deployment.
- **Data and real-time updates:** PostgreSQL, PostgreSQL-backed Laravel queues and Laravel Reverb for in-app notifications.
- **Scheduling:** PHP rules propose assignments; a custom React roster grid presents employees in rows and days in columns.
- **Local orchestration:** Docker Compose.
- **Verification:** PHPUnit for backend tests and Playwright with Chromium for end-to-end tests, locally and on GitHub-hosted Ubuntu runners.
- **Release pipeline:** GitHub Actions builds commit-SHA images, publishes them to GHCR automatically after passing CI on `main`, and deploys them to AWS Lightsail after manual approval through the production Environment.

The local foundation runs the standalone frontend, Laravel API and PostgreSQL through Docker Compose. CI checks the API against a real PostgreSQL service. Milestone 1 adds production images, persistent PostgreSQL, Caddy routing and a GHCR-to-Lightsail deployment pipeline. The first M1 release is live; see [deployment evidence and operations](docs/DEPLOY.md). CI and image publication run automatically for eligible `main` pushes; each production deployment pauses for the intentional manual Environment approval. The planned login and authenticated workflows are M2 work.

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

The production deployment pipeline and manual setup steps are documented in [docs/DEPLOY.md](docs/DEPLOY.md). M1 implements CSP/HSTS headers and a separate non-superuser database runtime account. Deployment to Lightsail and verification that `https://grafic-smart.me/` serves the application and database-aware `/health` remain pending. Authentication and hospital-specific functionality are not part of Milestone 1.

## Project records

- [Project brief](docs/brief.md)
- [Requirements and delivery traceability](docs/REQUIREMENTS.md)
- [Confirmed business rules and interview evidence status](docs/agents/BUSINESS-RULES.md)
- [Open questions](docs/agents/OPEN-QUESTIONS.md)
- [Approved technical decisions](docs/agents/DECISIONS.md)
- [Anonymized December 2026 roster](ROSTER.md)

