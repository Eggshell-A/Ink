<?php
/** Check session cookie settings and CSRF token validation. */

require __DIR__ . '/../backend/api/src/Session.php';

Session::start();
$cookie = session_get_cookie_params();
$token = Session::csrfToken();
$checks = [
    'secure cookie' => $cookie['secure'] === true,
    'HTTP-only cookie' => $cookie['httponly'] === true,
    'same-site cookie' => $cookie['samesite'] === 'Lax',
    'token generated' => strlen($token) === 64 && ctype_xdigit($token),
    'token remains stable' => $token === Session::csrfToken(),
    'correct token accepted' => Session::isValidCsrfToken($token),
    'missing token rejected' => !Session::isValidCsrfToken(null),
    'incorrect token rejected' => !Session::isValidCsrfToken(str_repeat('0', 64)),
];

foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$passed) {
        exit(1);
    }
}
