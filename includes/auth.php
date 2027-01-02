<?php
// Logging in, ending logins, and "Remember me".
//
// The session remembers which password it was opened with (loginKey). Every
// request compares that with the stored one, so a new password logs out every
// other browser at once, including one that a stranger is using.
//
// Remember me uses the selector/validator pattern:
//   - the cookie holds "selector:validator", two random values
//   - the database stores the selector and a SHA-256 hash of the validator
// The selector finds the row; the validator proves the cookie is genuine.
// Because only a hash is stored, a leaked remember_tokens table can't be
// turned into working cookies. Every time a cookie is used it's replaced
// with a fresh one, and logout / password changes delete the rows.

require_once __DIR__ . '/helpers.php';

const REMEMBER_COOKIE = 'mendly_remember';
const REMEMBER_DAYS   = 30;

// Put a customer or expert into the session. Returns false if the account
// doesn't exist any more.
function loginUser(mysqli $conn, string $role, int $userId): bool
{
    $table = $role === 'expert' ? 'experts' : 'customers';
    $idCol = $role === 'expert' ? 'expert_id' : 'customer_id';

    $stmt = mysqli_prepare($conn, "SELECT full_name, password, avatar, avatar_mime FROM $table WHERE $idCol = ?");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $account = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$account) {
        return false;
    }

    // New session ID on login, so a session ID planted beforehand
    // (session fixation) is worthless.
    session_regenerate_id(true);

    $_SESSION['user_id']   = $userId;
    $_SESSION['role']      = $role;
    $_SESSION['full_name'] = $account['full_name'];
    $_SESSION['avatar']    = imageDataUri($account['avatar'], $account['avatar_mime']);
    $_SESSION['login_key'] = loginKey($account['password']);
    return true;
}

// What a visitor can want on Service Details or on the profile of an expert, and the page that
// has it. All of it needs a customer account, so those buttons lead to
// pages/login.php?service=<number>&then=<word>. "book" is a request from a profile. "message" is
// about an expert, not a service: pages/login.php?expert=<number>&then=message. "messages" are all
// of them, without a number (pages/contact.php).
const AFTER_LOGIN = [
    'request' => 'pages/submit-request.php?service=%d',
    'chat'    => 'pages/service-details.php?id=%d#chat',
    'save'    => 'pages/service-details.php?id=%d',
    'book'    => 'pages/submit-request.php?service=%d&from=expert',
    'message' => 'pages/expert-profile.php?id=%d',
    'messages' => 'pages/messages.php',
];

