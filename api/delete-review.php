<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/reviews.php';   // deleteReview()
/** @var mysqli $conn */

// A customer deletes a review of theirs ("Delete review" on My requests). It is gone for
// everybody then, and one that is gone already is fine.
answerJson(function () use ($conn): array {
    $customerId = sentBy('customer');
    deleteReview($conn, $customerId, (int) ($_POST['request_id'] ?? 0), (int) ($_POST['review_id'] ?? 0));
    return ['success' => true];
});
