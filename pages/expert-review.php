<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/browse.php';    // reviewCount()
require_once __DIR__ . '/../includes/reviews.php';
// Public "all reviews for this expert" page, reached via ?expert_id=<id>
// from the Experts page, a service's details page, or (for experts) the
// "My Reviews" link in their account menu. #review-<id> is one of them.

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

// Of all their services. What somebody has called their item is between them and the expert.
$reviews   = reviewsWith($conn, 's.expert_id = ?', [$expertId]);
$rating    = ratingSummary($reviews);
$hasPhotos = array_filter(array_column($reviews, 'media')) !== [];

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
  <?php if ($hasPhotos): ?>
    <link rel="stylesheet" href="<?php echo asset('assets/css/lightbox.css'); ?>">
  <?php endif; ?>
  <link rel="stylesheet" href="<?php echo asset('assets/css/reviews.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/expert-reviews.css'); ?>">
</head>

<body>

  <?php include __DIR__ . '/../includes/header.php'; ?>

  <main>
    <div class="page-head page-head-wine page-head-split" id="header">
      <div class="wrap">
        <h1><?php echo e($expertName); ?></h1>
        <div class="score" id="subcount">
          <?php if ($reviews): ?>
            <strong class="figure"><?php echo number_format($rating['average'], 1); ?></strong>
            <p><?php echo starRating($rating['average']); ?><br>from <?php echo reviewCount($rating['count']); ?></p>
            <?php include __DIR__ . '/../includes/rating-bars.php'; ?>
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
      <?php foreach ($reviews as $review): ?>
        <article class="review" id="review-<?php echo $review['review_id']; ?>">
          <div class="reviewer">
            <span class="avatar initials-avatar" aria-hidden="true"><?php echo e(nameInitials($review['customer_name'])); ?></span>
            <div>
              <h2><?php echo e($review['customer_name']); ?></h2>
              <p><?php echo e($review['title']); ?></p>
              <p>Reviewed on <?php echo shortDay((int) $review['reviewed_time']); ?></p>
            </div>
          </div>

          <div class="review-body">
            <?php echo starRating($review['rating']); ?>
            <?php include __DIR__ . '/../includes/review-body.php'; ?>
          </div>
        </article>
      <?php endforeach; ?>

    </div>
  </main>

  <?php include __DIR__ . '/../includes/footer.php'; ?>

  <?php if ($hasPhotos): ?>
    <!-- Their photos in full screen -->
    <?php echo iconTemplate(['close', 'chevron-left', 'chevron-right']); ?>
    <script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/lightbox.js'); ?>"></script>
  <?php endif; ?>

</body>

</html>
