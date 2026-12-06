#!/bin/sh
set -eu

: "${DB_USERNAME:?DB_USERNAME is required for the Laravel database role}"
: "${DB_PASSWORD:?DB_PASSWORD is required for the Laravel database role}"

if [ "$DB_USERNAME" = "$POSTGRES_USER" ]; then
    printf '%s\n' "DB_USERNAME must be different from the PostgreSQL initialization superuser." >&2
    exit 1
fi

psql --set=ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<'SQL'
\getenv app_username DB_USERNAME
\getenv app_password DB_PASSWORD

SELECT format('CREATE ROLE %I LOGIN PASSWORD %L', :'app_username', :'app_password')
\gexec

SELECT format(
    'GRANT CONNECT, TEMPORARY ON DATABASE %I TO %I',
    current_database(),
    :'app_username'
)
\gexec

SELECT format('GRANT USAGE, CREATE ON SCHEMA public TO %I', :'app_username')
\gexec
SQL
