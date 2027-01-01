<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, answerJson()
session_write_close();   // it only reads, so quick questions don't wait for each other
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/public-reviews.php';
/** @var mysqli $conn */

// The reviews of an expert or a service again, after a filter or a review has changed
// (assets/js/expert-reviews.js). Open to everyone, like the page.
//
// Request:  the same parameters as pages/expert-review.php (see reviewScope and reviewChoices)
// Response: {"url": "pages/expert-review.php?...", "summary": "...", "results": "..."}
//
// Request:  with after=12, for the next ones after that review
// Response: {"url": "...", "list": "...", "more": true}
answerJson(function () use ($conn): array {
    $scope = reviewScope($conn, $_GET);
    if (!$scope) {
        throw new Refusal('These reviews aren’t there any more.', 404);
    }
    $after   = is_numeric($_GET['after'] ?? null) ? (int) $_GET['after'] : 0;
    $results = reviewResults($conn, $scope, reviewChoices($_GET), 0, $after);
    $url     = ['url' => reviewsUrl($scope, $results['choices'], ['page' => $results['choices']['page']])];
    if ($after) {
        return $url + ['list' => reviewPart('list', $results), 'more' => $results['hasMore']];
    }
    return $url + ($results['rating']['count'] ? ['summary' => reviewPart('summary', $results), 'results' => reviewPart('results', $results)] : ['summary' => '', 'results' => '']);
});
