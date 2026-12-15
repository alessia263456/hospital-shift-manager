# Hospital Shift Manager (P47)

Hospital Shift Manager is a web application foundation for staff, the Head Nurse and the Head Doctor in one hospital department. It supports shift planning, eligibility checks, shift changes, attendance and payroll reporting. The four planned interviews are complete; remaining hospital confirmations and live validation actions are tracked in the project ledgers. Project-owner prototype decisions are identified separately from hospital-confirmed procedures.

## Project status

The repository contains the React frontend and Laravel API, local Docker Compose setup, GitHub Actions CI, and automatic production deployment. Slice 1 authentication, Slice 2 staff profiles, and the approved Slice 3 shift-configuration/holiday/closure scope are implemented and deployed. Slice 4 monthly planning inputs are implemented and owner-accepted locally; they have not been deployed. Assisted generation, schedule editing and publication remain future work; the interview questionnaire is paused after answer 111.

| Area | Status |
|---|---|
| Project scope and selected technical direction | Documented; see [the project brief](docs/brief.md) and [decision ledger](docs/agents/DECISIONS.md) |
| Hospital interviews and validation of department rules | Four interviews complete; Head Doctor validation of implemented rules remains pending (Q-017) |
| Application foundation | Backend, frontend tooling, local Compose services and CI are implemented; authentication and staff profiles are deployed |
| Slice 3 shift planning foundation | Shift configuration, effective versions, reference data, holiday/closure classification, and the scoped DS-008 roster workspace are deployed. Production acceptance is recorded in the [Slice 3 plan](docs/plans/slice-3-shift-configuration.md); broader FUN-05 remains partial. |
| Slice 4 monthly planning inputs | Head Nurse-only month-scoped marks are implemented, persistence and failed-load safeguards are verified, and the owner accepted the interface on 2026-12-15. Local implementation only; generation remains Slice 5 and HOSP-04 remains partial. See the [Slice 4 plan](docs/plans/day-9-10-slice-4-monthly-planning-inputs.md). |
| Local installation instructions | See [Installation and development](#installation-and-development); Compose startup verified during Milestone 0 |
| Production deployment pipeline | M1 deployed from `main`; CI, GHCR publication and production deployment run automatically after passing checks on `main`. The owner retains release control by reviewing and merging PRs. |
| Production live URL | [https://grafic-smart.me](https://grafic-smart.me) — production application, session login and Slice 3 shift-configuration foundation are live. The latest hotfix deployment and verification are recorded in [DEPLOY.md](docs/DEPLOY.md). |
| Anonymized December 2026 roster | Transcribed in [ROSTER.md](ROSTER.md); permission and sufficient anonymization for live use are confirmed. Production initialization through the dedicated seed script remains pending (D-046); there is no user-facing roster import. |
| Database architecture | Account, staff, Slice 3 product schemas and Slice 4 monthly planning inputs are implemented through versioned migrations; see [docs/DATABASE.md](docs/DATABASE.md) and the requirements matrix. Later workflow tables remain planned. |

The [requirements matrix](docs/REQUIREMENTS.md) tracks course, functional, technical and live-delivery criteria. `TODO` and `PARTIAL` there are not claims of completed implementation.

## Planned capabilities

The approved screen inventory groups the full user workflows as follows. Implemented scope is listed above and traced in the requirements matrix; the remaining workflows are planned:

- Four distinct dashboards for Employee, Head Nurse, Admin and Head Doctor, with a shared application shell and role-specific navigation.
- Staff management shared by Admin and Head Nurse, with role-specific permissions for profiles, accounts, professional roles and qualifications.
- A Head Nurse monthly roster-planning calendar for availability, preferences and leave-planning inputs, followed by assisted generation, review/editing and publication. Persistent shift configuration is in a normally closed, collapsible right-side drawer.
- Employee dashboard and calendar experiences for current/upcoming and published personal/department shifts, colleagues and attendance. The entire Employee experience is mobile-first.
- One shift marketplace and replacement workflow with distinct Employee and Head Nurse layouts, covering ordinary and chain exchanges, approvals, reported absences and emergency replacements.
- Head Nurse attendance management and a shared Head Nurse/Head Doctor payroll report with role-specific export and approval actions.

Management interfaces are desktop-first and responsive. The screen inventory is reserved in [the design registry](docs/design/registry.yaml), but its entries remain inactive until their mocks exist. The approved visual direction and responsive rules are in [the design guide](docs/design/DESIGN.md).

The project also covers employee accounts; one professional role per employee; separately maintained qualifications; contracted weekly hours; availability and leave; required roster roles and staffing places; in-app notifications; and short exchange chains of up to three participants, with each change validated and later-invalidated approved exchanges detected. A dedicated seed script initializes the anonymized December roster in production for DOD-03. P47 has no user-facing roster import screen, upload flow or import API.

This inventory describes the full target scope, not a claim that every listed workflow is implemented. The [requirements matrix](docs/REQUIREMENTS.md) distinguishes deployed functionality from future work. Some workflow details and acceptance criteria remain open in the [question ledger](docs/agents/OPEN-QUESTIONS.md).

## Confirmed rules and unresolved requirements

The rules below are project-owner-approved behavior or interview-derived requirements. A project-owner decision is not, by itself, a hospital-confirmed procedure. See the [business rules](docs/agents/BUSINESS-RULES.md) and [open questions](docs/agents/OPEN-QUESTIONS.md) for the evidence and status of each item.

- The application serves one department. The team roster covers the whole department; there are no separate teams.
- Each employee has one professional role. Qualifications are tracked separately, and application permissions are independent of professional role.
- The Head Nurse enters roster-planning inputs. P47 records hospital-approved leave and does not provide an employee leave-request or leave-approval workflow (D-015, D-016).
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

The local foundation runs the standalone frontend, Laravel API and PostgreSQL through Docker Compose. CI checks the API against a real PostgreSQL service. Milestone 1 adds production images, persistent PostgreSQL, Caddy routing and a GHCR-to-Lightsail deployment pipeline. The first M1 release is live; see [deployment evidence and operations](docs/DEPLOY.md). CI, GHCR publication and deployment run automatically for eligible pushes to `main`; the owner controls releases through PR review and merge. Session login is implemented on this development branch and remains local until the branch is merged and deployed.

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

### First-time local setup

Requirements: Docker with Docker Compose, and free local ports `5432`, `8000` and `5173`.

Create the ignored development environment file:

```bash
umask 077 && cp .env.example .env
```

In root `.env`, replace the sample `POSTGRES_PASSWORD` with a private local-only value. Install the locked PHP dependencies, then generate an application key:

```bash
docker compose -p p47-local run --build --rm backend composer install --no-interaction
docker compose -p p47-local run --rm backend php artisan key:generate --show
```

Copy that `base64:...` key into `APP_KEY` in root `.env`. This file is ignored by Git. Compose uses it to configure the local PostgreSQL container and the local Laravel runtime. Keep its credentials local and never reuse production credentials. The `p47-local` Compose project uses the development `compose.yaml`, its own network and the persistent `p47-local_postgres_data` volume. It does not use `docker-compose.prod.yml` or production database settings.

Start the services from the repository root:

```bash
docker compose -p p47-local up --build -d
```

Compose installs locked Composer and npm dependencies when the services start. The backend runs Laravel's bundled PHP development server with the Compose-provided local environment. The frontend source is bind-mounted from this checkout, and Vite HMR updates the browser when files change. Vite's `/api`, `/sanctum`, `/login` and `/logout` proxy targets the Compose backend (`http://backend:8000`), not production.

Initialize the local database once:

```bash
docker compose -p p47-local exec backend php artisan migrate --force
docker compose -p p47-local exec backend php artisan db:seed --force
```

These commands run in the local backend container, which connects only to the `postgres` service on the `p47-local` network using the local credentials in root `.env`. The seeder adds the development qualification records. The PostgreSQL volume keeps migrations and accounts across normal stops and starts; do not use `down -v` if you want to retain them.

### Local test accounts

Provision the Head Nurse and Administrator accounts in the local backend container:

```bash
docker compose -p p47-local exec backend php artisan acceptance:provision-head-nurse
docker compose -p p47-local exec backend php artisan acceptance:provision-admin
```

Each command interactively asks for a name, email and password. Laravel hides password input and enforces the application password policy. Suggested local usernames (email addresses) are `head-nurse@local.test` and `admin@local.test`. Choose and retain the passwords locally; they are not stored in this repository. Provisioning is separate for each role and refuses duplicate email addresses.

### URLs and daily commands

- Frontend and normal login page: <http://localhost:5173>
- Backend health (checks PostgreSQL): <http://localhost:8000/health>
- PostgreSQL (local development only): `localhost:5432`

Start or resume the development environment:

```bash
docker compose -p p47-local up --build -d
```

Stop containers while preserving the database and accounts:

```bash
docker compose -p p47-local stop
```

To remove stopped containers and their network while keeping the database volume, use `docker compose -p p47-local down`. Do not add `-v` unless you intentionally want to permanently delete the local database. Use `docker compose -p p47-local logs -f` to inspect service logs.

### Checks

Run backend tests only in the isolated `backend-test` service. Its PostgreSQL
service has separate test credentials, a separate volume and an internal network
that does not contain the development database. The test guard checks the resolved
Laravel connection and actual PostgreSQL identity before database resets:

```bash
docker compose -p p47-local run --build --rm backend-test composer run test
docker compose -p p47-local run --rm -e MIGRATION_CYCLE_DISPOSABLE=1 backend-test sh tests/migration-cycle.sh
E2E_HEAD_NURSE_PASSWORD="$(openssl rand -base64 32)" docker compose -p p47-local run --build --rm frontend-e2e
```

The browser runner and `backend-e2e` API service use only the internal test network
and `postgres-test`; `backend-e2e` verifies its resolved database identity before
rebuilding the disposable test schema. Do not proxy browser tests to the development
`backend` service. Do not invoke PHPUnit from the development `backend` service.
Database-dependent suites sharing `postgres-test` must run sequentially unless
separate databases are configured for parallel execution. To restore an empty local
development schema, first verify the target is `shift_manager` on the local
`postgres` service, then clear Laravel's configuration cache and run ordinary
migrations followed by the approved reference seeder. The seeder creates no user
accounts; provision local accounts separately.

Run backend formatting, frontend checks/build, and ledger validation:

```bash
docker compose -p p47-local exec backend composer lint
docker compose -p p47-local exec frontend npm run typecheck
docker compose -p p47-local exec frontend npm run lint
docker compose -p p47-local exec frontend npm run build -- --outDir /tmp/proiect2-frontend-dist
python3 docs/agents/tools/ledger-lint.py
```

If the ignored `frontend/dist` output is not writable by the current user, keep
its existing permissions and direct Vite output to a user-writable directory:
`docker compose -p p47-local exec frontend npm run build -- --outDir /tmp/proiect2-frontend-dist`.

CI runs the same checks with a PostgreSQL service on GitHub Actions.

## Deployment

The production deployment pipeline and manual setup steps are documented in [docs/DEPLOY.md](docs/DEPLOY.md). The application and database-aware `/health` are deployed to Lightsail over HTTPS. Production includes session login, the staff directory, and the scoped Slice 3 roster/configuration foundation. The current deployment SHA and verification evidence are in [docs/DEPLOY.md](docs/DEPLOY.md).

## Project records

- [Project brief](docs/brief.md)
- [Requirements and delivery traceability](docs/REQUIREMENTS.md)
- [Confirmed business rules and interview evidence status](docs/agents/BUSINESS-RULES.md)
- [Open questions](docs/agents/OPEN-QUESTIONS.md)
- [Approved technical decisions](docs/agents/DECISIONS.md)
- [Anonymized December 2026 roster](ROSTER.md)

