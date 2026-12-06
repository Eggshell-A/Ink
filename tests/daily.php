<?php
/** Exercise Daily Ink against the isolated, local MariaDB coursework test schema. */
require_once __DIR__ . '/../backend/api/config/constants.php';
require_once __DIR__ . '/../backend/api/src/Database.php';
require_once __DIR__ . '/../backend/api/src/Daily.php';

$db = Database::getConnection([
    'socket' => '/private/tmp/ink-mariadb-test.sock',
    'database' => 'ink_daily_final',
    'username' => 'root',
    'password' => '',
]);

/** Fail the run as soon as an observable state breaks the spec. */
function check(bool $condition, string $description): void
{
    if (!$condition) {
        throw new RuntimeException($description);
    }
    echo "PASS $description\n";
}

/** Verify that an action fails for the expected validation or business rule. */
function rejects(callable $action, string $type): void
{
    try {
        $action();
    } catch (Throwable $error) {
        if ($error instanceof $type) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException("Expected $type");
}

$ids = [];
try {
    $prefix = 'd' . bin2hex(random_bytes(5));
    foreach (['viewer', 'target'] as $name) {
        $db->prepare('INSERT INTO ink_users (username, password_hash, birth_year, contact)
            VALUES (?, ?, ?, ?)')->execute([$prefix . $name, 'fixture', 1985, 'private-fixture']);
        $ids[] = (int) $db->lastInsertId();
    }
    [$viewer, $target] = $ids;
    $run = fn ($user, $path, $method, $data = []) => Daily::handle($db, $user, $path, $method, $data);
    $pool = fn ($id, $enabled) => $run($id, '/daily/settings', 'PUT', ['enabled' => $enabled]);
    $draw = fn () => $run($viewer, '/daily/draw', 'POST');
    $match = fn () => $run($viewer, '/daily/match', 'POST');
    $read = fn () => $run($viewer, '/daily', 'GET');
    check($read()['status'] === 'incomplete', 'incomplete profile is gated');
    rejects(fn () => $pool($viewer, true), DomainException::class);
    foreach ($ids as $user) {
        for ($position = 1; $position <= LINES_PER_PROFILE; $position++) {
            $db->prepare('INSERT INTO ink_lines (user_id, position, body) VALUES (?, ?, ?)')
                ->execute([$user, $position, "Fixture line $position"]);
        }
    }
    check($read()['status'] === 'disabled', 'complete accounts start outside the pool');
    rejects($draw, DomainException::class);
    rejects(fn () => $pool($viewer, 1), InvalidArgumentException::class);
    check($pool($viewer, true)['status'] === 'ready' && $draw()['status'] === 'empty', 'two consents required');
    $pool($target, true);
    $first = $draw();
    check(array_keys($first) === ['enabled', 'complete', 'date', 'status', 'line']
        && $first['status'] === 'pending', 'draw returns just one anonymous line');
    check($draw() === $first && $read() === $first, 'refresh and retry preserve the stored draw');
    $pool($target, false);
    check($read()['status'] === 'unavailable', 'target withdrawal hides the drawn line');
    rejects($match, DomainException::class);
    $pool($target, true);
    $db->prepare('INSERT INTO blocks (blocker_id, blocked_id) VALUES (?, ?)')->execute([$target, $viewer]);
    check($read()['status'] === 'unavailable', 'incoming block hides pending line');
    rejects($match, DomainException::class);
    $db->prepare('DELETE FROM blocks WHERE blocker_id = ? AND blocked_id = ?')->execute([$target, $viewer]);
    $db->prepare('UPDATE ink_users SET contact = NULL WHERE id = ?')->execute([$target]);
    rejects($match, DomainException::class);
    $db->prepare('UPDATE ink_users SET contact = ? WHERE id = ?')->execute(['private-fixture', $target]);
    rejects(fn () => $run($viewer, '/daily/pass', 'POST', ['date' => '1999-01-01']), DomainException::class);
    check($match()['status'] === 'matched' && $read()['status'] === 'matched', 'Match is persisted');
    rejects($match, DomainException::class);
    $count = $db->prepare("SELECT COUNT(*) FROM notifications WHERE type = 'match' AND user_id IN (?, ?)");
    $count->execute($ids);
    check((int) $count->fetchColumn() === 2, 'both members notified exactly once');
    $db->prepare('DELETE FROM matches WHERE user_a_id = ? AND user_b_id = ?')->execute($ids);
    $db->prepare('UPDATE daily_draws SET draw_date = DATE_SUB(draw_date, INTERVAL 1 DAY) WHERE user_id = ?')
        ->execute([$viewer]);
    check($draw()['status'] === 'empty', 'past draws remain excluded after unmatching');
    $reverse = $run($target, '/daily/draw', 'POST');
    check($reverse['status'] === 'pending' && $run($target, '/daily/pass', 'POST')['status'] === 'passed',
        'Pass finishes the reverse draw');
    rejects(fn () => $run($target, '/daily/match', 'POST'), DomainException::class);
} finally {
    foreach ($ids as $id) {
        $db->prepare('DELETE FROM ink_users WHERE id = ?')->execute([$id]);
    }
}
