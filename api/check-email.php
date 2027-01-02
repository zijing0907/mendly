<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/login-guard.php';
require_once __DIR__ . '/../includes/registration.php';
/** @var mysqli $conn */

// Is there an account with this email? The sign-up pages ask when somebody goes on from the first
// step (isEmailFree in assets/js/forms.js), so they don't choose a password for nothing. Whoever
// saves the account asks again.
//
// Response: {"isTaken": true}
answerJson(function () use ($conn): array {
    $email = sentText('email');
    if (!isEmailAddress($email)) {
        throw new Refusal(SIGN_UP_ERRORS['invalid_email'], 422);
    }
    if (!mayCheckEmail()) {
        throw new Refusal('Too many emails. Please wait a few minutes.', 429);
    }
    return ['isTaken' => isEmailTaken($conn, $email)];
});
