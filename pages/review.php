<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
// Write A Review page.
//   - every COMPLETED repair request of this customer is listed; the ones
//     without a review yet get a form, the others show what was written.
//   - review.js posts new reviews to api/submit-review.php (see that file).

if (!isset($_SESSION['user_id'])) {
  header('Location: ' . url('pages/login.php'));
  exit;
}

// Reviews are left by customers about the experts who did the work.
if (($_SESSION['role'] ?? '') !== 'customer') {
  header('Location: ' . url('pages/profile.php'));
  exit;
}

require_once __DIR__ . '/../includes/db.php';

$customerId = (int) $_SESSION['user_id'];

// Every completed repair request for this customer, with its review (if
// one has already been submitted) left-joined on.
$sql = "SELECT rq.request_id, rq.item_name, e.expert_id, e.full_name AS expert_name,
               r.review_id, r.rating, r.comment, r.review_date
        FROM repair_requests rq
        INNER JOIN services s ON rq.service_id = s.service_id
        INNER JOIN experts e ON s.expert_id = e.expert_id
        LEFT JOIN reviews r ON r.request_id = rq.request_id
        WHERE rq.customer_id = ? AND rq.status = 'Completed'
        ORDER BY (r.review_id IS NULL) DESC, rq.request_date DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $customerId);
mysqli_stmt_execute($stmt);
$requests = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

// Batch-load tags + media for any requests that already have a review,
// keyed by review_id, instead of querying per-card in the loop below.
$reviewIds = array_values(array_filter(array_column($requests, 'review_id')));
$tagsByReview  = [];
$mediaByReview = [];

if ($reviewIds) {
  $placeholders = implode(',', array_fill(0, count($reviewIds), '?'));
  $types        = str_repeat('i', count($reviewIds));

  $tagStmt = mysqli_prepare($conn, "SELECT review_id, tag_name FROM review_tags WHERE review_id IN ($placeholders)");
  mysqli_stmt_bind_param($tagStmt, $types, ...$reviewIds);
  mysqli_stmt_execute($tagStmt);
  foreach (mysqli_fetch_all(mysqli_stmt_get_result($tagStmt), MYSQLI_ASSOC) as $row) {
    $tagsByReview[$row['review_id']][] = $row['tag_name'];
  }

  $mediaStmt = mysqli_prepare($conn, "SELECT review_id, media_path, media_type FROM review_media WHERE review_id IN ($placeholders) ORDER BY display_order");
  mysqli_stmt_bind_param($mediaStmt, $types, ...$reviewIds);
  mysqli_stmt_execute($mediaStmt);
  foreach (mysqli_fetch_all(mysqli_stmt_get_result($mediaStmt), MYSQLI_ASSOC) as $row) {
    $mediaByReview[$row['review_id']][] = $row;
  }
}

mysqli_close($conn);

// The biggest photo or video a review can have (see api/submit-review.php)
$maxMegabytes = uploadLimitMB(15);

$tags = ["Craftsmanship", "Communication", "Packaging", "Value", "Shipping speed"];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <!-- All relative links on this page resolve from the project root -->
  <base href="<?php echo e(url()); ?>">
  <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Write A Review | Mendly</title>
  <meta name="description" content="Review the artisan to help others.">
  <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/review.css'); ?>">
</head>

