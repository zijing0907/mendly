<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
// Saves a review submitted from pages/review.php: rating + comment go into
// `reviews`, tags into `review_tags`, uploaded photos/videos into
// `review_media`. Called via fetch()/FormData from review.js, so it
// always responds with JSON rather than a redirect.

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ai.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
  http_response_code(401);
  echo json_encode(['error' => 'Please log in as a customer to leave a review.']);
  exit;
}

$customerId = (int) $_SESSION['user_id'];
$requestId  = (int) ($_POST['request_id'] ?? 0);
$rating     = (int) ($_POST['rating'] ?? 0);
$comment    = trim($_POST['comment'] ?? '');
$tags       = $_POST['tags'] ?? [];
if (!is_array($tags)) {
  $tags = [];
}

if (!$requestId || $rating < 1 || $rating > 5 || $comment === '') {
  http_response_code(400);
  echo json_encode(['error' => 'A rating and review text are required.']);
  exit;
}

// Confirm this repair request actually belongs to the logged-in customer,
// and that it's completed (you can only review finished work).
$checkStmt = prepareOrFail(
  $conn,
  "SELECT request_id FROM repair_requests WHERE request_id = ? AND customer_id = ? AND status = 'Completed'"
);
mysqli_stmt_bind_param($checkStmt, 'ii', $requestId, $customerId);
mysqli_stmt_execute($checkStmt);
if (!mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))) {
  http_response_code(403);
  echo json_encode(['error' => 'This repair request can\'t be reviewed.']);
  exit;
}

// One review per request — reviews.request_id is UNIQUE too, this just
// gives a friendlier error than a raw DB constraint failure.
$existsStmt = prepareOrFail($conn, "SELECT review_id FROM reviews WHERE request_id = ?");
mysqli_stmt_bind_param($existsStmt, 'i', $requestId);
mysqli_stmt_execute($existsStmt);
if (mysqli_fetch_assoc(mysqli_stmt_get_result($existsStmt))) {
  http_response_code(409);
  echo json_encode(['error' => 'You already reviewed this request.']);
  exit;
}

// Stop and tell the customer why. Nothing is saved, so they can change the
// review and send it again.
function refuseReview(string $message, int $status = 400): never
{
  http_response_code($status);
  echo json_encode(['error' => $message], JSON_INVALID_UTF8_SUBSTITUTE);
  exit;
}

// --- Media (up to 3 files, images or mp4, 15MB cap each — same rule the
// chat widget uses in chat-upload.php) ---
// Every file is checked before anything is saved. A request can only be
// reviewed once, so a file that was quietly left out could never be added
// later. review.js already says the same when the files are chosen.
$allowedTypes = [
  'image/jpeg' => ['jpg', 'image'],
  'image/png'  => ['png', 'image'],
  'image/gif'  => ['gif', 'image'],
  'image/webp' => ['webp', 'image'],
  'video/mp4'  => ['mp4', 'video'],
];
$maxMegabytes = uploadLimitMB(15);
$newMedia     = [];   // [temp file, extension, 'image' or 'video']
$files        = $_FILES['media'] ?? null;

if ($files && is_array($files['name'])) {
  if (count($files['name']) > 3) {
    refuseReview('A review can have up to 3 files. Please remove some and submit it again.');
  }

  foreach ($files['name'] as $i => $name) {
    $error = $files['error'][$i];
    if ($error === UPLOAD_ERR_NO_FILE) {
      continue;
    }
    if ($error !== UPLOAD_ERR_OK && $error !== UPLOAD_ERR_INI_SIZE) {
      refuseReview("$name couldn’t be uploaded. Please try again.");
    }

    // The type comes from the file itself, never from its name
    $mimeType = $error === UPLOAD_ERR_OK ? (string) mime_content_type($files['tmp_name'][$i]) : '';

    if ($error === UPLOAD_ERR_INI_SIZE || $files['size'][$i] > $maxMegabytes * 1024 * 1024) {
      $problem = "Files must be {$maxMegabytes}MB or smaller.";
    } elseif (!isset($allowedTypes[$mimeType])) {
      $problem = strpos($mimeType, 'video/') === 0
        ? 'Videos must be MP4.'
        : 'Photos must be JPG, PNG, GIF or WEBP.';
    } else {
      $newMedia[] = [$files['tmp_name'][$i], ...$allowedTypes[$mimeType]];
      continue;
    }
    refuseReview("$name can’t be used. $problem Please remove it and submit your review again.");
  }
}

// AI safety check on the photos (skipped if AI is off; videos aren't checked)
foreach ($newMedia as [$tmpName, , $type]) {
  $rejection = $type === 'image' ? photoRejectionReason($tmpName) : null;
  if ($rejection !== null) {
    refuseReview($rejection);
  }
}

// --- Save: the review, its tags and its files together, or nothing at all ---
mysqli_begin_transaction($conn);

$insertStmt = prepareOrFail($conn, "INSERT INTO reviews (request_id, rating, comment) VALUES (?, ?, ?)");
mysqli_stmt_bind_param($insertStmt, 'iis', $requestId, $rating, $comment);
if (!mysqli_stmt_execute($insertStmt)) {
  refuseReview('Your review couldn’t be saved. Please try again.', 500);
}
$reviewId = mysqli_insert_id($conn);

// --- Tags ---
$savedTags = [];
if ($tags) {
  $tagStmt = prepareOrFail($conn, "INSERT INTO review_tags (review_id, tag_name) VALUES (?, ?)");
  foreach ($tags as $tag) {
    $tag = trim((string) $tag);
    if ($tag === '' || strlen($tag) > 50) {
      continue;
    }
    mysqli_stmt_bind_param($tagStmt, 'is', $reviewId, $tag);
    mysqli_stmt_execute($tagStmt);
    $savedTags[] = $tag;
  }
}

// --- Media ---
$savedMedia = [];
if ($newMedia) {
  $uploadDir = dirname(__DIR__) . '/uploads/reviews/';
  if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
  }

  $mediaStmt = prepareOrFail(
    $conn,
    "INSERT INTO review_media (review_id, media_path, media_type, display_order) VALUES (?, ?, ?, ?)"
  );

  foreach ($newMedia as $i => [$tmpName, $ext, $type]) {
    $filename     = 'review_' . $reviewId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $relativePath = 'uploads/reviews/' . $filename;
    $order        = $i + 1;
    $savedMedia[] = ['path' => $relativePath, 'type' => $type];

    if (!move_uploaded_file($tmpName, $uploadDir . $filename)) {
      mysqli_rollback($conn);
      foreach ($savedMedia as $saved) {
        @unlink(dirname(__DIR__) . '/' . $saved['path']);   // the last one can be half written
      }
      refuseReview('Your files couldn’t be saved. Please try again.', 500);
    }

    mysqli_stmt_bind_param($mediaStmt, 'issi', $reviewId, $relativePath, $type, $order);
    mysqli_stmt_execute($mediaStmt);
  }
}

mysqli_commit($conn);

echo json_encode([
  'success'     => true,
  'review_id'   => $reviewId,
  'request_id'  => $requestId,
  'rating'      => $rating,
  'comment'     => $comment,
  'tags'        => $savedTags,
  'media'       => $savedMedia,
  'review_date' => date('c'),
]);
