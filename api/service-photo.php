<?php
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/services.php';   // keepDrafts()

// Takes one photo for a service as soon as the expert has chosen it (assets/js/service-photos.js),
// while the form isn't saved yet: a file "photo[]". It waits as a draft, and the form then names
// it (actions/save-service.php). Which photos are taken is in includes/requests.php.
answerJson(function (): array {
    $expertId = sentBy('expert');
    session_write_close();   // looking at a photo can take a moment, and nothing has to wait for it
    $photos = keepDrafts($expertId, 'photo', 1);
    if (!$photos) {
        throw new Refusal('Choose a photo first.', 422);
    }
    return ['success' => true, 'photo' => $photos[0]];
});
