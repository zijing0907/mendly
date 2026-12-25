<?php
// Everything about a new password, in one place: sign-up, the profile page
// and password resets all ask here. Logging in doesn't ask for the rules, so a
// password from before a rule keeps working.

const PASSWORD_MIN_LENGTH = 8;

// The ones that people choose most, so the first ones a stranger tries.
// Anything shorter than PASSWORD_MIN_LENGTH is refused anyway. Lower case.
const COMMON_PASSWORDS = [
    '00000000', '11111111', '88888888', '99999999', '12341234', '11223344', '12344321', '87654321',
    '12345678', '123456789', '1234567890', '0123456789', '987654321', '0987654321', '111111111', '123123123',
    'password', 'password1', 'password12', 'password123', 'password1234', 'passw0rd', 'p@ssword', 'p@ssw0rd',
    'qwertyui', 'qwertyuiop', 'qwerty12', 'qwerty123', 'qwerty1234', 'asdfghjk', 'asdfghjkl', 'zxcvbnm123',
    '1q2w3e4r', '1q2w3e4r5t', '1qaz2wsx', 'q1w2e3r4', 'abcdefgh', 'abcd1234', 'abc12345', 'abc123456',
    '1234abcd', 'a1b2c3d4', 'aa123456', 'a12345678', 'a123456789', 'iloveyou', 'iloveyou1', 'iloveyou2',
    'sunshine', 'princess', 'football', 'baseball', 'superman', 'starwars', 'whatever', 'computer',
    'internet', 'jennifer', 'michelle', 'trustno1', 'malaysia', 'malaysia1', 'malaysia123', 'welcome1',
    'welcome123', 'letmein1', 'letmein123', 'changeme', 'admin123', 'admin1234', 'administrator', 'test1234',
    'secret123', 'mendly12', 'mendly123', 'mendly1234', 'mendly2026',
];

// What is wrong with a new password, as the ?error= code of the page it came
// from. Null when it's fine.
function newPasswordError(string $password): ?string
{
    if (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'weak_password';
    }
    if (in_array(mb_strtolower($password), COMMON_PASSWORDS, true)) {
        return 'common_password';
    }
    return null;
}

// The messages for those two codes
const PASSWORD_ERROR_MESSAGES = [
    'weak_password'   => 'Password must contain at least ' . PASSWORD_MIN_LENGTH . ' characters.',
    'common_password' => 'Password is too easy to guess. Please choose another one.',
];

// The same rules as attributes of the password field, for the check in the
// browser (newPasswordMistake in assets/js/forms.js).
function newPasswordRules(): string
{
    return 'minlength="' . PASSWORD_MIN_LENGTH . '" data-common="' . e(implode(' ', COMMON_PASSWORDS)) . '"';
}

// How a password is stored: slowly on purpose, so that nobody can try millions
// of guesses if the database ever leaks. The cost is fixed because PHP's own
// default depends on its version (12 instead of 10 from PHP 8.4 on), and then
// checking a password would not take equally long for every account.
const PASSWORD_COST = 10;

function hashPassword(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => PASSWORD_COST]);
}
