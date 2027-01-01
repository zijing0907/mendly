<?php
// The button on pages/confirm-email.php: from now on the new email of an expert counts. It works
// without a login, because the link can be opened on another device.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/expert-account.php';
/** @var mysqli $conn */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/confirm-email.php');
}

try {
    [$result, $oldEmail] = confirmEmail($conn, is_string($_POST['token'] ?? null) ? $_POST['token'] : '');
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    [$result, $oldEmail] = ['failed', ''];
}
$_SESSION['email_result'] = $result;   // nobody gets to read "done" from a link

// The old email hears of it too, in case it wasn't its owner who did this
if ($result === 'done' && mailConfigured()) {
    redirectAndContinue('pages/confirm-email.php?done=1');
    sendMail(
        $oldEmail,
        'Your Mendly email has changed',
        "Hi,\n\n"
        . "Your Mendly account has a new email now, so this one doesn't work for logging in any more.\n\n"
        . 'If this wasn\'t you, please write to us: ' . appUrl('pages/contact.php') . "\n\n"
        . "- The Mendly team\n"
    );
    exit;
}
redirect('pages/confirm-email.php?done=1');
