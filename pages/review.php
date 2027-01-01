<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, currentRole(), redirect()

// Reviews are written, read and changed on My requests. This keeps the way there that older
// links and bookmarks know: pages/review.php#request-7 opens the review of request 7, because
// a browser takes the part after the # along (assets/js/my-requests.js).
redirect(match (currentRole()) {
    'customer' => 'pages/my-requests.php?tab=completed&review=',
    'guest'    => 'pages/login.php',
    default    => 'pages/profile.php',   // experts are who the reviews are about
});
