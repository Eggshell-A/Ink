<?php
/** Check the real PDO connection against an isolated MariaDB instance. */

require __DIR__ . '/../backend/api/src/Database.php';

$config = [
    'socket' => '/private/tmp/ink-mariadb-test.sock',
    'database' => 'ink_test',
    'username' => 'root',
    'password' => '',
];

$connection = Database::getConnection($config);
$checks = [
    'same connection' => $connection === Database::getConnection($config),
    'exceptions enabled' => $connection->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_EXCEPTION,
    'native prepares enabled' => $connection->getAttribute(PDO::ATTR_EMULATE_PREPARES) === false,
    'UTF-8 connection' => $connection->query('SELECT @@character_set_connection')->fetchColumn() === 'utf8mb4',
    'Hong Kong time' => $connection->query('SELECT @@session.time_zone')->fetchColumn() === '+08:00',
];

foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$passed) {
        exit(1);
    }
}
