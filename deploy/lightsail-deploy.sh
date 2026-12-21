#!/bin/sh
set -eu

APP_DIR=/home/ubuntu/hospital-shift-manager
PREPARED_DIR="$APP_DIR/m1-prepared"
COMPOSE_FILE="$PREPARED_DIR/docker-compose.prod.yml"
ENV_FILE="$APP_DIR/.env.production"
M0_BACKUP_DIR=/root/p47-m1-prep-backup-20261206T114944Z
SHA=${SSH_ORIGINAL_COMMAND:-}
GHCR_USERNAME=
DOCKER_CONFIG_DIR=
FIRST_M1_ACTIVATION=0
CADDY_ACTIVATION_ATTEMPTED=0

fail() {
    printf '%s\n' "Deployment failed: $*" >&2
    exit 1
}

cleanup() {
    if [ -n "$DOCKER_CONFIG_DIR" ]; then
        rm -rf "$DOCKER_CONFIG_DIR"
    fi
}

compose() {
    IMAGE_TAG="$SHA" docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" -p hospital-shift-manager "$@"
}

restore_welcome() {
    [ "$FIRST_M1_ACTIVATION" -eq 1 ] || return 1
    [ -r "$M0_BACKUP_DIR/docker-compose.prod.yml" ] || return 1
    [ -r "$M0_BACKUP_DIR/Caddyfile" ] || return 1

    docker compose -f "$M0_BACKUP_DIR/docker-compose.prod.yml" -p hospital-shift-manager up -d caddy || return 1
    welcome=$(curl --fail --silent --show-error --max-time 20 https://grafic-smart.me/) || return 1
    [ "$welcome" = 'Hospital Shift Manager is live!' ] || return 1
    printf '%s\n' 'PASS rollback (existing welcome page and HTTPS restored)'
}

handle_signal() {
    signal_status=$1
    if [ "$FIRST_M1_ACTIVATION" -eq 1 ] && [ "$CADDY_ACTIVATION_ATTEMPTED" -eq 1 ]; then
        restore_welcome || true
    fi
    exit "$signal_status"
}

wait_for_healthy() {
    service=$1
    container_id=$(compose ps -q "$service")
    [ -n "$container_id" ] || fail "$service container was not created"

    attempt=0
    while [ "$attempt" -lt 60 ]; do
        health_status=$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$container_id" 2>/dev/null || true)
        case "$health_status" in
            healthy)
                printf 'PASS service-health (%s)\n' "$service"
                return 0
                ;;
            unhealthy)
                fail "$service health check failed"
                ;;
        esac
        attempt=$((attempt + 1))
        sleep 5
    done
    fail "$service did not become healthy"
}

verify_live_application() {
    homepage=$(curl --fail --silent --show-error --max-time 20 https://grafic-smart.me/) || return 1
    printf '%s' "$homepage" | grep -Fq '<title>Hospital Shift Manager</title>' || return 1
    printf '%s' "$homepage" | grep -Fq '/assets/' || return 1
    printf '%s\n' 'PASS public-homepage'

    health=$(curl --fail --silent --show-error --max-time 20 https://grafic-smart.me/health) || return 1
    [ "$health" = '{"status":"ok"}' ] || return 1
    printf '%s\n' 'PASS public-database-health'

    headers=$(curl --fail --silent --show-error --max-time 20 --dump-header - --output /dev/null https://grafic-smart.me/) || return 1
    printf '%s\n' "$headers" | tr -d '\r' | grep -Fqi 'Strict-Transport-Security: max-age=31536000' || return 1
    printf '%s\n' "$headers" | tr -d '\r' | grep -Fqi "Content-Security-Policy: default-src 'self';" || return 1
    printf '%s\n' "$headers" | tr -d '\r' | grep -Fqi 'wss://grafic-smart.me' || return 1
    printf '%s\n' 'PASS https-security-headers (HSTS, CSP)'

    www_redirect=$(curl --silent --show-error --max-time 20 --output /dev/null --write-out '%{http_code}|%{redirect_url}' https://www.grafic-smart.me/) || return 1
    [ "$www_redirect" = '301|https://grafic-smart.me/' ] || return 1
    printf '%s\n' 'PASS www-redirect'
}

trap cleanup EXIT
trap 'handle_signal 129' HUP
trap 'handle_signal 130' INT
trap 'handle_signal 143' TERM

case "$SHA" in
    "") fail "missing commit SHA" ;;
    *[!0-9a-f]* ) fail "commit SHA must contain only lowercase hexadecimal characters" ;;
esac
[ "${#SHA}" -eq 40 ] || fail "commit SHA must be 40 characters"
[ -r "$COMPOSE_FILE" ] || fail "prepared production Compose file is unavailable"
[ -r "$PREPARED_DIR/Caddyfile" ] || fail "prepared production Caddyfile is unavailable"
[ -x "$PREPARED_DIR/deploy/postgres-init-app-role.sh" ] || fail "prepared PostgreSQL role-init script is unavailable"
[ -r "$ENV_FILE" ] || fail "production environment file is unavailable"

caddy_container=$(docker ps -q --filter label=com.docker.compose.project=hospital-shift-manager --filter label=com.docker.compose.service=caddy | sed -n '1p')
[ -n "$caddy_container" ] || fail "existing Caddy container is unavailable"
caddy_config_source=$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/etc/caddy/Caddyfile"}}{{.Source}}{{end}}{{end}}' "$caddy_container")
case "$caddy_config_source" in
    "$APP_DIR/Caddyfile"|"$M0_BACKUP_DIR/Caddyfile")
        FIRST_M1_ACTIVATION=1
        [ -r "$M0_BACKUP_DIR/docker-compose.prod.yml" ] || fail "welcome-page rollback Compose backup is unavailable"
        [ -r "$M0_BACKUP_DIR/Caddyfile" ] || fail "welcome-page rollback Caddyfile backup is unavailable"
        ;;
    "$PREPARED_DIR/Caddyfile")
        FIRST_M1_ACTIVATION=0
        ;;
    *) fail "active Caddy configuration source is unexpected" ;;
