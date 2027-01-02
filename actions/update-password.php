<?php
// A new password, from My account (pages/profile.php). Every other browser is logged out with it.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/account.php';
/** @var mysqli $conn */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/profile.php');
}

$role = currentRole() === 'expert' ? 'expert' : 'customer';
answerForm('password', fn(): array => changePassword($conn, $role, sentBy($role)));
