<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/reviews.php';   // the rules
require_once __DIR__ . '/../includes/ai.php';        // photoRejectionReason()
/** @var mysqli $conn */

// A customer posts the review of a finished repair, or saves changes to it (My requests).
// "based_on" is the stamp of the review that their page shows, empty for none. Whose request
// it is, and which service and expert it is about, is worked out here.
answerJson(function () use ($conn): array {
    $customerId = sentBy('customer');
    $requestId  = (int) ($_POST['request_id'] ?? 0);
    requestToReview($conn, $customerId, $requestId);

    $sent     = sentReview();
    $problem  = null;
    $photos   = sentPhotos(uploadLimitMB(REVIEW_PHOTO_MB), $problem, 'media', MAX_REVIEW_PHOTOS, REVIEW_PHOTO_TYPES);
    $mistakes = reviewMistakes($sent, reviewOf($conn, $requestId)) + array_filter(['media' => $problem]);

    // A look at the new photos (skipped while the AI is off), once everything else is fine
    foreach ($mistakes ? [] : $photos as [$file]) {
        $problem ??= photoRejectionReason($file);
    }
    $mistakes += array_filter(['media' => $problem]);
    if ($mistakes) {
        throw new Refusal(current($mistakes), 422, ['errors' => $mistakes]);
    }

    return ['success' => true, 'review_id' => saveReview($conn, $customerId, $requestId, sentText('based_on'), $sent, $photos)];
});
