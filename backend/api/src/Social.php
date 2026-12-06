<?php
/** Resonate, notifications and account safety actions for signed-in users. */
class Social
{
    /** Execute a prepared statement with positional parameters. */
    private static function query(PDO $db, string $sql, array $params): PDOStatement
    {
        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    /** Accept only positive integer identifiers from a JSON body. */
    private static function id($value): int
    {
        if (!is_int($value) || $value < 1 || $value > 4294967295) {
            throw new InvalidArgumentException('Please provide a valid ID.');
        }
        return $value;
    }

    /** Lock both accounts in the order used by matching and Daily Ink. */
    private static function lockPair(PDO $db, int $user, int $target): void
    {
        foreach (array_unique([min($user, $target), max($user, $target)]) as $id) {
            if (!self::query($db, 'SELECT id FROM ink_users WHERE id = ? FOR UPDATE', [$id])->fetchColumn()) {
                throw new OutOfBoundsException('User unavailable.');
            }
        }
    }

    /** Prevent interactions when either person has blocked the other. */
    private static function requireVisible(PDO $db, int $user, int $target): void
    {
        $blocked = self::query($db, 'SELECT 1 FROM blocks
            WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)',
            [$user, $target, $target, $user])->fetchColumn();
        if ($blocked) {
            throw new OutOfBoundsException('User unavailable.');
        }
    }

    /** Keep the notification as the record of the first Resonate, even after undo. */
    private static function resonate(PDO $db, int $user, int $author, int $post, bool $on): array
    {
        self::requireVisible($db, $user, $author);
        if (!self::query($db, 'SELECT id FROM posts WHERE id = ? AND user_id = ? FOR UPDATE',
            [$post, $author])->fetchColumn()) {
            throw new OutOfBoundsException('Post unavailable.');
        }
        if ($on) {
            self::query($db, 'INSERT INTO post_resonances (user_id, post_id) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE post_id = VALUES(post_id)', [$user, $post]);
            self::query($db, "INSERT INTO notifications (user_id, type, actor_id, ref_id)
                SELECT ?, 'post_resonance', ?, ? FROM DUAL WHERE NOT EXISTS
                (SELECT 1 FROM notifications WHERE user_id = ? AND type = 'post_resonance' AND actor_id = ? AND ref_id = ?)",
                [$author, $user, $post, $author, $user, $post]);
        } else {
            self::query($db, 'DELETE FROM post_resonances WHERE user_id = ? AND post_id = ?', [$user, $post]);
        }
        $count = self::query($db, 'SELECT COUNT(*) FROM post_resonances WHERE post_id = ?', [$post])->fetchColumn();
        return ['resonated' => $on, 'resonance_count' => (int) $count];
    }

