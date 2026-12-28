#!/bin/sh
set -eu

if [ "${APP_ENV:-}" != "testing" ] || [ "${DB_CONNECTION:-}" != "pgsql" ]; then
    echo "Migration cycle requires APP_ENV=testing and DB_CONNECTION=pgsql." >&2
    exit 2
fi

if [ "${MIGRATION_CYCLE_DISPOSABLE:-}" != "1" ]; then
    echo "Set MIGRATION_CYCLE_DISPOSABLE=1 only for a throwaway PostgreSQL database." >&2
    exit 2
fi

case "${DB_DATABASE:-}" in
    shift_manager_test) ;;
    *)
        echo "Migration cycle requires a disposable database name ending in _test." >&2
        exit 2
        ;;
esac

if ! php tests/assert-test-database-safe.php; then
    echo "Migration cycle stopped: test database preflight failed." >&2
    exit 1
fi

php tests/migration-initialization-check.php clear-before-reset
php artisan migrate:reset --force
php artisan migrate --force
php tests/migration-initialization-check.php fresh
php artisan migrate:rollback --step=10 --force
php tests/migration-initialization-check.php prepare-upgrade
php artisan migrate --force
php tests/migration-initialization-check.php upgraded
php artisan migrate --force
php tests/migration-initialization-check.php upgraded
php tests/migration-initialization-check.php clear-before-reset
php artisan migrate:rollback --step=10 --force
php artisan migrate --force
php tests/migration-initialization-check.php fresh
