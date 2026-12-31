<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// An expert sends a quote for a request, or a revised one in place of the last. The form is in
// Messages (includes/quote-editor.php). The customer gets it as a card in the conversation.
answerJson(function () use ($conn): array {
    $expertId = sentBy('expert');

    [$items, $duration, $note, $mistakes] = sentQuotation();
    if ($mistakes) {
        throw new Refusal($mistakes['form'] ?? 'Please check the marked fields.', 422, ['errors' => $mistakes]);
    }
    sendQuotation($conn, $expertId, (int) ($_POST['request_id'] ?? 0), (int) ($_POST['based_on'] ?? 0), $items, $duration, $note);
    return ['success' => true];
});
