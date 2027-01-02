<?php
// The photos of repairs and of their reviews. Each has a name that never changes, and that says
// nothing about its file:
//
//   review-12   a photo or video of a review (review_media)
//   request-7   a photo that came with a request (request_images)
//   older-5     the only photo of an earlier request (repair_requests.reference_image)
//
// Pages only know this name. api/photo.php sends the file to those who may see it at that moment,
// so a photo that an admin has hidden is gone for everybody else at once. The files can't be opened
// directly (uploads/.htaccess).
require_once __DIR__ . '/chat.php';      // keepFile(), and with it the database
require_once __DIR__ . '/uploads.php';   // deleteUploads()

const PHOTO_NAME = '~^(review|request|older)-([1-9]\d{0,9})$~D';

// The name of the photo of the request that a review "r" shows as "Before", or NULL
const BEFORE_PHOTO = "COALESCE(
    (SELECT CONCAT('request-', MIN(i.image_id)) FROM request_images i WHERE i.request_id = r.request_id AND i.image_path = r.before_photo),
    (SELECT CONCAT('older-', o.request_id) FROM repair_requests o WHERE o.request_id = r.request_id AND o.reference_image = r.before_photo))";

// The same for a photo "m" of a review
const REVIEW_PHOTO = "CONCAT('review-', m.media_id)";

// In a query: no admin has hidden the photo with this name
function isNotHidden(string $name): string
{
    return "NOT EXISTS (SELECT 1 FROM hidden_photos h WHERE h.photo = $name)";
}

// Where pages get it from
function photoAddress(string $photo): string
{
    return "api/photo.php?photo=$photo";
}

function nameOfPhoto(string $address): string
{
    return substr($address, strlen(photoAddress('')));
}

// ---------------------------------------------------------------------
// Who may see one
// ---------------------------------------------------------------------
// The path of its file, or null for somebody who may not see it now. What a public review shows is
// for everybody, unless an admin has hidden it. Customers always see their own, and the expert of a
// repair what came with the request. Admins see what belongs to a review, and no other photo of a
// request.
function photoFor(mysqli $conn, string $photo, string $role, int $userId, bool $isAdmin): ?string
{
    if (!preg_match(PHOTO_NAME, $photo, $part)) {
        return null;
    }
    $isRequest = $part[1] !== 'review';
    $itsReview = "LEFT JOIN reviews r ON r.request_id = rq.request_id AND r.before_photo = %s";
    $isPublic  = 'r.hidden_at IS NULL AND r.review_id IS NOT NULL';
    $row       = allRows($conn, match ($part[1]) {
        'review'  => "SELECT m.media_path AS path, rq.customer_id, s.expert_id, r.review_id, $isPublic AS is_public
            FROM review_media m INNER JOIN reviews r ON r.review_id = m.review_id
            INNER JOIN repair_requests rq ON rq.request_id = r.request_id INNER JOIN services s ON s.service_id = rq.service_id
            WHERE m.media_id = ?",
        // Nobody has agreed to show it without a photo of the repair beside it
        'request' => "SELECT i.image_path AS path, rq.customer_id, s.expert_id, r.review_id,
                $isPublic AND EXISTS (SELECT 1 FROM review_media m WHERE m.review_id = r.review_id) AS is_public
            FROM request_images i INNER JOIN repair_requests rq ON rq.request_id = i.request_id
            INNER JOIN services s ON s.service_id = rq.service_id " . sprintf($itsReview, 'i.image_path') . ' WHERE i.image_id = ?',
        'older'   => "SELECT rq.reference_image AS path, rq.customer_id, s.expert_id, r.review_id,
                $isPublic AND EXISTS (SELECT 1 FROM review_media m WHERE m.review_id = r.review_id) AS is_public
            FROM repair_requests rq INNER JOIN services s ON s.service_id = rq.service_id " . sprintf($itsReview, 'rq.reference_image') . '
            WHERE rq.request_id = ?',
    }, [(int) $part[2]])[0] ?? null;
    if (!$row || $row['path'] === null) {
        return null;
    }
    $maySee = ($isAdmin && $row['review_id'] !== null)
        || ($role === 'customer' && $row['customer_id'] === $userId)
        || ($role === 'expert' && $isRequest && $row['expert_id'] === $userId)
        || ($row['is_public'] && !allRows($conn, 'SELECT 1 FROM hidden_photos WHERE photo = ?', [$photo]));
    return $maySee ? $row['path'] : null;
}

