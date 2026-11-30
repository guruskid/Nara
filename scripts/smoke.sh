#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
PATHS=("/" "/pricing" "/developers" "/status" "/admin/login" "/login")
failures=0

for path in "${PATHS[@]}"; do
    code=$(curl -s -o /dev/null -w '%{http_code}' "${BASE_URL}${path}" || true)
    echo "${code} ${path}"

    if [ "${code}" -ge 500 ] || [ "${code}" -eq 0 ]; then
        failures=$((failures + 1))
    fi
done

health=$(curl -s -o /tmp/nara-health.json -w '%{http_code}' "${BASE_URL}/api/v1/health" || true)
echo "${health} /api/v1/health"

if [ "${health}" -ne 200 ]; then
    echo "Health check failed:"
    cat /tmp/nara-health.json || true
    failures=$((failures + 1))
fi

request_id=$(curl -sI "${BASE_URL}/" | tr -d '\r' | awk -F': ' 'tolower($1)=="x-request-id" {print $2}' | head -1)
if [ -z "${request_id}" ]; then
    echo "Missing X-Request-ID header"
    failures=$((failures + 1))
fi

if [ "${failures}" -gt 0 ]; then
    echo "Smoke test failed with ${failures} problem(s)."
    exit 1
fi

echo "Smoke test passed."
