<?php
// A new email, or a new phone number of an expert, from My account (pages/profile.php). The number
// counts at once. The email does as soon as its owner has opened the link that is sent there
// (pages/confirm-email.php), and until then they can have another link, or stay with the old one.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
/** @var mysqli $conn */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/profile.php?tab=security');
}

$role = currentRole() === 'expert' ? 'expert' : 'customer';
$step = $_POST['step'] ?? '';
require_once __DIR__ . "/../includes/$role-account.php";

answerForm($step === 'phone' ? 'phone' : 'email', function () use ($conn, $role, $step): array {
    $id = sentBy($role);
    return match (true) {
        $step === 'phone' && $role === 'expert' => changePhone($conn, $id),
        $step === 'email'                       => changeEmail($conn, $role, $id),
        $step === 'again'                       => sendEmailAgain($conn, $role, $id),
        $step === 'keep'                        => keepOldEmail($conn, $role, $id),
        default                                 => throw new Refusal('Something is missing in this form.', 400),
    };
});
