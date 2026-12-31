<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// The customer says how they would like to get a finished repair back ("Arrange collection"
// on pages/my-requests.php). It goes to the expert as a message in the chat, and the page
// then opens the conversation that this returns.
answerJson(function () use ($conn): array {
    $customerId = sentBy('customer');
    $method     = sentText('method');
    $date       = sentText('preferred_date');
    $text       = sentText('message');
    $key        = sentKey($_POST['send_key'] ?? null);

    if (!isset(COLLECTION_METHODS[$method]) || $key === null) {
        throw new Refusal('Invalid request', 400);
    }
    $mistakes = array_filter([
        'preferred_date' => $date !== '' && !isComingDate($date) ? 'Please choose today or a later date.' : null,
        'message'        => match (true) {
            $text === ''                           => 'Please write a short message.',
            mb_strlen($text) > COLLECTION_LENGTH   => 'Please use up to ' . number_format(COLLECTION_LENGTH) . ' characters.',
            default                                => null,
        },
    ]);
    if ($mistakes) {
        throw new Refusal(current($mistakes), 422, ['errors' => $mistakes]);
    }
    $conversationId = arrangeCollection($conn, $customerId, (int) ($_POST['request_id'] ?? 0), $method, $date ?: null, $text, $key);
    return ['success' => true, 'conversation_id' => $conversationId];
});
