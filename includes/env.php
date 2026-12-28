<?php
// Settings are read from environment variables, or from a .env file in the
// project root (copy .env.example to .env). Nothing secret lives in source
// control.
//
// Loaded by includes/db.php, so most pages have the settings already. A page
// that works without the database loads this file itself.
function loadEnvFile(string $path): void
{
    if (!is_readable($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim($value, "\"'");
        // Real environment variables win over the .env file
        if (getenv($key) === false) {
            putenv("$key=$value");
        }
    }
}

loadEnvFile(dirname(__DIR__) . '/.env');
