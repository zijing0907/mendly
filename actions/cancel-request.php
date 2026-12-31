<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, url(), requireRole()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// Lets a customer take back one of their own repair requests, as long as they haven't
// accepted a quotation. After that, cancelling goes through the expert, in the chat.
// my-requests.js asks first and stays on the page. Without it, the form comes here directly.
if (wantsJson()) {
    answerJson(function () use ($conn): array {
        cancelRequest($conn, sentBy('customer'), (int) ($_POST['request_id'] ?? 0));
        return ['success' => true];
    });
}

$customerId = requireRole('customer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/my-requests.php');
}
try {
    cancelRequest($conn, $customerId, (int) ($_POST['request_id'] ?? 0));
    $result = 'cancelled=1';
} catch (RuntimeException $problem) {
    if (!$problem instanceof Refusal) {
        error_log('Mendly: ' . $problem->getMessage());
    }
    $result = 'cancel_error=1';
}
redirect("pages/my-requests.php?$result");
