# Decisions — proiect2

<!-- graffino-agentic:begin v1 -->
> Constraints the code must obey. Status: `approved` (obey) · `proposed` (do not
> build on it) · `superseded-by <ID>` (kept to explain old code).
> Adding or changing an entry needs the user's OK (AGENTS.md → The gate).
<!-- graffino-agentic:end -->

## Index
- D-001 · Standalone frontend and REST backend
- D-002 · Same-origin session authentication
- D-003 · PostgreSQL, database queues and Reverb
- D-004 · Handwritten API types and minimal testing infrastructure
- D-005 · Rule-based scheduling and roster presentation
- D-006 · Single-instance deployment and manual backups
- D-007 · Automated release from main

## D-001 · Standalone frontend and REST backend
- **Status:** approved
- **Date:** 2026-12-05
- **Rule:** Use React, TypeScript, Vite and Tailwind in frontend/ and a Laravel REST API in backend/. Keep both in one repository with shared Docker Compose configuration.
- **Why:** The frontend communicates with Laravel through REST.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high

## D-002 · Same-origin session authentication
- **Status:** approved
- **Date:** 2026-12-05
- **Rule:** Use Laravel Sanctum session cookies. Caddy serves the frontend and routes API, authentication and Reverb traffic on one HTTPS origin.
- **Why:** The browser uses one hostname for the standalone frontend and API.
- **Evidence:** Project owner’s stack interview, recorded in ARCHITECTURE.md.
- **Source:** user · confidence high

## D-003 · PostgreSQL, database queues and Reverb
- **Status:** approved
- **Date:** 2026-12-05
- **Rule:** Use PostgreSQL for application data and Laravel queued jobs. Use Reverb for in-app notifications.
- **Why:** The department chose in-app delivery and one database service.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high

## D-004 · Handwritten API types and minimal testing infrastructure
- **Status:** approved
- **Date:** 2026-12-05
- **Rule:** Document endpoints in docs/API.md, maintain handwritten TypeScript types and verify response structures with PHPUnit. Use Playwright with Chromium locally and on GitHub-hosted Ubuntu.
- **Why:** Keep testing and contract tooling minimal.
- **Evidence:** Project owner’s stack interview, recorded in CONTRACTS.md.
- **Source:** user · confidence high

## D-005 · Rule-based scheduling and roster presentation
- **Status:** approved
- **Date:** 2026-12-05
- **Rule:** Generate proposed assignments using PHP rules. Build a custom React grid with employees in rows and days in columns.
- **Why:** Managers review generated schedules and unfilled places.
- **Evidence:** Project owner’s stack interview, recorded in ARCHITECTURE.md.
- **Source:** user · confidence high

## D-006 · Single-instance deployment and manual backups
- **Status:** approved
- **Date:** 2026-12-05
- **Rule:** Run Docker Compose and PostgreSQL on one AWS Lightsail instance. Persist database files in a Docker volume and support manual pg_dump backups. Off-instance backups are deferred.
- **Why:** Simpler infrastructure and predictable monthly costs.
- **Evidence:** Project owner’s stack interview, recorded in ARCHITECTURE.md.
- **Source:** user · confidence high

## D-007 · Automated release from main
- **Status:** approved
- **Date:** 2026-12-05
- **Rule:** GitHub Actions builds images, tags them with the commit SHA and publishes them to GHCR. Automatically deploy passing main commits by pulling their images on Lightsail.
- **Why:** Deploy the image associated with the tested commit.
- **Evidence:** Project owner’s stack interview, recorded in AGENTS.md.
- **Source:** user · confidence high
