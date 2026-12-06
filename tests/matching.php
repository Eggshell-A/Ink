<?php
/** Verify matching behavior against a dedicated local schema containing only test data. */
require __DIR__ . '/../backend/api/config/constants.php';
require __DIR__ . '/../backend/api/src/Database.php';
require __DIR__ . '/../backend/api/src/Matching.php';

$db = Database::getConnection([
    'socket' => '/private/tmp/ink-mariadb-test.sock',
    'database' => 'ink_matching_final',
    'username' => 'root',
    'password' => '',
]);

/** Fail with the behavior name to make regressions easy to locate. */
function check(bool $condition, string $behavior): void
{
    if (!$condition) {
        throw new RuntimeException($behavior);
    }
    echo "PASS $behavior\n";
}

/** Exercise an expected API rejection without losing its specific error class. */
function rejects(callable $action, string $exception, string $behavior): void
{
    try {
        $action();
    } catch (Throwable $error) {
        check($error instanceof $exception, $behavior);
        return;
    }
    throw new RuntimeException($behavior);
}

/** Submit Picks as JSON input would arrive from either Discover or Inbox. */
function respond(PDO $db, int $from, int $to, array $picks): string
{
    return Matching::handle($db, $from, '/discover/respond', 'POST', [
        'target_id' => $to, 'picked_line_ids' => $picks,
    ])['outcome'];
}

$users = [];
$lines = [];
$tag = bin2hex(random_bytes(4));
try {
    foreach (['a', 'b', 'c'] as $name) {
        $db->prepare('INSERT INTO ink_users (username,password_hash,birth_year,contact) VALUES (?, ?, ?, ?)')
            ->execute([$tag . $name, 'test-only', 1990, $name === 'c' ? null : $name]);
        $id = (int) $db->lastInsertId();
        $users[$name] = $id;
        for ($i = 1; $i <= LINES_PER_PROFILE; $i++) {
            $db->prepare('INSERT INTO ink_lines (user_id,position,body) VALUES (?, ?, ?)')->execute([$id, $i, "Ink $i"]);
            $lines[$name][] = (int) $db->lastInsertId();
        }
    }
    ['a' => $a, 'b' => $b, 'c' => $c] = $users;
    $get = fn ($user, $path) => Matching::handle($db, $user, $path, 'GET', []);
    $card = $get($a, '/discover/next')['card'];
    check($card['id'] === $b && count($card['lines']) === LINES_PER_PROFILE && !isset($card['contact']), 'eligible private card');
    rejects(fn () => $get($c, '/inbox'), DomainException::class, 'incomplete viewer gated');
    rejects(fn () => respond($db, $a, $b, [$lines['b'][0], $lines['b'][0]]), InvalidArgumentException::class, 'duplicate Picks rejected');
    rejects(fn () => respond($db, $a, $b, [$lines['a'][0]]), InvalidArgumentException::class, 'foreign Picks rejected');
    check(respond($db, $a, $b, array_slice($lines['b'], 0, MATCH_THRESHOLD)) === 'interest', 'Interest created');
    rejects(fn () => respond($db, $a, $b, []), DomainException::class, 'seen card cannot be replayed');
    check($get($b, '/discover/next')['card'] === null, 'pending Interest goes to Inbox');
    $inbox = $get($b, '/inbox');
    check(count($inbox['cards']) === 1 && !isset($inbox['cards'][0]['contact'])
        && array_column($inbox['cards'][0]['picked_lines'], 'id') === array_slice($lines['b'], 0, MATCH_THRESHOLD),
        'received Picks correspond to own lines');
    check(respond($db, $b, $a, array_slice($lines['a'], 0, MATCH_THRESHOLD)) === 'match', 'reciprocal Interest creates Match');
    $matches = $get($a, '/matches')['matches'];
    check(count($matches) === 1 && $matches[0]['contact'] === 'b' && $get($c, '/matches')['matches'] === [],
        'only members receive contact');
    $matchId = $matches[0]['id'];
    $notices = $db->prepare("SELECT COUNT(*) FROM notifications WHERE type='match' AND ref_id = ?");
    $notices->execute([$matchId]);
    check((int) $notices->fetchColumn() === 2, 'both members notified about Match');
    $db->prepare('UPDATE ink_users SET contact = NULL WHERE id = ?')->execute([$a]);
    check($get($a, '/matches')['matches'][0]['contact'] === null && $get($b, '/matches')['matches'][0]['contact'] === null,
        'cleared contact closes sharing');
    rejects(fn () => Matching::handle($db, $c, "/matches/$matchId", 'DELETE', []), OutOfBoundsException::class,
        'nonmember cannot unmatch');
    Matching::handle($db, $a, "/matches/$matchId", 'DELETE', []);
    check($get($b, '/matches')['matches'] === [], 'Unmatch hides contact from both parties');
    $db->prepare('UPDATE ink_users SET contact = ? WHERE id = ?')->execute(['c', $c]);
    $db->prepare('INSERT INTO blocks (blocker_id,blocked_id) VALUES (?, ?)')->execute([$b, $c]);
    rejects(fn () => respond($db, $c, $b, []), DomainException::class, 'blocked pair cannot send');
    check($get($b, '/discover/next')['card'] === null && $get($c, '/discover/next')['card'] === null, 'both block directions hidden');
    $db->prepare('DELETE FROM blocks WHERE blocker_id = ? AND blocked_id = ?')->execute([$b, $c]);
    check(respond($db, $b, $c, array_slice($lines['c'], 0, MATCH_THRESHOLD)) === 'interest'
        && respond($db, $c, $b, []) === 'skipped' && $get($c, '/inbox')['cards'] === [], 'Skip dismisses pending Interest');
} finally {
    foreach ($users as $id) {
        $db->prepare('DELETE FROM ink_users WHERE id = ?')->execute([$id]);
    }
}
