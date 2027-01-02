<?php
require_once __DIR__ . '/../includes/helpers.php';       // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/own-reviews.php';   // saveReport(), ownReviewNow()
/** @var mysqli $conn */

// Somebody who is logged in reports a review, or one photo of it. It stays where it is until an
// admin has decided (admin/reviews.php). If it is about an expert's own repair, the answer has the
// review as their page shows it now (pages/my-reviews.php).
answerJson(function () use ($conn): array {
    $role    = currentRole();
    $userId  = sentBy($role === 'expert' ? 'expert' : 'customer');
    $reason  = sentText('reason');
    $details = sentText('details');
    if ($role === 'expert' && $reason === 'repair') {
        [$reason, $details] = ['other', OWN_REPORT_REASONS['repair']];
    }
    $errors  = array_filter([
        'reason'  => isset(REPORT_REASONS[$reason]) ? null : 'Choose a reason',
        'details' => mb_strlen($details) > REPORT_LENGTH ? 'Please use up to ' . REPORT_LENGTH . ' characters.' : null,
    ]);
    if ($errors) {
        throw new Refusal(current($errors), 422, ['errors' => $errors]);
    }
    $reviewId = (int) ($_POST['review_id'] ?? 0);
    saveReport($conn, $role, $userId, $reviewId, $reason, $details, sentText('photo'));
    return ['success' => true] + ($role === 'expert' ? ownReviewNow($conn, $userId, $reviewId) : []);
});
