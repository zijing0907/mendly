<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
session_write_close();   // it only reads, so quick questions don't wait for each other
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/search.php';

// JSON endpoint for the search on the home page and on Browse Services
// (assets/js/search.js). Open to everyone, and it only tells what Browse Services
// shows anyway.
//
// Request:  ?q=bag&location=Penang (without a location: all of Malaysia)
// Response: {"suggestions": [{"label": "Bag repair", "kind": "repair"|"service"|"category", "url": "pages/..."}, ...]}
//           A service also has its "photo" and its "place".

header('Content-Type: application/json');

$typed = $_GET['q'] ?? '';
$state = $_GET['location'] ?? '';
if (!is_string($typed) || !is_string($state)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid_search']);
    exit;
}

echo json_encode(['suggestions' => searchSuggestions($conn, mb_substr(trim($typed), 0, 100), trim($state))]);
