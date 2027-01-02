<?php
// What somebody changes in My account (pages/profile.php): the details of a customer, or the public
// profile of an expert. The email isn't among them (update-contact.php).
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
/** @var mysqli $conn */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/profile.php');
}

if (currentRole() === 'expert') {
    require_once __DIR__ . '/../includes/expert-account.php';
    answerForm('profile', fn(): array => saveProfile($conn, sentBy('expert')));
}
require_once __DIR__ . '/../includes/customer-account.php';
answerForm('details', fn(): array => saveDetails($conn, sentBy('customer')));
