<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// The expert moves a request on (Accepted -> In Progress -> Ready for Collection -> Completed)
// or cancels it, in Messages, on the Dashboard and on pages/my-requests-expert.php. The customer
// sees it in the conversation. To 'Accepted' it only gets by the customer's answer
// (api/answer-quotation.php).
//
// With a repair that is ready, a photo of it can come along ("attachment") and a few words
// about it ("text"). They are one message, right before the card.
answerJson(function () use ($conn): array {
    $expertId  = sentBy('expert');
    $requestId = (int) ($_POST['request_id'] ?? 0);
    $status    = $_POST['status'] ?? '';
    $text      = $status === 'Ready for Collection' ? sentText('text') : '';

    if (!$requestId || !is_string($status) || !isset(STEP_TIMES[$status])) {
        throw new Refusal('Invalid request', 400);
    }
    if (mb_strlen($text) > MESSAGE_LENGTH) {
        throw new Refusal('Please use up to ' . number_format(MESSAGE_LENGTH) . ' characters.', 422);
    }
    askedConversation($conn, 'expert', $expertId, ['request' => $requestId]);   // theirs, before a file is looked at
    takeStep($conn, $expertId, $requestId, $status, ['text' => $text], $status === 'Ready for Collection' ? sentAttachment() : null);
    return ['success' => true, 'status' => $status];
});
