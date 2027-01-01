<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// The expert moves a request on (Accepted -> In Progress -> Ready for Collection -> Completed),
// in Messages, on the Dashboard and on pages/my-requests-expert.php. The customer sees it in
// the conversation. To 'Accepted' it only gets by the customer's answer
// (api/answer-quotation.php).
//
// With a repair that is ready, a photo of it can come along ("attachment") and a few words
// about it ("text"). They are one message, right before the card.
//
// 'Cancelled' is the expert's no, which is possible until the work starts. It needs a "reason"
// for the customer, and "from": the status that the expert's page knew.
answerJson(function () use ($conn): array {
    $expertId  = sentBy('expert');
    $requestId = (int) ($_POST['request_id'] ?? 0);
    $status    = $_POST['status'] ?? '';
    $text      = $status === 'Ready for Collection' ? sentText('text') : '';
    $from      = sentText('from');

    if (!$requestId || !is_string($status) || !isset(STEP_TIMES[$status]) || $status === 'Cancelled' && !in_array($from, EXPERT_CAN_REFUSE, true)) {
        throw new Refusal('Invalid request', 400);
    }
    if (mb_strlen($text) > MESSAGE_LENGTH) {
        throw new Refusal('Please use up to ' . number_format(MESSAGE_LENGTH) . ' characters.', 422);
    }
    askedConversation($conn, 'expert', $expertId, ['request' => $requestId]);   // theirs, before a file is looked at
    if ($status === 'Cancelled') {
        $reason  = sentText('reason');
        $mistake = $reason === '' ? 'Please give a reason.'
            : (mb_strlen($reason) > REASON_LENGTH ? 'Please use up to ' . REASON_LENGTH . ' characters.' : null);
        if ($mistake) {
            throw new Refusal($mistake, 422, ['errors' => ['reason' => $mistake]]);
        }
        refuseRequest($conn, $expertId, $requestId, $from, $reason);
    } else {
        takeStep($conn, $expertId, $requestId, $status, ['text' => $text], $status === 'Ready for Collection' ? sentAttachment() : null);
    }
    return ['success' => true, 'status' => $status];
});