// The login page keeps that wish in the session until somebody has logged in: also after a
// mistake, a new password or a new account. Any other visit to it forgets the wish. Only
// the number and the word are kept, never an address, so no link can lead to another site. The
// heart of an expert is a wish too (actions/favorite-expert.php). Its list comes from us.
function keepWish(): void
{
    $then   = $_GET['then'] ?? null;
    $number = filter_var($_GET[$then === 'message' ? 'expert' : 'service'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $from   = basename((string) parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH));

    if (is_string($then) && isset(AFTER_LOGIN[$then]) && ($number || $then === 'messages')) {
        $_SESSION['wish'] = [(int) $number, $then];
    } elseif ($then !== 'save-expert' && !isset($_GET['error']) && !isset($_GET['registered'])
        && !preg_match('/^(login|create-account|register-\w+|forgot-password|reset-password)\.php$/', $from)) {
        unset($_SESSION['wish']);
    }
}

// The page to go on to, once. An expert can't do any of this and comes back to the service or
// the profile, which says so. Without a wish it's $home.
function pageAfterLogin(string $home = 'index.php'): string
{
    [$number, $then] = $_SESSION['wish'] ?? [0, ''];
    $list = $_SESSION['wish'][2] ?? '';
    unset($_SESSION['wish']);
    if ($then === 'messages') {
        return AFTER_LOGIN[$then];
    }
    if (!$number) {
        return $home;
    }
    $isCustomer = $_SESSION['role'] === 'customer';
    if ($then === 'save-expert' || $then === 'message' && $isCustomer) {
        global $conn;   // the login has opened it already, its page hasn't
        require_once __DIR__ . '/db.php';
        require_once __DIR__ . '/expert-profile.php';
        if ($then === 'message') {
            return messageAfterLogin($conn, $number);
        }
        saveAndReturn($conn, $number);
        return $list;
    }
    return sprintf(AFTER_LOGIN[$isCustomer || $then === 'message' ? $then : 'save'], $number);
}

// Which password a session belongs to: a fingerprint of the stored hash, not
// the password and not the hash itself.
function loginKey(string $passwordHash): string
{
    return hash('sha256', $passwordHash);
}

// Does this login still fit the account's password? $type is customer,
// expert or admin.
function loginStillValid(string $type, int $id, string $key): bool
{
    [$table, $idCol] = [
        'customer' => ['customers', 'customer_id'],
        'expert'   => ['experts', 'expert_id'],
        'admin'    => ['admins', 'admin_id'],
    ][$type];

    require_once __DIR__ . '/db.php';
    $stmt = prepareOrFail($GLOBALS['conn'], "SELECT password FROM $table WHERE $idCol = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $account = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    return $account && hash_equals(loginKey($account['password']), $key);
}

// Called by helpers.php on every request of somebody who is logged in.
function endOutdatedLogins(): void
{
    if (isset($_SESSION['user_id'])
        && !loginStillValid($_SESSION['role'], $_SESSION['user_id'], $_SESSION['login_key'] ?? '')) {
        unset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['full_name'], $_SESSION['avatar'], $_SESSION['login_key']);
    }
    if (isset($_SESSION['admin_id'])
        && !loginStillValid('admin', $_SESSION['admin_id'], $_SESSION['admin_key'] ?? '')) {
        unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_key']);
    }
}

// The one browser that stays logged in after a password change: the one that
// made it. It moves to a new session, in case somebody copied its cookie.
function renewLogin(string $passwordHash): void
{
    session_regenerate_id();
    $_SESSION['login_key'] = loginKey($passwordHash);
}

function setRememberCookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => basePath() . '/',
        'secure'   => isHttps(),
        'httponly' => true,      // JavaScript can't read it
        'samesite' => 'Lax',
    ]);
}

// Issue a Remember-me cookie for this browser.
function rememberLogin(mysqli $conn, string $role, int $userId): void
{
    $selector  = bin2hex(random_bytes(12));   // 24 hex characters
    $validator = bin2hex(random_bytes(32));   // 64 hex characters
    $hash      = hash('sha256', $validator);
    $days      = REMEMBER_DAYS;

    mysqli_query($conn, "DELETE FROM remember_tokens WHERE expires_at < NOW()");

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO remember_tokens (user_type, user_id, selector, token_hash, expires_at)
         VALUES (?, ?, ?, ?, NOW() + INTERVAL $days DAY)"
    );
    mysqli_stmt_bind_param($stmt, 'siss', $role, $userId, $selector, $hash);
    mysqli_stmt_execute($stmt);

    setRememberCookie($selector . ':' . $validator, time() + REMEMBER_DAYS * 86400);
}

// Split the cookie into [selector, validator], or null if it's malformed.
function readRememberCookie(): ?array
{
    $parts = explode(':', (string) ($_COOKIE[REMEMBER_COOKIE] ?? ''), 2);
    if (count($parts) !== 2
        || strlen($parts[0]) !== 24 || !ctype_xdigit($parts[0])
        || strlen($parts[1]) !== 64 || !ctype_xdigit($parts[1])) {
        return null;
    }
    return $parts;
}

