<?php
// Small helpers shared across pages, in plain PHP and deliberately tiny.
require_once __DIR__ . '/env.php';   // the settings in .env, isDevelopment()

// ---------------------------------------------------------------------
// When something goes wrong
// ---------------------------------------------------------------------
// What PHP has to say about a mistake is for the log. Only on somebody's own computer it is on
// the page too.
if (!isDevelopment()) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    set_exception_handler(function (Throwable $problem): void {
        error_log('Mendly: ' . $problem);
        stopWith(500, 'Something went wrong', 'Something went wrong. Please try again.');
    });
}

// The end of a page that can't go on, in a few words. Scripts get them as JSON.
function stopWith(int $status, string $title, string $words): never
{
    if (!headers_sent()) {
        http_response_code($status);
    }
    if (wantsJson() || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['error' => $words]);
    } else {
        echo '<!DOCTYPE html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($title) . '</title>'
            . '<p style="font-family:sans-serif;margin:40px">' . e($words)
            . ' <a href="' . e(url('index.php')) . '">Back to Mendly</a></p>';
    }
    exit;
}

// ---------------------------------------------------------------------
// Session cookie and browser protection
// ---------------------------------------------------------------------
// Is the visitor here over HTTPS? Where a proxy in front of the site takes care of that, PHP
// doesn't notice, but APP_URL says it.
function isHttps(): bool
{
    return arrivedOverHttps() || isHttpsSite();
}

function arrivedOverHttps(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

// A site with an https:// address is never used without it: the login cookie wouldn't come
// along. The cookie here stops a circle, if a proxy doesn't say how the visitor came.
if (isHttpsSite() && PHP_SAPI !== 'cli') {
    header('Strict-Transport-Security: max-age=15552000');
    $cameOver = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0]));
    $isPlain  = $cameOver === 'http' || $cameOver === '' && !arrivedOverHttps() && !cameThroughProxy();
    if ($isPlain && in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true) && !isset($_COOKIE['mendly_https'])) {
        setcookie('mendly_https', '1', ['expires' => time() + 60, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        $address = (string) parse_url((string) getenv('APP_URL'), PHP_URL_HOST);
        $port    = parse_url((string) getenv('APP_URL'), PHP_URL_PORT);
        header('Location: https://' . $address . ($port ? ":$port" : '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
        exit;
    }
}

// The only place that starts a session, so every login cookie is protected
// in the same way.
if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'name'            => 'mendly_session',   // not shared with other projects on localhost
        'cookie_httponly' => true,               // JavaScript can't read it
        'cookie_samesite' => 'Lax',              // other sites can't send a form with it
        'cookie_secure'   => isHttps(),          // on an HTTPS site it never travels unencrypted
        'use_strict_mode' => true,               // an ID that PHP didn't make itself is replaced
    ]);
}

// Tell the browser what a Mendly page may do. The important line is
// script-src: only the files in our own folders run as scripts. If somebody
// ever got a <script> or an onclick="..." into a page, it would stay dead.
// (So ours can't be written into the pages either: they live in assets/js/.)
header('Content-Security-Policy: ' . implode('; ', [
    "default-src 'self'",
    "script-src 'self'",
    "style-src 'self' 'unsafe-inline'",   // style="--rating: 4.5" on the stars
    "img-src 'self' data: blob:",         // profile photos, previews of chosen files
    "media-src 'self' blob:",             // the same for videos
    "frame-src 'none'",
    "object-src 'none'",
    "base-uri 'self'",
    "form-action 'self'",
    "frame-ancestors 'none'",
]));
header('X-Frame-Options: DENY');                              // frame-ancestors for old browsers
header('X-Content-Type-Options: nosniff');                    // never guess what a file is
header('Referrer-Policy: strict-origin-when-cross-origin');   // other sites don't see which page
header_remove('X-Powered-By');                                // nobody needs our PHP version

require_once __DIR__ . '/icons.php';   // icon(), nameInitials()

