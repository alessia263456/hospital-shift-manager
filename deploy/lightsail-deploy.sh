#!/bin/sh
set -eu

APP_DIR=/home/ubuntu/hospital-shift-manager
COMPOSE_FILE="$APP_DIR/docker-compose.prod.yml"
ENV_FILE="$APP_DIR/.env.production"
SHA=${SSH_ORIGINAL_COMMAND:-}
GHCR_USERNAME=
DOCKER_CONFIG_DIR=

fail() {
    printf '%s\n' "Deployment failed: $*" >&2
    exit 1
}

cleanup() {
    if [ -n "$DOCKER_CONFIG_DIR" ]; then
        rm -rf "$DOCKER_CONFIG_DIR"
    fi
}

trap cleanup EXIT
trap 'exit 129' HUP
trap 'exit 130' INT
trap 'exit 143' TERM

case "$SHA" in
    "") fail "missing commit SHA" ;;
    *[!0-9a-f]* ) fail "commit SHA must contain only lowercase hexadecimal characters" ;;
esac
[ "${#SHA}" -eq 40 ] || fail "commit SHA must be 40 characters"
[ -r "$COMPOSE_FILE" ] || fail "production Compose file is unavailable"
[ -r "$ENV_FILE" ] || fail "production environment file is unavailable"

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
compose() {
    IMAGE_TAG="$SHA" docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" -p hospital-shift-manager "$@"
}

compose pull backend frontend
compose run --rm backend php artisan migrate --force
compose up -d --remove-orphans
compose images
curl --fail --silent --show-error https://grafic-smart.me/ >/dev/null
curl --fail --silent --show-error https://grafic-smart.me/health >/dev/null
printf 'Deployed %s\n' "$SHA"
