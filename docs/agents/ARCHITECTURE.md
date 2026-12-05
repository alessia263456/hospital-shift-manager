# Architecture — proiect2

<!-- graffino-agentic:begin v1 -->
> How this repo is built, generated from the code at backfill and kept current by
> whoever changes the structure. The code wins: when this page is wrong, fix it.
<!-- graffino-agentic:end -->

## Planned application behavior

- Laravel proposes schedules using PHP rules for qualifications, availability and scheduling limits. Managers review unfilled shifts.
- The React roster grid shows employees in rows and days in columns.
- Reverb delivers live in-app updates. Staff see pending replacement requests when they reopen P47. No external notification channels are planned.
- Payroll receives a printed report. P47 generates the PDF. Payroll staff will confirm the fields and layout.

## Current foundation

- `frontend/` is the standalone React, strict TypeScript, Vite and Tailwind application.
- `backend/` is the Laravel REST API. Application routes are registered under `/api`; the operational `GET /health` route is outside browser session middleware and checks PostgreSQL with a minimal query.
- `compose.yaml` runs the frontend, API and PostgreSQL for local development. PostgreSQL data uses a named Docker volume.
- `.github/workflows/ci.yml` runs PHPUnit against a PostgreSQL service, PHP formatting, frontend type checking/lint/build and ledger validation.
- Milestone 0 does not implement authentication, hospital workflows, Caddy, Reverb or production deployment.

## Production hosting

Deploy P47 with Docker Compose on one AWS Lightsail instance. The project owner selected Lightsail for simpler infrastructure management and predictable monthly costs.

Run PostgreSQL in Docker Compose on the same Lightsail instance. Store its data in a persistent Docker volume. Support manual backups with `pg_dump` when needed. Off-instance backups are deferred.

Use one HTTPS origin in production. Serve the standalone React frontend at / and route /api requests to Laravel. Route Sanctum's CSRF cookie endpoint and session authentication endpoints to Laravel on the same origin.

Use Caddy as the public reverse proxy. It manages HTTPS certificates, serves the React frontend, and routes requests to Laravel and WebSocket connections to Reverb.

Bootstrap the first manager on a new installation with a server-side Laravel Artisan command. It issues a 24-hour temporary password for in-person delivery.
