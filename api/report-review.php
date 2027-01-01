<?php
require_once __DIR__ . '/../includes/helpers.php';      // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/moderation.php';   // saveReport()
/** @var mysqli $conn */

// Somebody who is logged in reports a review. It stays where it is until an admin has decided
// (admin/reviews.php).
answerJson(function () use ($conn): array {
    $role    = currentRole();
    $userId  = sentBy($role === 'expert' ? 'expert' : 'customer');
    $reason  = sentText('reason');
    $details = sentText('details');
    $errors  = array_filter([
        'reason'  => isset(REPORT_REASONS[$reason]) ? null : 'Choose a reason',
        'details' => mb_strlen($details) > REPORT_LENGTH ? 'Please use up to ' . REPORT_LENGTH . ' characters.' : null,
    ]);
    if ($errors) {
        throw new Refusal(current($errors), 422, ['errors' => $errors]);
    }
    saveReport($conn, $role, $userId, (int) ($_POST['review_id'] ?? 0), $reason, $details);
    return ['success' => true];
});
