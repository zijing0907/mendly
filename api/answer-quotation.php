<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// The customer accepts or declines a quote ("Review quote" in Messages and on My requests). The
// expert sees it in the conversation. No money moves: the two arrange that themselves.
answerJson(function () use ($conn): array {
    $customerId = sentBy('customer');
    $answer     = $_POST['answer'] ?? '';
    $reason     = sentText('reason');

    if ($answer !== 'accept' && $answer !== 'decline') {
        throw new Refusal('Invalid request', 400);
    }
    if (mb_strlen($reason) > QUOTATION_LENGTHS['decline_reason']) {
        throw new Refusal('Please use up to ' . QUOTATION_LENGTHS['decline_reason'] . ' characters.', 422);
    }
    answerQuotation($conn, $customerId, (int) ($_POST['request_id'] ?? 0), (int) ($_POST['quotation_id'] ?? 0),
        $answer === 'accept', $answer === 'accept' ? '' : $reason);
    return ['success' => true];
});
