<?php
// Makes the first admin of a site, or gives an admin a new password. In a terminal:
//
//   php database/create-admin.php anna
//
// It asks for the password and saves it in the database that .env is about. Without a terminal at
// the hosting company, run it on your own computer with --sql. Then it doesn't save anything, it
// prints a line to paste into the tab "SQL" of phpMyAdmin:
//
//   php database/create-admin.php anna --sql
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$arguments = array_slice($argv, 1);
$isSql     = in_array('--sql', $arguments, true);
$username  = trim(current(array_diff($arguments, ['--sql'])) ?: '');

function stopBecause(string $words): never
{
    fwrite(STDERR, $words . "\n");
    exit(1);
}

if (!preg_match('/^[\w.-]{3,50}$/D', $username)) {
    stopBecause("Use it like this: php database/create-admin.php <username>\nThe username has 3 to 50 letters, numbers, dots, - or _.");
}

require_once __DIR__ . '/../includes/passwords.php';
require_once __DIR__ . ($isSql ? '/../includes/helpers.php' : '/../includes/db.php');

// What is typed stays invisible in a terminal
function askPassword(string $question): string
{
    $isTerminal = stream_isatty(STDIN);
    fwrite(STDERR, $question);
    if ($isTerminal) {
        shell_exec('stty -echo 2>/dev/null');
    }
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if ($isTerminal) {
        shell_exec('stty echo 2>/dev/null');
    }
    fwrite(STDERR, "\n");
    return $password;
}

$password = askPassword("Password for $username: ");
if ($password === DEMO_PASSWORD) {
    stopBecause('That is the password of the demo data. Everybody knows it.');
}
if ($error = newPasswordError($password, [$username])) {
    stopBecause(PASSWORD_ERROR_MESSAGES[$error]);
}
if (askPassword('The same again: ') !== $password) {
    stopBecause('That wasn’t the same. Nothing is saved.');
}

$sql = 'INSERT INTO admins (username, password) VALUES (%s, %s) ON DUPLICATE KEY UPDATE password = VALUES(password)';
if ($isSql) {
    // Neither of the two can have a quote or a backslash in it
    printf($sql . ";\n", "'$username'", "'" . hashPassword($password) . "'");
} else {
    /** @var mysqli $conn */
    runSql($conn, sprintf($sql, '?', '?'), [$username, hashPassword($password)]);
    echo "Saved. $username can log in at admin/login.php.\n";
}
