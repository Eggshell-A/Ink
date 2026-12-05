<?php
/** Store each account's five profile lines in reading order. */
class Profile
{
    /** Return only the current user's lines, including an empty list for a new profile. */
    public static function lines(PDO $db, int $user): array
    {
        $statement = $db->prepare('SELECT body FROM ink_lines WHERE user_id = ? ORDER BY position');
        $statement->execute([$user]);
        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Validate the complete replacement before changing any rows. Preserve existing line IDs. */
    public static function saveLines(PDO $db, int $user, $input): array
    {
        if (!is_array($input) || !array_is_list($input) || count($input) !== LINES_PER_PROFILE) {
            throw new InvalidArgumentException();
        }
        $lines = [];
        foreach ($input as $line) {
            $body = is_string($line) ? preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $line) : null;
            if ($body === null || !preg_match('/\A.{1,' . LINE_MAX_LENGTH . '}\z/us', $body)) {
                throw new InvalidArgumentException();
            }
            $lines[] = $body;
        }

        $db->beginTransaction();
        try {
            $save = $db->prepare('INSERT INTO ink_lines (user_id, position, body) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE body = VALUES(body)');
            foreach ($lines as $index => $body) {
                $save->execute([$user, $index + 1, $body]);
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        return $lines;
    }
}
