<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// The expert moves a request on (Accepted -> In Progress -> Ready for Collection ->
// Completed) or cancels it, on pages/my-requests-expert.php. The customer gets a message in
// the chat. To 'Accepted' it only gets by the customer's answer (api/answer-quotation.php).
answerJson(function () use ($conn): array {
    $expertId  = sentBy('expert');
    $requestId = (int) ($_POST['request_id'] ?? 0);
    $status    = $_POST['status'] ?? '';

    if (!$requestId || !is_string($status) || !isset(STEP_TIMES[$status])) {
        throw new Refusal('Invalid request', 400);
    }
    takeStep($conn, $expertId, $requestId, $status);
    return ['success' => true, 'status' => $status];
});
