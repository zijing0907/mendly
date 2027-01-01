<?php
require_once __DIR__ . '/../includes/helpers.php';       // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/own-reviews.php';   // saveReply(), ownReviewNow()
/** @var mysqli $conn */

// The expert of a repair replies to its review, or changes the reply. Whose repair it is, is
// worked out here. The answer has the review as the page shows it now.
answerJson(function () use ($conn): array {
    $expertId = sentBy('expert');
    $reviewId = (int) ($_POST['review_id'] ?? 0);
    $text     = sentText('reply');
    $mistake  = replyMistake($text);
    if ($mistake !== null) {
        throw new Refusal($mistake, 422, ['errors' => ['reply' => $mistake]]);
    }
    saveReply($conn, $expertId, $reviewId, $text, sentText('based_on'));
    return ['success' => true] + ownReviewNow($conn, $expertId, $reviewId);
});
