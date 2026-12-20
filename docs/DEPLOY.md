# Production deployment

## Credential exposure incident · 2026-12-06

During production Compose verification, output exposed the PostgreSQL superuser
password and Laravel application database password. Both were treated as
compromised and rotated in place after read-only state checks. Two independent
256-bit passwords were generated on Lightsail; PostgreSQL 18 `psql \password`
received them through non-TTY stdin, hashed them client-side, and did not send
cleartext passwords to SQL logs. Session logging was suppressed during the role
updates. `.env.production` was atomically updated and remains `root:root` mode
`0600`, with the existing `APP_KEY` preserved.

PostgreSQL was recreated to refresh its container environment from the updated
env file; the existing `hospital-shift-manager_postgres_data` volume remained
mounted. Both roles passed TCP authentication checks without displaying
credentials. The backend was recreated with the new app-role password; its
container health and database-aware health route passed. The public schema still
contained nine tables. Caddy and frontend were untouched, both existing Caddy
volumes remain, and the M0 welcome page continued to return HTTPS 200. At the
time of rotation verification, no M1 routing activation or deployment retry had
run. A prior rotation preflight stopped before generating credentials because
of a boolean-format check mismatch; read-only checks confirmed no production
change from that attempt.

Prevention: never emit unfiltered production `docker compose config` output or
inspect container environment values; use `docker compose config --quiet`,
root-only credential handling, and status-only verification that excludes
credential material.

## First M1 activation verification · 2026-12-06

After rotation, the prepared Compose file was backed up in a root-only,
timestamped directory and replaced with the exact `docker-compose.prod.yml` from
main commit `94c47b47d887253c7538a002201233e0bc1f0819`. The server and repository SHA-256
checksums matched; the file remained `root:root` mode `0644`. Secret-safe
`docker compose config --quiet` validation passed, and the relative Caddyfile
and PostgreSQL init-script paths resolved to the prepared directory. Existing
PostgreSQL and Caddy volumes were confirmed before and after deployment.

GitHub Actions run `47654130686`, rerun attempt 4, passed through the existing
`production` Environment reviewer gate and deployed the same SHA. Both GHCR
images pulled successfully. `php artisan migrate --force` completed with
“Nothing to migrate.” Backend and frontend health checks passed before Caddy was
recreated. The running backend and frontend images both use the requested SHA.
Live HTTPS checks passed for the application homepage, database-aware `/health`,
HSTS, CSP, and the `www` redirect to the apex domain. The external smoke script
passed homepage and database-health checks. PostgreSQL and both Caddy volumes
remain; no volume was removed. M1 Caddy routing is active. The deployment script's
cleanup trap removed its temporary GHCR Docker configuration, and a post-run
server check confirmed no temporary GHCR auth config remained.

Milestone 1 deploys the current frontend and database-aware API health route to
`https://grafic-smart.me`. Authentication and hospital workflows remain out of
scope; the M2 login and authenticated smoke checks are intentionally pending.

## Release flow

Pull requests run five CI jobs: `backend`, `frontend`, `solver`,
`solver-integration`, and `ledger`. They do not publish images or connect to
Lightsail. After all five jobs pass, a push to `main` publishes these three
private images, each tagged with that exact 40-character commit SHA:

- `ghcr.io/alessia263456/hospital-shift-manager-backend:<sha>`
- `ghcr.io/alessia263456/hospital-shift-manager-frontend:<sha>`
- `ghcr.io/alessia263456/hospital-shift-manager-solver:<sha>`

The deploy job starts only after all five CI jobs and image publication succeed.
It targets the GitHub `production` Environment, which is restricted to `main` but
has no required reviewer. The workflow therefore deploys automatically after
successful publication. GitHub concurrency serializes production deployments.
CI, SHA-tagged GHCR publication and deployment run automatically for eligible
pushes to `main`; pull requests and failed CI do not publish or deploy.

