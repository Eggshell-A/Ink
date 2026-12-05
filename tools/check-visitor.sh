#!/bin/sh
# Run inside an authenticated nuwebspace shell. Remove the temporary page on exit.
set -eu
cd "$HOME/public_html/ink"
umask 022
probe=$(mktemp --suffix=.php ./visitor-XXXXXXXX)
trap 'rm -f "$probe"' EXIT
trap 'exit 1' HUP INT TERM
key=$(php -r 'echo bin2hex(random_bytes(32));')
cat > "$probe" <<PHP
<?php
header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=utf-8');
\$ip = \$_SERVER['REMOTE_ADDR'] ?? '';
if (!filter_var(\$ip, FILTER_VALIDATE_IP)) {
    exit('Address unavailable');
}
\$public = filter_var(\$ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
echo (\$public ? 'Public-range' : 'Private/reserved'), ' ', substr(hash_hmac('sha256', \$ip, '$key'), 0, 16);
PHP
# mktemp creates a private file. Apply the working homepage's read permissions only after writing.
chmod --reference=./index.html -- "$probe"
printf 'Open on Wi-Fi and mobile data: https://w26049443.nuwebspace.co.uk/ink/%s\n' "${probe#./}"
printf 'Press Enter after both checks to remove the temporary page.\n'
read -r answer
