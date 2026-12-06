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
It targets the GitHub `production` Environment. GitHub pauses the job for the
required owner approval before any deployment-job step runs, including checkout,
SSH setup or use of the deployment key. CI and GHCR publication remain automatic
on trusted pushes to `main`; neither job uses the Environment gate. GitHub
concurrency serializes production deployments.

For the first production release, keep the required reviewer configured until
the Environment-gated deployment succeeds and the owner verifies the live site,
database-aware health check, deployed image SHA and preserved HTTPS behavior.
Then remove the required reviewer from the `production` Environment protection
rules. Keep its allowed deployment branch restricted to `main`. With the reviewer
rule removed, later successful CI and GHCR publication on trusted `main` pushes
continue directly to deployment without a manual approval.

## AWS Lightsail setup

### Setup status · 2026-12-06

The dedicated `p47deploy` account, root-controlled authorized key, forced
   deployment command, narrow sudo rule and SSH restrictions are installed. Effective
SSH policy and protected path ownership were checked. A fresh `ubuntu` SSH login
with sudo succeeded; the project owner separately confirmed Lightsail browser SSH
opens a new `ubuntu` session. The administrator session remains available.

The owner changed the Lightsail IPv4 SSH rule to TCP 22 from `0.0.0.0/0` for
standard GitHub-hosted runners. HTTP TCP 80 and HTTPS TCP 443 remain public on
IPv4/IPv6; the IPv6 firewall is unchanged, and Lightsail browser SSH access was
preserved. The deployment SSH check below confirmed the rule reaches the
restricted account. This opens SSH attempts to all IPv4 sources; GitHub-hosted
runner ranges are numerous and unsuitable for a stable narrow allowlist. The
installed key-only and forced-command restrictions remain required.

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
   preserves `SSH_ORIGINAL_COMMAND` for that command. Install the reviewed
   `deploy/lightsail-deploy.sh` as `/usr/local/sbin/p47-deploy`, root-owned,
   mode `0755`. Configure the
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
8. **Verified 2026-12-06:** the existing “My Zero-Spend Budget” is US$1.00, actual
   spending is US$0.00, and its actual-cost alert triggers above US$0.01. The
   email recipient is verified. No additional budget is needed. This satisfies
   the Lab 2 cost-alert requirement; retain this evidence and recheck the budget
   if the AWS account or alert configuration changes.
9. After the first successful automated deployment, confirm that the existing
   certificate volumes are mounted and that HTTPS and the apex/`www` behavior
   remain healthy.

Before reloading SSH, run `sshd -t`. Do not close the active administrator
connection until both alternate access paths have been tested.

## GitHub setup

### Production Environment gate · verified 2026-12-06

Read-only GitHub API inspection confirmed the repository Environment `production`
has required reviewer `alessia263456`, `prevent_self_review=false`, no wait timer,
and `can_admins_bypass=false`. Its branch policy allows selected branches only;
the selected branch is `main`. Read-only listings of Environment secret and
variable names returned empty lists; no values were requested. The settings match
the owner's manual verification.

The `deploy` job references this Environment, so GitHub waits for reviewer
approval before running that job. The `publish` job has no Environment reference
and continues publishing SHA-tagged images automatically after CI on `main`.
Keep the required reviewer through the first successful deployment and live
verification described above, then remove that reviewer rule so later trusted
pushes to `main` deploy automatically. Keep the `main` deployment-branch rule.

### Production server preparation · completed 2026-12-06

Before preparation, the read-only inspection found only the M0 Caddy container,
the two existing Caddy volumes, and no PostgreSQL volume or `.env.production`.
The current Caddy and Compose files were backed up, along with the role-init
script, under `/root/p47-m1-prep-backup-20261206T114944Z` (root-owned mode
`0700`). Existing certificate/config volumes were preserved. No unexpected
database data or volumes were found.

To keep the live welcome page and HTTPS routing in service, the reviewed M1
configuration is installed root-owned under
`/home/ubuntu/hospital-shift-manager/m1-prepared/`: `docker-compose.prod.yml` and
`Caddyfile` mode `0644`; `deploy/postgres-init-app-role.sh` mode `0755`. These
are prepared files, separate from the active M0 `Caddyfile` and Compose file.
The temporary private staging directory was removed after installation.

