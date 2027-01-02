<?php
// Service photos, and the photos and videos in a chat or a review, are files in uploads/.
// The database only has their paths, so a deleted row leaves its file behind. This takes
// such files away:
//
//   1. serviceUploads() and chatUploads() note the files while the rows are there
//      (reviews.php knows those of a review)
//   2. the page deletes the rows, and stops if that fails
//   3. deleteUploads() deletes the files that nothing needs any more
//
// Profile and business photos are in the database itself, so they have no file.

require_once __DIR__ . '/db.php';

// Every column that can point to a file
const FILE_COLUMNS = [
    'service_images'     => 'image_path',
    'messages'           => 'attachment_path',
    'request_images'     => 'image_path',
    'review_media'       => 'media_path',
    'reviews'            => 'before_photo',
    'repair_requests'    => 'reference_image',
    'application_photos' => 'image_path',
    'categories'         => 'image_path',
];

// The photos of all services of an expert, or of only one. The result is
// [path => owner], and the owner is how the name of such a file begins.
function serviceUploads(mysqli $conn, int $expertId, ?int $serviceId = null): array
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT i.image_path AS path, CONCAT('services/service_', s.service_id) AS owner
         FROM service_images i
         INNER JOIN services s ON s.service_id = i.service_id
         WHERE s.expert_id = ? AND s.service_id = COALESCE(?, s.service_id)"
    );
    mysqli_stmt_bind_param($stmt, 'ii', $expertId, $serviceId);
    mysqli_stmt_execute($stmt);
    return array_column(mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC), 'owner', 'path');
}

// The photos that an expert has sent for their application (includes/own-application.php)
function applicationUploads(mysqli $conn, int $expertId): array
{
    return array_fill_keys(array_column(allRows($conn, 'SELECT p.image_path FROM application_photos p
        INNER JOIN application_actions n ON n.action_id = p.action_id WHERE n.expert_id = ?', [$expertId]), 'image_path'),
        "applications/expert_$expertId");
}

// Everything that both sides have sent in the conversations of a customer or an expert. The
// number in the name can be that of an earlier conversation, because messages have moved
// (database/mendly-update-messages.sql).
function chatUploads(mysqli $conn, string $role, int $userId): array
{
    $column = $role === 'expert' ? 'expert_id' : 'customer_id';
    $stmt   = mysqli_prepare(
        $conn,
        "SELECT m.attachment_path AS path, 'chat/chat_[0-9]+' AS owner
         FROM messages m
         INNER JOIN conversations c ON c.conversation_id = m.conversation_id
         WHERE c.$column = ? AND m.attachment_path IS NOT NULL"
    );
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    return array_column(mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC), 'owner', 'path');
}

// Deletes files after their rows are gone. This never stops the page: the account
// or service is deleted either way, so a problem only goes to the error log.
function deleteUploads(mysqli $conn, array $files): void
{
    // Only a file that the site itself has saved for this owner (a pattern), for example
    // uploads/services/service_7_0123456789abcdef.jpg for service 7. That is never
    // a demo photo in assets/images, somebody else's file or a path out of uploads/.
    $paths = [];
    foreach ($files as $path => $owner) {
        if (preg_match("~^uploads/{$owner}_[0-9a-f]{16}\.(jpg|png|gif|webp|mp4)$~D", $path)) {
            $paths[] = $path;
        }
    }

    // What another row still needs stays
    foreach (FILE_COLUMNS as $table => $column) {
        if (!$paths) {
            return;
        }
        $marks = implode(', ', array_fill(0, count($paths), '?'));
        $stmt  = mysqli_prepare($conn, "SELECT $column FROM $table WHERE $column IN ($marks)");
        if (!$stmt || !mysqli_stmt_execute($stmt, $paths)) {
            error_log("Mendly uploads: can't look in $table, so nothing was deleted");
            return;
        }
        $needed = array_column(mysqli_fetch_all(mysqli_stmt_get_result($stmt)), 0);
        $paths  = array_values(array_diff($paths, $needed));
    }

    foreach ($paths as $path) {
        $file = dirname(__DIR__) . '/' . $path;
        if (is_file($file) && !@unlink($file)) {
            error_log("Mendly uploads: can't delete $path");
        }
    }
}