// ---------------------------------------------------------------------
// URLs
// ---------------------------------------------------------------------
// Pages live in pages/, form handlers in actions/ and JSON endpoints in
// api/, so links can't just be "login.php" any more. basePath() works out
// the web path of the project root by comparing the running script's URL
// (SCRIPT_NAME) with its location on disk. That gives "/mendly" under
// XAMPP (htdocs/mendly) and "" with `php -S`, without any configuration.
function basePath(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $root   = str_replace('\\', '/', (string) realpath(dirname(__DIR__)));
    $script = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $name   = $_SERVER['SCRIPT_NAME'] ?? '';

    $base = '';
    if ($root !== '' && strncasecmp($script, $root, strlen($root)) === 0) {
        $relative = substr($script, strlen($root));            // e.g. "/pages/login.php"
        if ($relative !== '' && substr($name, -strlen($relative)) === $relative) {
            $base = substr($name, 0, -strlen($relative));      // e.g. "/mendly"
        }
    }
    return $base;
}

// Absolute web path for something in the project, e.g. url('pages/login.php').
// Every page also prints a <base href> tag pointing at url(), so plain
// relative links in HTML and JavaScript resolve from the project root too.
function url(string $path = ''): string
{
    return basePath() . '/' . ltrim($path, '/');
}

// Link to a CSS or JavaScript file with a version number attached: the
// time the file last changed, e.g. assets/css/global.css?v=1763240000.
// When a file is edited its link changes, so browsers download the new
// copy instead of reusing an old cached one (which once left the new
// icons unstyled: huge and black).
function asset(string $path): string
{
    $file    = dirname(__DIR__) . '/' . ltrim($path, '/');
    $version = is_file($file) ? filemtime($file) : 0;
    return e($path . ($version ? '?v=' . $version : ''));
}

// Redirect to a project path and stop.
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

// Redirect without stopping: the visitor is already on the next page while
// this script finishes something slow.
function redirectAndContinue(string $path): void
{
    session_write_close();   // or the next page would wait for this script
    ignore_user_abort(true);
    header('Location: ' . url($path));
    header('Content-Length: 0');
    header('Connection: close');
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
}

