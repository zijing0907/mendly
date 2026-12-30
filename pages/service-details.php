<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

    require_once __DIR__ . '/../includes/db.php';
    require_once __DIR__ . '/../includes/browse.php';   // browseReturnUrl()


    if (! isset($_GET['id']) || ! is_numeric($_GET['id'])) {
    header('Location: ' . url("pages/browse-services.php"));
    exit();
    }

    $serviceID = (int) $_GET['id'];

    $currentUserId = (($_SESSION['role'] ?? '') === 'customer')
    ? (int) ($_SESSION['user_id'] ?? 0)
    : 0;

    $isFavorite = false;

    if ($currentUserId > 0) {
    $favoriteSQL = "
        SELECT favorite_id
        FROM favorites
        WHERE customer_id = ?
        AND service_id = ?
        LIMIT 1
    ";

    $favoriteStmt = mysqli_prepare($conn, $favoriteSQL);
    mysqli_stmt_bind_param(
        $favoriteStmt,
        "ii",
        $currentUserId,
        $serviceID
    );
    mysqli_stmt_execute($favoriteStmt);

    $favoriteResult = mysqli_stmt_get_result($favoriteStmt);

    $isFavorite = mysqli_num_rows($favoriteResult) > 0;
    }

    $sql = "
SELECT s.*,
    u.full_name,
    u.avatar,
    u.avatar_mime,
    u.state,
    u.city,
    u.bio,
    u.years_experience,
    u.completed_repairs,
    u.response_rate,
    u.average_response_time,
    u.verified,
    c.category_name,
    c.image_path AS category_image,
    review_summary.average_rating,
    COALESCE(review_summary.total_reviews, 0) AS total_reviews
FROM services s

INNER JOIN experts u
ON s.expert_id = u.expert_id
INNER JOIN categories c
ON s.category_id = c.category_id

LEFT JOIN (
    SELECT
        rq.service_id,
        ROUND(AVG(r.rating), 1) AS average_rating,
        COUNT(r.review_id) AS total_reviews
    FROM repair_requests rq
    INNER JOIN reviews r
    ON r.request_id = rq.request_id
    GROUP BY rq.service_id
) review_summary
ON review_summary.service_id = s.service_id

WHERE s.service_id = ? AND s.status = 'active'
  AND (u.approval_status = 'approved' OR u.expert_id = ?)
";

    // Customers only see approved experts; an expert still waiting for
    // approval can preview their own listing
    $viewerExpertId = currentRole() === 'expert' ? (int) $_SESSION['user_id'] : 0;

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $serviceID, $viewerExpertId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (mysqli_num_rows($result) === 0) {
    header('Location: ' . url("pages/browse-services.php"));
    exit();
    }

    $service = mysqli_fetch_assoc($result);

    $imageSQL = "
SELECT *
FROM service_images
WHERE service_id = ?
ORDER BY display_order
";

    $stmtImage = mysqli_prepare($conn, $imageSQL);
    mysqli_stmt_bind_param($stmtImage, "i", $serviceID);
    mysqli_stmt_execute($stmtImage);
    $images = mysqli_stmt_get_result($stmtImage);

    $reviewSQL = "
