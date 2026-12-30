<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), currentRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/browse.php';    // the services, their photos, and the way back to the results
$currentPage = 'services';

$serviceId   = is_numeric($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
$role = currentRole();

// Customers only see approved experts; an expert still waiting for approval can preview
// their own listing. Only customers have favorites.
$customerId = $role === 'customer' ? (int) $_SESSION['user_id'] : 0;
$expertId   = $role === 'expert' ? (int) $_SESSION['user_id'] : 0;

$service = searchRows($conn, "SELECT s.expert_id, s.category_id, s.title, s.description, s.starting_price, s.estimated_duration,
        u.full_name, u.avatar, u.avatar_mime, u.city, u.state, u.verified,
        u.experience, u.years_experience, u.completed_repairs, u.response_rate,
        c.category_name, c.image_path AS category_photo, rated.average_rating, rated.total_reviews,
        EXISTS (SELECT 1 FROM favorites WHERE service_id = s.service_id AND customer_id = ?) AS is_favorite,
        EXISTS (SELECT 1 FROM reviews r
            INNER JOIN repair_requests rq ON rq.request_id = r.request_id
            INNER JOIN services theirs ON theirs.service_id = rq.service_id
            WHERE theirs.expert_id = s.expert_id) AS expert_has_reviews "
    . BROWSE_FROM . "
    WHERE s.service_id = ? AND s.status = 'active' AND (u.approval_status = 'approved' OR u.expert_id = ?)",
    [$customerId, $serviceId, $expertId])[0] ?? null;

if (!$service) {
    redirect('pages/browse-services.php');
}

// Its photos in the expert's order, each one once: file => caption. One whose file is gone
// is left out. Without any, the picture of the category stands in. That isn't this expert's
// work, so there is nothing to enlarge.
$isThere = fn(?string $file): bool => $file !== null && $file !== '' && is_file(__DIR__ . '/../' . $file);
$photos  = [];
foreach (searchRows($conn, 'SELECT image_path, caption FROM service_images WHERE service_id = ? ORDER BY display_order, image_id', [$serviceId]) as $photo) {
    $file = fittingPhoto($photo['image_path'], $service['title']);
    if ($isThere($file)) {
        $photos[$file] ??= trim((string) $photo['caption']);
    }
}
$photoCount = count($photos);
if (!$photos && $isThere($service['category_photo'])) {
    $photos[fittingPhoto($service['category_photo'], $service['title'])] = '';
}

// What customers say about this service. All reviews of the expert have their own page.
$reviews = searchRows($conn, 'SELECT r.rating, r.comment, r.review_date, u.full_name
    FROM reviews r
    INNER JOIN repair_requests rq ON rq.request_id = r.request_id
    INNER JOIN customers u ON u.customer_id = rq.customer_id
    WHERE rq.service_id = ?
    ORDER BY r.review_date DESC, r.review_id DESC', [$serviceId]);

// Up to two more services of this expert, the same craft first. Pictures that are already
// on the page come last, so the cards look different if they can.
$others   = $alike = [];
$titles   = [mb_strtolower($service['title'])];
$pictures = $photos ? [featuredPhoto(array_key_first($photos))] : [];
foreach (searchRows($conn, "SELECT s.service_id, s.title, s.starting_price, c.image_path AS category_photo,
            (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS photo
        FROM services s INNER JOIN categories c ON c.category_id = s.category_id
        WHERE s.expert_id = ? AND s.service_id <> ? AND s.status = 'active'
        ORDER BY s.category_id = ? DESC, s.service_id", [$service['expert_id'], $serviceId, $service['category_id']]) as $other) {
    if (in_array(mb_strtolower($other['title']), $titles, true)) {
        continue;
    }
    $titles[] = mb_strtolower($other['title']);
    $other['photo'] = featuredPhoto(fittingPhoto($isThere($other['photo']) ? $other['photo'] : $other['category_photo'], $other['title']));
    if (in_array($other['photo'], $pictures, true)) {
        $alike[] = $other;
    } else {
        $others[]   = $other;
        $pictures[] = $other['photo'];
    }
}
$others = array_slice([...$others, ...$alike], 0, 2);

// The expert. A figure that isn't known is left out.
$name       = $service['full_name'];
$firstName  = strtok($name, ' ') ?: $name;
$expertPage = 'pages/expert-review.php?expert_id=' . (int) $service['expert_id'];
$years      = (int) $service['years_experience'];
$figures    = array_filter([
    'Experience'        => $years > 0
        ? $years . ($years === 1 ? ' year' : ' years')
        : str_replace(' – ', '–', EXPERIENCE_LABELS[$service['experience'] ?? ''] ?? ''),
    'Repairs completed' => $service['completed_repairs'] > 0 ? number_format($service['completed_repairs']) : '',
    'Response rate'     => $service['response_rate'] > 0 ? (float) $service['response_rate'] . '%' : '',
]);
$verified = $service['verified'] ? '<span class="verified">' . icon('verified') . ' Verified expert</span>' : '';

// Their photo comes with the page and can be 5 MB. Two places show it, so it is written
// once, as a background in the <head>.
$photoOfExpert = imageDataUri($service['avatar'], $service['avatar_mime']);
$avatar        = '<span class="avatar ' . ($photoOfExpert ? 'expert-photo' : 'initials-avatar') . '" aria-hidden="true">'
    . ($photoOfExpert ? '' : e(nameInitials($name))) . '</span>';

$category    = ucfirst(mb_strtolower($service['category_name']));
$description = trim((string) $service['description']);
$place       = placeName($service);
$duration    = durationText($service['estimated_duration']);
$price       = $service['starting_price'] > 0 ? ringgit((float) $service['starting_price']) : null;
$reviewLink  = "pages/service-details.php?id=$serviceId#reviews";

// Visitors log in first, and then get what they wanted (includes/auth.php)
$loginThen = fn(string $then): string => "pages/login.php?service=$serviceId&amp;then=$then";

// The heart: beside the way back or the category, and again above the enlarged photos
$heart = fn(string $words, string $class): string => '<button type="button" class="favorite-btn ' . $class . ($service['is_favorite'] ? ' active' : '')
    . '" data-service-id="' . $serviceId . '" data-login="' . $loginThen('save') . '" aria-pressed="' . ($service['is_favorite'] ? 'true' : 'false') . '"'
    . ($words === '' ? ' aria-label="' . ($service['is_favorite'] ? 'Remove from' : 'Save to') . ' favorites"' : '') . '>' . icon('heart') . $words . '</button>';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: the bar at the bottom of a phone reaches around its home line -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo e($service['title']); ?> | Mendly</title>
    <meta name="description" content="<?php echo e(mb_strimwidth($description !== '' ? $description : $service['title'] . ' by ' . $name . ' on Mendly.', 0, 160, '…')); ?>">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/home-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/service-details.css'); ?>">
    <?php if ($photoOfExpert): ?>
        <style>.expert-photo { background: url("<?php echo e($photoOfExpert); ?>") center / cover; }</style>
    <?php endif; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details">

    <!-- The photos on the left; name, expert and price on the right. On a small screen one
         is below the other, and the price and the buttons are a bar at the bottom of the
         window (.details-buy). -->
    <div class="details-top">

        <a href="<?php echo e(browseReturnUrl($conn)); ?>" class="details-link details-back" id="backToResults"><?php echo icon('arrow-left'); ?> <span>Back to results</span></a>

        <?php if ($role !== 'expert'): // only customers have favorites, and a visitor can log in ?>
            <?php echo $heart(' <span class="favorite-text">' . ($service['is_favorite'] ? 'Saved' : 'Save') . '</span>', 'details-save'); ?>
        <?php endif; ?>

        <!-- A row of photos to swipe (assets/js/gallery.js) -->
        <section class="gallery" id="gallery" aria-label="Photos">
            <div class="gallery-stage">
                <div class="gallery-track" data-track<?php echo $photoCount > 1 ? ' tabindex="0" role="group" aria-label="' . $photoCount . ' photos. The left and right arrow keys go through them."' : ''; ?>>
                    <?php foreach (array_keys($photos) as $number => $file): ?>
                        <div><img src="<?php echo e($file); ?>" alt="<?php echo e(($photos[$file] ?: ($photoCount ? $service['title'] : $category)) . ($photoCount > 1 ? ', photo ' . ($number + 1) . " of $photoCount" : '')); ?>" width="1600" height="1000" <?php echo $number ? 'loading="lazy"' : 'fetchpriority="high"'; ?>></div>
                    <?php endforeach; ?>
                    <?php if (!$photos): ?>
                        <span class="gallery-none"><?php echo icon('image'); ?></span>
                    <?php endif; ?>
                </div>

                <?php if ($photoCount > 1): ?>
                    <p class="gallery-count" role="status"><span class="visually-hidden">Photo </span><span data-number>1</span> <span aria-hidden="true">/</span><span class="visually-hidden">of</span> <?php echo $photoCount; ?></p>
                <?php endif; ?>
                <?php if ($photoCount): ?>
                    <button type="button" class="gallery-expand" id="openLightbox" aria-label="View full screen" aria-haspopup="dialog"><?php echo icon('expand'); ?></button>
                <?php endif; ?>
            </div>

            <?php if ($photoCount > 1): ?>
                <ul class="photo-strip" role="list">
                    <?php foreach (array_keys($photos) as $number => $file): ?>
                        <li><button type="button" data-photo aria-label="Photo <?php echo $number + 1; ?><?php echo $photos[$file] !== '' ? ': ' . e($photos[$file]) : ''; ?>" aria-current="<?php echo $number ? 'false' : 'true'; ?>"><img src="<?php echo e($file); ?>" alt="" width="294" height="214"></button></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <div class="details-info">
            <p class="details-category"><?php echo e($category); ?></p>
            <h1<?php echo mb_strlen($service['title']) > 45 ? ' class="long-name"' : ''; ?>><?php echo e($service['title']); ?></h1>

            <a href="<?php echo $reviewLink; ?>" class="details-link details-rating">
                <?php if (!$reviews): ?>
                    <?php echo icon('star'); ?> <span>No reviews yet</span>
                <?php else: ?>
                    <?php echo icon('star', 'icon-fill'); ?> <span><span class="visually-hidden">Rated </span><?php echo number_format($service['average_rating'], 1); ?><span class="visually-hidden"> out of 5</span> (<?php echo reviewCount(count($reviews)); ?>)</span>
                <?php endif; ?>
            </a>

            <?php if ($place !== '' || $duration !== ''): ?>
                <ul class="details-facts" role="list">
                    <?php if ($place !== ''): ?>
                        <li><?php echo icon('map-pin'); ?> <span><?php echo e($place); ?></span></li>
                    <?php endif; ?>
                    <?php if ($duration !== ''): ?>
                        <li><?php echo icon('clock'); ?> <span><span class="visually-hidden">Takes about </span><?php echo e($duration); ?></span></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

            <a href="<?php echo $expertPage; ?>" class="details-expert">
                <?php echo $avatar; ?>
                <span class="details-who"><b><?php echo e($name); ?></b> <?php echo $verified; ?></span>
                <?php echo icon('chevron-right'); ?>
            </a>

            <div class="details-buy">
                <p class="details-price">
                    <?php if ($price !== null): ?>
                        <span>From</span> <strong<?php echo mb_strlen($price) > 8 ? ' class="long-price"' : ''; ?>><?php echo $price; ?></strong>
                    <?php else: ?>
                        <strong class="no-price">Price on request</strong>
                    <?php endif; ?>
                </p>
                <?php if ($role !== 'expert'): ?>
                    <div class="details-actions">
                        <a href="pages/submit-request.php?service=<?php echo $serviceId; ?>" class="btn btn-main">Request a repair <?php echo icon('arrow-right'); ?></a>
                        <?php if ($role === 'customer'): // opens the chat window (assets/js/chat.js) ?>
                            <button type="button" class="btn btn-quiet" id="chatWithExpert" data-expert-id="<?php echo (int) $service['expert_id']; ?>" data-expert-name="<?php echo e($name); ?>"><?php echo icon('message'); ?> <span>Chat with <?php echo e($firstName); ?></span></button>
                        <?php else: ?>
                            <a href="<?php echo $loginThen('chat'); ?>" class="btn btn-quiet"><?php echo icon('message'); ?> <span>Chat with <?php echo e($firstName); ?></span></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <p class="details-note">Final price may vary after inspection.</p>
            <?php if ($role === 'expert'): ?>
                <p class="details-signed-in">You’re signed in as an expert. Log in with a customer account to request this repair.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="details-more">
        <!-- A thread, tied into a heart. On a phone it lies between the service and the expert. -->
        <svg class="details-thread" viewBox="0 0 1280 44" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false"><path d="M0 32H466C500 32 506 38 540 38C582 38 616 38 640 31C649 26 655 19 655 13C655 9 652 6 648 6C644 6 641 8 640 12C639 8 636 6 632 6C628 6 625 9 625 13C625 19 631 26 640 31C660 41 672 27 702 27C730 27 742 32 776 32H1280"/></svg>

        <section class="about-service">
            <h2>About this service</h2>
            <?php if ($description !== ''): ?>
                <p class="about-text"><?php echo nl2br(e($description)); ?></p>
            <?php endif; ?>

            <h3>What’s included</h3>
            <ul role="list">
                <?php foreach (['Initial assessment of your item', $service['title'], 'Care advice after collection'] as $included): ?>
                    <li><?php echo icon('check-circle'); ?> <span><?php echo e($included); ?></span></li>
                <?php endforeach; ?>
            </ul>
            <p class="about-note">Arrange collection or shipping directly with <?php echo e($firstName); ?>.</p>
        </section>

        <section class="meet-expert">
            <h2>Meet your expert</h2>
            <div class="meet-who">
                <?php echo $avatar; ?>
                <div>
                    <h3><?php echo e($name); ?></h3>
                    <?php echo $verified; ?>
                    <p><?php echo e($category); ?> specialist</p>
                </div>
            </div>
            <?php if ($figures): ?>
                <dl>
                    <?php foreach ($figures as $label => $figure): ?>
                        <div><dt><?php echo $label; ?></dt><dd><?php echo e($figure); ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            <?php endif; ?>
            <a href="<?php echo $expertPage; ?>" class="details-link"><span>View profile<span class="visually-hidden"> of <?php echo e($name); ?></span> <?php echo icon('arrow-right'); ?></span></a>
        </section>
    </div>

    <section class="details-reviews<?php echo $reviews ? ' rated' : ''; ?>" id="reviews">
        <h2>Customer reviews</h2>
        <?php if ($reviews): ?>
            <p class="reviews-average"><?php echo icon('star', 'icon-fill'); ?> <b><?php echo number_format($service['average_rating'], 1); ?></b><span class="visually-hidden"> out of 5</span> (<?php echo reviewCount(count($reviews)); ?>)</p>

            <!-- The first four; a button shows the others (assets/js/gallery.js) -->
            <ul class="review-list" role="list">
                <?php foreach ($reviews as $number => $review): ?>
                    <li<?php echo $number > 3 ? ' data-later' : ''; ?>>
                        <span class="avatar initials-avatar" aria-hidden="true"><?php echo e(nameInitials($review['full_name'])); ?></span>
                        <h3><?php echo e($review['full_name']); ?></h3>
                        <p class="review-score"><?php echo starRating((float) $review['rating']); ?> <time datetime="<?php echo date('Y-m-d', strtotime($review['review_date'])); ?>"><?php echo date('j M Y', strtotime($review['review_date'])); ?></time></p>
                        <?php if (trim((string) $review['comment']) !== ''): ?>
                            <p class="review-text"><?php echo nl2br(e(trim($review['comment']))); ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($reviews) > 4): ?>
                <button type="button" class="btn btn-quiet" id="moreReviews" hidden>Show all <?php echo reviewCount(count($reviews)); ?></button>
            <?php endif; ?>
        <?php else: ?>
            <img src="assets/images/browse/teddy-help.webp" alt="" width="360" height="230" loading="lazy">
            <p>No reviews for this service yet.</p>
        <?php endif; ?>
        <?php if ($service['expert_has_reviews']): ?>
            <a href="<?php echo $expertPage; ?>" class="details-link"><span>See all reviews for <?php echo e($name); ?> <?php echo icon('arrow-right'); ?></span></a>
        <?php endif; ?>
    </section>

    <?php if ($others): ?>
        <section class="details-others">
            <h2>More from <?php echo e($firstName); ?></h2>
            <ul role="list">
                <?php foreach ($others as $other): ?>
                    <li><a href="pages/service-details.php?id=<?php echo (int) $other['service_id']; ?>">
                        <img src="<?php echo e($other['photo']); ?>" alt="" width="720" height="480" loading="lazy">
                        <h3><?php echo e($other['title']); ?></h3>
                        <p><?php echo $other['starting_price'] > 0 ? 'From <strong>' . ringgit((float) $other['starting_price']) . '</strong>' : 'Price on request'; ?></p>
                        <?php echo icon('arrow-right'); ?>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</main>

<?php if ($photoCount): ?>
    <!-- The photos full screen (assets/js/gallery.js) -->
    <dialog class="lightbox" id="lightbox" aria-label="Photos of <?php echo e($service['title']); ?>">
        <div class="lightbox-top">
            <button type="button" id="closeLightbox" aria-label="Close" autofocus><?php echo icon('close'); ?></button>
            <?php if ($photoCount > 1): ?>
                <p role="status"><span class="visually-hidden">Photo </span><span data-number>1</span> <span aria-hidden="true">/</span><span class="visually-hidden">of</span> <?php echo $photoCount; ?></p>
            <?php endif; ?>
            <?php echo $role !== 'expert' ? $heart('', '') : ''; ?>
        </div>
        <div class="lightbox-track" data-track<?php echo $photoCount > 1 ? ' tabindex="0" role="group" aria-label="Photos"' : ''; ?>>
            <?php foreach ($photos as $file => $caption): ?>
                <figure>
                    <img src="<?php echo e($file); ?>" alt="<?php echo e($caption === '' ? $service['title'] : ''); ?>" loading="lazy">
                    <?php if ($caption !== ''): ?>
                        <figcaption><?php echo e($caption); ?></figcaption>
                    <?php endif; ?>
                </figure>
            <?php endforeach; ?>
        </div>
        <?php if ($photoCount > 1): ?>
            <button type="button" class="lightbox-step previous" data-step="-1" aria-label="Previous photo"><?php echo icon('chevron-left'); ?></button>
            <button type="button" class="lightbox-step next" data-step="1" aria-label="Next photo"><?php echo icon('chevron-right'); ?></button>
            <ul class="photo-strip" role="list">
                <?php foreach (array_values($photos) as $number => $caption): ?>
                    <li><button type="button" data-photo aria-label="Photo <?php echo $number + 1; ?><?php echo $caption !== '' ? ': ' . e($caption) : ''; ?>" aria-current="<?php echo $number ? 'false' : 'true'; ?>"><img src="<?php echo e(array_keys($photos)[$number]); ?>" alt="" width="294" height="214" loading="lazy"></button></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </dialog>
<?php endif; ?>

<!-- "Saved to favourites" (assets/js/favorites.js) -->
<div class="toasts"><div id="favoriteToast" role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/favorites.js'); ?>"></script>
<script src="<?php echo asset('assets/js/gallery.js'); ?>"></script>

</body>
</html>