// Is it a script of ours that is asking (fetch), and wants to know how it went?
// Otherwise it's the browser, on its way to the next page.
function wantsJson(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

// Why something can't be done, in words for the person who wants it. $status is the HTTP
// status: 400 or 422 for a mistake, 401 not logged in, 403 not theirs, 409 too late. $more
// goes along in the answer, for example which field it is about.
class Refusal extends RuntimeException
{
    public function __construct(string $message, int $status, public readonly array $more = [])
    {
        parent::__construct($message, $status);
    }
}

// The answer of an endpoint in api/: what $work returns, or why it couldn't be done. What
// goes wrong in the database is for the log, not for the visitor.
function answerJson(callable $work): never
{
    header('Content-Type: application/json');
    try {
        $answer = $work();
    } catch (Refusal $refusal) {
        http_response_code($refusal->getCode());
        $answer = ['error' => $refusal->getMessage()] + $refusal->more;
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        http_response_code(500);
        $answer = ['error' => 'Something went wrong. Please try again.'];
    }
    echo json_encode($answer, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Who sends this form, for an endpoint that only customers or only experts may use
function sentBy(string $role): int
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new Refusal('This only takes forms.', 405);
    }
    if (currentRole() !== $role) {
        throw new Refusal('Please log in as ' . ($role === 'expert' ? 'an expert' : 'a customer') . ' first.', 401);
    }
    return (int) $_SESSION['user_id'];
}

// A word from the address of a page, like ?error=locked. Whatever isn't text is empty.
function askedWord(string $name): string
{
    return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
}

// A password, exactly as it was typed. Whatever isn't text is empty.
function sentPassword(string $field): string
{
    return is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
}

// A text field of a form, without space around the words. Whatever isn't text is empty.
function sentText(string $field): string
{
    $text = is_string($_POST[$field] ?? null) ? str_replace("\r\n", "\n", mb_scrub($_POST[$field])) : '';
    return trimmed($text);
}

// Without the space at both ends, of any kind, also the marks that nobody can see
function trimmed(string $text): string
{
    return preg_replace('/^[\s\p{Z}\p{Cf}]+|[\s\p{Z}\p{Cf}]+$/u', '', $text);
}

// Escape a value for HTML output. Accepts NULL (common for optional DB
// columns) so pages don't trigger "passing null to htmlspecialchars"
// deprecation warnings on PHP 8.1+.
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// An email with its full ending. PHP alone also accepts "ali@gmail.c". ".con"
// doesn't exist, and "gmail.co" is a ".com" that isn't finished.
// The pages use the same rule (emailMistake in assets/js/forms.js).
function isEmailAddress(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && preg_match('/\.[a-z][a-z0-9-]*[a-z0-9]$/i', $email) === 1
        && preg_match('/\.con$|@(gmail|icloud)\.(?!com$)|@(hotmail|outlook|yahoo)\.co$/i', $email) === 0;
}

// The least a name needs: not "A", "@" or "123"
const TWO_LETTERS = '/\p{L}.*\p{L}/u';

// At the start, at the end or twice, a sign is a slip: "@May", "Emily @", "Ah--Kow"
const LOOSE_SIGN = "/^[@\/.-]|[@\/-]$|(['‘’.@\/-])\s*\\1/u";

// Letters, in any language, and the signs real names have: S. Kumar,
// Siti O’Neil, Tan Ah-Kow, Muthu A/L Raman, Lim Mei @ May.
// The pages use the same rule (nameMistake in assets/js/forms.js).
function isFullName(string $name): bool
{
    return preg_match("/^[\p{L}\p{M}\s'‘’.@\/-]{2,100}$/u", $name) === 1
        && preg_match(TWO_LETTERS, $name) === 1
        && preg_match(LOOSE_SIGN, $name) === 0
        && preg_match('/^[^\s@]+@[^\s@]+$/u', $name) === 0; // not an email address
}

const INVALID_NAME_MESSAGE = 'Please enter your full name in letters, for example Emily Tan.';

// "99 Shoe Repair" is a business, "99" or "@" is not.
// The pages use the same rule (businessNameMistake in assets/js/forms.js).
function isBusinessName(string $name): bool
{
    return preg_match(TWO_LETTERS, $name) === 1 && mb_strlen($name) <= 150;
}

const INVALID_BUSINESS_NAME_MESSAGE = 'Please enter a business name in letters, for example Tan Shoe Repair.';

// What an expert can answer to "Years of Experience"
const EXPERIENCE_LABELS = [
    '0-1'  => 'Less than 1 year',
    '1-3'  => '1 – 3 years',
    '3-5'  => '3 – 5 years',
    '5-10' => '5 – 10 years',
    '10+'  => '10+ years',
];

const INVALID_EXPERIENCE_MESSAGE = 'Please select your years of experience.';

// What an expert writes about their work: 20 to 300 characters.
// The pages use the same rule (descriptionMistake in assets/js/forms.js).
function isDescription(string $text): bool
{
    return preg_match('/^.{20,300}$/su', $text) === 1;
}

const INVALID_DESCRIPTION_MESSAGE = 'Please enter a professional description of 20 to 300 characters.';

// A Malaysian phone number, typed in any way, comes back as digits: "+60 12-345 6789"
// is "0123456789". Null if it can't be one. $hasCode is for a field with a fixed
// +60 in front of it, where nobody has to type the 0: "12 345 6789".
// The pages use the same rule (phoneMistake in assets/js/forms.js).
function phoneNumber(string $typed, bool $hasCode = false): ?string
{
    // A number copied from Contacts comes with invisible marks
    $typed = trim(preg_replace('/\p{Cf}/u', '', $typed) ?? '');

    // Digits, and between them any kind of space or hyphen (\p{Z}, \p{Pd}), dots or brackets
    if (!preg_match('/^[+(]{0,2}\d([\p{Z}\p{Pd}().]{0,3}\d)*$/u', $typed)) {
        return null;
    }

    $number = preg_replace('/\D/', '', $typed);
    $number = preg_replace('/^600?/', '0', $number); // +60 12 is 012
    if ($hasCode && preg_match('/^\(?[1-9]/', $typed)) {
        $number = preg_replace('/^0?/', '0', $number);
    }

    // 011 and 015 have 11 digits, the other mobile numbers and 03 have 10,
    // and the other landlines 9
    $isRight = preg_match('/^(01[15]\d{8}|01[^15]\d{7}|03\d{8}|0[4-9]\d{7})$/', $number);

    return $isRight ? $number : null;
}

const INVALID_PHONE_MESSAGE = 'Please enter a Malaysian phone number with 10 or 11 digits (9 for a landline), for example 0123456789.';

// Where a customer or expert is, in one line: "Ipoh, Perak". Takes their row from
// the database. An old account may have only a state or only a city.
function placeName(array $account): string
{
    return implode(', ', array_filter([$account['city'], $account['state']]));
}

// The address of somebody's own photo, for the header and My account (api/my-photo.php), or null
// without one. The browser keeps the photo. A new one has another address.
function ownPhoto(?string $data, ?string $mime): ?string
{
    return $data && in_array($mime, PROFILE_PHOTO_TYPES, true) ? 'api/my-photo.php?v=' . hash('crc32b', $data) : null;
}

const PROFILE_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

// Role of whoever is logged in: 'customer', 'expert', or 'guest'.
function currentRole(): string
{
    return isset($_SESSION['user_id']) ? ($_SESSION['role'] ?? 'guest') : 'guest';
}

// Gatekeeper for pages that need a specific kind of account. Sends guests
// to the login page and the wrong role to the home page, otherwise returns
// the logged-in user's ID.
function requireRole(string $role): int
{
    if (!isset($_SESSION['user_id'])) {
        redirect('pages/login.php');
    }
    if (currentRole() !== $role) {
        redirect('index.php');
    }
    return (int) $_SESSION['user_id'];
}

// Map a detected image MIME type to a safe file extension. Uploads are
// always saved with an extension we choose, never the one the browser
// sent, so a file named "shell.php" can't end up executable on the server.
function safeImageExtension(string $tmpPath): ?string
{
    $info = @getimagesize($tmpPath);
    if ($info === false) {
        return null;
    }
    $map = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];
    return $map[$info[2]] ?? null;
}

