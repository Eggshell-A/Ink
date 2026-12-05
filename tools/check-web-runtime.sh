#!/bin/sh
# Exercise the deployed PHP runtime with a temporary, randomly named Ink probe.
set -eu
case "${1:-}" in
    "") repair=no ;;
    --repair-account-group) repair=yes ;;
    *) echo "Usage: $0 [--repair-account-group]" >&2; exit 1 ;;
esac
remote=$(cat <<'REMOTE'
set -eu
cd "$HOME/public_html"
test -d ink && test ! -L ink || { echo "Cannot verify ink directory." >&2; exit 1; }
cd -P ink
config=api/config/config.php
changed=no
keep=no
probe=$(mktemp --suffix=.php ./ink-runtime-XXXXXXXXXXXXXXXX)
cleanup() {
    if [ "$changed" = yes ] && [ "$keep" != yes ]; then chmod 600 "$config"; fi
    rm -f "$probe"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
cat > "$probe" <<'PHP'
<?php
ini_set('display_errors', '0');
header('Content-Type: text/plain');
header('Cache-Control: no-store');
echo "Ink web PHP: ", PHP_VERSION, "\n";
$phase = 'load classes';
try {
    require __DIR__ . '/api/src/Database.php';
    require __DIR__ . '/api/src/AuthService.php';
    if (!extension_loaded('pdo_mysql')) {
        echo "Diagnostic: PDO_MYSQL_MISSING\n";
        exit;
    }
    $file = __DIR__ . '/api/config/config.php';
    if (!is_readable($file)) {
        echo "Diagnostic: CONFIG_UNREADABLE";
        if (function_exists('posix_geteuid') && function_exists('posix_getegid')) {
            echo " (web uid ", posix_geteuid(), ", gid ", posix_getegid(), ")";
        }
        echo "\n";
        exit;
    }
    $phase = 'read config';
    $config = require $file;
    $phase = 'connect database';
    $auth = new AuthService(Database::getConnection($config));
    $phase = 'check empty login';
    echo $auth->login(null, null, 'account') === null
        ? "Diagnostic: WEB_DATABASE_OK\n" : "Diagnostic: UNEXPECTED_LOGIN_RESULT\n";
} catch (Throwable $error) {
    echo "Diagnostic: FAILED at ", $phase, " (", get_class($error);
    if ($error instanceof PDOException) {
        echo ", driver ", (int) ($error->errorInfo[1] ?? 0);
    }
    echo ")\n";
}
PHP
if [ "$repair" = yes ]; then
    for path in api api/config "$config"; do
        if [ -L "$path" ]; then echo "Unexpected symbolic link: $path" >&2; exit 1; fi
    done
    stat -c "Config owner/group/mode: %U %G %a" "$config" >&2
    if [ "$(stat -c '%u:%G:%a:%h' "$config")" = "$(id -u):$(id -un):600:1" ]; then
        changed=yes
        chmod 640 "$config"
    else
        echo "File does not match the expected owner, personal group and initial permissions; diagnostic only." >&2
    fi
fi
chmod 644 "$probe"
printf '%s\n' "${probe#./}"
# Hold the probe until the local HTTP request finishes or SSH disconnects.
if read -r finished && [ "$finished" = verified ]; then keep=yes; fi
if [ "$changed" = yes ] && [ "$keep" != yes ]; then
    echo "Web connection unverified; restoring original permissions." >&2
fi
REMOTE
)
python3 - "repair=$repair
$remote" <<'PYTHON'
import re
import subprocess
import sys

# SSH prompts via the terminal. Its stdin pipe controls the remote probe lifetime.
with subprocess.Popen(["ssh", "-T", "nuwebspace", sys.argv[1]],
                      stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as ssh:
    try:
        name = ssh.stdout.readline().strip()
        if not re.fullmatch(r"ink-runtime-[A-Za-z0-9]{16}\.php", name):
            sys.exit("The remote host did not return the expected probe filename.")
        url = "https://w26049443.nuwebspace.co.uk/ink/" + name
        response = subprocess.run(["curl", "--max-time", "20", "-fsS", url],
                                  capture_output=True, text=True)
        if response.returncode:
            sys.exit(response.stderr.strip())
        lines = response.stdout.splitlines()
        if len(lines) != 2 or not lines[0].startswith("Ink web PHP: ") or not lines[1].startswith("Diagnostic: "):
            sys.exit("The website returned an unexpected diagnostic response.")
        print(*lines, sep="\n")
        if lines[1] == "Diagnostic: WEB_DATABASE_OK":
            ssh.stdin.write("verified\n")
            ssh.stdin.flush()
        else:
            sys.exit(1)
    finally:
        ssh.stdin.close()
        if ssh.wait() != 0:
            sys.exit("The remote SSH check did not finish successfully.")
PYTHON
