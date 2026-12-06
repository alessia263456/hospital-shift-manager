# Production deployment

Milestone 1 deploys the current frontend and database-aware API health route to
`https://grafic-smart.me`. Authentication and hospital workflows remain out of
scope; the M2 login and authenticated smoke checks are intentionally pending.

## Release flow

Pull requests run the existing backend, frontend and ledger checks but do not
publish images or connect to Lightsail. A push to `main` publishes these private
images, each tagged with that exact 40-character commit SHA:

- `ghcr.io/alessia263456/hospital-shift-manager-backend:<sha>`
- `ghcr.io/alessia263456/hospital-shift-manager-frontend:<sha>`

The deploy job starts only after all three CI jobs and image publication succeed.
GitHub concurrency serializes production deployments. The host pulls both images,
runs `php artisan migrate --force`, updates Compose services, then the job checks
the public homepage and database-aware `/health` endpoint. A failed migration
stops before service update. The database volume is retained across releases.

## AWS Lightsail setup

Perform these steps manually. Keep the existing administrator SSH session open
until a second administrator login and Lightsail browser SSH have both succeeded.
Back up each configuration file before changing it. Never run `docker compose
down -v` on production.

1. Inspect `/etc/ssh/sshd_config`, its included drop-ins, `sshd -T`, active users,
   authorized keys, and how Lightsail browser SSH is authorized. Confirm the
   administrator has a working public key. Back up the SSH config.
2. Before deploying the files below, back up the current server Caddyfile and
   `docker-compose.prod.yml`. Confirm the existing Caddy data and config volume
   names. The Compose file uses `hospital-shift-manager_caddy_data` and
   `hospital-shift-manager_caddy_config`; change those external volume names only
   if the already-inspected host uses different names. Keep the same Compose
   project name and preserve both existing certificate volumes.
3. Install `docker-compose.prod.yml` and `Caddyfile` at
   `/home/ubuntu/hospital-shift-manager/`, root-owned and readable by Docker.
   Install `deploy/postgres-init-app-role.sh` at the matching path, root-owned
   and executable by the Postgres entrypoint.
   Keep the existing Caddy service, ports 80/443, certificate/config volume data,
   HTTPS behavior and `www` to apex redirect. The new Caddyfile routes `/` to the
   frontend and `/api/*` and `/health` to Laravel. Its CSP permits same-origin
   assets and API requests, plus `wss://grafic-smart.me` for future Reverb; the
   HSTS header applies to the HTTPS apex site.
4. Create a dedicated deployment user and an ED25519 key pair. Install only the
   public key in that account's `authorized_keys`. Use this forced-command entry
   (replace the public key text with the generated key):

   ```text
   command="sudo -n /usr/local/sbin/p47-deploy",no-agent-forwarding,no-port-forwarding,no-pty,no-user-rc,no-X11-forwarding ssh-ed25519 AAAA... github-actions-deploy
   ```

   The command is fixed. The account must not belong to the Docker group and must
   not have a general shell or broad sudo permission. Add a sudoers rule using
   `visudo` that permits only `/usr/local/sbin/p47-deploy` without a password and
   preserves `SSH_ORIGINAL_COMMAND` for that command. Install
   `deploy/lightsail-deploy.sh` there as root-owned, mode `0755`. Configure the
   authorized-key forced command and sudo rule together so the SHA supplied by
   SSH reaches the script as `SSH_ORIGINAL_COMMAND`.
5. In an included SSH drop-in, set `PubkeyAuthentication yes`,
   `PasswordAuthentication no`, `KbdInteractiveAuthentication no`, and
   `PermitRootLogin no`. Validate with `sshd -t` and inspect the effective values
   with `sshd -T` before reloading. Keep the current session open. Test a new
   administrative key login and Lightsail browser SSH before closing it.
6. Add public TCP 22 in the Lightsail firewall while preserving the existing
   administrative SSH and browser access. Keep ports 80 and 443 open. This public
   rule is required for standard GitHub-hosted runner egress; the deployment key
   remains forced-command-only.
7. Copy `.env.production.example` to `.env.production` on the host. Set a stable,
   generated `APP_KEY`; a strong `POSTGRES_PASSWORD` for the PostgreSQL
   initialization superuser; and a different strong `DB_PASSWORD` for
   `DB_USERNAME=shift_manager_app`. Set ownership to root and mode `0600`. The
   backend receives only the app role credentials; the admin credentials are
   used by PostgreSQL and its one-time init script. Required runtime settings
   include `APP_ENV=production`, `APP_DEBUG=false`,
   `APP_URL=https://grafic-smart.me`, `DB_HOST=postgres`, and
   `DB_CONNECTION=pgsql`. The init script grants the app role CONNECT and
   TEMPORARY on the database plus USAGE and CREATE on `public`, enough for Laravel
   migrations to own and manage their tables. It does not grant superuser,
   CREATEROLE or CREATEDB. The script runs only when PostgreSQL initializes an
   empty data directory. If the persistent database volume already contains a
   cluster, do not remove or reinitialize it. First confirm that the app role is
   absent and that existing application tables do not need ownership transfer;
   then run the same init script once against the live cluster:
   `docker compose --env-file .env.production -f docker-compose.prod.yml exec postgres /docker-entrypoint-initdb.d/10-create-app-role.sh`.
   If the role already exists or existing tables need ownership changes, stop and
   review the required in-place grants before deploying. Never put production
   values in GitHub variables, image build args, or the repository.
8. Verify the AWS cost alert exists and sends notifications to the project owner;
   configure it if absent.