// ---------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------
// Without this, another website could make a logged-in visitor's browser
// submit a form to Mendly (change their email, delete a service...) and the
// browser would helpfully attach their session cookie.
//
// Each session gets a random secret. Our pages put it in every form
// (csrfField) and in a <meta> tag that JavaScript sends back as an
// X-CSRF-Token header. Another site can trigger the request but can't read
// the secret, so the check at the bottom of this file rejects it.
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

// php.ini sizes like "8M" or "512K" in bytes (0 = no limit)
function iniBytes($value): int
{
    $value = trim((string) $value);
    $bytes = (int) $value;
    switch (strtoupper(substr($value, -1))) {
        case 'G': $bytes *= 1024;
        // no break
        case 'M': $bytes *= 1024;
        // no break
        case 'K': $bytes *= 1024;
    }
    return $bytes > 0 ? $bytes : PHP_INT_MAX;
}

// The biggest file, in MB, that can really be sent: what we want to allow, or
// php.ini's own limit where that is lower (PHP's default is only 2MB).
function uploadLimitMB(int $wanted): int
{
    $serverLimit = min(iniBytes(ini_get('upload_max_filesize')), iniBytes(ini_get('post_max_size')));
    return min($wanted, intdiv($serverLimit, 1024 * 1024));
}

// Stop a POST request that doesn't carry this session's token.
function verifyCsrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }

    $isScript = wantsJson() || strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false;

    // When an upload is bigger than PHP's post_max_size, PHP throws the whole
    // body away, token included. Say what actually went wrong. (JSON bodies
    // also leave $_POST empty, so compare against the real limit.)
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > iniBytes(ini_get('post_max_size'))) {
        $message = 'That upload is too large. Please choose smaller files.';
    } else {
        $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (is_string($sent) && $sent !== '' && hash_equals(csrfToken(), $sent)) {
            return;
        }
        $message = $isScript
            ? 'Your session has expired. Please refresh the page and try again.'
            : 'Your session has expired. Please go back, refresh the page and try again.';
    }

    stopWith(403, 'Request blocked', $message);
}

// ---------------------------------------------------------------------
// Runs on every request (every page, action and API file loads this first)
// ---------------------------------------------------------------------

// A login ends when its password changes or its account is deleted, also in
// browsers that are in the middle of it (see includes/auth.php).
if (isset($_SESSION['user_id']) || isset($_SESSION['admin_id'])) {
    require_once __DIR__ . '/auth.php';
    endOutdatedLogins();
}

// "Remember me": the session has ended but the browser still has a
// remember cookie, so log the user back in (see includes/auth.php).
if (!isset($_SESSION['user_id']) && isset($_COOKIE['mendly_remember'])) {
    require_once __DIR__ . '/auth.php';
    restoreRememberedLogin();
}

// Reject POSTs without this session's CSRF token. New forms and endpoints
// are protected automatically.
verifyCsrf();
