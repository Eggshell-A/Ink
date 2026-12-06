<?php
/** Handle private profile cards, Interests, and contact sharing between Matches. */
class Matching
{
    /** Dispatch matching routes and keep multi-query reads and writes consistent. */
    public static function handle(PDO $db, int $user, string $route, string $method, array $input): array
    {
        if ($method === 'DELETE' && preg_match('~^/matches/([1-9][0-9]*)$~D', $route, $path)) {
            return self::unmatch($db, $user, (int) $path[1]);
        }

        $db->beginTransaction();
        try {
            if ($method === 'GET' && $route === '/matches') {
                $result = ['matches' => self::matches($db, $user)];
            } elseif ($method === 'POST' && $route === '/discover/respond') {
                $result = self::respond($db, $user, $input);
            } elseif ($method === 'GET' && in_array($route, ['/discover/next', '/inbox'], true)) {
                self::requireComplete($db, $user);
                $inbox = $route === '/inbox';
                $cards = self::candidates($db, $user, $inbox ? 'inbox' : 'discover');
                foreach ($cards as &$card) {
                    $card['id'] = (int) $card['id'];
                    unset($card['incoming']);
                    $card['lines'] = self::lines($db, $card['id']);
                    if ($inbox) {
                        $card['picked_lines'] = self::lines($db, $user, $card['id']);
                    }
                }
                unset($card);
                $result = $inbox
                    ? ['cards' => $cards, 'own_lines' => self::lines($db, $user)]
                    : ['card' => $cards[0] ?? null];
                $result['threshold'] = MATCH_THRESHOLD;
            } else {
                throw new OutOfBoundsException('Page not found.');
            }
            $db->commit();
            return $result;
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    /** Execute a parameterized statement using the application's PDO settings. */
    private static function query(PDO $db, string $sql, array $values): PDOStatement
    {
        $statement = $db->prepare($sql);
        $statement->execute($values);
        return $statement;
    }

    /** Serialize pair changes in the same order even when the other person acts first. */
    private static function lockPair(PDO $db, int $user, int $target): void
    {
        foreach ([min($user, $target), max($user, $target)] as $id) {
            if (!self::query($db, 'SELECT id FROM ink_users WHERE id = ? FOR UPDATE', [$id])->fetchColumn()) {
                throw new OutOfBoundsException('Profile unavailable.');
            }
        }
    }

    /** Check completion even when an API request bypasses the profile editor. */
    private static function requireComplete(PDO $db, int $user): void
    {
        $complete = self::query($db, "SELECT id FROM ink_users WHERE id = ? AND TRIM(contact) <> ''
            AND (SELECT COUNT(*) FROM ink_lines WHERE user_id = ink_users.id) = ?", [$user, LINES_PER_PROFILE]);
        if (!$complete->fetchColumn()) {
            throw new DomainException('Complete your Ink Lines and contact text in Profile first.');
        }
    }

    /** Apply identical visibility rules when presenting a card and when accepting Picks. */
    private static function candidates(PDO $db, int $user, string $mode, int $target = 0): array
    {
        $sql = "WITH candidates AS (
            SELECT u.id, u.username, EXISTS (SELECT 1 FROM interests i
                WHERE i.to_user_id = ? AND i.from_user_id = u.id) AS incoming
            FROM ink_users u
            WHERE u.id <> ? AND (? = 0 OR u.id = ?) AND TRIM(u.contact) <> ''
              AND (SELECT COUNT(*) FROM ink_lines l WHERE l.user_id = u.id) = ?
              AND NOT EXISTS (SELECT 1 FROM blocks b WHERE
                  (b.blocker_id = ? AND b.blocked_id = u.id) OR (b.blocked_id = ? AND b.blocker_id = u.id))
              AND NOT EXISTS (SELECT 1 FROM matches m WHERE
                  m.user_a_id = LEAST(?, u.id) AND m.user_b_id = GREATEST(?, u.id))
              AND NOT EXISTS (SELECT 1 FROM discover_views v WHERE v.viewer_id = ? AND v.target_id = u.id)
        ) SELECT id, username, incoming FROM candidates
          WHERE (? = 'respond' OR incoming = ?)
          ORDER BY CASE WHEN ? = 'discover' THEN RAND() ELSE 0 END, id LIMIT ?";
        return self::query($db, $sql, [
            $user, $user, $target, $target, LINES_PER_PROFILE, $user, $user, $user, $user, $user,
            $mode, (int) ($mode === 'inbox'), $mode, $mode === 'discover' ? 1 : PHP_INT_MAX,
        ])->fetchAll();
    }

    /** Load profile lines in reading order, optionally restricted to the sender's Picks. */
    private static function lines(PDO $db, int $user, int $picker = 0): array
    {
        $rows = self::query($db, 'SELECT id, body FROM ink_lines l WHERE user_id = ?
            AND (? = 0 OR EXISTS (SELECT 1 FROM line_picks p WHERE p.line_id = l.id AND p.viewer_id = ?))
            ORDER BY position', [$user, $picker, $picker])->fetchAll();
        foreach ($rows as &$line) {
            $line['id'] = (int) $line['id'];
        }
        return $rows;
    }

    /** Record a response exactly once and create the corresponding notifications atomically. */
    private static function respond(PDO $db, int $user, array $input): array
    {
        $target = $input['target_id'] ?? null;
        $picks = $input['picked_line_ids'] ?? null;
        if (!is_int($target) || $target < 1 || $target === $user || !is_array($picks)
            || !array_is_list($picks) || count($picks) > LINES_PER_PROFILE) {
            throw new InvalidArgumentException('Choose a valid card and its Ink Lines.');
        }
        self::lockPair($db, $user, $target);
        self::requireComplete($db, $user);
        $card = self::candidates($db, $user, 'respond', $target)[0] ?? null;
        if (!$card) {
            throw new DomainException('This card is no longer available.');
        }
        $allowed = array_column(self::lines($db, $target), 'id');
        foreach ($picks as $id) {
            $index = array_search($id, $allowed, true);
            if ($index === false) {
                throw new InvalidArgumentException('Pick each line from this card at most once.');
            }
            unset($allowed[$index]);
        }
        self::query($db, 'INSERT INTO discover_views (viewer_id, target_id, picked_count) VALUES (?, ?, ?)',
            [$user, $target, count($picks)]);
        foreach ($picks as $id) {
            self::query($db, 'INSERT INTO line_picks (viewer_id, line_id) VALUES (?, ?)', [$user, $id]);
        }
        if (count($picks) < MATCH_THRESHOLD) {
            return ['outcome' => 'skipped'];
        }
        self::query($db, 'INSERT INTO interests (from_user_id, to_user_id) VALUES (?, ?)', [$user, $target]);
        $notice = 'INSERT INTO notifications (user_id, actor_id, type, ref_id) VALUES (?, ?, ?, ?)';
        self::query($db, $notice, [$target, $user, 'interest', null]);
        if (!(int) $card['incoming']) {
            return ['outcome' => 'interest'];
        }
        self::query($db, "INSERT INTO matches (user_a_id, user_b_id, source) VALUES (?, ?, 'discover')",
            [min($user, $target), max($user, $target)]);
        $match = (int) $db->lastInsertId();
        self::query($db, $notice, [$target, $user, 'match', $match]);
        self::query($db, $notice, [$user, $target, 'match', $match]);
        return ['outcome' => 'match'];
    }

    /** Read contact only for the signed-in user's current unblocked Matches. */
    private static function matches(PDO $db, int $user): array
    {
        $rows = self::query($db, "SELECT m.id, u.id AS user_id, u.username,
            CASE WHEN TRIM(me.contact) <> '' AND TRIM(u.contact) <> ''
                AND (SELECT COUNT(*) FROM ink_lines WHERE user_id = me.id) = ?
                AND (SELECT COUNT(*) FROM ink_lines WHERE user_id = u.id) = ?
                THEN u.contact END AS contact
            FROM matches m JOIN ink_users me ON me.id = ? AND me.id IN (m.user_a_id, m.user_b_id)
            JOIN ink_users u ON u.id = IF(m.user_a_id = me.id, m.user_b_id, m.user_a_id)
            WHERE NOT EXISTS (SELECT 1 FROM blocks b WHERE (b.blocker_id = me.id AND b.blocked_id = u.id)
              OR (b.blocker_id = u.id AND b.blocked_id = me.id))
            ORDER BY m.id DESC", [LINES_PER_PROFILE, LINES_PER_PROFILE, $user])->fetchAll();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['user_id'] = (int) $row['user_id'];
            $row['lines'] = self::lines($db, $row['user_id']);
        }
        return $rows;
    }

    /** Find the pair, acquire its locks, then verify membership again in the deletion. */
    private static function unmatch(PDO $db, int $user, int $id): array
    {
        $target = self::query($db, 'SELECT IF(user_a_id = ?, user_b_id, user_a_id)
            FROM matches WHERE id = ? AND ? IN (user_a_id, user_b_id)', [$user, $id, $user])->fetchColumn();
        if (!$target) {
            throw new OutOfBoundsException('Match unavailable.');
        }
        $db->beginTransaction();
        try {
            self::lockPair($db, $user, (int) $target);
            $removed = self::query($db, 'DELETE FROM matches WHERE id = ? AND ? IN (user_a_id, user_b_id)',
                [$id, $user])->rowCount();
            if (!$removed) {
                throw new OutOfBoundsException('Match unavailable.');
            }
            $db->commit();
            return ['removed' => true];
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
