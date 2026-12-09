#!/bin/sh
set -u

if [ "$#" -ne 1 ]; then
    printf 'Usage: %s <base-url>\n' "$0" >&2
    exit 2
fi

base_url=${1%/}
failed=0

homepage=$(curl --fail --silent --show-error --max-time 20 "$base_url/" 2>/dev/null) || homepage=
if [ -n "$homepage" ] && printf '%s' "$homepage" | grep -Fq '<title>Hospital Shift Manager</title>' && printf '%s' "$homepage" | grep -Fq '/assets/'; then
    printf 'PASS homepage (application HTML served)\n'
else
    printf 'FAIL homepage (expected application HTML)\n'
    failed=1
fi

health=$(curl --fail --silent --show-error --max-time 20 "$base_url/health" 2>/dev/null) || health=
if [ "$health" = '{"status":"ok"}' ]; then
    printf 'PASS database-health (HTTP 200, PostgreSQL reachable)\n'
else
    printf 'FAIL database-health (expected HTTP 200 and status=ok)\n'
    failed=1
fi

csrf_status=$(curl --silent --show-error --max-time 20 --output /dev/null --write-out '%{http_code}' "$base_url/sanctum/csrf-cookie" 2>/dev/null) || csrf_status=
if [ "$csrf_status" = '204' ]; then
    printf 'PASS csrf-bootstrap (HTTP 204)\n'
else
    printf 'FAIL csrf-bootstrap (expected HTTP 204)\n'
    failed=1
fi

protected_status=$(curl --silent --show-error --max-time 20 --output /dev/null --write-out '%{http_code}' --header 'Accept: application/json' "$base_url/api/user" 2>/dev/null) || protected_status=
if [ "$protected_status" = '401' ]; then
    printf 'PASS anonymous-protected-access (HTTP 401)\n'
else
    printf 'FAIL anonymous-protected-access (expected HTTP 401)\n'
    failed=1
fi
exit "$failed"
