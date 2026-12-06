<?php
/** Read one timeline page visible to a signed-in account. */
class Timeline
{
    /** Fetch one extra row to determine whether another page exists. */
    public static function page(PDO $db, int $viewer, ?int $before, int $limit): array
    {
        $sql = 'SELECT p.id, p.user_id, p.body, u.username, p.created_at, p.updated_at,
                    (SELECT COUNT(*) FROM post_resonances r WHERE r.post_id = p.id) AS resonance_count,
                    EXISTS (SELECT 1 FROM post_resonances r WHERE r.post_id = p.id AND r.user_id = ?) AS resonated
                FROM posts p JOIN ink_users u ON u.id = p.user_id
                WHERE NOT EXISTS (
                    SELECT 1 FROM blocks b
                    WHERE (b.blocker_id = ? AND b.blocked_id = p.user_id)
                       OR (b.blocked_id = ? AND b.blocker_id = p.user_id)
                )';
        $params = [$viewer, $viewer, $viewer];
        if ($before !== null) {
            $sql .= ' AND p.id < ?';
            $params[] = $before;
        }
        $statement = $db->prepare($sql . ' ORDER BY p.id DESC LIMIT ?');
        $params[] = $limit + 1;
        foreach ($params as $index => $value) {
            $statement->bindValue($index + 1, $value, PDO::PARAM_INT);
        }
        $statement->execute();
        $posts = $statement->fetchAll();
        $next = null;
        if (count($posts) > $limit) {
            array_pop($posts);
            $next = (int) end($posts)['id'];
        }
        foreach ($posts as &$post) {
            $post['resonance_count'] = (int) $post['resonance_count'];
            $post['resonated'] = (bool) $post['resonated'];
        }
        return ['posts' => $posts, 'next_before_id' => $next];
    }
}