SELECT r.rating, r.comment, r.review_date, u.full_name, u.avatar
FROM reviews r
INNER JOIN repair_requests rq
ON r.request_id = rq.request_id
INNER JOIN customers u
ON rq.customer_id = u.customer_id
WHERE rq.service_id = ?
ORDER BY r.review_date DESC
";

    $stmtReview = mysqli_prepare($conn, $reviewSQL);
    mysqli_stmt_bind_param($stmtReview, "i", $serviceID);
    mysqli_stmt_execute($stmtReview);
    $reviews = mysqli_stmt_get_result($stmtReview);

    $imageList     = mysqli_fetch_all($images, MYSQLI_ASSOC);

    // New listings have no photos yet — show the category's cover photo
    if (empty($imageList) && ! empty($service['category_image'])) {
    $imageList[] = ['image_path' => $service['category_image'], 'caption' => $service['category_name']];
    }

    // The same photo as on the card that led here
    foreach ($imageList as $number => $image) {
        $imageList[$number]['image_path'] = fittingPhoto($image['image_path'], $service['title']);
    }

    // Expert avatars are stored as image bytes in the database; no photo
    // means we show their initials instead
    $expertAvatar = imageDataUri($service['avatar'], $service['avatar_mime']);
    $viewerRole   = currentRole();
    $averageRating = (float) ($service['average_rating'] ?? 0);
    $totalReviews  = (int) $service['total_reviews'];

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($service['title']); ?> | Mendly</title>
    <meta name="description" content="<?php echo e($service['description']); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/service-details.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main>

    <!-- The work, with the service's label sewn over the photo's edge -->
    <section class="service-hero">

        <div class="gallery">
            <?php if (! empty($imageList)): ?>

            <img class="main-image" src="<?php echo htmlspecialchars($imageList[0]['image_path']); ?>"
                alt="<?php echo htmlspecialchars($imageList[0]['caption'] ?? 'Service Image'); ?>"
                width="1600" height="1067" fetchpriority="high">

            <!-- Only shown when there is more than one photo to look through -->
            <div class="gallery-bar" <?php echo count($imageList) < 2 ? 'hidden' : ''; ?>>
                <button class="gallery-control previous" type="button" aria-label="Previous image"><?php echo icon('chevron-left'); ?></button>
                <?php foreach ($imageList as $number => $image): ?>
                    <button class="thumbnail-button" type="button" aria-label="Show image <?php echo $number + 1; ?>">
                        <img class="thumbnail" src="<?php echo htmlspecialchars($image['image_path']); ?>" alt="<?php echo htmlspecialchars($image['caption'] ?? 'Thumbnail'); ?>" width="64" height="48">
                    </button>
                <?php endforeach; ?>
                <button class="gallery-control next" type="button" aria-label="Next image"><?php echo icon('chevron-right'); ?></button>
            </div>

            <?php endif; ?>
        </div>

        <div class="service-label sewn">
            <div class="service-label-inner">
                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <ol>
                        <li><a href="index.php">Home</a></li>
                        <li><a href="<?php echo e(browseReturnUrl($conn)); ?>">Browse Services</a></li>
                        <li aria-current="page"><?php echo htmlspecialchars($service['title']); ?></li>
                    </ol>
                </nav>

                <h1><?php echo htmlspecialchars($service['title']); ?></h1>
                <p class="service-category"><?php echo htmlspecialchars($service['category_name']); ?></p>

                <p class="service-tagline">Careful repair by a trusted local specialist.</p>
                <p><?php echo nl2br(htmlspecialchars($service['description'])); ?></p>

                <div class="service-facts">
                    <p class="with-icon">
                        <?php if ($totalReviews === 0): ?>
                            <?php echo icon('star'); ?> New: no reviews yet
                        <?php else: ?>
                            <?php echo icon('star', 'icon-fill'); ?>
                            <?php echo number_format($averageRating, 1); ?>
                            (<?php echo $totalReviews; ?> <?php echo $totalReviews === 1 ? 'Review' : 'Reviews'; ?>)
                        <?php endif; ?>
                    </p>
                    <p class="with-icon"><?php echo icon('clock'); ?> <?php echo htmlspecialchars($service['estimated_duration']); ?></p>
                    <p class="with-icon"><?php echo icon('user'); ?> <?php echo htmlspecialchars($service['full_name']); ?></p>
                    <p class="with-icon"><?php echo icon('map-pin'); ?> <?php echo htmlspecialchars(placeName($service)); ?></p>
                    <?php if ($service['verified']): ?>
                        <p class="with-icon"><?php echo icon('check-circle'); ?> Verified Expert</p>
                    <?php endif; ?>
                    <p class="with-icon"><?php echo icon('tool'); ?> <?php echo (int) $service['completed_repairs']; ?> repairs completed</p>
                </div>

                <div class="price">
                    <h2>Starting Price</h2>
                    <p class="price-figure">From <strong class="figure">RM <?php echo number_format($service['starting_price'], 2); ?>+</strong></p>
                    <p class="price-note">Final price may vary after inspection.</p>
                </div>

                <?php if ($viewerRole === 'expert'): ?>
                    <p class="expert-note">You’re signed in as an expert. Log in with a customer account to request this repair.</p>
                <?php else: ?>
                <div class="service-actions">
                    <a href="pages/submit-request.php?service=<?php echo $serviceID; ?>" class="btn btn-main">Submit Repair Request</a>
                    <button
                        class="btn btn-quiet favorite-btn <?php echo $isFavorite ? 'active' : ''; ?>"
                        type="button"
                        data-service-id="<?php echo $serviceID; ?>"
                        aria-pressed="<?php echo $isFavorite ? 'true' : 'false'; ?>"
                    >
                        <?php echo icon('heart'); ?>
                        <span class="favorite-text"><?php echo $isFavorite ? 'Saved to Favorites' : 'Save to Favorites'; ?></span>
                    </button>
                </div>
                <?php endif; ?>

                <p class="with-icon trust"><?php echo icon('shield'); ?> <span><strong>Secure &amp; trusted</strong> Your item is handled with care by experienced specialists.</span></p>
            </div>
        </div>
    </section>

    <!-- What the price covers: two patches of cloth joined by a seam -->
    <section class="wrap about-service">
        <h2>About This Service</h2>

        <div class="about-patches">
            <div class="patch-included">
                <h3>What is included</h3>
                <ul>
                    <li>Initial assessment of your item</li>
                    <li>Repair and restoration by a specialist</li>
                    <li>Care advice after collection</li>
                </ul>
            </div>

            <div class="patch-note sewn">
                <h3>Please note</h3>
                <ul>
                    <li>Final price may vary after inspection.</li>
                    <li>Turnaround time depends on the item’s condition.</li>
                    <li>Collection or shipping is arranged with the expert.</li>
                </ul>
            </div>
        </div>
    </section>

    <section class="expert-section">
        <div class="wrap">
            <div class="expert-intro">
                <h2>Meet Your Repair Expert</h2>

                <div class="expert-person">
                    <?php if ($expertAvatar): ?>
                        <img class="avatar" src="<?php echo e($expertAvatar); ?>" alt="<?php echo e($service['full_name']); ?>" width="96" height="96">
                    <?php else: ?>
                        <span class="avatar initials-avatar" aria-hidden="true"><?php echo e(nameInitials($service['full_name'])); ?></span>
                    <?php endif; ?>
                    <div>
                        <h3><?php echo htmlspecialchars($service['full_name']); ?></h3>
                        <?php if ($service['verified']): ?>
                            <p class="with-icon"><?php echo icon('check-circle'); ?> Verified Expert</p>
                        <?php endif; ?>
                    </div>
                </div>

                <p class="expert-bio"><?php echo nl2br(e($service['bio'])); ?></p>
                <a class="text-link" href="pages/browse-services.php?expert=<?php echo (int) $service['expert_id']; ?>">All Services by <?php echo e(strtok($service['full_name'], ' ')); ?></a>
            </div>

            <dl class="expert-figures">
                <div>
                    <dt>Years Experience</dt>
                    <dd class="figure"><?php echo (int) $service['years_experience']; ?></dd>
                </div>
                <div>
                    <dt>Repairs</dt>
                    <dd class="figure"><?php echo (int) $service['completed_repairs']; ?></dd>
                </div>
                <div>
                    <dt>Response Rate</dt>
                    <dd class="figure"><?php echo e($service['response_rate']); ?>%</dd>
                </div>
            </dl>
        </div>
    </section>

    <section class="wrap review-section">
        <div class="review-summary">
            <h2>Customer Reviews</h2>

            <?php if ($totalReviews === 0): ?>
                <p><strong>New service</strong><br>Be the first to leave a review</p>
            <?php else: ?>
                <p class="review-average"><?php echo starRating($averageRating); ?> <strong class="figure"><?php echo number_format($averageRating, 1); ?> / 5</strong></p>
                <p>Customer rating from <?php echo $totalReviews; ?> <?php echo $totalReviews === 1 ? 'review' : 'reviews'; ?></p>
            <?php endif; ?>

            <a class="text-link" href="pages/expert-review.php?expert_id=<?php echo (int) $service['expert_id']; ?>">See all reviews for <?php echo e($service['full_name']); ?></a>
        </div>

        <div class="review-list">
            <?php if (mysqli_num_rows($reviews) === 0): ?>
                <p class="review-none">No reviews yet.</p>
            <?php endif; ?>

            <?php while ($review = mysqli_fetch_assoc($reviews)): ?>
                <article class="review">
                    <div class="review-by">
                        <h3><?php echo htmlspecialchars($review['full_name']); ?></h3>
                        <p><?php echo starRating((float) $review['rating']); ?> <?php echo $review['rating']; ?>/5</p>
                        <p><?php echo date("d M Y", strtotime($review['review_date'])); ?></p>
                    </div>
                    <p class="review-words"><?php echo nl2br(htmlspecialchars($review['comment'])); ?></p>
                </article>
            <?php endwhile; ?>
        </div>
    </section>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="<?php echo asset('assets/js/gallery.js'); ?>"></script>
<script src="<?php echo asset('assets/js/favorites.js'); ?>"></script>

</body>
</html>