**Current state (verified 2026-12-06):** the initial M1 release completed
through the production Environment approval gate, as recorded in the incident
and activation evidence at the top of this document. The owner later removed
the required reviewer. Read-only GitHub API verification confirmed the
Environment has no reviewer protection rule, administrator bypass is disabled,
and the only allowed deployment branch is `main`. Release control is retained
through the owner's process of reviewing and merging PRs. The repository's
`main` branch is not technically protected, so this review process is not
enforced by a branch protection rule; direct pushes to `main` can bypass it.

## Automatic deployment verification · 2026-12-06

PR #3 merged as `f10158981e10437d681142fbae7659b14cc7193d`. Main workflow run
[47670082923](https://github.com/alessia263456/hospital-shift-manager/actions/runs/47670082923)
passed backend, frontend and ledger CI, published both SHA-tagged GHCR images,
and deployed automatically without manual Environment approval. The production
deployment reported “Nothing to migrate”; PostgreSQL, backend and frontend were
healthy, and both application containers ran the merge SHA. The deploy sequence
waited for backend and frontend health before activating Caddy. External checks
passed for the public HTTPS homepage and database-aware `/health`; HSTS, CSP and
the `www` redirect also passed. PostgreSQL remained healthy with its existing
persistent volume mounted.

## D-052 acceptance provisioning deployment · 2026-12-10

PR #9 merged as `fb4ec7225bfb416691e7efbc61102d21de152227`. Main CI run
[48500457089](https://github.com/alessia263456/hospital-shift-manager/actions/runs/48500457089)
passed backend, frontend/Chromium, dependency audits and ledger checks, published
both SHA-tagged images, and deployed the merge SHA. The deploy job reported
healthy backend/frontend services, passed HTTPS headers and the `www` redirect,
and completed `scripts/smoke.sh`. An independent run of that smoke script also
passed homepage, PostgreSQL health, CSRF bootstrap (204) and anonymous protected
access (401).

D-052 adds `acceptance:provision-employee`,
`acceptance:provision-head-nurse`, `acceptance:provision-head-doctor` and
`acceptance:provision-admin` to the deployed source. A direct `artisan list`
query against the running container was not completed in this session because
no authorized `ubuntu` administrator SSH key was available; the GitHub deploy
key is restricted to its fixed deployment command. An authorized administrator
can verify the runtime command list and provision accounts interactively:

```sh
ssh -i <path-to-your-Lightsail-admin-private-key> ubuntu@16.16.23.193
cd /home/ubuntu/hospital-shift-manager
BACKEND_CID=$(sudo docker ps -q --filter label=com.docker.compose.project=hospital-shift-manager --filter label=com.docker.compose.service=backend)
BACKEND_IMAGE=$(sudo docker inspect --format '{{.Config.Image}}' "$BACKEND_CID")
IMAGE_TAG=${BACKEND_IMAGE##*:}
sudo env IMAGE_TAG="$IMAGE_TAG" docker compose --env-file .env.production -f m1-prepared/docker-compose.prod.yml -p hospital-shift-manager exec -T backend php artisan list --raw | grep '^acceptance:'
sudo env IMAGE_TAG="$IMAGE_TAG" docker compose --env-file .env.production -f m1-prepared/docker-compose.prod.yml -p hospital-shift-manager exec backend php artisan acceptance:provision-employee
sudo env IMAGE_TAG="$IMAGE_TAG" docker compose --env-file .env.production -f m1-prepared/docker-compose.prod.yml -p hospital-shift-manager exec backend php artisan acceptance:provision-head-nurse
sudo env IMAGE_TAG="$IMAGE_TAG" docker compose --env-file .env.production -f m1-prepared/docker-compose.prod.yml -p hospital-shift-manager exec backend php artisan acceptance:provision-head-doctor
sudo env IMAGE_TAG="$IMAGE_TAG" docker compose --env-file .env.production -f m1-prepared/docker-compose.prod.yml -p hospital-shift-manager exec backend php artisan acceptance:provision-admin
```

Use the administrator SSH key or Lightsail browser SSH as `ubuntu`; do not use
the restricted `p47deploy` key. The provisioning commands prompt for account
details and read the password without echo. Never put passwords in shell command
arguments, files in the repository or logs.

## Production shift-configuration initialization incident · 2026-12-14

PR #17 (`56ecb08c34ffed16ba62a5654556f9af1156017d`) delivered the Slice 3C
roster workspace and was deployed. The owner then reported that opening
**Necesar de personal** as Head Nurse returned HTTP 503 from
`GET /api/shift-definitions`. A read-only production diagnostic found all five
fixed shift definitions and their effective versions absent. Production runs
`php artisan migrate --force` and does not run `DatabaseSeeder`; the required
professional-role, qualification and shift reference rows had only been
initialized by seeders.

Migration `2026_12_14_000002_initialize_required_reference_data` closes this gap
for fresh and existing databases. It inserts only missing catalogue entries and
shift definitions, adds a baseline version only when a definition has no
versions, and leaves existing names, versions, staffing counts, staff and
schedules untouched. Existing `DatabaseSeeder` seeders remain safe to run after
migration: catalogue seeders now insert missing rows only, and the shift seeder
creates an initial version only when none exists. The migration's `down()` is
intentionally non-destructive and does not delete initialized data or later
customizations; rolling back application code therefore leaves reference data
available for a future migration or release. Its migration-cycle regression
uses PostgreSQL and the production `artisan migrate` command without running
seeders. Production deployment and verification are recorded below.

The initializer supplies all five approved defaults when absent: weekday
morning 07:00–15:00, weekday afternoon 15:00–23:00, weekday night 23:00–07:00,
weekend/holiday morning 07:00–19:00, and weekend/holiday night 19:00–07:00.

### Production resolution · 2026-12-14

PR #18 was merged as `2d44b09bd8b12a987f134ccaec03cde816dbda3b`. Main CI run
[49341601102](https://github.com/alessia263456/hospital-shift-manager/actions/runs/49341601102)
passed, published the SHA-tagged backend and frontend images, and deployed that
commit. Deployment ran
`2026_12_14_000002_initialize_required_reference_data` successfully before
service activation. Deployment health checks and independent production smoke
checks passed: homepage, database health (HTTP 200), CSRF bootstrap (204), and
anonymous protected API access (401). Production was verified at the merge
commit.

The staffing configuration modal now works in production. Authenticated
production acceptance reported by the owner: Employee passed; Head Nurse passed
including expanded Slice 3 endpoint/dialog checks; Admin passed; Head Doctor
automated sign-in failed because the temporary account password was incorrect.
The owner separately verified the Head Doctor role using an existing authorized
account and accepts that manual verification as an alternative. Automated
result: **3 passed, 1 failed, 0 skipped**. The failed Head Doctor case remains
failed and has not been counted as passed.

Remaining verification notes: direct inspection of production application
container logs was not completed. Main CI emitted a Node.js 20 deprecation
warning for `actions/checkout@v4` and `actions/setup-node@v4`; this is recorded
as a maintenance item. A local parallel Playwright run with four workers had
28 passed, 4 skipped and 4 timeout failures; the serial rerun had 32 passed and
4 production-account skips. Track this as a possible test-reliability issue,
not as a product failure or proof of a product regression.

Romanian public holidays are dynamic cached data loaded by
`HolidayCalendarService::ensureYear()` when the calendar requests a year; they
are not part of this static-reference migration. Hospital closure periods are
operational user data and are not initialized by default.

### Temporary production acceptance accounts

The four production acceptance accounts are intentionally retained during
prototype testing so the owner can manually exercise all four fixed application
roles. They are login-only accounts; they do not create employee or schedule
records. The four role-specific commands are intentionally separate, and each
asks for its password through a hidden prompt. The application stores only the
Argon2id password hash. No account password belongs in this repository, command
arguments, shell history, logs, GitHub Actions secrets, or pull-request workflows.

Use the four existing accounts for manual role checks. The interactive
`acceptance:provision-*` commands are for an explicitly authorized new account
only; use fictional `.invalid` email addresses and unique password-manager
passwords if such provisioning is approved. The commands create login rows only;
they do not create employees or schedule data. Run
`frontend/tests/production-acceptance.spec.ts` locally from a trusted
workstation with the values in environment variables. Do not place
production credentials in GitHub repository/organization secrets or expose them
to pull-request workflows. The Head Nurse case reads shift definitions, the
current roster and closure periods, and opens the staffing and closure dialogs;
it does not submit forms or make state-changing API calls. The roster read may
populate the normal year-based holiday cache. Do not provision replacement
accounts during prototype testing.

Keep the four existing accounts available for manual prototype testing. Do not
delete, disable, or reprovision them during prototype verification. Before actual
hospital use, remove or convert them through the authorized account-management
procedure and verify the prototype credentials no longer grant access. This is a
handover prerequisite, not a pre-deployment requirement. Keep the corresponding
passwords in the owner's password manager only; do not record values here.

## Automatic deployment verification · 2026-12-20

Main commit `65ad4a5d4e414ab235cda9410e7f05341d1c0be0` deployed successfully in
workflow [50675949462](https://github.com/alessia263456/hospital-shift-manager/actions/runs/50675949462).
The `backend`, `frontend`, `solver`, `solver-integration` and `ledger` CI jobs
passed. The workflow then published the backend, frontend and solver images with
the exact commit SHA tag. The `deploy` job and its “Deploy exact commit image and
smoke check” step completed successfully.

This release includes the responsive DS-008 planning layout correction. It does
not include a December roster seed: production roster transfer remains a separate
D-046/DOD-03 operation requiring an explicit source-label-to-existing-employee
mapping. The December roster being published in the local development database
is not production-transfer evidence.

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
8. **Before applying the Slice 1 schema migration**, verify the target application
   database and current migration state, then provision PostgreSQL's `btree_gist`
   extension using the existing database administrator account. The Laravel
   application role intentionally has no database-level `CREATE` privilege and
   must not receive it for this migration. On the production host, the
   administrator can run:

   ```sh
   docker compose --env-file .env.production -f docker-compose.prod.yml exec -T postgres \
     sh -eu -c 'psql --set=ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" \
       -c "CREATE EXTENSION IF NOT EXISTS btree_gist;"'
   ```

   Confirm `current_database()` is the intended application database and that
   `btree_gist` appears in `pg_extension`. The product migration also uses
   `CREATE EXTENSION IF NOT EXISTS btree_gist`, so it safely continues when the
   administrator has already installed it. Do not change application-role
   privileges to make the migration create this extension.
9. **Verified 2026-12-06:** the existing “My Zero-Spend Budget” is US$1.00, actual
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

### Production Environment settings · verified 2026-12-06

Read-only GitHub API inspection confirmed the repository Environment `production`
has no required-reviewer protection rule and `can_admins_bypass=false`. Its
branch policy allows selected branches only, with `main` selected. Read-only
verification on 2026-12-06 confirmed these settings. Read-only listings of
Environment secret and variable names returned empty lists; no values were
requested.

The `deploy` job references this Environment, which preserves the `main`-only
deployment branch restriction without requiring manual Environment approval.
The `publish` job has no Environment reference and publishes SHA-tagged images
automatically after CI on `main`. The owner retains release control through PR
review and merge. The repository currently has no branch protection, so direct
owner pushes can bypass this process.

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
This paragraph records the predeployment state at the time of this preparation
inspection. It was superseded by the successful activation recorded at the top
of this document; the M0 welcome page is no longer the active route.

## Current application deployment sequence

The deployment command uses
`/home/ubuntu/hospital-shift-manager/m1-prepared/docker-compose.prod.yml`, matching
the files installed during server preparation. The prepared Compose file resolves
its Caddyfile and role-init bind mounts relative to `m1-prepared/`; the active M0
Compose file and welcome Caddyfile remain untouched until the activation step.

1. A push to `main` runs the five CI jobs listed above. Only after all five pass
does `publish` build and push the backend, frontend, and solver images tagged
with that commit's exact `GITHUB_SHA`.
2. `deploy` needs successful publication and targets the `production` Environment.
The `production` Environment is restricted to `main` and has no required reviewer;
eligible deployments proceed without a manual Environment approval. At this point
images are published, but no SSH connection or server deployment has run.
3. The root-owned deployment command validates the SHA, receives
the GHCR username/token over SSH standard input, validates the prepared Compose
model, and confirms the existing PostgreSQL service is healthy and accepts
connections.
4. It pulls all three images tagged with that SHA. It runs `php artisan migrate
--force` as a one-off backend container before starting the long-running
application containers. Migrations run in place against the existing persistent
PostgreSQL volume. The deployment command does not reset or seed the database.
5. It starts the solver, backend, and frontend without starting or replacing
Caddy. Compose health checks wait for all three services, including the
database-aware backend `/health` route and frontend HTTP response. The deployment
command also checks backend health JSON and frontend HTML/assets directly inside
their containers.
6. Only after the application services are healthy does it run
`compose up -d --no-deps caddy`. Caddy then uses the prepared M1 Caddyfile and
the existing external certificate/config volumes. The deployment command has
already checked both services explicitly; the Compose file also declares their
health dependencies for a full-stack start.
7. The command checks the public application HTML, database-aware
`https://grafic-smart.me/health`, TLS verification, HSTS, CSP (including the
Reverb WSS origin), and the `www` to apex HTTP 301 redirect. The workflow then
runs `scripts/smoke.sh` externally for a second homepage and database-health
check.

The published December 2026 roster remains a separate data-initialization task.
Do not run a roster seed as part of application deployment. When that transfer is
approved, prepare an explicit source-label-to-existing-employee mapping and run
`roster:seed-december-2026 <mapping.json>` as a separate, reviewed operation.
The production account and roster mapping details are not part of this release.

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

The following records the final read-only predeployment snapshot. The restricted
`p47deploy` SSH key was tested with an invalid SHA. It exited 1
with the SHA-validation error before the script could read GHCR input or execute
Compose. Container IDs and the Caddy/PostgreSQL volume list were unchanged. The
rollback Compose model contains only the Caddy service and the two existing
external Caddy volumes; its `up -d caddy` command passed a Compose dry-run and
the PostgreSQL volume remained present. No application deployment or migration
has run, and the M0 Caddy config is still active.

This was the predeployment state. It was superseded by the successful activation
and live verification recorded at the top of this document.

### Initial rollout checklist · historical snapshot

The following setup notes were written before the first merge and deployment.
They record the original manual GitHub configuration and verification sequence;
the initial deployment is complete as recorded above. Never remove any volumes
or run `docker compose down -v`.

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

At the initial setup inspection, PR #2 had not yet merged and no M1 GHCR images
had been published. The later main publication and deployment succeeded as
recorded above. If explicit **Manage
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
The existing CLI login lacks `read:packages`, so that login could not list
packages; no token was refreshed or generated. Workflow image pulls succeeded
during the initial deployment. The owner subsequently manually verified that
both packages are private and repository Actions access is granted. The scope
limitation applies only to package listing through that CLI login.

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
GHCR private visibility and
repository Actions access were manually verified by the owner; deployment pulls
also succeeded. Certificate continuity, live response headers and deployment access were later
verified during the initial M1 deployment recorded above. The owner verified
the AWS cost alert on 2026-12-06: the existing “My Zero-Spend Budget” is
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

Before the first M1 activation, DNS resolved `grafic-smart.me`. The M0 homepage
and `/health` returned HTTP 200 with the welcome-page body, and
the M1 smoke script correctly rejected them. `www.grafic-smart.me` redirected
once to the apex HTTPS URL. This was the pre-deployment baseline; the successful
M1 verification is recorded above.

## Recovery

The database volume is `hospital-shift-manager_postgres_data`; never remove it to
roll back an image. Set the prior known-good SHA in the fixed deployment command
only through the deployment operator's approved procedure. Image rollback does
not reverse database migrations. Before any schema recovery, take a manual
`pg_dump` and follow the database restore procedure; migration-specific recovery
may require restoring that dump as well as selecting the prior image. Keep the
existing Caddy certificate volumes intact during recovery.
