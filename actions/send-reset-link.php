<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/login-guard.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/forgot-password.php');
}

$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';

// Step 1 shows the email again if something is wrong. It waits in the session, so
// it's never a part of a web address.
$_SESSION['reset_typed'] = mb_substr($email, 0, 255);

if (!isEmailAddress($email)) {
    redirect('pages/forgot-password.php?error=invalid_email');
}

// Nobody gets a link that can't be sent, and every email gets the same answer
if (!mailConfigured() && !mayShowLink()) {
    redirect('pages/forgot-password.php?error=no_email');
}

// The last request from this browser, and whether this is the same email again
$request = $_SESSION['reset_request'] ?? ['email' => ''];
$isAgain = strcasecmp($request['email'], $email) === 0;

// Stop the form being used to flood someone's inbox. Every request counts,
// whether or not the email has an account, so this reveals nothing.
$waitMinutes = loginLockedMinutes('reset', $email);
if ($waitMinutes > 0 && !$isAgain) {
    redirect('pages/forgot-password.php?error=too_many&wait=' . $waitMinutes);
}

// Too early for another link: the last one is on its way, and step 2 says when the
// next one can follow
if (!allowResetLink($email)) {
    $_SESSION['reset_request'] = $isAgain ? $request : ['email' => $email];
    redirect('pages/forgot-password.php?sent=1');
}
$_SESSION['reset_request'] = ['email' => $email, 'is_again' => $isAgain];

// Real mode (see below): answer first, then look for the account and send the
// email. That takes a second or two and only happens for real accounts, so
// waiting for it would tell a stranger which emails are registered.
if (mailConfigured()) {
    redirectAndContinue('pages/forgot-password.php?sent=1');
}

// Check customers first, then experts — same pattern as actions/process-login.php,
// since accounts live in two separate tables.
$stmt = mysqli_prepare($conn, "SELECT customer_id AS id FROM customers WHERE email = ?");
mysqli_stmt_bind_param($stmt, 's', $email);
mysqli_stmt_execute($stmt);
$account = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$role    = 'customer';
mysqli_stmt_close($stmt);

if (!$account) {
    $stmt = mysqli_prepare($conn, "SELECT expert_id AS id FROM experts WHERE email = ?");
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $account = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $role    = 'expert';
    mysqli_stmt_close($stmt);
}

$token     = bin2hex(random_bytes(32));
$resetLink = appUrl('pages/reset-password.php?token=' . $token);

// Only save the token if the email actually matches an account — but either way
// the next page is the same, so it doesn't reveal whether the email exists or not.
if ($account) {
    // Compute the expiry using MySQL's own clock (not PHP's), so it can
    // never mismatch with the NOW() check in pages/reset-password.php — this
    // avoids a PHP-vs-MySQL server timezone mismatch making tokens look
    // expired the instant they're created.
    $insertStmt = mysqli_prepare(
        $conn,
        "INSERT INTO password_resets (email, role, token, expires_at)
         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
    );
    // Only a hash of the link is kept, so nobody can read it in the database
    $tokenHash = hash('sha256', $token);
    mysqli_stmt_bind_param($insertStmt, 'sss', $email, $role, $tokenHash);
    mysqli_stmt_execute($insertStmt);
    mysqli_stmt_close($insertStmt);

    // Real mode: email the link. The page says the same thing whether or not
    // this works, so it never reveals which emails have accounts.
    if (mailConfigured()) {
        sendMail(
            $email,
            'Reset your Mendly password',
            "Hi,\n\n"
            . "Someone (hopefully you) asked to reset the password for your Mendly account.\n\n"
            . "Choose a new password here:\n$resetLink\n\n"
            . "This link works once and expires in 30 minutes. If you didn't ask for this, "
            . "you can ignore this email and your password stays the same.\n\n"
            . "- The Mendly team\n"
        );
    }
}

mysqli_close($conn);

// Demo mode, only on your own computer (mayShowLink() in includes/mailer.php): the next page
// shows the link instead. An email without an account gets a link too, only that it doesn't
// work: the page looks the same for everyone.
if (mayShowLink()) {
    $_SESSION['reset_request']['link'] = $resetLink;
    redirect('pages/forgot-password.php?sent=1');
}