The production environment file now exists at
`/home/ubuntu/hospital-shift-manager/.env.production`, owned by `root:root` with
mode `0600`. The owner-approved process generated a stable Laravel `APP_KEY` and
distinct random 256-bit PostgreSQL initialization and application-role
passwords on the server. Their values were not printed, copied to GitHub, or
recorded in this repository.

Only PostgreSQL was started from the prepared Compose file. The new persistent
volume `hospital-shift-manager_postgres_data` was created and is mounted at
`/var/lib/postgresql`; the container health check reports healthy. The init
script created `shift_manager_app`. Live checks found `rolsuper`, `rolcreaterole`,
and `rolcreatedb` all false; CONNECT/TEMPORARY and public-schema USAGE/CREATE are
granted. The app role successfully created, altered and dropped a test table,
while attempts to create a role or database were rejected. PostgreSQL is attached
only to the internal `hospital-shift-manager_database` network and has no
published port. No backend or frontend container was started; no existing volume
was removed.

The prepared Compose model passed `docker compose config --quiet`; the prepared
Caddyfile passed Caddy validation. The active M0 Caddy/Compose files still match
their backups. The live apex HTTPS response remains HTTP 200 with certificate
verification successful, and `www.grafic-smart.me` returns HTTP 301 to the apex.
The M0 welcome page remains active. The M1 routing file has not replaced or been
loaded by Caddy; no application image was pulled or deployed.

## First application deployment sequence

The deployment command uses
`/home/ubuntu/hospital-shift-manager/m1-prepared/docker-compose.prod.yml`, matching
the files installed during server preparation. The prepared Compose file resolves
its Caddyfile and role-init bind mounts relative to `m1-prepared/`; the active M0
Compose file and welcome Caddyfile remain untouched until the activation step.

1. A merge to `main` runs backend, frontend and ledger CI. Only after all three
pass does `publish` build and push both private GHCR images tagged with that
merge commit's exact `GITHUB_SHA`.
2. `deploy` needs successful publication and targets the `production` Environment.
GitHub pauses the job before its steps until `alessia263456` approves. At this
point images are published, but no SSH connection or server deployment has run.
3. After approval, the root-owned deployment command validates the SHA, receives
the GHCR username/token over SSH standard input, validates the prepared Compose
model, and confirms the existing PostgreSQL service is healthy and accepts
connections.
4. It pulls only the backend and frontend images tagged with that SHA. It runs
`php artisan migrate --force` as a one-off backend container before starting the
long-running application containers. A migration failure exits while the M0
Caddy welcome page is still serving.
5. It starts backend and frontend without starting or replacing Caddy. Compose
health checks wait for the backend's database-aware `/health` route and the
frontend's HTTP response. The deployment command also checks the backend health
JSON and frontend HTML/assets directly inside their containers.
6. Only after both app services are healthy does it run
`compose up -d --no-deps caddy`. Caddy then uses the prepared M1 Caddyfile and
the existing external certificate/config volumes. The deployment command has
already checked both services explicitly; the Compose file also declares their
health dependencies for a full-stack start.
7. The command checks the public application HTML, database-aware
`https://grafic-smart.me/health`, TLS verification, HSTS, CSP (including the
Reverb WSS origin), and the `www` to apex HTTP 301 redirect. The workflow then
runs `scripts/smoke.sh` externally for a second homepage and database-health
check.

For the first activation, the deployment command recognizes the existing M0
Caddy mount and retains the verified backup directory
`/root/p47-m1-prep-backup-20261206T114944Z`. If Caddy activation or the public
checks fail, it re-applies only the backed-up M0 Caddy service and confirms the
welcome response over HTTPS. This does not remove PostgreSQL, application
containers, the new PostgreSQL data volume, or either Caddy volume. Failures
before Caddy activation leave the welcome page in place. Database migrations are
not automatically reversed; the database volume remains available for review.

