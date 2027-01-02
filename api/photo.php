<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session
require_once __DIR__ . '/../includes/photos.php';    // photoFor(), CHAT_FILES
require_once __DIR__ . '/../includes/send-file.php';
/** @var mysqli $conn */

// A photo of a repair or of its review (?photo=review-12), for whoever may see it right now. One
// that is hidden, and one that isn't there, get the same answer.
$photo   = is_string($_GET['photo'] ?? null) ? $_GET['photo'] : '';
$role    = currentRole();
$userId  = (int) ($_SESSION['user_id'] ?? 0);
$isAdmin = isset($_SESSION['admin_id']);
session_write_close();   // a page asks for several at once

try {
    $path = (string) photoFor($conn, $photo, $role, $userId, $isAdmin);
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    exit;
}

// Older rows can have any path. Only photos of repairs and the pictures of the project are meant.
$file = dirname(__DIR__) . '/' . $path;
$isIn = preg_match('~^(uploads/(?!services/|chat/|applications/)|assets/)[^?#%\\\\]+$~iD', $path) && !str_contains($path, '..') && is_file($file);
$type = $isIn ? @getimagesize($file)['mime'] ?? (str_ends_with($path, '.mp4') ? 'video/mp4' : '') : '';
if (!isset(CHAT_FILES[$type])) {
    http_response_code(404);
    header('Cache-Control: private, no-store');
    exit;
}

// The browser asks each time whether it may still show what it has
$print = '"' . md5($path . filemtime($file)) . '"';
header("ETag: $print");
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $print) {
    http_response_code(304);
    header('Cache-Control: private, no-cache');
    exit;
}
sendFile($file, $type, 'private, no-cache');