9. After the first successful automated deployment, confirm that the existing
   certificate volumes are mounted and that HTTPS and the apex/`www` behavior
   remain healthy.

Before reloading SSH, run `sshd -t`. Do not close the active administrator
connection until both alternate access paths have been tested.

## GitHub setup

In the repository's **Settings → Secrets and variables → Actions**:

- Secret `LIGHTSAIL_DEPLOY_KEY`: the private ED25519 deployment key.
- Variable `LIGHTSAIL_HOST`: `16.16.23.193`.
- Variable `LIGHTSAIL_DEPLOY_USER`: the dedicated deployment account name.
- Variable `LIGHTSAIL_KNOWN_HOSTS`: the pinned SSH host-key line whose fingerprint
  was verified for this Lightsail host. Do not fetch or trust a key dynamically
  in the workflow.

The workflow uses its short-lived `GITHUB_TOKEN` for GHCR. Grant this repository
access to both private packages in GitHub Packages settings. The workflow needs
`packages: write` for publication and the server token needs package read access.
No production application secret is stored in GitHub Actions.

## Review before merging

Security review: confirm both build contexts exclude local environment files,
production image defaults disable debug mode, the environment file stays on the
host with mode `0600`, PostgreSQL has no published port and is reachable only on
the internal database network, the volume is persistent, Caddy retains existing
certificates/HTTPS/redirects, deployment is SHA-validated and serialized, and
the temporary GHCR Docker config is removed on all exit paths. Confirm migrations
run before `up -d` and credentials are not logged.

Test review: require green backend, frontend and ledger CI; Compose config
validation; production image builds; PostgreSQL init-role permission checks;
Caddy config validation and header checks; shell syntax checks; smoke script PASS
and FAIL behavior; workflow gating review; successful automated post-deployment
smoke checks; and matching deployed image SHA. Do not describe a pending live
check as passing.

### Review evidence for this branch (2026-12-06)

Repository security review verified these controls: both Docker build contexts
exclude environment files and common credential material; the Laravel image sets
production mode with debug disabled; production Compose forces the approved app
environment and URL and requires nonempty app/database secrets; backend
containers receive only the non-superuser app credentials; PostgreSQL has no
published port and uses a persistent volume on the internal database network; the
init script creates a non-superuser role with migration permissions; migrations
run before `up -d`; Caddy sets CSP/HSTS; the SSH client uses strict host-key
checking; the server command validates a 40-character SHA; and temporary GHCR
credentials are removed by an exit trap. A fresh PostgreSQL 18 permission check
confirmed the app role has no superuser, role-creation or database-creation
privilege and can create, alter and drop its migration tables. Caddy 2.10.2
accepted the updated Caddyfile. Composer's locked dependency audit reported no
advisories; the frontend install audit reported zero vulnerabilities.
Actual SSH settings, key restrictions, ownership/modes, Lightsail firewall, GHCR
package access, cost alert, certificate continuity, live response headers and
database restart persistence remain unverified until the approved manual setup.

The first normal Compose PHPUnit run returned HTTP 503 because
`backend/phpunit.xml` hardcoded `DB_HOST=127.0.0.1`, which is not the PostgreSQL
service from a backend container on a bridge network. The fixed host entry was
removed so the test runner uses its environment: Compose supplies `postgres`,
and the unchanged GitHub Actions workflow supplies `127.0.0.1`. The documented
direct PHPUnit invocation passed on the normal Compose bridge: `OK (2 tests,
5 assertions)`. The health route and assertions were not weakened or changed.

Other Lab 2 checks: same-origin routing needs no cross-origin allowlist and no
permissive CORS headers are added. Reverb stream privacy, session protections,
authentication rate limits, and hospital database concurrency controls remain
M2 or hospital-feature work; no such feature is deployed in M1.

Test review: frontend typecheck, lint, `/tmp` build, both production image builds,
production Compose model validation, shell syntax, ledger lint, Caddy parsing,
the backend image's `/health` route listing, Nginx config validation, Composer
audit (no advisories), frontend install audit (zero vulnerabilities), and the
smoke script's simulated healthy/unavailable cases passed. The unchanged backend
PHPUnit suite also passed against PostgreSQL on the ordinary Compose bridge:
`OK (2 tests, 5 assertions)`. Its first attempt returned 503 because the M0
`backend/phpunit.xml` hardcoded `DB_HOST=127.0.0.1`; that setting now comes from
the runner environment, leaving the CI workflow's host address intact. No
assertion or health endpoint was changed, and host networking was not used. The
separate database role permission check used PostgreSQL 18 with tmpfs storage. No existing named
database volume was deleted.

Outside the sandbox, DNS resolved `grafic-smart.me` to `16.16.23.193`. The
homepage and `/health` both returned HTTP 200 with the pre-deployment body
`Hospital Shift Manager is live!`; the M1 smoke script correctly rejected both.
`www.grafic-smart.me` redirected once to the apex HTTPS URL. CI has not run for
this branch, and no deployed image SHA is available. The feature branch can be
pushed after approval for independent GitHub Actions verification; its workflow
conditions will skip GHCR publication and deployment because it is not `main`.

## Recovery

The database volume is `hospital-shift-manager_postgres_data`; never remove it to
roll back an image. Set the prior known-good SHA in the fixed deployment command
only through the deployment operator's approved procedure. Image rollback does
not reverse database migrations. Before any schema recovery, take a manual
`pg_dump` and follow the database restore procedure; migration-specific recovery
may require restoring that dump as well as selecting the prior image. Keep the
existing Caddy certificate volumes intact during recovery.
