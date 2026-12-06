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
exit "$failed"
