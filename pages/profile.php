<?php
// My account. Customers and experts each have a page of their own, at the same address.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    redirect('pages/login.php');
}
include __DIR__ . '/../includes/my-account-' . (currentRole() === 'expert' ? 'expert' : 'customer') . '.php';
