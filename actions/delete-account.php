<?php
// Deletes the account of a customer or an expert, as soon as nothing is open any more. What belongs
// to a repair stays for the other side, without a name. "check" only asks whether that is possible
// now.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
/** @var mysqli $conn */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/profile.php');
}

$isCheck = isset($_POST['check']);
if (currentRole() === 'expert') {
    require_once __DIR__ . '/../includes/expert-account.php';
    answerForm('delete', fn(): array => $isCheck
        ? ['blocked' => whyNotDelete($conn, sentBy('expert'))]
        : deleteExpert($conn, sentBy('expert')));
}
require_once __DIR__ . '/../includes/customer-account.php';
answerForm('delete', fn(): array => $isCheck
    ? ['blocked' => openRepairs($conn, sentBy('customer'))]
    : deleteCustomer($conn, sentBy('customer')));
