#!/bin/sh
# Check the public health endpoint and its error responses.
set -eu

base_url=${1:-http://127.0.0.1:8765}

check_response() {
    method=$1
    path=$2
    expected_status=$3
    expected_body=$4
    response=$(curl -sS -X "$method" -w '\n%{http_code}' "$base_url$path")
    status=$(printf '%s\n' "$response" | tail -n 1)
    body=$(printf '%s\n' "$response" | sed '$d')
    if [ "$status" != "$expected_status" ] || [ "$body" != "$expected_body" ]; then
        printf 'FAIL %s %s: status=%s body=%s\n' "$method" "$path" "$status" "$body"
        exit 1
    fi
    printf 'PASS %s %s\n' "$method" "$path"
}

check_response GET /ink/api/health 200 '{"status":"ok"}'
check_response GET /ink/api/missing 404 '{"error":"Not found"}'
check_response POST /ink/api/health 405 '{"error":"Method not allowed"}'
