<?php
/** Validate registration input on the server. */

require_once __DIR__ . '/../config/constants.php';

class Validator
{
    /** Accept usernames of 3 to 20 ASCII letters, digits or underscores. */
    public static function username($value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9_]{3,20}\z/D', $value) === 1;
    }

    /** Require at least eight valid UTF-8 characters and no null bytes. */
    public static function password($value): bool
    {
        return is_string($value)
            && strpos($value, "\0") === false
            && preg_match('/\A.{8,}\z/us', $value) === 1;
    }

    /** Check the conservative birth-year rule and explicit adult confirmation. */
    public static function adult($birthYear, $confirmed, ?int $currentYear = null): bool
    {
        if (!is_int($birthYear) || $confirmed !== true || $birthYear < 1) {
            return false;
        }

        $currentYear = $currentYear ?? (int) (new DateTimeImmutable('now', new DateTimeZone(TIMEZONE)))->format('Y');
        return $currentYear - $birthYear >= MIN_AGE_YEAR_GAP;
    }
}