// Log out this browser: delete its token and the cookie.
function forgetLogin(mysqli $conn): void
{
    $parts = readRememberCookie();
    if ($parts) {
        $stmt = mysqli_prepare($conn, "DELETE FROM remember_tokens WHERE selector = ?");
        mysqli_stmt_bind_param($stmt, 's', $parts[0]);
        mysqli_stmt_execute($stmt);
    }
    if (isset($_COOKIE[REMEMBER_COOKIE])) {
        setRememberCookie('', time() - 3600);
    }
}

// End "Remember me" on every device: used after a password change/reset or
// account deletion.
function forgetAllLogins(mysqli $conn, string $role, int $userId): void
{
    $stmt = mysqli_prepare($conn, "DELETE FROM remember_tokens WHERE user_type = ? AND user_id = ?");
    mysqli_stmt_bind_param($stmt, 'si', $role, $userId);
    mysqli_stmt_execute($stmt);
}

// Whose password a reset link is for, or null when it's used up or too old.
function resetLinkAccount(mysqli $conn, string $token): ?array
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT email, role FROM password_resets
         WHERE token = ? AND used = FALSE AND expires_at > NOW()"
    );
    mysqli_stmt_bind_param($stmt, 's', $token);
    mysqli_stmt_execute($stmt);
    $link = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$link) {
        return null;
    }

    $stmt = mysqli_prepare($conn, $link['role'] === 'expert'
        ? "SELECT expert_id AS id, full_name, business_name, email, 'expert' AS role FROM experts WHERE email = ?"
        : "SELECT customer_id AS id, full_name, '' AS business_name, email, 'customer' AS role FROM customers WHERE email = ?");
    mysqli_stmt_bind_param($stmt, 's', $link['email']);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

// Once an account has a new password, none of its reset links work any more:
// not only the one that was used, also those still waiting in an inbox. Neither
// does the link for a new email: whoever knew the old password could have asked
// for it.
function cancelResetLinks(mysqli $conn, string $role, string $email): void
{
    [$changes, $table, $idCol] = $role === 'expert'
        ? ['email_changes', 'experts', 'expert_id']
        : ['customer_email_changes', 'customers', 'customer_id'];
    $stmt = mysqli_prepare($conn, "DELETE c FROM $changes c INNER JOIN $table u ON u.$idCol = c.$idCol WHERE u.email = ?");
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);

    $stmt = mysqli_prepare($conn, "UPDATE password_resets SET used = TRUE WHERE role = ? AND email = ?");
    mysqli_stmt_bind_param($stmt, 'ss', $role, $email);
    mysqli_stmt_execute($stmt);
}

// Called by helpers.php when there's no logged-in session but the browser
// has a Remember-me cookie.
function restoreRememberedLogin(): void
{
    $parts = readRememberCookie();
    if (!$parts) {
        setRememberCookie('', time() - 3600);
        return;
    }
    [$selector, $validator] = $parts;

    require_once __DIR__ . '/db.php';
    $conn = $GLOBALS['conn'];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT token_id, user_type, user_id, token_hash FROM remember_tokens
         WHERE selector = ? AND expires_at > NOW()"
    );
    mysqli_stmt_bind_param($stmt, 's', $selector);
    mysqli_stmt_execute($stmt);
    $token = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$token || !hash_equals($token['token_hash'], hash('sha256', $validator))) {
        forgetLogin($conn);
        return;
    }

    $role   = $token['user_type'] === 'expert' ? 'expert' : 'customer';
    $userId = (int) $token['user_id'];

    // Each token works once: delete it and hand out a fresh one
    $deleteStmt = mysqli_prepare($conn, "DELETE FROM remember_tokens WHERE token_id = ?");
    mysqli_stmt_bind_param($deleteStmt, 'i', $token['token_id']);
    mysqli_stmt_execute($deleteStmt);

    if (!loginUser($conn, $role, $userId)) {
        setRememberCookie('', time() - 3600);
        return;
    }
    rememberLogin($conn, $role, $userId);
}
