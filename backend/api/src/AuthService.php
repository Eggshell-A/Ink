<?php
/** Handle account operations using a database connection. */

require_once __DIR__ . '/Validator.php';

class AuthService
{
    private PDO $db;

    /** Use the shared PDO connection for account operations. */
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /** Validate and create an account without returning its password hash. */
    public function register(array $input): array
    {
        $username = $input['username'] ?? null;
        $username = is_string($username) ? trim($username) : $username;
        $password = $input['password'] ?? null;

        if (!Validator::username($username)
            || !Validator::password($password)
            || strlen($password) > 72
            || !Validator::adult($input['birth_year'] ?? null, $input['adult_confirmed'] ?? null)) {
            throw new InvalidArgumentException('Invalid registration details.');
        }

        // Bcrypt accepts only the first 72 bytes, so longer passwords are rejected above.
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $statement = $this->db->prepare(
            'INSERT INTO ink_users (username, password_hash, birth_year) VALUES (?, ?, ?)'
        );

        try {
            $statement->execute([$username, $passwordHash, $input['birth_year']]);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw new DomainException('Username is already in use.');
            }
            throw $error;
        }

        return ['id' => (int) $this->db->lastInsertId(), 'username' => $username];
    }

    /** Verify a password and limit repeated failures for a username and IP pair. */
    public function login($username, $password, string $ip): ?array
    {
        $username = is_string($username) ? trim($username) : $username;
        if (!Validator::username($username) || !is_string($password) || strlen($password) > 72) {
            return null;
        }

        // MariaDB advisory locks serialize the check and update for this pair.
        $lockName = 'ink-login-' . substr(hash('sha256', strtolower($username) . '|' . $ip), 0, 48);
        $lock = $this->db->prepare('SELECT GET_LOCK(?, 2)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Could not acquire login lock.');
        }

        try {
            return $this->verifyLogin($username, $password, $ip);
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

    /** Check credentials and update failures while the pair's lock is held. */
    private function verifyLogin(string $username, string $password, string $ip): ?array
    {
        $attempts = $this->db->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE username = ? AND ip = ? '
            . 'AND attempted_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)'
        );
        $attempts->execute([$username, $ip, LOGIN_WINDOW_MINUTES]);
        if ((int) $attempts->fetchColumn() >= LOGIN_MAX_FAILURES) {
            throw new OverflowException('Too many login attempts.');
        }

        $statement = $this->db->prepare('SELECT id, username, password_hash FROM ink_users WHERE username = ?');
        $statement->execute([$username]);
        $user = $statement->fetch();

        // Verify a fixed dummy hash for unknown usernames as well.
        $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!password_verify($password, $hash) || !$user) {
            $failure = $this->db->prepare('INSERT INTO login_attempts (username, ip) VALUES (?, ?)');
            $failure->execute([$username, $ip]);
            return null;
        }

        $clear = $this->db->prepare('DELETE FROM login_attempts WHERE username = ? AND ip = ?');
        $clear->execute([$username, $ip]);
        return ['id' => (int) $user['id'], 'username' => $user['username']];
    }
}