<body>

  <?php include __DIR__ . '/../includes/header.php'; ?>

  <main>

    <div class="page-head page-head-app">
      <div class="wrap">
        <h1>Write A Review</h1>
        <p class="page-lead" id="subcount" role="status"></p>
      </div>
    </div>

    <div class="wrap review-list" id="list">

      <?php if (!$requests): ?>
        <div class="empty-note">
          <h2>You don’t have any completed repairs yet.</h2>
          <p>
            Once a repair request is marked <strong>Completed</strong>,
            you’ll be able to leave a review for it here.
          </p>
        </div>
      <?php endif; ?>

      <?php foreach ($requests as $req): ?>
        <?php
        $id          = (int) $req['request_id'];
        $isSubmitted = $req['review_id'] !== null;
        $reviewTags  = $isSubmitted ? ($tagsByReview[$req['review_id']] ?? []) : [];
        $reviewMedia = $isSubmitted ? ($mediaByReview[$req['review_id']] ?? []) : [];
        ?>
        <article
          class="review-card"
          id="request-<?= $id ?>"
          data-request-id="<?= $id ?>"
          <?= $isSubmitted ? 'data-submitted="1"' : '' ?>>

          <!-- Who did the work, and on what -->
          <div class="artisan">
            <span class="avatar initials-avatar" aria-hidden="true"><?= e(nameInitials($req['expert_name'])) ?></span>
            <div>
              <h2><?= htmlspecialchars($req['expert_name']) ?></h2>
              <p><?= htmlspecialchars($req['item_name']) ?></p>
            </div>
          </div>

          <!-- Editable review form. Hidden once a review has been submitted. -->
          <form class="review-form" novalidate <?= $isSubmitted ? 'hidden' : '' ?>>

            <div class="review-column">
              <fieldset class="form-field">
                <legend class="form-legend">Overall rating</legend>
                <div class="rating-input">
                  <?php for ($n = 1; $n <= 5; $n++): ?>
                    <label>
                      <input type="radio" name="rating" value="<?= $n ?>" aria-describedby="ratingError<?= $id ?>">
                      <?php echo icon('star'); ?>
                      <span class="visually-hidden"><?= $n ?> out of 5</span>
                    </label>
                  <?php endfor; ?>
                </div>
                <span class="field-error" id="ratingError<?= $id ?>"></span>
              </fieldset>

              <div role="group" aria-labelledby="tagsLabel<?= $id ?>">
                <p class="form-legend" id="tagsLabel<?= $id ?>">Description tags</p>
                <div class="tags">
                  <?php foreach ($tags as $tag): ?>
                    <button type="button" class="tag" aria-pressed="false"><?= htmlspecialchars($tag) ?></button>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>

            <div class="review-column">
              <div class="form-field">
                <label class="field-label" for="content<?= $id ?>">Content</label>
                <textarea class="field" id="content<?= $id ?>" name="comment" rows="4" aria-describedby="contentNote<?= $id ?> contentError<?= $id ?>"></textarea>
                <span class="field-note" id="contentNote<?= $id ?>">Review the artisan to help others</span>
                <span class="field-error" id="contentError<?= $id ?>"></span>
              </div>

              <div>
                <div class="form-field">
                  <div class="media-row">
                    <button type="button" class="btn btn-quiet upload-btn" aria-describedby="mediaNote<?= $id ?> mediaError<?= $id ?>"><?php echo icon('plus'); ?> Upload media</button>
                    <span class="media-count" role="status">0/3</span>
                    <!-- review.js takes the allowed types and the size from here -->
                    <input type="file" class="media-file-input" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4"
                      data-max-mb="<?= $maxMegabytes ?>" multiple hidden>
                  </div>
                  <span class="field-note" id="mediaNote<?= $id ?>">JPG, PNG, GIF or WEBP photos and MP4 videos, up to <?= $maxMegabytes ?>MB each</span>
                  <span class="field-error media-error" id="mediaError<?= $id ?>" role="alert"></span>
                </div>
                <div class="photo-row media-thumbs"></div>
              </div>

              <div class="form-actions">
                <button type="submit" class="btn btn-main submit-btn" aria-disabled="true">Submit review</button>
                <p class="field-error submit-error" role="alert"></p>
              </div>
            </div>

          </form>

          <!-- Read-only view shown once a review is submitted (or already exists in the DB). -->
          <div class="submitted-view" <?= $isSubmitted ? '' : 'hidden' ?>>
            <div>
              <p class="with-icon thank-you"><?php echo icon('check-circle'); ?> Thanks for reviewing <?= htmlspecialchars($req['expert_name']) ?>!</p>
              <p class="review-date"><?= $isSubmitted ? 'Reviewed on ' . date('d M Y', strtotime($req['review_date'])) : '' ?></p>
            </div>

            <button type="button" class="btn btn-quiet see-review-btn" aria-expanded="false" aria-controls="summary<?= $id ?>">See your review</button>

            <div class="summary" id="summary<?= $id ?>" hidden>
              <p class="summary-rating"><span>Overall rating</span> <?php echo starRating((float) $req['rating']); ?></p>

              <ul class="summary-tags" aria-label="Description tags"><?php foreach ($reviewTags as $t): ?>
                <li><?= htmlspecialchars($t) ?></li>
              <?php endforeach; ?></ul>

              <p class="summary-text"><?= htmlspecialchars($req['comment'] ?? '') ?></p>

              <div class="photo-row summary-media"><?php foreach ($reviewMedia as $m): ?>
                <div class="thumb">
                  <?php if ($m['media_type'] === 'video'): ?>
                    <video src="<?= htmlspecialchars($m['media_path']) ?>" muted controls></video>
                  <?php else: ?>
                    <img src="<?= htmlspecialchars($m['media_path']) ?>" alt="">
                  <?php endif; ?>
                </div>
              <?php endforeach; ?></div>
            </div>
          </div>

        </article>
      <?php endforeach; ?>
    </div>

  </main>

  <?php include __DIR__ . '/../includes/footer.php'; ?>

  <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
  <script src="<?php echo asset('assets/js/review.js'); ?>"></script>
</body>

</html>
