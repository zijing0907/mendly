<?php
require_once __DIR__ . '/../includes/helpers.php';
session_write_close();   // several photos can load at once
require_once __DIR__ . '/../includes/db.php';
/** @var mysqli $conn */

// A photo of an expert, for Find experts and their profile: ?id=3 is the one of their business,
// and with of=portrait the one of themselves. Everybody can see it, like the expert, as soon as
// an admin has approved them. Before that only they and the admins can.
$column = ($_GET['of'] ?? '') === 'portrait' ? 'avatar' : 'photo_path';
try {
    $expert = allRows($conn, "SELECT $column AS photo, {$column}_mime AS type FROM experts WHERE expert_id = ? AND (approval_status = 'approved' OR expert_id = ? OR ?)",
        [(int) ($_GET['id'] ?? 0), currentRole() === 'expert' ? $_SESSION['user_id'] : 0, (int) isset($_SESSION['admin_id'])])[0] ?? null;
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $expert = null;
}
if (!$expert || !$expert['photo'] || !in_array($expert['type'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(isset($_GET['id']) ? 404 : 400);
    exit;
}

// A browser keeps it, and asks each time whether it is still the same one. So a new photo is there
// at once, and the old one doesn't travel again.
$print = '"' . md5($expert['photo']) . '"';
header('Cache-Control: private, no-cache');
header("ETag: $print");
header_remove('Pragma');
header_remove('Expires');
if (in_array($print, array_map(fn(string $one): string => preg_replace('~^W/~', '', trim($one)), explode(',', $_SERVER['HTTP_IF_NONE_MATCH'] ?? '')), true)) {
    http_response_code(304);
    exit;
}
header('Content-Type: ' . $expert['type']);
header('Content-Length: ' . strlen($expert['photo']));
echo $expert['photo'];
