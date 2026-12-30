<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), currentRole()
session_write_close();   // it only reads, so quick questions don't wait for each other
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/browse.php';

// JSON endpoint for Browse Services (assets/js/browse-services.js): the results again
// after a change, without loading the page. Open to everyone, like the page.
//
// Request:  the same parameters as pages/browse-services.php (see browseChoices)
// Response: {"url": "pages/browse-services.php?...", "count": 9, "filters": 2, "html": "..."}
//           "filters" is how many are in use, "html" is includes/browse-results.php
//
// Request:  with only=count, to know how many services a choice would find
// Response: {"count": 3}

header('Content-Type: application/json');

if (($_GET['only'] ?? '') === 'count') {
    echo json_encode(['count' => countServices($conn, browseChoices($conn, $_GET))]);
    exit;
}

[
    'choices'    => $choices,
    'count'      => $count,
    'pages'      => $pages,
    'services'   => $services,
    'expertName' => $expertName,
] = browseResults($conn, $_GET);

ob_start();
include __DIR__ . '/../includes/browse-results.php';
$html = ob_get_clean();

echo json_encode([
    'url'     => browseUrl($choices, ['page' => $choices['page']]),
    'count'   => $count,
    'filters' => filterCount($choices),
    'html'    => $html,
]);
