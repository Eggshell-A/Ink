#!/bin/sh
# Exercise registration and CSRF using an isolated local test server.
set -eu

base_url=${1:-http://127.0.0.1:8765/ink/api}
cookies=$(mktemp /tmp/ink-cookies.XXXXXX)
response=$(curl -sS -c "$cookies" "$base_url/auth/me")
token=$(printf '%s' "$response" | php -r '$j = json_decode(stream_get_contents(STDIN), true); echo $j["csrf_token"] ?? "";')
if [ "${#token}" -ne 64 ]; then
    printf 'FAIL session token\n'
    exit 1
fi
printf 'PASS session token\n'

payload="{\"username\":\"api_$$\",\"password\":\"correct horse\",\"birth_year\":1990,\"adult_confirmed\":true}"
status=$(curl -sS -o /dev/null -w '%{http_code}' -b "$cookies" -H 'Content-Type: application/json' -d "$payload" "$base_url/auth/register")
[ "$status" = 403 ] || { printf 'FAIL missing CSRF: %s\n' "$status"; exit 1; }
printf 'PASS missing CSRF rejected\n'

status=$(curl -sS -o /dev/null -w '%{http_code}' -b "$cookies" -H 'Content-Type: application/json' -H 'X-CSRF-Token: invalid' -d "$payload" "$base_url/auth/register")
[ "$status" = 403 ] || { printf 'FAIL invalid CSRF: %s\n' "$status"; exit 1; }
printf 'PASS invalid CSRF rejected\n'

output=$(mktemp /tmp/ink-response.XXXXXX)
status=$(curl -sS -o "$output" -w '%{http_code}' -b "$cookies" -H 'Content-Type: application/json' -H "X-CSRF-Token: $token" -d "$payload" "$base_url/auth/register")
[ "$status" = 201 ] || { printf 'FAIL registration: %s\n' "$status"; exit 1; }
php -r '$j = json_decode(file_get_contents($argv[1]), true); exit(isset($j["user"]["id"], $j["user"]["username"]) && !isset($j["user"]["password_hash"]) ? 0 : 1);' "$output" || { printf 'FAIL registration response\n'; exit 1; }
printf 'PASS registration\n'

status=$(curl -sS -o /dev/null -w '%{http_code}' -b "$cookies" -H 'Content-Type: application/json' -H "X-CSRF-Token: $token" -d "$payload" "$base_url/auth/register")
[ "$status" = 409 ] || { printf 'FAIL duplicate: %s\n' "$status"; exit 1; }
printf 'PASS duplicate rejected\n'

status=$(curl -sS -o /dev/null -w '%{http_code}' -b "$cookies" -H 'Content-Type: application/json' -H "X-CSRF-Token: $token" -d '{}' "$base_url/auth/register")
[ "$status" = 422 ] || { printf 'FAIL invalid input: %s\n' "$status"; exit 1; }
printf 'PASS invalid input rejected\n'