    /** Atomically remove mutual relationships and close outstanding draws. */
    private static function block(PDO $db, int $user, int $target): void
    {
        $pair = [$user, $target, $target, $user];
        self::query($db, 'INSERT INTO blocks (blocker_id, blocked_id) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE blocked_id = VALUES(blocked_id)', [$user, $target]);
        self::query($db, 'DELETE FROM matches WHERE user_a_id = ? AND user_b_id = ?',
            [min($user, $target), max($user, $target)]);
        self::query($db, 'DELETE FROM interests WHERE (from_user_id = ? AND to_user_id = ?)
            OR (from_user_id = ? AND to_user_id = ?)', $pair);
        self::query($db, "UPDATE daily_draws SET status = 'passed' WHERE status = 'pending'
            AND ((user_id = ? AND target_user_id = ?) OR (user_id = ? AND target_user_id = ?))", $pair);
        self::query($db, 'DELETE r FROM post_resonances r JOIN posts p ON r.post_id = p.id
            WHERE (r.user_id = ? AND p.user_id = ?) OR (r.user_id = ? AND p.user_id = ?)', $pair);
        self::query($db, 'UPDATE notifications SET is_read = 1
            WHERE (user_id = ? AND actor_id = ?) OR (user_id = ? AND actor_id = ?)', $pair);
    }

    /** Verify that a reported post belongs to the reported account. */
    private static function report(PDO $db, int $user, int $target, array $input): void
    {
        self::requireVisible($db, $user, $target);
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if (preg_match('/\A.{1,255}\z/us', $reason) !== 1) {
            throw new InvalidArgumentException('Enter a reason of 1 to 255 characters.');
        }
        $post = null;
        if (isset($input['post_id'])) {
            $post = self::id($input['post_id']);
            if (!self::query($db, 'SELECT id FROM posts WHERE id = ? AND user_id = ? FOR UPDATE',
                [$post, $target])->fetchColumn()) {
                throw new OutOfBoundsException('Post unavailable.');
            }
        }
        self::query($db, 'INSERT INTO reports (reporter_id, target_user_id, post_id, reason) VALUES (?, ?, ?, ?)',
            [$user, $target, $post, $reason]);
    }

    /** List visible notifications with their current read state. */
    private static function notifications(PDO $db, int $user): array
    {
        $rows = self::query($db, "SELECT n.id, n.type, n.actor_id, u.username, n.ref_id, n.is_read, n.created_at
            FROM notifications n JOIN ink_users u ON u.id = n.actor_id WHERE n.user_id = ?
            AND NOT EXISTS (SELECT 1 FROM blocks b WHERE (b.blocker_id = n.user_id AND b.blocked_id = n.actor_id)
                OR (b.blocker_id = n.actor_id AND b.blocked_id = n.user_id))
            AND (n.type <> 'post_resonance' OR EXISTS (SELECT 1 FROM posts p WHERE p.id = n.ref_id))
            ORDER BY n.id DESC", [$user])->fetchAll(PDO::FETCH_ASSOC);
        $unread = 0;
        foreach ($rows as &$row) {
            $row['is_read'] = (bool) $row['is_read'];
            if (!$row['is_read']) {
                $unread++;
            }
        }
        return ['notifications' => $rows, 'unread_count' => $unread];
    }

    /** Dispatch authenticated requests after the front controller checks CSRF and method. */
    public static function handle(PDO $db, int $user, string $route, string $method, array $input): array
    {
        if ($route === '/notifications' && $method === 'GET') {
            return self::notifications($db, $user);
        }
        if ($route === '/notifications/read' && $method === 'POST') {
            if (array_key_exists('through_id', $input)) {
                self::query($db, 'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id <= ?',
                    [$user, self::id($input['through_id'])]);
            } else {
                self::query($db, 'UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$user]);
            }
            return ['ok' => true];
        }
        if ($route === '/blocks' && $method === 'GET') {
            return ['blocks' => self::query($db, 'SELECT u.id AS user_id, u.username FROM blocks b
                JOIN ink_users u ON u.id = b.blocked_id WHERE b.blocker_id = ? ORDER BY u.username',
                [$user])->fetchAll(PDO::FETCH_ASSOC)];
        }

        $post = null;
        if (preg_match('#^/posts/([1-9][0-9]*)/resonate$#D', $route, $match) && in_array($method, ['POST', 'DELETE'], true)) {
            $post = self::id((int) $match[1]);
            $target = (int) self::query($db, 'SELECT user_id FROM posts WHERE id = ?', [$post])->fetchColumn();
            if (!$target) {
                throw new OutOfBoundsException('Post unavailable.');
            }
        } elseif ($method === 'DELETE' && preg_match('#^/blocks/([1-9][0-9]*)$#D', $route, $match)) {
            $target = self::id((int) $match[1]);
        } elseif ($method === 'POST' && in_array($route, ['/blocks', '/reports'], true)) {
            $target = self::id($input['target_user_id'] ?? null);
        } else {
            throw new OutOfBoundsException('Unknown action.');
        }

        if ($post === null && $user === $target) {
            throw new InvalidArgumentException('Choose another user.');
        }

        $db->beginTransaction();
        try {
            self::lockPair($db, $user, $target);
            $result = ['ok' => true];
            if ($post !== null) {
                $result = self::resonate($db, $user, $target, $post, $method === 'POST');
            } elseif ($route === '/reports') {
                self::report($db, $user, $target, $input);
            } elseif ($route === '/blocks') {
                self::block($db, $user, $target);
            } else {
                self::query($db, 'DELETE FROM blocks WHERE blocker_id = ? AND blocked_id = ?', [$user, $target]);
            }
            $db->commit();
            return $result;
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