The forced command `/usr/local/sbin/p47-deploy` was updated on 2026-12-06 with
the reviewed repository script (SHA-256
`ee9eeb02cdfcfe260de64dc98c9c1ad1a95c3e455d4744790a13ff54374d25a2`), root-owned
mode `0755`. The old command is backed up at
`/root/p47-deploy-command-backup-20261206T130514Z/p47-deploy` in a root-only
mode-`0700` directory. The installed script uses
`/home/ubuntu/hospital-shift-manager/m1-prepared/docker-compose.prod.yml`.
`p47deploy` cannot write the command or its parent directories. The root-owned
authorized key and narrow sudoers rule are unchanged; `visudo -c` passed.

The restricted `p47deploy` SSH key was tested with an invalid SHA. It exited 1
with the SHA-validation error before the script could read GHCR input or execute
Compose. Container IDs and the Caddy/PostgreSQL volume list were unchanged. The
rollback Compose model contains only the Caddy service and the two existing
external Caddy volumes; its `up -d caddy` command passed a Compose dry-run and
the PostgreSQL volume remained present. No application deployment or migration
has run, and the M0 Caddy config is still active.

### Remaining production rollout steps

The server-script update is complete. Remaining steps are PR review and merge
approval, green CI, first GHCR publication and private-package access verification.
Only after those are ready should you approve the paused GitHub Environment job
to start the first application deployment. Keep the reviewer configured through
live verification. After successful verification, compare the deployed image SHA
and verify Caddy certificate continuity. Do not remove any volumes or run
`docker compose down -v`.

In the repository's **Settings → Secrets and variables → Actions**:

- Secret `LIGHTSAIL_DEPLOY_KEY`: the private ED25519 deployment key.
- Variable `LIGHTSAIL_HOST`: `16.16.23.193`.
- Variable `LIGHTSAIL_DEPLOY_USER`: `p47deploy`.
- Variable `LIGHTSAIL_KNOWN_HOSTS`:
  `16.16.23.193 ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIB0O1lbR3KOc9kPc4mJTy15BXM9NOUGVUUQXeccEuNhw`.
  Its verified fingerprint is `SHA256:f+pF3bPHB7zokAXmt+FGeVI3JON9m9tFIs/kgdI/gwg`.
  Do not fetch or trust a key dynamically in the workflow. Never paste the private
  deployment key into the repository, a log, or chat.

Before owner configuration, read-only inspection found zero repository Actions
secrets and variables. After configuration, read-only checks confirmed all four
entries and verified the three variable values. The secret value was not read.
Actions is enabled, all actions are allowed, and default workflow permissions are
read-only. The workflow's `publish` and `deploy` jobs explicitly request
`packages: write` and `packages: read`, respectively. The existing CLI login
worked outside the Codex sandbox; listing packages failed because its current
token lacks `read:packages`. Do not treat that scope error as failed
authentication or generate another token for this check.

PR #2 has not been merged, and the M1 `publish` job only runs on `main`, so the
workflow has not yet created GHCR images. Packages may not exist until the first
successful main publication. After publication, confirm both package names are
private and that the workflow can publish and pull them. If explicit **Manage
Actions access** is needed, grant this repository write access so the publish job
and deploy job can use their scoped `GITHUB_TOKEN`. GitHub warns that granting a
public repository access to private packages may allow forks to access them;
review the package's access behavior before adding an explicit grant. No
production application secret belongs in GitHub Actions.

Read-only verification on 2026-12-06 confirmed all four deployment entries exist.
The three variable values matched the documented host, account and pinned host
key. The secret value was not read or displayed. A connection using the existing
deployment key and that pinned host key was rejected for an invalid SHA before
deployment work began. GitHub reports the `main` branch is unprotected; the
repository owner is the only direct collaborator with push permission. The
workflow itself gates publication and deployment on push to `main` and successful
upstream jobs, but does not require a pull request. Direct owner pushes can bypass
PR review. Decide whether this repository policy is sufficient before merging.
Actions also allows all action sources and does not require full-SHA action
pinning; the workflow's job-level token permissions remain narrowly scoped.
GHCR package listing is not verified: the existing CLI login lacks `read:packages`;
no token was refreshed or generated.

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
GHCR package access, certificate continuity, live response headers and database
restart persistence remain unverified until the approved manual setup. The owner
verified the AWS cost alert on 2026-12-06: the existing “My Zero-Spend Budget” is
US$1.00, actual spend is US$0.00, the actual-cost threshold is above US$0.01 and
the email recipient is verified.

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
