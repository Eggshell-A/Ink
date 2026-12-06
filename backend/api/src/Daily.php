<?php
/** Draw one anonymous Ink Line per Hong Kong day and honour current pool consent. */
class Daily
{
    /** Keep a draw or response atomic, including simultaneous draws in opposite directions. */
    public static function handle(PDO $db, int $user, string $route, string $method, array $input): array
    {
        $methods = [
            '/daily' => 'GET',
            '/daily/settings' => 'PUT',
            '/daily/draw' => 'POST',
            '/daily/match' => 'POST',
            '/daily/pass' => 'POST',
        ];
        if (($methods[$route] ?? null) !== $method) {
            throw new OutOfBoundsException('Daily Ink action not found.');
        }
        for ($attempt = 0; ; $attempt++) {
            // Recheck the candidate after locking their account, using their latest committed settings.
            $db->prepare('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')->execute();
            $db->beginTransaction();
            try {
                $result = self::process($db, $user, $route, $input);
                $db->commit();
                if ($result !== null) {
                    return $result;
                }
                // Another request won the first draw. Acquire its actual pair on the next attempt.
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                if ($attempt < 2 && $error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1213) {
                    continue;
                }
                throw $error;
            }
        }
    }

    /** Read the session owner's settings and apply only today's requested transition. */
    private static function process(PDO $db, int $user, string $route, array $input): ?array
    {
        $day = (new DateTimeImmutable('now', new DateTimeZone(TIMEZONE)))->format('Y-m-d');
        $stored = $db->prepare('SELECT id, line_id, target_user_id, status FROM daily_draws
            WHERE user_id = ? AND draw_date = ?');
        $stored->execute([$user, $day]);
        $previous = $stored->fetch(PDO::FETCH_ASSOC);
        $line = null;
        if (!$previous && $route === '/daily/draw') {
            $line = self::eligibleLine($db, $user, $day, null);
        }
        $target = (int) ($previous['target_user_id'] ?? $line['user_id'] ?? $user);
        // Acquire the same ordered pair as Discover and blocking, before checking either user.
        $lock = $db->prepare('SELECT id FROM ink_users WHERE id = ? FOR UPDATE');
        foreach (array_unique([min($user, $target), max($user, $target)]) as $id) {
            $lock->execute([$id]);
            $lock->fetchColumn();
        }
        $owner = $db->prepare("SELECT in_daily_pool, COALESCE(TRIM(contact), '') <> '' AS has_contact
            FROM ink_users WHERE id = ?");
        $owner->execute([$user]);
        $account = $owner->fetch(PDO::FETCH_ASSOC);
        if (!$account) {
            throw new OutOfBoundsException('Account not found.');
        }
        $lines = $db->prepare('SELECT COUNT(*) FROM ink_lines WHERE user_id = ?');
        $lines->execute([$user]);
        $complete = (bool) $account['has_contact'] && (int) $lines->fetchColumn() === LINES_PER_PROFILE;
        $enabled = (bool) $account['in_daily_pool'];

        if ($route === '/daily/settings') {
            if (!is_bool($input['enabled'] ?? null)) {
                throw new InvalidArgumentException('Choose whether to join the Daily Ink pool.');
            }
            $enabled = $input['enabled'];
            if ($enabled && !$complete) {
                throw new DomainException('Complete your profile before joining Daily Ink.');
            }
            $db->prepare('UPDATE ink_users SET in_daily_pool = ? WHERE id = ?')->execute([(int) $enabled, $user]);
        }
        $state = ['enabled' => $enabled, 'complete' => $complete, 'date' => $day];
        $read = $route === '/daily' || $route === '/daily/settings';
        if (!$enabled || !$complete) {
            if (!$read) {
                throw new DomainException('Complete your profile and join the Daily Ink pool first.');
            }
            return $state + ['status' => $complete ? 'disabled' : 'incomplete'];
        }

        $stored->execute([$user, $day]);
        $draw = $stored->fetch(PDO::FETCH_ASSOC);
        if ($draw && (int) $draw['target_user_id'] !== $target) {
            return null;
        }
        $respond = $route === '/daily/match' || $route === '/daily/pass';
        if ($respond && (!$draw || $draw['status'] !== 'pending' || ($input['date'] ?? $day) !== $day)) {
            throw new DomainException('There is no pending draw for this day.');
        }
        if ($draw && $draw['status'] !== 'pending') {
            return $state + ['status' => $draw['status']];
        }
        if (!$draw && $read) {
            return $state + ['status' => 'ready'];
        }

        $lineId = $draw['line_id'] ?? $line['id'] ?? null;
        $line = $lineId ? self::eligibleLine($db, $user, $day, (int) $lineId) : null;
        if (!$line) {
            if ($respond) {
                throw new DomainException('This draw is no longer available.');
            }
            return $state + ['status' => $draw ? 'unavailable' : 'empty'];
        }
        if (!$draw) {
            $db->prepare('INSERT INTO daily_draws (user_id, draw_date, line_id, target_user_id)
                VALUES (?, ?, ?, ?)')->execute([$user, $day, $line['id'], $line['user_id']]);
        }
        if (!$respond) {
            return $state + ['status' => 'pending', 'line' => $line['body']];
        }
        $status = 'passed';
        if ($route === '/daily/match') {
            $target = (int) $draw['target_user_id'];
            $db->prepare("INSERT INTO matches (user_a_id, user_b_id, source) VALUES (?, ?, 'daily')")
                ->execute([min($user, $target), max($user, $target)]);
            $match = (int) $db->lastInsertId();
            $db->prepare("INSERT INTO notifications (user_id, type, actor_id, ref_id)
                VALUES (?, 'match', ?, ?), (?, 'match', ?, ?)")
                ->execute([$user, $target, $match, $target, $user, $match]);
            $status = 'matched';
        }
        $db->prepare('UPDATE daily_draws SET status = ? WHERE id = ?')->execute([$status, $draw['id']]);
        return $state + ['status' => $status];
    }

    /** Choose a random eligible line, or validate the same stored line without re-rolling. */
    private static function eligibleLine(PDO $db, int $user, string $day, ?int $line): ?array
    {
        $query = $db->prepare("SELECT l.id, l.user_id, l.body FROM ink_lines l
            JOIN ink_users u ON u.id = l.user_id
            WHERE l.id = COALESCE(?, l.id) AND u.id <> ? AND u.in_daily_pool = 1
            AND COALESCE(TRIM(u.contact), '') <> ''
            AND (SELECT COUNT(*) FROM ink_lines p WHERE p.user_id = u.id) = ?
            AND NOT EXISTS (SELECT 1 FROM blocks b WHERE (b.blocker_id = ? AND b.blocked_id = u.id)
                OR (b.blocker_id = u.id AND b.blocked_id = ?))
            AND NOT EXISTS (SELECT 1 FROM matches m WHERE m.user_a_id = LEAST(?, u.id)
                AND m.user_b_id = GREATEST(?, u.id))
            AND NOT EXISTS (SELECT 1 FROM daily_draws d WHERE d.user_id = ? AND d.target_user_id = u.id
                AND d.draw_date <> ?)
            ORDER BY RAND() LIMIT 1");
        $query->execute([$line, $user, LINES_PER_PROFILE, $user, $user, $user, $user, $user, $day]);
        return $query->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
