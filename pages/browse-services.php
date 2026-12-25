<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

    // Initialize session, page title, and database connection
    $pageTitle   = 'Browse Services';
    $currentPage = 'services';
    require_once __DIR__ . '/../includes/db.php';

    // Get and process pagination, search, filter, and sorting parameters
    $perPage     = 12;
    $page        = max(1, (int) ($_GET['page'] ?? 1));
    $search      = trim($_GET['search'] ?? '');
    $categoryIds = [];
    if (isset($_GET['category'])) {
    $categoryIds = array_map('intval', (array) $_GET['category']);
    $categoryIds = array_values(array_filter($categoryIds, function ($id) {
        return $id > 0;
    }));
    }
    $location  = trim($_GET['location'] ?? '');
    $expertId  = max(0, (int) ($_GET['expert'] ?? 0));
    $minPrice  = max(0, (float) ($_GET['min_price'] ?? 0));
    $maxPrice  = max(0, (float) ($_GET['max_price'] ?? 0));
    $minRating = max(0, min(5, (float) ($_GET['rating'] ?? 0)));
    $sort      = $_GET['sort'] ?? 'newest';
    // Define sorting options for the service list
    $sortSql = [
    'rating'     => 'average_rating DESC, s.created_at DESC',
    'price_low'  => 's.starting_price ASC, s.created_at DESC',
    'price_high' => 's.starting_price DESC, s.created_at DESC',
    'newest'     => 's.created_at DESC',
    ];
    // Prevent invalid sorting parameters
    if (! isset($sortSql[$sort])) {
    $sort = 'newest';
    }

    // Build dynamic SQL conditions and parameters
    // Only active services from experts an admin has approved
    $where  = ["s.status = 'active'", "u.approval_status = 'approved'"];
    $types  = '';
    $params = [];

    if ($search !== '') {
    $where[]   = '(s.title LIKE ? OR s.description LIKE ?)';
    $types    .= 'ss';
    $params[]  = "%$search%";
    $params[]  = "%$search%";
    }
    if (! empty($categoryIds)) {
    $placeholders  = implode(',', array_fill(0, count($categoryIds), '?'));
    $where[]       = "s.category_id IN ($placeholders)";
    $types        .= str_repeat('i', count($categoryIds));
    foreach ($categoryIds as $categoryId) {
        $params[] = $categoryId;
    }
    }
    if ($expertId > 0) {
    $where[]   = 's.expert_id = ?';
    $types    .= 'i';
    $params[]  = $expertId;
    }
    if ($location !== '') {
    $where[]   = 'u.location = ?';
    $types    .= 's';
    $params[]  = $location;
    }
    if ($minPrice > 0) {
    $where[]   = 's.starting_price >= ?';
    $types    .= 'd';
    $params[]  = $minPrice;
    }
    if ($maxPrice > 0) {
    $where[]   = 's.starting_price <= ?';
    $types    .= 'd';
    $params[]  = $maxPrice;
    }
    if ($minRating > 0) {
    $where[]   = 'COALESCE(review_summary.average_rating, 0) >= ?';
    $types    .= 'd';
    $params[]  = $minRating;
    }
    $whereSql = implode(' AND ', $where);

    // Calculate average rating and total reviews for each service
    $reviewJoin = "LEFT JOIN (
    SELECT rq.service_id, ROUND(AVG(r.rating), 1) AS average_rating, COUNT(r.review_id) AS total_reviews
    FROM repair_requests rq INNER JOIN reviews r ON r.request_id = rq.request_id GROUP BY rq.service_id
) review_summary ON review_summary.service_id = s.service_id";

    // Count filtered services to calculate pagination
    $countSql   = "SELECT COUNT(*) AS total FROM services s INNER JOIN experts u ON s.expert_id = u.expert_id $reviewJoin WHERE $whereSql";
    $countStmt  = mysqli_prepare($conn, $countSql);
    if ($types !== '') {
    mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }

    mysqli_stmt_execute($countStmt);
    // Calculate total pages, current page, and SQL offset
    $totalServices = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['total'];
    $totalPages    = max(1, (int) ceil($totalServices / $perPage));
    $page          = min($page, $totalPages);
    $offset        = ($page - 1) * $perPage;

    // Only customers have favorites — an expert browsing services shouldn't
    // have their expert_id accidentally matched against favorites.customer_id
    $currentUserId  = (($_SESSION['role'] ?? '') === 'customer') ? (int) ($_SESSION['user_id'] ?? 0) : 0;
    $favoriteJoin   = $currentUserId > 0 ? 'LEFT JOIN favorites f ON f.service_id = s.service_id AND f.customer_id = ?' : '';
    $favoriteColumn = $currentUserId > 0 ? ', f.favorite_id IS NOT NULL AS is_favorite' : ', 0 AS is_favorite';
    $sql            = "SELECT s.service_id, s.title, s.starting_price, s.estimated_duration, u.full_name, u.location,
    c.category_name,
    COALESCE((SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order LIMIT 1), c.image_path) AS thumbnail,
    review_summary.average_rating, COALESCE(review_summary.total_reviews, 0) AS total_reviews $favoriteColumn
    FROM services s INNER JOIN experts u ON s.expert_id = u.expert_id
    INNER JOIN categories c ON s.category_id = c.category_id $reviewJoin $favoriteJoin
    WHERE $whereSql ORDER BY {$sortSql[$sort]} LIMIT ? OFFSET ?";
    $stmt          = mysqli_prepare($conn, $sql);
    $serviceTypes  = ($currentUserId > 0 ? 'i' : '') . $types . 'ii';
    $serviceParams = $currentUserId > 0 ? array_merge([$currentUserId], $params, [$perPage, $offset]) : array_merge($params, [$perPage, $offset]);
    mysqli_stmt_bind_param($stmt, $serviceTypes, ...$serviceParams);
    mysqli_stmt_execute($stmt);
    $result         = mysqli_stmt_get_result($stmt);
    $categoryResult = mysqli_query($conn, 'SELECT category_id, category_name FROM categories ORDER BY category_id');
    // There is no separate locations table — offer every location an
    // expert has registered with.
    $locationResult = mysqli_query($conn, "SELECT DISTINCT location AS location_name FROM experts WHERE approval_status = 'approved' ORDER BY location");

    // When arriving from the Experts page (?expert=ID), show whose services these are
    $expertName = null;
    if ($expertId > 0) {
    $expertStmt = mysqli_prepare($conn, 'SELECT COALESCE(NULLIF(business_name, \'\'), full_name) AS name FROM experts WHERE expert_id = ? AND approval_status = \'approved\'');
    mysqli_stmt_bind_param($expertStmt, 'i', $expertId);
    mysqli_stmt_execute($expertStmt);
    $expertName = mysqli_fetch_assoc(mysqli_stmt_get_result($expertStmt))['name'] ?? null;
    }

    function browseUrl($overrides = [])
    {
    return htmlspecialchars('pages/browse-services.php?' . http_build_query(array_merge($_GET, $overrides)));
    }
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

    <title>Browse Services | Mendly</title>
    <meta name="description" content="Find a skilled local expert for the repair your item needs.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/service-card.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/browse-services.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main>

    <!-- Page title on rose cloth, with the search sewn over its lower edge -->
    <div class="page-head page-head-rose browse-head">
        <div class="wrap">

            <div class="browse-title">
                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <ol>
                        <li><a href="index.php">Home</a></li>
                        <li aria-current="page">Browse Services</li>
                    </ol>
                </nav>

                <h1>Browse Repair Services</h1>
                <p class="page-lead">Find a skilled local expert for the repair your item needs.</p>
            </div>

            <!-- Search -->
            <form method="get" class="search-form sewn" role="search">
                <label class="field-label" for="searchInput">Search services</label>
                <div class="search-row">
                    <input id="searchInput" class="field" type="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="e.g. bag, shoes, doll">
                    <button class="btn btn-main" type="submit">Search</button>
                </div>

                <!-- Keep current filters when searching -->
                <?php foreach ($categoryIds as $selectedCategoryId) {?>
                    <input type="hidden" name="category[]" value="<?php echo $selectedCategoryId; ?>">
                <?php }?>
                <input type="hidden" name="location" value="<?php echo htmlspecialchars($location); ?>">
                <input type="hidden" name="min_price" value="<?php echo $minPrice ?: ''; ?>">
                <input type="hidden" name="max_price" value="<?php echo $maxPrice ?: ''; ?>">
                <input type="hidden" name="rating" value="<?php echo $minRating ?: ''; ?>">
                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
                <?php if ($expertId > 0) {?>
                    <input type="hidden" name="expert" value="<?php echo $expertId; ?>">
                <?php }?>

                <?php if ($search !== '') {?>
                    <a class="text-link clear-search" href="<?php echo browseUrl(['search' => '', 'page' => 1]); ?>">Clear search</a>
                <?php }?>
            </form>

        </div>
    </div>

    <div class="wrap browse-layout">

        <!-- Filters: a column on wide screens, behind a button on small ones -->
        <aside class="filter-panel">

            <div class="filter-heading">
                <h2>Filter</h2>
                <button class="filter-toggle" type="button" aria-expanded="false" aria-controls="filterForm" aria-label="Show filters">
                    <?php echo icon('chevron-down'); ?>
                </button>
            </div>

            <!-- Service filter form -->
            <form method="get" class="filters" id="filterForm">

                <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                <?php if ($expertId > 0) {?>
                    <input type="hidden" name="expert" value="<?php echo $expertId; ?>">
                <?php }?>

                <!-- Category filter -->
                <fieldset class="filter-category">
                    <legend class="form-legend">Category</legend>

                    <?php while ($category = mysqli_fetch_assoc($categoryResult)) {?>
                        <label class="check">
                            <input
                                type="checkbox"
                                name="category[]"
                                value="<?php echo $category['category_id']; ?>"
                                <?php echo in_array((int) $category['category_id'], $categoryIds, true) ? 'checked' : ''; ?>
                            >
                            <span><?php echo htmlspecialchars($category['category_name']); ?></span>
                        </label>
                    <?php }?>

                    <label class="check">
                        <input
                            type="checkbox"
                            name="category_all"
                            value="1"
                            <?php echo empty($categoryIds) ? 'checked' : ''; ?>
                        >
                        <span>All categories</span>
                    </label>
                </fieldset>

                <!-- Location filter -->
                <div class="form-field">
                    <label class="field-label" for="location">Location</label>
                    <span class="select-wrap">
                        <select id="location" class="field" name="location">
                            <option value="">All locations</option>
                            <?php while ($place = mysqli_fetch_assoc($locationResult)) {?>
                                <option
                                    value="<?php echo htmlspecialchars($place['location_name']); ?>"
                                    <?php echo $location === $place['location_name'] ? 'selected' : ''; ?>
                                >
                                    <?php echo htmlspecialchars($place['location_name']); ?>
                                </option>
                            <?php }?>
                        </select>
                    </span>
                </div>

                <!-- Price filter -->
                <fieldset class="form-field">
                    <legend class="form-legend">Price range (RM)</legend>
                    <div class="price-inputs">
                        <input type="number" class="field" min="0" name="min_price" value="<?php echo $minPrice ?: ''; ?>" placeholder="Min" aria-label="Lowest price in RM">
                        <span aria-hidden="true">to</span>
                        <input type="number" class="field" min="0" name="max_price" value="<?php echo $maxPrice ?: ''; ?>" placeholder="Max" aria-label="Highest price in RM">
                    </div>
                </fieldset>

                <!-- Minimum rating filter -->
                <fieldset>
                    <legend class="form-legend">Minimum rating</legend>

                    <?php for ($rating = 5; $rating >= 1; $rating--) {?>
                        <label class="check">
                            <input
                                type="radio"
                                name="rating"
                                value="<?php echo $rating; ?>"
                                <?php echo $minRating == $rating ? 'checked' : ''; ?>
                            >
                            <?php echo starRating($rating); ?>
                        </label>
                    <?php }?>

                    <label class="check">
                        <input
                            type="radio"
                            name="rating"
                            value=""
                            <?php echo $minRating == 0 ? 'checked' : ''; ?>
                        >
                        <span>Any rating</span>
                    </label>
                </fieldset>

                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">

                <div class="filter-actions">
                    <button class="btn btn-quiet" type="submit">Apply filters</button>
                    <a class="text-link" href="pages/browse-services.php">Reset filters</a>
                </div>

            </form>
        </aside>

        <!-- Service Card area -->
        <div class="services-area">

            <!-- Service count and sorting toolbar -->
            <div class="toolbar">
                <p>
                    Showing <strong><?php echo $totalServices; ?></strong> <?php echo $totalServices === 1 ? 'service' : 'services'; ?>
                    <?php if ($expertName !== null) {?>
                        by <strong><?php echo htmlspecialchars($expertName); ?></strong>
                        (<a class="text-link" href="<?php echo browseUrl(['expert' => null, 'page' => 1]); ?>">show all</a>)
                    <?php }?>
                </p>

                <form method="get" class="sort-form">
                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                    <?php foreach ($categoryIds as $selectedCategoryId) {?>
                        <input type="hidden" name="category[]" value="<?php echo $selectedCategoryId; ?>">
                    <?php }?>
                    <input type="hidden" name="location" value="<?php echo htmlspecialchars($location); ?>">
                    <input type="hidden" name="min_price" value="<?php echo $minPrice ?: ''; ?>">
                    <input type="hidden" name="max_price" value="<?php echo $maxPrice ?: ''; ?>">
                    <input type="hidden" name="rating" value="<?php echo $minRating ?: ''; ?>">
                    <?php if ($expertId > 0) {?>
                        <input type="hidden" name="expert" value="<?php echo $expertId; ?>">
                    <?php }?>

                    <label for="sort">Sort by</label>
                    <span class="select-wrap">
                        <select id="sort" class="field" name="sort" onchange="this.form.submit()">
                            <?php foreach (['newest' => 'Newest', 'rating' => 'Highest rated', 'price_low' => 'Price: low to high', 'price_high' => 'Price: high to low'] as $value => $label) {?>
                                <option value="<?php echo $value; ?>" <?php echo $sort === $value ? 'selected' : ''; ?>>
                                    <?php echo $label; ?>
                                </option>
                            <?php }?>
                        </select>
                    </span>
                </form>
            </div>

            <!-- Display an empty-state message when no services match the filters -->
            <?php if ($totalServices === 0) {?>

                <div class="empty-note">
                    <h2>No services found</h2>
                    <p>Try changing or <a class="text-link" href="pages/browse-services.php">clearing your filters</a>.</p>
                </div>

            <?php } else {?>

                <!-- Service card grid -->
                <div class="service-grid">

                    <!-- Display each service as a card -->
                    <?php $cardNumber = 0; ?>
                    <?php while ($row = mysqli_fetch_assoc($result)) {?>

                        <!-- Individual service card -->
                        <article class="service-card">

                            <!-- Service image and favorite button -->
                            <div class="card-image">
                                <img
                                    src="<?php echo htmlspecialchars($row['thumbnail'] ?: 'assets/images/logo.png'); ?>"
                                    alt=""
                                    width="640"
                                    height="480"
                                    <?php echo ++$cardNumber > 3 ? 'loading="lazy"' : ''; ?>
                                >

                                <button
                                    class="wishlist-heart <?php echo $row['is_favorite'] ? 'active' : ''; ?>"
                                    type="button"
                                    aria-label="<?php echo $row['is_favorite'] ? 'Remove from favorites' : 'Save to favorites'; ?>"
                                    aria-pressed="<?php echo $row['is_favorite'] ? 'true' : 'false'; ?>"
                                    data-service-id="<?php echo $row['service_id']; ?>"
                                ><?php echo icon('heart'); ?></button>
                            </div>

                            <div class="card-label sewn">
                                <div>
                                    <h2 class="service-name"><?php echo htmlspecialchars($row['title']); ?></h2>
                                    <p class="service-tag"><?php echo htmlspecialchars($row['category_name']); ?></p>
                                </div>

                                <!-- Rating, expert, duration and place -->
                                <div class="card-facts">
                                    <?php if ($row['average_rating'] === null) {?>
                                        <p class="with-icon"><?php echo icon('star'); ?> New</p>
                                    <?php } else {?>
                                        <p class="with-icon"><?php echo icon('star', 'icon-fill'); ?> <?php echo number_format($row['average_rating'], 1) . ' (' . $row['total_reviews'] . ')'; ?></p>
                                    <?php }?>
                                    <p class="with-icon"><?php echo icon('clock'); ?> <?php echo htmlspecialchars($row['estimated_duration']); ?></p>
                                    <p class="with-icon"><?php echo icon('user'); ?> <?php echo htmlspecialchars($row['full_name']); ?></p>
                                    <p class="with-icon"><?php echo icon('map-pin'); ?> <?php echo htmlspecialchars($row['location']); ?></p>
                                </div>

                                <!-- Starting service price -->
                                <div class="card-price">
                                    <span class="service-price">from <strong class="figure">RM<?php echo number_format($row['starting_price'], 0); ?>+</strong></span>
                                    <a href="pages/service-details.php?id=<?php echo $row['service_id']; ?>" class="text-link">View details<span class="visually-hidden"> of <?php echo htmlspecialchars($row['title']); ?></span></a>
                                </div>
                            </div>
                        </article>

                    <?php }?>
                </div>

                <!-- Service pagination navigation -->
                <?php if ($totalPages > 1) {?>
                <nav class="pagination" aria-label="Services pages">

                    <!-- Previous page -->
                    <?php if ($page > 1) {?>
                        <a href="<?php echo browseUrl(['page' => $page - 1]); ?>" aria-label="Previous page"><?php echo icon('chevron-left'); ?></a>
                    <?php }?>

                    <!-- Page number list -->
                    <?php for ($number = 1; $number <= $totalPages; $number++) {?>
                        <a
                            class="<?php echo $number === $page ? 'current' : ''; ?>"
                            href="<?php echo browseUrl(['page' => $number]); ?>"
                            aria-current="<?php echo $number === $page ? 'page' : 'false'; ?>"
                        >
                            <?php echo $number; ?>
                        </a>
                    <?php }?>

                    <!-- Next page -->
                    <?php if ($page < $totalPages) {?>
                        <a href="<?php echo browseUrl(['page' => $page + 1]); ?>" aria-label="Next page"><?php echo icon('chevron-right'); ?></a>
                    <?php }?>

                </nav>
                <?php }?>

            <?php }?>

        </div>
    </div>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="<?php echo asset('assets/js/browse-services.js'); ?>"></script>
<script src="<?php echo asset('assets/js/favorites.js'); ?>"></script>

</body>
</html>
