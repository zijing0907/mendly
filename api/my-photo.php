<?php
require_once __DIR__ . '/../includes/helpers.php';
session_write_close();   // the page loads at the same time
require_once __DIR__ . '/../includes/db.php';
/** @var mysqli $conn */

// The photo of whoever is logged in, for the header and My account. Nobody gets another one here.
// Its address has a mark of the photo (ownPhoto in includes/helpers.php), so the browser needs it once.
$role  = currentRole();
$photo = null;
if (in_array($role, ['customer', 'expert'], true)) {
    try {
        $photo = allRows($conn, "SELECT avatar, avatar_mime FROM {$role}s WHERE {$role}_id = ?", [$_SESSION['user_id']])[0] ?? null;
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
    }
}
if (!$photo || !ownPhoto($photo['avatar'], $photo['avatar_mime'])) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $photo['avatar_mime']);
header('Content-Length: ' . strlen($photo['avatar']));
header('Cache-Control: private, max-age=31536000, immutable');
header_remove('Pragma');
header_remove('Expires');
echo $photo['avatar'];
