<?php
// The form of the Contact page (pages/contact.php). What it does is in includes/contact.php.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/contact.php';
/** @var mysqli $conn */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/contact.php');
}

if (wantsJson()) {
    answerJson(fn(): array => ['success' => true] + sendInquiry($conn));
}

// Without scripts the page loads again. It says how it went, once, and nothing typed is lost.
$fields = ['full_name', 'email', 'subject_type', 'message'];
$typed  = array_map('sentText', array_combine($fields, $fields));
try {
    $note = ['sent' => sendInquiry($conn)['email']];
} catch (Refusal $refusal) {
    $note = ['errors' => $refusal->more['errors'], 'typed' => $typed];
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $note = ['failed' => true, 'typed' => $typed];
}
$_SESSION['contact_note'] = $note;
redirect('pages/contact.php#write');
