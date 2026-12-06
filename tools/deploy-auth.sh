#!/bin/sh
# Publish the verified build within the existing Ink coursework directory.
set -eu
cd "$(dirname "$0")/.."
(cd frontend && npm run build)
stage=$(mktemp -d)
step='prepare files'
cleanup() {
    code=$?
    if [ "$code" -ne 0 ]; then
        printf 'Deployment stopped at: %s (exit %s).\n' "$step" "$code" >&2
    fi
    rm -rf "$stage"
}
trap cleanup EXIT
mkdir -p "$stage/api/config"
cp backend/api/.htaccess "$stage/api/"
cp backend/api/index.php "$stage/api/ink-entry-next.php"
cp -R backend/api/src "$stage/api/"
cp backend/api/config/config.example.php backend/api/config/constants.php "$stage/api/config/"
cp -R frontend/dist/assets "$stage/"
cp frontend/dist/.htaccess "$stage/"
COPYFILE_DISABLE=1 tar -czf "$stage/package.tgz" -C "$stage" .htaccess api assets

# Reuse a private SSH session when the operator has opened one.
ink_ssh() {
    if ssh -S "$HOME/.ssh/ink-part2-%C" -O check nuwebspace >/dev/null 2>&1; then
        ssh -S "$HOME/.ssh/ink-part2-%C" "$@"
    else
        ssh "$@"
    fi
}

# Resolve the host's public_html alias, then enter only its existing ink child.
enter_ink=$(cat <<'REMOTE'
set -eu
cd "$HOME/public_html" || { echo "Cannot open public_html." >&2; exit 1; }
webroot=$(pwd -P)
if [ -L ink ] || [ ! -d ink ]; then
    echo "Expected an existing ink directory inside public_html." >&2
    exit 1
fi
cd -P ink
if [ "$(pwd -P)" != "$webroot/ink" ]; then
    echo "Could not verify the Ink deployment path." >&2
    exit 1
fi
for path in api assets; do
    if [ -L "$path" ] || { [ -d "$path" ] && [ -n "$(find "$path" -type l -print -quit)" ]; }; then
        echo "Found a symbolic link inside the deployment path: $path" >&2
        exit 1
    fi
done
if [ -L .htaccess ]; then echo "Unexpected .htaccess symbolic link." >&2; exit 1; fi
REMOTE
)
step='upload Ink API and assets'
echo "1/4 Uploading Ink API and assets..."
ink_ssh nuwebspace "$enter_ink
tar -xzf - && php -l api/ink-entry-next.php && mv -f api/ink-entry-next.php api/index.php" < "$stage/package.tgz"

# Read the password on the host so it never enters the archive or shell history.
remote=$(cat <<'REMOTE'
set -eu
cd api/config
if test -f config.php; then
    php -r 'require "../src/Database.php"; Database::getConnection(require "config.php"); echo "Existing database configuration verified.\n";'
    exit
fi
umask 077
trap 'stty echo' EXIT
stty -echo
php -r '
require "../src/Database.php";
$config = require "config.example.php";
fwrite(STDERR, "Database password (hidden): ");
$config["password"] = rtrim(fgets(STDIN), "\r\n");
fwrite(STDERR, "\n");
try {
    Database::getConnection($config);
    $contents = "<?php\nreturn " . var_export($config, true) . ";\n";
    $tmp = tempnam(__DIR__, ".ink-config-");
    try {
        if (file_put_contents($tmp, $contents) !== strlen($contents) || !link($tmp, "config.php")) {
            throw new RuntimeException();
        }
    } finally {
        unlink($tmp);
    }
    echo "Database configuration verified and saved.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Could not verify or save the Ink database configuration.\n");
    exit(1);
}'
REMOTE
)
step='configure the database connection'
echo "2/4 Verifying the database configuration..."
ink_ssh -t nuwebspace "$enter_ink
$remote"

# Test the web PHP connection without creating a user or a failed-login record.
step='verify the live authentication API'
echo "3/4 Checking the live authentication API..."
base=https://w26049443.nuwebspace.co.uk/ink/api/auth
curl -fsS -c "$stage/cookies" "$base/me" > "$stage/me.json"
token=$(php -r '$j=json_decode(file_get_contents($argv[1]),true); if (!is_string($j["csrf_token"] ?? null) || strlen($j["csrf_token"]) !== 64) exit(1); echo $j["csrf_token"];' "$stage/me.json")
status=$(curl -sS -o "$stage/response.json" -w '%{http_code}' -b "$stage/cookies" -H "X-CSRF-Token: $token" -H 'Content-Type: application/json' -d '{}' "$base/login")
if test "$status" != 401; then
    echo "Web PHP database check failed (HTTP $status)." >&2
    exit 1
fi
status=$(curl -sS -o "$stage/posts.json" -w '%{http_code}' https://w26049443.nuwebspace.co.uk/ink/api/posts)
if [ "$status" != 401 ]; then echo "Timeline check failed (HTTP $status)." >&2; exit 1; fi
for endpoint in profile discover/next daily matches notifications; do
    status=$(curl -sS -o "$stage/guest.json" -w '%{http_code}' "https://w26049443.nuwebspace.co.uk/ink/api/$endpoint")
    if [ "$status" != 401 ]; then echo "Private route $endpoint failed (HTTP $status)." >&2; exit 1; fi
done
step='publish and verify the PWA'
echo "4/4 Publishing the Ink PWA..."
COPYFILE_DISABLE=1 tar -czf "$stage/entrypoints.tgz" -C frontend/dist index.html sw.js
remote=$(cat <<'REMOTE'
tmp=$(mktemp -d ./ink-release.XXXXXXXX)
trap 'rm -rf "$tmp"' EXIT
tar -xzf - -C "$tmp"
for entry in index.html sw.js; do
    test ! -d "$entry"
    chmod 644 "$tmp/$entry"
    mv -f "$tmp/$entry" "$entry"
done
REMOTE
)
ink_ssh nuwebspace "$enter_ink
$remote" < "$stage/entrypoints.tgz"
curl -fsS https://w26049443.nuwebspace.co.uk/ink/ > "$stage/published.html"
cmp frontend/dist/index.html "$stage/published.html"
for asset in frontend/dist/sw.js frontend/dist/assets/*; do
    path=${asset#frontend/dist/}
    curl -fsS "https://w26049443.nuwebspace.co.uk/ink/$path" > "$stage/published-asset"
    cmp "$asset" "$stage/published-asset"
done
echo 'Verified Ink PWA release.'
