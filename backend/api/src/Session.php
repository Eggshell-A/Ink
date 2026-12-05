<?php
/** Configure the user session and its CSRF token. */

class Session
{
    /** Start a session with a secure cookie scoped to the Ink application. */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/ink/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** Rotate the anonymous session before storing the authenticated identity. */
    public static function login(array $user): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Session rotation failed.');
        }
        $_SESSION = ['user' => $user];
    }

    /** Destroy the session and expire its application-scoped cookie. */
    public static function logout(): void
    {
        $_SESSION = [];
        if (!session_destroy()) {
            throw new RuntimeException('Session destruction failed.');
        }
        $options = session_get_cookie_params();
        unset($options['lifetime']);
        $options['expires'] = time() - 3600;
        setcookie(session_name(), '', $options);
    }

    /** Return the session's random CSRF token, creating one when needed. */
    public static function csrfToken(): string
    {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    /** Check an incoming token without revealing which characters matched. */
    public static function isValidCsrfToken(?string $token): bool
    {
        return $token !== null
            && isset($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }
}
