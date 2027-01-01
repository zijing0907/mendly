<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/reviews.php';   // saveReply()
/** @var mysqli $conn */

// The expert of a repair replies to its review, or changes the reply. Whose repair it is, is
// worked out here.
answerJson(function () use ($conn): array {
    $expertId = sentBy('expert');
    $text     = sentText('reply');
    $mistake  = replyMistake($text);
    if ($mistake !== null) {
        throw new Refusal($mistake, 422, ['errors' => ['reply' => $mistake]]);
    }
    saveReply($conn, $expertId, (int) ($_POST['review_id'] ?? 0), $text);
    return ['success' => true];
});
