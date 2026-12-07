# Plan — Milestone 1: Production Deployment and CD

**Status: Approved on 2026-12-05; resumed and deployed on 2026-12-06.** The project owner approved this plan and D-008, then explicitly asked to resume implementation. On 2026-12-06, the project owner approved adding production HSTS/CSP headers and a separate non-superuser PostgreSQL app role within M1. The initial M1 deployment completed; see [M1 deployment result](#m1-deployment-result). Authentication remains M2 work.

## Size

**L** — Adds production images and Compose services, extends CI with a gated release and deployment pipeline, hardens SSH for deployment, and updates deployment and architecture documentation.

## Inspected server state

The Lightsail host key matched the fingerprint verified by the project owner. Read-only inspection found a running Caddy container in `/home/ubuntu/hospital-shift-manager`, managed by `docker-compose.prod.yml`. It publishes ports 80 and 443 and mounts the existing `Caddyfile`, `caddy_data`, and `caddy_config`. The Caddyfile serves the temporary welcome response and redirects `www.grafic-smart.me` to the apex domain. Caddy's Docker network is `hospital-shift-manager_default`.

The initial read-only inspection did not cover SSH or the Lightsail firewall. In the approved server phase, SSH was inspected and configured for `p47deploy`; current SSH restrictions and fresh administrator access were verified. The project owner confirmed Lightsail browser SSH opens a new `ubuntu` session. The owner later changed IPv4 TCP 22 to `0.0.0.0/0`, preserving HTTP/HTTPS, IPv6 settings and browser SSH. The restricted deployment connection was verified using the configured pinned host key and an invalid SHA; the server rejected it before deployment work.

## Approach

Use standard GitHub-hosted runners and public TCP port 22. GitHub documents that standard hosted runner IPs change, so fixed allowlisting is unsuitable for this runner choice. Require strict host key checking and a dedicated ED25519 deployment key restricted to a fixed, SHA-validating server command. Disable password, keyboard-interactive and direct root login after inspecting the current SSH configuration and confirming that existing administrative and Lightsail browser SSH access still works.

Extend the existing Compose project and Caddy configuration only as needed to serve and secure the app. Preserve the Caddy service, certificate volumes and `www` redirect. Set HSTS and a restrictive CSP that supports same-origin Laravel Sanctum requests and same-origin WSS for future Reverb. Use separate Laravel and React production images, a persistent PostgreSQL volume with no published database port, a non-superuser Laravel database role with migration permissions, and SHA-tagged private GHCR images. Keep PostgreSQL initialization credentials out of the backend container. CI will publish and deploy only after all existing CI jobs pass on `main`.

## Files

| Action | Path | What |
|---|---|---|
| Add | `backend/Dockerfile.production` | Production Laravel image; retain the development image. |
| Add | `backend/.dockerignore` | Exclude local env files, dependencies, caches, tests and other non-image context. |
| Add | `frontend/Dockerfile` | Build and serve the React static application. |
| Add | `frontend/nginx.conf` | SPA route fallback for the frontend container. |
| Add | `frontend/.dockerignore` | Exclude local env files, dependencies, build output and other non-image context. |
| Add | `docker-compose.prod.yml` | Keep Caddy's existing service, ports, bind mount and named certificate volumes; add backend, frontend and PostgreSQL services with private database networking, persistent storage, restart policies and health dependencies. Mount the PostgreSQL app-role init script only for first initialization. Give the backend only the non-superuser app credentials. Back up the current server Compose file before updating it; keep the deployed copy root-owned. |
| Add | `Caddyfile` | Replace the welcome response with frontend/API/health routing; add HSTS and CSP for same-origin assets/API and same-origin Reverb WSS; retain apex and `www` site blocks and redirect. Back up the current server Caddyfile before updating it; keep the deployed copy root-owned. |
| Add | `deploy/postgres-init-app-role.sh` | On a fresh PostgreSQL data directory, create a separate login role and grant only database connection/temp plus public schema usage/create required for Laravel migrations. Do not grant superuser, CREATEROLE or CREATEDB. |
| Add | `.env.production.example` | List production variable names without secret values, with separate PostgreSQL initialization and Laravel runtime credentials. |
| Update | `.gitignore` | Keep real environment files ignored and allow the example file. |
| Update | `.github/workflows/ci.yml` | Add SHA-tagged GHCR build/publish and deployment gated on backend, frontend and ledger CI success on `main`; use standard `ubuntu-latest`, serialize production deployments, and require the `production` Environment for deployment approval. |
| Add | `deploy/lightsail-deploy.sh` | Fixed, root-owned server-side deployment command: validate the SHA, pull images, migrate before starting app services, wait for app health before activating prepared Caddy routing, verify public security/routing checks, and restore the M0 welcome Caddy service if first activation fails. Clean temporary GHCR credentials on all exit paths. |
| Add | `docs/DEPLOY.md` | Lab 2 deployment instructions, SSH inspection and hardening, firewall change, secrets and variables, server environment, deployment, pre-merge reviews, smoke checks and recovery guidance. |
| Add | `scripts/smoke.sh` | Reusable URL-argument smoke check. For M1, print PASS/FAIL for homepage and database-aware `/health`, and exit non-zero if either applicable check fails. The deployment workflow runs it after every deployment. In M2, extend it with login-page, unauthenticated protected API (`401`) and successful test-account login checks. |
| Update | `README.md` | Document production URL, setup and deployment status. |
| Update | `docs/agents/ARCHITECTURE.md` | Record the actual Lightsail/Caddy setup, Compose network, routing, database isolation and persistent volumes. |
| Update | `docs/REQUIREMENTS.md` | Link evidence and update statuses only for verified checks. Authentication criteria remain pending for Milestone 2. |

## Acceptance criteria

1. Production Laravel and React images are published privately to GHCR with the exact source commit SHA as the tag.
2. CI and GHCR publication run automatically after all current CI jobs pass for a push to `main`. Deployment needs successful publication, is restricted to `main`, and runs without a required reviewer through the `production` Environment. The project owner retains release control by personally reviewing and merging PRs. Pull requests and failed CI do not publish or deploy. The repository's `main` branch currently has no branch protection, so direct pushes can bypass the owner's PR review process.
3. Deployment uses standard GitHub-hosted runners, strict host key checking and a dedicated ED25519 key stored in GitHub Actions Secrets.
4. The deployment account cannot obtain an interactive shell, forward ports or run arbitrary SSH commands. It can trigger only the fixed deployment command with a valid commit SHA.
5. SSH password authentication, keyboard-interactive authentication and direct root login are disabled. Public key authentication is required. Existing administrative SSH and Lightsail browser SSH continue to work.
6. Lightsail TCP 22 is publicly reachable as approved, while ports 80 and 443 remain available. Existing administrative SSH access and Lightsail browser SSH continue to work.
7. Caddy serves the React app and routes same-origin API and health requests. The `www` redirect, HTTPS behavior and certificate storage are preserved.
8. PostgreSQL has persistent Docker storage, no host-published port and network access only from the backend.
9. Production settings use `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://grafic-smart.me`, a stable `APP_KEY`, and separate private PostgreSQL initialization and non-superuser app-role passwords. Admin credentials are not passed to the backend.
10. Migrations run with `php artisan migrate --force` before the new application version is brought into service.
11. `scripts/smoke.sh <live-url>` prints a separate PASS or FAIL for the homepage and database-aware `/health` HTTP 200 checks, and exits non-zero if either fails. CI invokes it automatically after every deployment.
12. The deployment script is root-owned. Compose and Caddy configuration are root-owned and readable by services that need them; the production environment file is root-owned with mode `0600`. The deployment account can invoke only the fixed command through a narrowly scoped privilege rule.
13. The short-lived GHCR credential is supplied over SSH standard input and used with a temporary Docker config directory. A cleanup trap removes that directory on success, failure, interruption and timeout.
14. Backend and frontend build contexts each have an appropriate `.dockerignore`; local env files and credentials cannot enter the image build context.
15. Existing server Caddy and Compose files are backed up before modification. Certificate volumes, HTTPS setup, domain redirects, the Caddy service and administrative SSH access are preserved.
16. Before merge, complete and record the Lab 2 security review and test review. Verify production builds, `APP_DEBUG=false`, secret handling, persistent storage, correct `APP_URL`, database isolation, automatic migrations, passing CI and smoke-test behavior.
17. M2 authentication requirements remain explicitly pending: working login, secure session cookies, CSRF protection, protected API routes and authentication smoke tests.
18. Verify the AWS cost alert during manual production setup; configure it if absent. **Owner verified 2026-12-06:** the existing “My Zero-Spend Budget” is US$1.00, actual spending is US$0.00, the actual-cost threshold is above US$0.01, and the email recipient is verified; no new budget is needed.
19. Caddy sends HSTS and a restrictive CSP that allows the same-origin React assets, same-origin API/Sanctum traffic, and `wss://grafic-smart.me` for future Reverb connections.
20. The Laravel database account is not a PostgreSQL superuser and has only the connection, temporary-table, schema usage and schema create permissions needed by the app and its migrations.
21. On first deployment, keep the M0 welcome Caddy service active through GHCR pull, PostgreSQL connectivity checks, migrations, and backend/frontend health checks. Activate the prepared M1 Caddyfile only after both app services are healthy. If first Caddy activation or public verification fails, restore the backed-up M0 Caddy service without deleting PostgreSQL or Caddy volumes.

## Tests and verification

| Behaviour | Verification |
|---|---|
| Existing backend, frontend and ledger checks remain green | Existing PHPUnit, Pint, TypeScript, Oxlint, Vite build and ledger jobs in CI. |
| Operational health check reports database availability | Existing `HealthTest` success and unavailable-response cases; preserve their assertions. |
| Fresh PostgreSQL creates a separate app role | Run a fresh project-specific Compose instance on a temporary volume; check `rolsuper`, `rolcreaterole`, `rolcreatedb` are false, verify app can create/alter/drop its own migration table and cannot create roles or databases. Preserve all existing volumes. |
| Production images build | Build both images in CI and confirm published tags match the commit SHA. |
| Build contexts exclude local secrets | Review both `.dockerignore` files and verify production env files and key material are excluded from image contexts. |
| Production Compose configuration is valid | Run Compose config validation and inspect that PostgreSQL has no published port and uses the persistent volume. |
| Production headers support app and future real-time traffic | Validate Caddy config and inspect that HSTS/CSP are emitted; ensure CSP allows same-origin assets/API and WSS to the apex domain. |
| CI gates releases correctly | Confirm PRs and failed CI cannot publish or deploy; confirm main publication completes before the `production` Environment approval pauses the deploy job; confirm overlapping deployments are serialized. |
| First release preserves the existing welcome page until app readiness | Confirm deploy targets the prepared Compose file, pulls only the exact SHA images, runs migrations before starting app services, waits for backend database-aware and frontend health, and activates Caddy only afterward. |
| First release can return to the welcome page | Induce or simulate first Caddy/public verification failure and confirm the backed-up M0 Caddy service is restored without deleting PostgreSQL or Caddy volumes. |
| SSH configuration is safe | Before reload, run `sshd -t` and inspect effective settings with `sshd -T`; verify password and keyboard-interactive auth are off, root login is disabled, and public key auth is required. |
| Administrative access survives hardening | Keep the current session open; test a new administrative key login and Lightsail browser SSH before closing it. |
| Deployment account is restricted | Verify a valid SHA triggers the fixed deploy command and arbitrary commands, interactive sessions and forwarding are rejected. |
| Privileged deployment state is protected | Verify the deployment script and server Compose/Caddy configuration are root-owned; the account has no general Docker group or broad sudo access. |
| GHCR credential is cleaned up | Force image-pull/deployment failures and verify the cleanup trap removes the temporary Docker config directory and credential. |
| Migrations and rollout work | Confirm deployment stops on migration failure and inspect migration status after success. |
| M1 smoke script behaves correctly | Run `scripts/smoke.sh <live-url>`; verify separate PASS/FAIL output for homepage and `/health` HTTP 200, and non-zero exit if an applicable check fails. |
| Smoke runs after every deployment | Confirm the deployment job invokes `scripts/smoke.sh` after each successful rollout and fails if the script fails. |
| Lab 2 pre-merge security review | Record review of production build configuration, disabled debug mode, secret management, persistent storage, correct application URL, database isolation and automatic migrations. |
| Lab 2 pre-merge test review | Record green CI results, relevant test coverage, and the M1 smoke script's PASS/FAIL and exit behavior. Do not mark an unverified requirement OK. |
| Public deployment is healthy | Review automated smoke results for `https://grafic-smart.me/` and `https://grafic-smart.me/health`; verify the deployed image SHA. |
| Database survives restart | Restart PostgreSQL without removing its volume, then verify health and migration state. |

Sequencing change static verification (2026-12-06): `sh -n deploy/lightsail-deploy.sh`, production Compose model validation with non-production placeholder values, `git diff --check` and ledger lint passed before deployment. The initial M1 deployment subsequently completed as recorded below.

## M1 deployment result

On 2026-12-06, GitHub Actions run [47654130686](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47654130686), rerun attempt 4, deployed main commit `94c47b47d887253c7538a002201233e0bc1f0819` after successful backend, frontend and ledger CI and approval through the existing `production` Environment gate. Both GHCR SHA-tagged images pulled successfully. PostgreSQL connectivity passed; Laravel migrations completed with “Nothing to migrate”; backend and frontend health checks passed before Caddy activation. The deployed backend and frontend both use the requested commit SHA.

Public HTTPS homepage, database-aware `/health`, HSTS, CSP and `www` to apex redirect checks passed, as did the workflow's external homepage and database-health smoke checks. PostgreSQL, Caddy data and Caddy config volumes remain preserved. Temporary GHCR Docker authentication configuration was removed by the deployment cleanup path and verified absent after the run. The credential exposure incident and in-place rotation are documented in [DEPLOY.md](../../DEPLOY.md); no secret values are recorded here. The owner manually verified that both GHCR packages are private and repository Actions access is granted; both images also pulled successfully in the deployment. The existing CLI token's missing `read:packages` scope only prevented independent CLI package listing.

The production Environment has no required reviewer, administrator bypass is disabled, and deployment branches are restricted to `main`. Automatic behavior was verified after PR #3 merged: run [47670082923](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47670082923) passed backend, frontend and ledger CI, published both SHA-tagged GHCR images, and deployed commit `f10158981e10437d681142fbae7659b14cc7193d` without manual approval. Migrations reported “Nothing to migrate”; PostgreSQL, backend and frontend were healthy before Caddy activation. Public HTTPS homepage, database-aware health, HSTS, CSP, `www` redirect and external homepage/database smoke tests passed. The PostgreSQL restart/data-survival test remains unexecuted. M2 login, session-cookie, CSRF, protected-route and authenticated-smoke requirements remain pending.

## GitHub secrets, variables and manual setup

**GitHub Actions Secret:**

- `LIGHTSAIL_DEPLOY_KEY` — private half of the dedicated ED25519 deployment key.

**GitHub Actions Variables:**

- `LIGHTSAIL_HOST=16.16.23.193`
- `LIGHTSAIL_DEPLOY_USER` — dedicated deployment account name.
- `LIGHTSAIL_KNOWN_HOSTS` — pinned SSH host key entry, using the key whose fingerprint was verified in Lightsail.

Use the workflow's built-in `GITHUB_TOKEN` with `packages: write` for publishing and `packages: read` for deployment pulls. Manually grant the workflow repository access to its GHCR package.

**Manual setup, in order:**

1. Inspect `/etc/ssh/sshd_config`, included drop-ins, effective `sshd -T` output, current authorized keys and active SSH users. Confirm the current administrator uses key authentication and determine how Lightsail browser SSH is authorized. Back up the current SSH configuration.
2. Before changing either file, create protected, timestamped backups of the existing server `Caddyfile` and `docker-compose.prod.yml`. Preserve the existing Caddy service, `caddy_data` and `caddy_config` volumes, domain blocks, HTTPS behavior and redirect in the updated configuration.
3. Create the dedicated deployment account and ED25519 key pair. Install only the public key for that account. Restrict its `authorized_keys` entry to a fixed command with PTY, agent forwarding, X11 forwarding and port forwarding disabled.
4. Install the root-owned deployment command and grant the deployment account only the permission needed to invoke it. Keep the server Compose file and Caddyfile root-owned. Do not add the account to the Docker group or grant general sudo access.
5. Configure key-only SSH: `PasswordAuthentication no`, `KbdInteractiveAuthentication no`, `PermitRootLogin no`, and public key authentication required. Validate the configuration before reload.
6. Keep the existing administrative session open. Test a new administrative key login and Lightsail browser SSH after reload; retain current administrator access and authorized keys.
7. Add public TCP 22 access in Lightsail while preserving the existing administrative SSH setting and browser SSH access. The CI key remains restricted to its dedicated account and forced command.
8. Create the production environment file on the server, root-owned with mode `0600`. Set `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_KEY`, database name, PostgreSQL initialization user/password and distinct application user/password, plus other required runtime settings. Generate `APP_KEY` once and retain it across deployments. For a populated PostgreSQL volume, create/grant the app role in place; never remove or reinitialize the volume.
9. **Completed by owner verification on 2026-12-06:** the existing “My Zero-Spend Budget” is US$1.00, actual spending is US$0.00, the actual-cost threshold is above US$0.01, and the email recipient is verified. No new budget is needed.
10. Configure GitHub Actions Secrets and Variables, and enable the workflow repository's access to the GHCR packages.

## Security considerations

- Public TCP 22 increases SSH exposure to scanning. Controls are key-only authentication, disabled root/password/keyboard-interactive access, a dedicated forced-command account, strict host key verification and built-in SSH authentication limits.
- Verify existing SSH settings before changing them. Test administrator and Lightsail browser access before ending the current session.
- The deployment account must not have a general shell, Docker group membership or broad sudo rights. The fixed server-side command validates the SHA and performs only deployment operations.
- Keep production variables on the server, outside the image and repository. Pass the workflow's short-lived package token over SSH standard input for image pulls; use a temporary Docker config directory and remove it via an exit/signal cleanup trap, including on failure. Do not log or persist the token.
- Keep the deployment script root-owned and limit the deployment account's privilege to that fixed command. Keep deployed Compose/Caddy configuration root-owned and the production env file root-only.
- Back up the existing Caddyfile and Compose file before changing them. Preserve Caddy's HTTPS certificate volumes, domain redirect, running service and administrator SSH access.
- Keep the Caddy certificate volumes and never run `docker compose down -v`.
- A failed migration stops rollout. An image rollback does not reverse database changes; document that distinction and the approved manual `pg_dump` recovery path.

## Risks

- The Lightsail public SSH rule exposes SSH to the internet. This is the selected connectivity method for standard hosted runners; the key-only and forced-command restrictions are required.
- SSH hardening can disrupt administrator or browser access if current authentication assumptions are wrong. Inspection and access tests are required before ending the current session.
- Compose must reuse the observed project and Caddy volume names. A name mismatch could create a second project or make existing certificate storage appear absent.
- Migrations may not be reversible. Recovery may require restoring a database backup as well as selecting a previous image.

## Out of scope

Authentication, manager bootstrapping, hospital workflows, Reverb runtime and queue workers, off-instance backups, a new instance, paid services and dynamic firewall management.

## Milestone 2 authentication requirements

These Lab 2 items remain pending and are not implemented or treated as M1 acceptance criteria: working login, secure session cookies, CSRF protection, protected API routes, and authentication smoke checks. In M2, extend `scripts/smoke.sh` to check the approved login page, an unauthenticated protected API request returning HTTP 401, and successful login for the available test accounts. Keep test credentials in protected secrets and do not mark the related `docs/REQUIREMENTS.md` rows OK until implementation and live evidence exist.

## Handoff: progress and remaining work

**Completed:** Milestone 0 is merged into `main` and its GitHub Actions CI passed, as reported by the project owner. The production Caddyfile, Compose file, running Caddy container, mounted certificate/config volumes and Docker network were inspected read-only. The server host fingerprint was verified. The project owner approved this plan and D-008. The plan and decision ledger are recorded in the repository.

**Implemented and deployed for M1:** production Laravel and frontend Dockerfiles, credential-excluding `.dockerignore` files, production Compose with required app settings and a separate PostgreSQL app role, Caddy routing with HSTS/CSP, the fixed SHA-validating server deployment command, main-only GHCR publication and serialized deployment workflow, the M1 smoke script, and deployment documentation. Local frontend and production image builds passed. The unchanged backend PHPUnit suite passed against PostgreSQL on the normal Compose bridge (`OK (2 tests, 5 assertions)`) after PHPUnit began using the runner-provided DB host; the GitHub Actions workflow still supplies `127.0.0.1` for its hosted service. Fresh PostgreSQL 18 tmpfs checks verified app role privileges, and Caddy validation passed. Live deployment and smoke evidence is recorded above.

**Remaining:** no further M1 deployment verification remains. The post-merge automatic deployment is recorded in run [47670082923](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47670082923), and LIVE-04 is complete. The separate PostgreSQL restart/data-survival test remains unexecuted and is not claimed as completed. `main` has no branch protection, so direct owner pushes can bypass PR review despite the owner's stated release process. Preserve all hospital business questions in `docs/agents/OPEN-QUESTIONS.md`; none were answered or changed by this plan. Authentication is M2.

**Manual configuration and follow-up:** SSH hardening/account setup, public IPv4 TCP 22, GitHub deployment entries and production Environment configuration are complete. SSH restrictions, both administrator paths, the pinned invalid-SHA deployment check and root command ownership were verified. Actions is enabled; default workflow permissions are read-only and job-level package permissions are explicit. The initial M1 release and post-PR-merge automatic deployment are complete and verified. The Environment has no required reviewer and remains restricted to `main`. The owner intends to control releases by approving PR merges, but `main` is unprotected and direct owner pushes can bypass PR review. The owner manually verified private GHCR visibility and repository Actions access; workflow image pulls succeeded. The available CLI's `read:packages` scope limitation prevented its own listing only. The AWS cost alert is owner-verified. No M2 work is part of this plan.

## Knowledge used

| Entry | What it says | Why it applies | Call |
|---|---|---|---|
| D-001 | Keep React/TypeScript and Laravel as separate applications. | Production images and same-origin routing preserve this split. | Confirmed 2026-12-05 |
| D-002 | Use one HTTPS origin for frontend, API, authentication and Reverb traffic. | Caddy routes current frontend/API paths; later auth and Reverb stay on this origin. | Confirmed 2026-12-05 |
| D-003 | PostgreSQL backs app data and Laravel queues; Reverb is the planned real-time service. | PostgreSQL is deployed here; Reverb runtime remains out of this milestone. | Confirmed 2026-12-05 |
| D-004 | Keep the existing PHPUnit, handwritten API and minimal test tooling approach. | Deployment checks extend current CI without adding contract tooling. | Confirmed 2026-12-05 |
| D-006 | Use one Lightsail instance, persistent PostgreSQL storage and manual `pg_dump`; defer off-instance backups. | Governs production Compose, data and backup documentation. | Confirmed 2026-12-05 |
| D-007 | Publish SHA-tagged GHCR images and deploy passing `main` commits to Lightsail. | Governs the release pipeline. | Confirmed 2026-12-05 |
| D-008 | Use public key-only SSH with a dedicated restricted deployment account for standard GitHub-hosted runners. | Governs port 22 exposure, SSH hardening and the workflow's remote command. | Confirmed 2026-12-05 |
| PATTERN-001 | Keep `/health` outside session middleware and return generic database failure. | Reuse the existing database-aware health endpoint for deployment checks. | Confirmed 2026-12-05; status remains candidate |
| C-001 | The Laravel REST API is same-origin under `/api`; endpoint contract is documented. | No API contract changes are planned. | Confirmed 2026-12-05 |
| Q-002 | Screenshot capture method is open. | No UI screens are being changed. | Remain open; not blocking |
| Q-003–Q-017 | Hospital workflow, attendance, payroll, permissions, consent and evidence questions remain open or deferred as recorded in the ledger. | No hospital functionality is in this milestone. | Preserve existing statuses; no answers added |

## Approved decision

D-008 was approved by the project owner and recorded in `docs/agents/DECISIONS.md`.

## References

- [GitHub-hosted runner IP guidance](https://docs.github.com/en/actions/reference/runners/github-hosted-runners)
- [GitHub Packages permissions and `GITHUB_TOKEN`](https://docs.github.com/en/packages/learn-github-packages/about-permissions)
- [Lightsail firewall configuration](https://docs.aws.amazon.com/lightsail/latest/userguide/understanding-firewall-and-port-mappings-in-amazon-lightsail.html)