// ---------------------------------------------------------------------
// Hiding them
// ---------------------------------------------------------------------
// All photos of a repair, and those of its review: name => path
function photosOfRepair(mysqli $conn, int $requestId): array
{
    return array_filter(array_column(allRows($conn, "SELECT CONCAT('request-', image_id) AS photo, image_path AS path FROM request_images WHERE request_id = ?
        UNION ALL SELECT CONCAT('older-', request_id), reference_image FROM repair_requests WHERE request_id = ?
        UNION ALL SELECT CONCAT('review-', m.media_id), m.media_path FROM review_media m INNER JOIN reviews r ON r.review_id = m.review_id
            WHERE r.request_id = ?", [$requestId, $requestId, $requestId]), 'path', 'photo'), isReviewFile(...));
}

// A file that is gone is left out
function isReviewFile(?string $file): bool
{
    return $file !== null && is_file(dirname(__DIR__) . '/' . $file);
}

function photoPrint(string $path): string
{
    return hash_file('sha256', dirname(__DIR__) . '/' . $path);
}

// Hides a photo of a repair from the public, and the same picture wherever else the repair has it.
// Returns the names of all of them. Their files get new names, so an address that somebody has
// kept from before leads nowhere, whatever the server allows. This needs savingFiles(), which has
// $paths for the new files. The old ones are for deleteUploads() once everything is saved.
function hidePhoto(mysqli $conn, int $requestId, string $photo, array &$paths, array &$unused): array
{
    $files  = photosOfRepair($conn, $requestId);
    $prints = array_map(photoPrint(...), $files);
    $same   = array_keys($prints, $prints[$photo], true);
    foreach ($same as $name) {
        runSql($conn, 'INSERT INTO hidden_photos (photo, request_id, file_print) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE photo = photo',
            [$name, $requestId, $prints[$photo]]);
    }
    foreach (array_unique(array_intersect_key($files, array_flip($same))) as $old) {
        if (!preg_match('~^uploads/((?:reviews/review|request-images/request)_\d+)_[0-9a-f]{16}\.(\w+)$~D', $old, $part)) {
            continue;   // one of the pictures that belong to the project
        }
        $new = $paths[] = keepFile($part[1], [dirname(__DIR__) . '/' . $old, $part[2]]);
        $unused[$old] = $part[1];
        runSql($conn, 'UPDATE review_media SET media_path = ? WHERE media_path = ? AND review_id = (SELECT review_id FROM reviews WHERE request_id = ?)', [$new, $old, $requestId]);
        runSql($conn, 'UPDATE request_images SET image_path = ? WHERE image_path = ? AND request_id = ?', [$new, $old, $requestId]);
        runSql($conn, 'UPDATE reviews SET before_photo = ? WHERE before_photo = ? AND request_id = ?', [$new, $old, $requestId]);
        runSql($conn, 'UPDATE repair_requests SET reference_image = ? WHERE reference_image = ? AND request_id = ?', [$new, $old, $requestId]);
    }
    return $same;
}

// Shows it again, with everything that was hidden because it is the same picture
function unhidePhoto(mysqli $conn, int $requestId, string $photo): void
{
    $print = allRows($conn, 'SELECT file_print FROM hidden_photos WHERE photo = ? AND request_id = ?', [$photo, $requestId])[0]['file_print'] ?? '';
    runSql($conn, 'DELETE FROM hidden_photos WHERE request_id = ? AND file_print = ?', [$requestId, $print]);
}

// A customer can take a hidden photo out of a review and add it again, or write another review
// with it. $print is the one of a file that is new, and $photo its name.
function keepHidden(mysqli $conn, int $requestId, string $photo, string $print): void
{
    runSql($conn, 'INSERT INTO hidden_photos (photo, request_id, file_print)
        SELECT ?, request_id, file_print FROM hidden_photos WHERE request_id = ? AND file_print = ? LIMIT 1', [$photo, $requestId, $print]);
}
