<?php
// A new phone number or email of an expert, from My account (pages/profile.php). The number counts
// at once. The email does as soon as its owner has opened the link that is sent there
// (pages/confirm-email.php), and until then the expert can have another link, or stay with the old
// one.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/expert-account.php';
/** @var mysqli $conn */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/profile.php?tab=security');
}

$step = $_POST['step'] ?? '';
answerForm($step === 'phone' ? 'phone' : 'email', function () use ($conn, $step): array {
    $expertId = sentBy('expert');
    return match ($step) {
        'phone' => changePhone($conn, $expertId),
        'email' => changeEmail($conn, $expertId),
        'again' => sendEmailAgain($conn, $expertId),
        'keep'  => keepOldEmail($conn, $expertId),
        default => throw new Refusal('Something is missing in this form.', 400),
    };
});
