<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, answerJson(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/own-application.php';
/** @var mysqli $conn */

// Sends what an expert answers to an admin before they are approved (pages/application.php). It is
// always about the application of whoever is logged in. assets/js/application.js gets JSON and
// stays on the form if something is wrong. Without scripts the form comes back with what was written.
$requestId = (int) ($_POST['request'] ?? 0);

$work = function () use ($conn, $requestId): array {
    $expertId = sentBy('expert');
    sendDetails($conn, $expertId, $requestId, sentText('answer'), sentDetailPhotos());
    return ['success' => true, 'next' => 'pages/application.php'];
};

if (wantsJson()) {
    answerJson($work);
}

requireRole('expert');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/application.php');
}
try {
    redirect($work()['next']);
} catch (Refusal $refusal) {
    $mistakes = $refusal->more['errors'] ?? ['form' => $refusal->getMessage()];
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $mistakes = ['form' => 'What you wrote is still here. Please send it again in a moment.'];
}
$_SESSION['unsaved_details'] = ['request' => $requestId, 'answer' => sentText('answer'), 'mistakes' => $mistakes];
redirect('pages/application.php');
