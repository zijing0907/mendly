<?php
require_once __DIR__ . '/../includes/helpers.php';
session_write_close();   // several photos can load at once
require_once __DIR__ . '/../includes/db.php';
/** @var mysqli $conn */

// The business photo of an expert, for Find experts: ?id=3. Everybody can see it, like the
// expert, as soon as an admin has approved them.
try {
    $expert = allRows($conn, "SELECT photo_path, photo_path_mime FROM experts WHERE expert_id = ? AND approval_status = 'approved'",
        [(int) ($_GET['id'] ?? 0)])[0] ?? null;
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $expert = null;
}
if (!$expert || !$expert['photo_path'] || !in_array($expert['photo_path_mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(isset($_GET['id']) ? 404 : 400);
    exit;
}

header('Content-Type: ' . $expert['photo_path_mime']);
header('Content-Length: ' . strlen($expert['photo_path']));
header('Cache-Control: private, max-age=3600');
header_remove('Pragma');
header_remove('Expires');
echo $expert['photo_path'];
