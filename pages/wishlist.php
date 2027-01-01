<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

    require_once __DIR__ . '/../includes/db.php';

    // Wishlist is a customer-only feature
    $customerId = requireRole('customer');

    $sql = "SELECT f.favorite_id, s.service_id, s.title, s.starting_price, s.estimated_duration,
    e.full_name AS expert_name, e.state, e.city, c.category_id, c.category_name,
    COALESCE((SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order LIMIT 1), c.image_path) AS thumbnail,
    review_summary.average_rating, COALESCE(review_summary.total_reviews, 0) AS total_reviews
    FROM favorites f
    INNER JOIN services s ON f.service_id = s.service_id
    INNER JOIN experts e ON s.expert_id = e.expert_id
    INNER JOIN categories c ON s.category_id = c.category_id
    LEFT JOIN (
        SELECT rq.service_id, ROUND(AVG(r.rating), 1) AS average_rating, COUNT(r.review_id) AS total_reviews
        FROM repair_requests rq INNER JOIN reviews r ON r.request_id = rq.request_id AND r.hidden_at IS NULL GROUP BY rq.service_id
    ) review_summary ON review_summary.service_id = s.service_id
    WHERE f.customer_id = ? AND s.status = 'active' AND e.approval_status = 'approved'
    ORDER BY f.created_at DESC";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $customerId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $categoryResult = mysqli_query($conn, 'SELECT category_id, category_name FROM categories ORDER BY category_name');
    $savedCount     = mysqli_num_rows($result);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>My Wishlist | Mendly</title>
    <meta name="description" content="Save repair services you love for future reference.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/service-card.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/wishlist.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main>

    <div class="page-head page-head-app wishlist-head">
        <div class="wrap">
            <div>
                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <ol>
                        <li><a href="index.php">Home</a></li>
                        <li><a href="pages/profile.php">My Account</a></li>
                        <li aria-current="page">My Wishlist</li>
                    </ol>
                </nav>

                <h1>My Wishlist</h1>
                <p class="page-lead">Save repair services you love for future reference.</p>
            </div>

            <!-- How many are saved, and which kind to show -->
            <div class="wishlist-controls" id="wishlistControls" <?php echo $savedCount > 0 ? '' : 'hidden'; ?>>
                <p class="wishlist-count" role="status">
                    <strong class="figure" id="savedCount"><?php echo $savedCount; ?></strong>
                    <span id="savedWords"><?php echo $savedCount === 1 ? 'saved service' : 'saved services'; ?></span>
                </p>

                <div class="wishlist-filter">
                    <label class="field-label" for="categoryFilter">Filter by category</label>
                    <span class="select-wrap">
                        <select class="field" id="categoryFilter">
                            <option value="all">All Categories</option>

                            <?php while ($category = mysqli_fetch_assoc($categoryResult)): ?>
                                <option value="<?php echo $category['category_id']; ?>">
                                    <?php echo htmlspecialchars($category['category_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="wrap wishlist">

        <div class="service-grid" id="serviceGrid">

            <?php while ($row = mysqli_fetch_assoc($result)): ?>

                <article
                    class="service-card"
                    data-card
                    data-category="<?php echo $row['category_id']; ?>"
                    data-service-id="<?php echo $row['service_id']; ?>"
                >
                    <div class="card-image">
                        <img
                            src="<?php echo htmlspecialchars($row['thumbnail'] ?: 'assets/images/logo.png'); ?>"
                            alt=""
                            width="640"
                            height="480"
                        >

                        <button
                            type="button"
                            class="wishlist-heart active"
                            aria-label="Remove from wishlist: <?php echo htmlspecialchars($row['title']); ?>"
                            data-service-id="<?php echo $row['service_id']; ?>"
                        ><?php echo icon('heart'); ?></button>
                    </div>

                    <div class="card-label sewn">
                        <div>
                            <h2 class="service-name"><?php echo htmlspecialchars($row['title']); ?></h2>
                            <p class="service-tag"><?php echo htmlspecialchars($row['category_name']); ?></p>
                        </div>

                        <!-- Rating, duration, expert and place -->
                        <div class="card-facts">
                            <?php if ($row['average_rating'] === null): ?>
                                <p class="with-icon"><?php echo icon('star'); ?> New</p>
                            <?php else: ?>
                                <p class="with-icon"><?php echo icon('star', 'icon-fill'); ?> <?php echo number_format($row['average_rating'], 1) . ' (' . $row['total_reviews'] . ')'; ?></p>
                            <?php endif; ?>
                            <p class="with-icon"><?php echo icon('clock'); ?> <?php echo htmlspecialchars($row['estimated_duration']); ?></p>
                            <p class="with-icon"><?php echo icon('user'); ?> <?php echo htmlspecialchars($row['expert_name']); ?></p>
                            <p class="with-icon"><?php echo icon('map-pin'); ?> <?php echo htmlspecialchars(placeName($row)); ?></p>
                        </div>

                        <div class="card-price">
                            <span class="service-price">from <strong class="figure">RM<?php echo number_format($row['starting_price'], 0); ?>+</strong></span>
                            <a href="pages/service-details.php?id=<?php echo $row['service_id']; ?>" class="text-link">View details<span class="visually-hidden"> of <?php echo htmlspecialchars($row['title']); ?></span></a>
                        </div>
                    </div>
                </article>

            <?php endwhile; ?>

        </div>

        <!-- Nothing saved at all, or nothing in the chosen category -->
        <div class="empty-note" id="wishlistEmpty" <?php echo $savedCount > 0 ? 'hidden' : ''; ?>>
            <h2>No saved services yet.</h2>
            <p><a class="text-link" href="pages/browse-services.php">Browse Mendly</a> to start saving repair services.</p>
        </div>

        <div class="empty-note" id="wishlistNoMatch" hidden>
            <h2>No saved services in this category.</h2>
        </div>

    </div>

</main>

<div class="wishlist-toast" role="status">
    <p id="wishlistToast">Removed from wishlist</p>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="<?php echo asset('assets/js/wishlist.js'); ?>"></script>

</body>
</html>
