#!/bin/sh
# Check hosting, optionally creating Ink tables after a clean preflight.
set -eu
cd "$(dirname "$0")/.."
tables=$(awk '/^CREATE TABLE / {print $3}' backend/database/schema.sql | paste -sd, -)
case "$tables" in ''|*[!a-z_,]*) echo 'Unexpected schema table list' >&2; exit 1;; esac

schema=''
case "$#:${1:-}" in
    0:) ;;
    1:--create-tables) schema=$(base64 < backend/database/schema.sql | tr -d '\r\n') ;;
    *) echo 'Usage: check-hosting.sh [--create-tables]' >&2; exit 1 ;;
esac

# Keep PHP source separate from terminal input so the database password is hidden.
remote=$(cat <<'REMOTE'
set -eu
trap 'stty echo' EXIT
stty -echo
php -r '
echo "PHP CLI ", PHP_VERSION, PHP_EOL;
if (!extension_loaded("pdo_mysql")) {fwrite(STDERR, "pdo_mysql unavailable\n"); exit(1);}
fwrite(STDERR, "Database password (hidden): ");
$password = rtrim(fgets(STDIN), "\r\n");
fwrite(STDERR, "\n");
try {
    $db = new PDO("mysql:host=nuwebspace_db;port=3306;dbname=w26049443;charset=utf8mb4", "w26049443", $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo "Selected database: ", $db->query("SELECT DATABASE()")->fetchColumn(), PHP_EOL;
    $existing = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $overlap = array_intersect(explode(",", $argv[1]), array_map("strtolower", $existing));
    echo "Existing Ink table names: ", $overlap ? implode(", ", $overlap) : "none", PHP_EOL;
    if ($overlap) {exit(2);}
    if ($argv[2] === "") {exit(0);}

    // Only accept the project schema format. Validate every statement before writing.
    $sql = preg_replace("/--[^\n]*/", "", base64_decode($argv[2], true));
    $statements = array_filter(array_map("trim", explode(";", $sql)), "strlen");
    $creates = [];
    foreach ($statements as $statement) {
        if (!preg_match("/^CREATE TABLE ([a-z_]+) \(.*\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci$/sD", $statement, $match)) {
            throw new RuntimeException("Unexpected schema statement.");
        }
        $creates[$match[1]] = $statement;
    }
    $expected = explode(",", $argv[1]);
    if (array_keys($creates) !== $expected || count($expected) !== 13) {
        throw new RuntimeException("Unexpected schema table list.");
    }
    foreach ($creates as $table => $statement) {
        $db->exec($statement);
        echo "Created: ", $table, PHP_EOL;
    }
    $present = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    if (array_diff($expected, $present)) {throw new RuntimeException("Table verification failed.");}
    echo "Verified Ink tables: ", count($expected), "/", count($expected), PHP_EOL;
} catch (PDOException $e) {
    fwrite(STDERR, "Database operation failed, driver error ".($e->errorInfo[1] ?? $e->getCode())."\n");
    exit(1);
}
'
REMOTE
)
exec ssh -t nuwebspace "$remote '$tables' '$schema'"
