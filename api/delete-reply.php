<?php
require_once __DIR__ . '/../includes/helpers.php';       // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/own-reviews.php';   // deleteReply(), ownReviewNow()
/** @var mysqli $conn */

// An expert deletes their reply to a review ("Delete" on pages/my-reviews.php). The review of
// the customer stays as it is. The answer has it as the page shows it now.
answerJson(function () use ($conn): array {
    $expertId = sentBy('expert');
    $reviewId = (int) ($_POST['review_id'] ?? 0);
    deleteReply($conn, $expertId, $reviewId);
    return ['success' => true] + ownReviewNow($conn, $expertId, $reviewId);
});
