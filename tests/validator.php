<?php
/** Check server-side registration validation at its boundaries. */

require __DIR__ . '/../backend/api/src/Validator.php';

$checks = [
    'shortest username' => Validator::username('abc'),
    'longest username' => Validator::username(str_repeat('a', 20)),
    'underscore and digits' => Validator::username('ink_123'),
    'username too short' => !Validator::username('ab'),
    'username too long' => !Validator::username(str_repeat('a', 21)),
    'username punctuation' => !Validator::username('ink-user'),
    'username wrong type' => !Validator::username(123),
    'shortest password' => Validator::password('12345678'),
    'password too short' => !Validator::password('1234567'),
    'Unicode password too short' => !Validator::password('密碼密碼密碼密'),
    'password with null byte' => !Validator::password("1234567\0"),
    'password wrong type' => !Validator::password(null),
    'eligible birth year' => Validator::adult(2007, true, 2026),
    'underage birth year' => !Validator::adult(2008, true, 2026),
    'future birth year' => !Validator::adult(2027, true, 2026),
    'invalid birth year' => !Validator::adult(0, true, 2026),
    'birth year wrong type' => !Validator::adult('2007', true, 2026),
    'confirmation required' => !Validator::adult(2007, false, 2026),
];

foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$passed) {
        exit(1);
    }
}
