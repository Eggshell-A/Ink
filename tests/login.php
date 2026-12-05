<?php
/** Test login verification and rate limits with an isolated database. */

require __DIR__ . '/../backend/api/src/Database.php';
require __DIR__ . '/../backend/api/src/AuthService.php';

$database = getenv('INK_TEST_DATABASE') ?: 'ink_test';
$db = Database::getConnection([
    'socket' => '/private/tmp/ink-mariadb-test.sock',
    'database' => $database,
    'username' => 'root',
    'password' => '',
]);

$db->beginTransaction();
try {
    $auth = new AuthService($db);
    $auth->register(['username' => 'login_test', 'password' => 'correct horse', 'birth_year' => 1990, 'adult_confirmed' => true]);
    $other = new PDO('mysql:unix_socket=/private/tmp/ink-mariadb-test.sock;dbname=' . $database . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $lockName = 'ink-login-' . substr(hash('sha256', 'login_test|192.0.2.9'), 0, 48);
    $lock = $other->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Could not set up concurrent lock test.');
    }
    try {
        $blocked = false;
        try {
            $auth->login('LOGIN_TEST', 'wrong password', '192.0.2.9');
        } catch (RuntimeException $error) {
            $blocked = true;
        }
    } finally {
        $unlock = $other->prepare('SELECT RELEASE_LOCK(?)');
        $unlock->execute([$lockName]);
    }
    if (!$blocked) {
        throw new RuntimeException('Concurrent same-user login was not blocked.');
    }
    echo "PASS concurrent username/IP lock and case normalization\n";
    $user = $auth->login('login_test', 'correct horse', '192.0.2.1');
    $checks = [
        'correct password accepted' => $user !== null && $user['username'] === 'login_test',
        'password hash not returned' => !array_key_exists('password_hash', $user),
        'incorrect password rejected' => $auth->login('login_test', 'wrong password', '192.0.2.2') === null,
        'unknown user rejected' => $auth->login('not_a_user', 'wrong password', '192.0.2.2') === null,
    ];

    for ($i = 0; $i < 5; $i++) {
        $checks['failed attempt ' . ($i + 1)] = $auth->login('login_test', 'wrong password', '192.0.2.3') === null;
    }
    try {
        $auth->login('login_test', 'correct horse', '192.0.2.3');
        $checks['sixth attempt limited'] = false;
    } catch (OverflowException $error) {
        $checks['sixth attempt limited'] = true;
    }
    $checks['another IP unaffected'] = $auth->login('login_test', 'correct horse', '192.0.2.4') !== null;
    $auth->login('login_test', 'wrong password', '192.0.2.5');
    $auth->login('login_test', 'correct horse', '192.0.2.5');
    $query = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND ip = ?');
    $query->execute(['login_test', '192.0.2.5']);
    $checks['success clears failures'] = (int) $query->fetchColumn() === 0;
    $old = $db->prepare('INSERT INTO login_attempts (username, ip, attempted_at) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 16 MINUTE))');
    for ($i = 0; $i < 5; $i++) {
        $old->execute(['login_test', '192.0.2.6']);
    }
    $checks['old failures expire'] = $auth->login('login_test', 'correct horse', '192.0.2.6') !== null;

    foreach ($checks as $name => $passed) {
        echo ($passed ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
        if (!$passed) {
            throw new RuntimeException('Test failed: ' . $name);
        }
    }
} finally {
    $db->rollBack();
}
