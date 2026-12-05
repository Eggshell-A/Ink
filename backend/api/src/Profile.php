<?php
/** Store each account's five profile lines in reading order. */
class Profile
{
    /** Return private settings and completion status for the session owner. */
    public static function own(PDO $db, int $user): array
    {
        $query = $db->prepare('SELECT contact FROM ink_users WHERE id = ?');
        $query->execute([$user]);
        $contact = (string) $query->fetchColumn();
        $lines = self::lines($db, $user);
        return [
            'lines' => $lines,
            'contact' => $contact,
            'complete' => count($lines) === LINES_PER_PROFILE && $contact !== '',
        ];
    }

    /** Save or clear the account owner's contact text. */
    public static function saveContact(PDO $db, int $user, $input): void
    {
        $contact = is_string($input) ? preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $input) : null;
        if ($contact === null || !preg_match('/\A.{0,' . CONTACT_MAX_LENGTH . '}\z/us', $contact)) {
            throw new InvalidArgumentException('Enter contact text of up to 100 characters.');
        }
        $statement = $db->prepare('UPDATE ink_users SET contact = ? WHERE id = ?');
        $statement->execute([$contact === '' ? null : $contact, $user]);
    }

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
