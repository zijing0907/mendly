<?php
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/db.php';
/** @var mysqli $conn */

// A photo that an expert has sent for their application (?id=3). Only they and our admins get it.
// The files are in uploads/applications/, where nobody can open them directly (uploads/.htaccess).
$isAdmin  = isset($_SESSION['admin_id']);
$expertId = currentRole() === 'expert' ? (int) $_SESSION['user_id'] : 0;
session_write_close();   // several photos can load at once

try {
    $path = allRows($conn, 'SELECT p.image_path FROM application_photos p INNER JOIN application_actions n ON n.action_id = p.action_id
        WHERE p.photo_id = ? AND (? OR n.expert_id = ?)', [(int) ($_GET['id'] ?? 0), (int) $isAdmin, $expertId])[0]['image_path'] ?? '';
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $path = '';
}
$file = dirname(__DIR__) . '/' . $path;
$type = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)] ?? '';
if ($type === '' || !preg_match('~^uploads/applications/[\w-]+\.\w+$~D', $path) || !is_file($file)) {
    http_response_code(404);
    exit;
}

// It never changes, but after logging out nobody should find it in the browser
header("Content-Type: $type");
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, no-store');
readfile($file);
