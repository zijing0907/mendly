<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, sentBy(), answerJson()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// The expert's quote before it is sent (assets/js/quote-editor.js).
//
// GET  ?request=5   what the form starts with: their draft, or else the last quote, or nothing
// POST              keeps what they have typed so far, with the same fields as
//                   api/send-quotation.php. It is saved as it is, also when something is still
//                   missing: that is checked once they send it. With delete=1 they don't want it
//                   any more. Quotes that were sent stay as they are.
answerJson(function () use ($conn): array {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        if (currentRole() !== 'expert') {
            throw new Refusal('Please log in as an expert first.', 401);
        }
        return ['quote' => quotationToEdit($conn, (int) $_SESSION['user_id'], (int) ($_GET['request'] ?? 0))];
    }
    $expertId  = sentBy('expert');
    $requestId = (int) ($_POST['request_id'] ?? 0);
    if (isset($_POST['delete'])) {
        deleteQuotationDraft($conn, $expertId, $requestId);
    } else {
        saveQuotationDraft($conn, $expertId, $requestId, (int) ($_POST['based_on'] ?? 0), typedQuotation());
    }
    return ['success' => true];
});