esac

IFS= read -r GHCR_USERNAME || fail "missing GHCR username on standard input"
printf '%s\n' "$GHCR_USERNAME" | grep -Eq '^[A-Za-z0-9._-]+(\[bot\])?$' || fail "invalid GHCR username"
IFS= read -r GHCR_TOKEN || fail "missing temporary GHCR token on standard input"
[ -n "$GHCR_TOKEN" ] || fail "empty temporary GHCR token"

DOCKER_CONFIG_DIR=$(mktemp -d)
chmod 700 "$DOCKER_CONFIG_DIR"
export DOCKER_CONFIG="$DOCKER_CONFIG_DIR"
printf '%s' "$GHCR_TOKEN" | docker login ghcr.io --username "$GHCR_USERNAME" --password-stdin >/dev/null
unset GHCR_TOKEN

cd "$APP_DIR"
compose config --quiet

postgres_container=$(compose ps -q postgres)
[ -n "$postgres_container" ] || fail "prepared PostgreSQL service is not running"
postgres_health=$(docker inspect --format '{{.State.Health.Status}}' "$postgres_container" 2>/dev/null || true)
[ "$postgres_health" = healthy ] || fail "PostgreSQL is not healthy"
compose exec -T postgres sh -eu -c 'pg_isready -U "$POSTGRES_USER" -d "$POSTGRES_DB"' >/dev/null || fail "PostgreSQL connectivity check failed"
printf '%s\n' 'PASS postgres-connectivity'

compose pull backend frontend reverb solver
compose images
compose run --rm --no-deps backend php artisan migrate --force

# Keep the existing Caddy welcome page in service while the app services start.
compose up -d --no-deps solver backend reverb frontend
wait_for_healthy solver
wait_for_healthy backend
wait_for_healthy reverb
wait_for_healthy frontend

backend_health=$(compose exec -T backend php -r '$response = @file_get_contents("http://127.0.0.1/health"); if ($response !== "{\"status\":\"ok\"}") { exit(1); } echo $response;') || fail "backend database-health check failed"
[ "$backend_health" = '{"status":"ok"}' ] || fail "backend database-health response was unexpected"
frontend_html=$(compose exec -T frontend sh -c 'wget -qO- http://127.0.0.1/') || fail "frontend response check failed"
printf '%s' "$frontend_html" | grep -Fq '<title>Hospital Shift Manager</title>' || fail "frontend HTML did not identify the application"
printf '%s' "$frontend_html" | grep -Fq '/assets/' || fail "frontend HTML did not contain built assets"
unset frontend_html
printf '%s\n' 'PASS internal-application-health'

# Replace the running Caddy container only after both app services are healthy.
CADDY_ACTIVATION_ATTEMPTED=1
if ! compose up -d --no-deps caddy; then
    if [ "$FIRST_M1_ACTIVATION" -eq 1 ] && restore_welcome; then
        fail "Caddy activation failed; existing welcome page was restored"
    fi
    fail "Caddy activation failed"
fi

attempt=0
while [ "$attempt" -lt 15 ]; do
    if verify_live_application; then
        break
    fi
    attempt=$((attempt + 1))
    sleep 2
done
if [ "$attempt" -eq 15 ]; then
    if [ "$FIRST_M1_ACTIVATION" -eq 1 ] && restore_welcome; then
        fail "public verification failed; existing welcome page was restored"
    fi
    fail "public verification failed"
fi

printf 'Deployed %s\n' "$SHA"
