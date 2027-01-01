<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), currentRole()
session_write_close();   // it only reads, so quick questions don't wait for each other
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/experts.php';
/** @var mysqli $conn */

// JSON endpoint for Find experts (assets/js/experts.js): the experts again after a change,
// without loading the page. Open to everyone, like the page.
//
// Request:  the same parameters as pages/experts.php (see expertChoices)
// Response: what expertsState() says, and "html", which is includes/expert-results.php
answerJson(function () use ($conn): array {
    $results = expertResults($conn, $_GET);
    ob_start();
    include __DIR__ . '/../includes/expert-results.php';
    return expertsState($results) + ['html' => ob_get_clean()];
});
