<?php
/** Test registration against the isolated local MariaDB database. */

require __DIR__ . '/../backend/api/src/Database.php';
require __DIR__ . '/../backend/api/src/AuthService.php';

$database = getenv('INK_TEST_DATABASE') ?: 'ink_test';
$db = Database::getConnection([
    'socket' => '/private/tmp/ink-mariadb-test.sock',
    'database' => $database,
    'username' => 'root',
    'password' => '',
]);

/** Confirm an operation throws the expected error type. */
function throws(string $type, callable $operation): bool
{
    try {
        $operation();
    } catch (Throwable $error) {
        return $error instanceof $type;
    }
    return false;
}

$db->beginTransaction();
try {
    $auth = new AuthService($db);
    $input = ['username' => '  ink_test_user  ', 'password' => 'correct horse', 'birth_year' => 1990, 'adult_confirmed' => true];
    $user = $auth->register($input);
    $query = $db->prepare('SELECT password_hash FROM ink_users WHERE id = ?');
    $query->execute([$user['id']]);
    $hash = $query->fetchColumn();
    $checks = [
        'username trimmed' => $user['username'] === 'ink_test_user',
        'response contains no hash' => !array_key_exists('password_hash', $user),
        'password is hashed' => $hash !== $input['password'] && password_verify($input['password'], $hash),
        'duplicate username rejected' => throws(DomainException::class, fn() => $auth->register($input)),
        'invalid username rejected' => throws(InvalidArgumentException::class, fn() => $auth->register(array_merge($input, ['username' => 'a']))),
        'missing confirmation rejected' => throws(InvalidArgumentException::class, fn() => $auth->register(array_merge($input, ['adult_confirmed' => false]))),
        'long bcrypt password rejected' => throws(InvalidArgumentException::class, fn() => $auth->register(array_merge($input, ['password' => str_repeat('a', 73)]))),
    ];
    foreach ($checks as $name => $passed) {
        echo ($passed ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
        if (!$passed) {
            exit(1);
        }
    }
} finally {
    $db->rollBack();
}
