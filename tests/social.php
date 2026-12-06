<?php
/** Exercise social actions against a local test database with the Ink schema. */
require __DIR__ . '/../backend/api/src/Database.php';
require __DIR__ . '/../backend/api/src/Social.php';
require __DIR__ . '/../backend/api/src/Timeline.php';

$db = Database::getConnection([
    'socket' => '/private/tmp/ink-mariadb-test.sock',
    'database' => 'ink_social_final',
    'username' => 'root',
    'password' => '',
]);

/** Stop on the first unexpected result, including when PHP assertions are disabled. */
function checkSocial(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
    echo "PASS $label\n";
}

/** Confirm the requested action fails at its authorization or validation boundary. */
function rejectsSocial(callable $action, string $class, string $label): void
{
    try {
        $action();
    } catch (Throwable $error) {
        checkSocial($error instanceof $class, $label);
        return;
    }
    throw new RuntimeException($label);
}

$ids = [];
try {
    $create = $db->prepare('INSERT INTO ink_users(username, birth_year, password_hash) VALUES (?, 1980, ?)');
    for ($i = 0; $i < 3; $i++) {
        $create->execute(['test_' . bin2hex(random_bytes(5)), 'unused']);
        $ids[] = (int) $db->lastInsertId();
    }
    [$a, $b, $c] = $ids;
    $db->prepare("INSERT INTO posts(user_id, body) VALUES (?, 'Test post')")->execute([$a]);
    $post = (int) $db->lastInsertId();
    $route = "/posts/$post/resonate";
    $handle = fn ($user, $path, $method = 'GET', $input = []) => Social::handle($db, $user, $path, $method, $input);
    $on = ['resonated' => true, 'resonance_count' => 1];
    checkSocial($handle($b, $route, 'POST') === $on, 'Resonate updates count');
    checkSocial($handle($b, $route, 'POST') === $on, 'repeated Resonate is idempotent');
    $handle($b, $route, 'DELETE');
    $handle($b, $route, 'POST');
    $activity = $handle($a, '/notifications');
    checkSocial($activity['unread_count'] === 1 && count($activity['notifications']) === 1, 're-Resonate notifies only once');
    $first = (int) $activity['notifications'][0]['id'];
    $handle($c, $route, 'POST');
    $handle($a, '/notifications/read', 'POST', ['through_id' => $first]);
    checkSocial($handle($a, '/notifications')['unread_count'] === 1, 'newer notification stays unread');
    $handle($b, '/reports', 'POST', ['post_id' => $post, 'target_user_id' => $a, 'reason' => ' Test ']);
    $report = $db->prepare('SELECT reason FROM reports WHERE reporter_id = ? AND target_user_id = ? AND post_id = ?');
    $report->execute([$b, $a, $post]);
    checkSocial($report->fetchColumn() === 'Test', 'report stored with trimmed reason and correct post');
    rejectsSocial(fn () => $handle($b, '/reports', 'POST', ['post_id' => $post, 'target_user_id' => $c, 'reason' => 'Test']),
        OutOfBoundsException::class, 'report rejects mismatched author');
    rejectsSocial(fn () => $handle($b, '/reports', 'POST', ['target_user_id' => $a, 'reason' => str_repeat('a', 256)]),
        InvalidArgumentException::class, 'oversized report rejected');
    $db->prepare("INSERT INTO matches(user_a_id, user_b_id, source) VALUES (?, ?, 'discover')")->execute([$a, $b]);
    $db->prepare('INSERT INTO interests(from_user_id, to_user_id) VALUES (?, ?), (?, ?)')->execute([$a, $b, $b, $a]);
    $handle($a, '/blocks', 'POST', ['target_user_id' => $b]);
    $list = $handle($a, '/blocks')['blocks'];
    checkSocial(count($list) === 1 && (int) $list[0]['user_id'] === $b, 'block list includes target');
    checkSocial(count($handle($a, '/notifications')['notifications']) === 1, 'blocked actor hidden from notifications');
    $page = Timeline::page($db, $b, null, 20);
    checkSocial(!in_array($post, array_column($page['posts'], 'id')), 'blocked post hidden from timeline');
    rejectsSocial(fn () => $handle($b, $route, 'POST'), OutOfBoundsException::class, 'blocked user cannot Resonate');
    $handle($b, "/blocks/$a", 'DELETE');
    checkSocial(count($handle($a, '/blocks')['blocks']) === 1, 'reverse unblock cannot remove another user’s block');
    $handle($a, "/blocks/$b", 'DELETE');
    $match = $db->prepare('SELECT COUNT(*) FROM matches WHERE user_a_id = ? AND user_b_id = ?');
    $match->execute([$a, $b]);
    $interest = $db->prepare('SELECT COUNT(*) FROM interests WHERE from_user_id IN (?, ?) AND to_user_id IN (?, ?)');
    $interest->execute([$a, $b, $a, $b]);
    checkSocial(!(int) $match->fetchColumn() && !(int) $interest->fetchColumn(), 'unblock does not restore Match or Interests');
    checkSocial($handle($a, '/blocks')['blocks'] === [], 'unblock clears list');
    $handle($b, $route, 'POST');
    checkSocial(count($handle($a, '/notifications')['notifications']) === 2, 'notification deduplication survives blocking');
} finally {
    $delete = $db->prepare('DELETE FROM ink_users WHERE id = ?');
    foreach ($ids as $id) {
        $delete->execute([$id]);
    }
}
