<?php
// Settings are read from environment variables, or from a .env file in the
// project root (copy .env.example to .env). Nothing secret lives in source
// control.
//
// Loaded by includes/helpers.php, so every page has the settings already.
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

// Is this somebody's own computer? Only APP_ENV=development in .env says so. Then links that
// belong into an email are shown on the page, error messages say what is wrong, and the demo
// admin can log in. Without it the site is careful, because it could be online.
//
// A forgotten setting does no harm either: the visitor has to be on this computer or in the same
// network, nothing in front of the site (a proxy) has passed them on, and APP_URL isn't https://.
function isDevelopment(): bool
{
    if (getenv('APP_ENV') !== 'development') {
        return false;
    }
    $address = str_replace('::ffff:', '', $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $isNear  = in_array($address, ['127.0.0.1', '::1'], true)
        || filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    return $isNear && !cameThroughProxy() && !isHttpsSite();
}

function cameThroughProxy(): bool
{
    return array_intersect_key($_SERVER, array_flip([
        'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED', 'HTTP_VIA', 'HTTP_CF_CONNECTING_IP',
    ])) !== [];
}

// Is the site online under an address with https://? APP_URL says so.
function isHttpsSite(): bool
{
    return stripos((string) getenv('APP_URL'), 'https://') === 0;
}
