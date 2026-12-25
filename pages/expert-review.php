<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
// Public "all reviews for this expert" page, reached via ?expert_id=<id>
// from the Experts page, a service's details page, or (for experts) the
// "My Reviews" link in their account menu.


require_once __DIR__ . '/../includes/db.php';

$expertId = (int) ($_GET['expert_id'] ?? 0);

if (!$expertId) {
  header('Location: ' . url('index.php'));
  exit;
}

// Approved experts only (or the expert looking at their own page)
$viewerExpertId = currentRole() === 'expert' ? (int) $_SESSION['user_id'] : 0;
$expertStmt = mysqli_prepare(
  $conn,
  "SELECT expert_id, full_name, business_name FROM experts
   WHERE expert_id = ? AND (approval_status = 'approved' OR expert_id = ?)"
);
mysqli_stmt_bind_param($expertStmt, 'ii', $expertId, $viewerExpertId);
mysqli_stmt_execute($expertStmt);
$expert = mysqli_fetch_assoc(mysqli_stmt_get_result($expertStmt));
mysqli_stmt_close($expertStmt);

if (!$expert) {
  header('Location: ' . url('index.php'));
  exit;
}

$sql = "SELECT r.review_id, r.rating, r.comment, r.review_date, rq.item_name,
               c.full_name AS reviewer_name
        FROM reviews r
        INNER JOIN repair_requests rq ON r.request_id = rq.request_id
        INNER JOIN services s ON rq.service_id = s.service_id
        INNER JOIN customers c ON rq.customer_id = c.customer_id
        WHERE s.expert_id = ?
        ORDER BY r.review_date DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $expertId);
mysqli_stmt_execute($stmt);
$reviews = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

// Batch-load tags + media for every review shown on this page.
$reviewIds = array_column($reviews, 'review_id');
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

$totalReviews  = count($reviews);
$averageRating = $totalReviews > 0 ? array_sum(array_column($reviews, 'rating')) / $totalReviews : 0;

mysqli_close($conn);

$expertName = $expert['business_name'] ?: $expert['full_name'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <!-- All relative links on this page resolve from the project root -->
  <base href="<?php echo e(url()); ?>">
  <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo e($expertName); ?> reviews | Mendly</title>
  <meta name="description" content="What customers say about repairs by <?php echo e($expertName); ?> on Mendly.">
  <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/expert-reviews.css'); ?>">
</head>

<body>

  <?php include __DIR__ . '/../includes/header.php'; ?>

  <main>
    <div class="page-head page-head-wine page-head-split" id="header">
      <div class="wrap">
        <h1><?php echo e($expertName); ?></h1>
        <div class="score" id="subcount">
          <?php if ($totalReviews > 0): ?>
            <strong class="figure"><?php echo number_format($averageRating, 1); ?></strong>
            <p><?php echo starRating($averageRating); ?><br>from <?php echo $totalReviews; ?> review<?php echo $totalReviews === 1 ? '' : 's'; ?></p>
          <?php else: ?>
            <p>No reviews yet</p>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="wrap review-list" id="list">

      <?php if (!$reviews): ?>
        <p class="empty-note">
          <?php echo htmlspecialchars($expert['full_name']); ?> hasn’t received any reviews yet.
        </p>
      <?php endif; ?>

      <!-- Who and what on the left, their words large on the right -->
      <?php foreach ($reviews as $rev): ?>
        <?php
        $reviewTags  = $tagsByReview[$rev['review_id']] ?? [];
        $reviewMedia = $mediaByReview[$rev['review_id']] ?? [];
        ?>
        <article class="review">
          <div class="reviewer">
            <span class="avatar initials-avatar" aria-hidden="true"><?php echo e(nameInitials($rev['reviewer_name'])); ?></span>
            <div>
              <h2><?php echo htmlspecialchars($rev['reviewer_name']); ?></h2>
              <p><?php echo htmlspecialchars($rev['item_name'] ?: 'Repair'); ?></p>
              <p>Reviewed on <?php echo date('d M Y', strtotime($rev['review_date'])); ?></p>
            </div>
          </div>

          <div class="review-body">
            <?php echo starRating((float) $rev['rating']); ?>

            <p class="review-words"><?php echo nl2br(htmlspecialchars($rev['comment'] ?? '')); ?></p>

            <?php if ($reviewTags): ?>
              <ul class="review-tags">
                <?php foreach ($reviewTags as $t): ?>
                  <li><?php echo htmlspecialchars($t); ?></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>

            <?php if ($reviewMedia): ?>
              <div class="review-media">
                <?php foreach ($reviewMedia as $m): ?>
                  <?php if ($m['media_type'] === 'video'): ?>
                    <video src="<?php echo htmlspecialchars($m['media_path']); ?>" muted controls></video>
                  <?php else: ?>
                    <img src="<?php echo htmlspecialchars($m['media_path']); ?>" alt="Photo from <?php echo e($rev['reviewer_name']); ?>" width="320" height="240" loading="lazy">
                  <?php endif; ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>

    </div>
  </main>

  <?php include __DIR__ . '/../includes/footer.php'; ?>

</body>

</html>
