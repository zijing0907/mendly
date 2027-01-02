<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), currentRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/browse.php';    // the services, their photos, and the way back to the results
require_once __DIR__ . '/../includes/messages.php';  // what the chat about a service shows
require_once __DIR__ . '/../includes/public-reviews.php';
require_once __DIR__ . '/../includes/expert-profile.php';   // similarExperts(), when this one takes no requests
$currentPage = 'services';

$serviceId   = is_numeric($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
$role = currentRole();

// Customers only see what is offered right now, by experts who are approved. An expert can
// always look at their own service. Only customers have favorites.
$customerId = $role === 'customer' ? (int) $_SESSION['user_id'] : 0;
$expertId   = $role === 'expert' ? (int) $_SESSION['user_id'] : 0;

$service = searchRows($conn, "SELECT s.expert_id, s.category_id, s.title, s.description, s.starting_price, s.estimated_duration,
        s.status = 'inactive' AS is_hidden, u.approval_status,
        u.full_name, u.city, u.state, u.verified, u.accepting_requests,
        LENGTH(u.avatar) > 0 AND u.avatar_mime IN ('image/jpeg', 'image/png', 'image/webp') AS has_portrait,
        u.repairing_since, u.experience, u.years_experience, u.completed_repairs, u.response_rate,
        c.category_name, c.image_path AS category_photo, rated.average_rating, rated.total_reviews,
        EXISTS (SELECT 1 FROM favorites WHERE service_id = s.service_id AND customer_id = ?) AS is_favorite,
        EXISTS (SELECT 1 FROM reviews r
            INNER JOIN repair_requests rq ON rq.request_id = r.request_id
            INNER JOIN services theirs ON theirs.service_id = rq.service_id
            WHERE theirs.expert_id = s.expert_id AND r.hidden_at IS NULL) AS expert_has_reviews "
    . BROWSE_FROM . "
    WHERE s.service_id = ? AND (s.status = 'active' AND u.approval_status = 'approved' OR u.expert_id = ?)",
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

// What customers say about this service: the rating, and the latest three. All of them have
// their own page, and so have those of the expert.
$ratings = ratingsWith($conn, reviewScope($conn, ['service' => $serviceId]));
$rating  = ratingSummary($ratings);
$reviews = reviewsToShow($conn, array_slice(array_column($ratings, 'review_id'), 0, 3));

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
$expertPage = e(profileUrl((int) $service['expert_id'], $serviceId));
$figures    = array_filter([
    'Experience'        => yearsOfWork($service),
    'Repairs completed' => $service['completed_repairs'] > 0 ? number_format($service['completed_repairs']) : '',
    'Response rate'     => $service['response_rate'] > 0 ? (float) $service['response_rate'] . '%' : '',
]);
$verified = $service['verified'] ? '<span class="verified">' . icon('verified') . ' Verified expert</span>' : '';

// Two places show their photo, so its address is written once, as a background in the <head>.
$photoOfExpert = $service['has_portrait'] ? "api/expert-photo.php?id={$service['expert_id']}&of=portrait" : null;
$avatar        = '<span class="avatar ' . ($photoOfExpert ? 'expert-photo' : 'initials-avatar') . '" aria-hidden="true">'
    . ($photoOfExpert ? '' : e(nameInitials($name))) . '</span>';

$category    = ucfirst(mb_strtolower($service['category_name']));
$description = trim((string) $service['description']);
$place       = placeName($service);
$duration    = durationText($service['estimated_duration']);
$price       = $service['starting_price'] > 0 ? ringgit((float) $service['starting_price']) : null;
$reviewLink  = "pages/service-details.php?id=$serviceId#reviews";

// Customers can write to the expert here. The page knows already who it is and what it is about;
// service-chat.js opens the chat and gets the messages. If this doesn't work, the button leads
// to Messages.
$chat = null;
if ($customerId) {
    try {
        $chat = aboutConversation($conn, 'customer', askedConversation($conn, 'customer', $customerId, ['service' => $serviceId]));
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
    }
}

// Visitors log in first, and then get what they wanted (includes/auth.php)
$loginThen = fn(string $then): string => "pages/login.php?service=$serviceId&amp;then=$then";

// Back to the results, to Saved, or to the profile of the expert for somebody who has chosen the
// service there
[$ofExpert, $cameFrom] = profileAt($_SERVER['HTTP_REFERER'] ?? '');
$isFromExpert          = $ofExpert === (int) $service['expert_id'] && $cameFrom !== $serviceId;
$toSaved               = savedAt($_SERVER['HTTP_REFERER'] ?? '');

// What an expert reads in the place of the buttons, above all about their own service
$isOwn      = $expertId === (int) $service['expert_id'];
$expertNote = match (true) {
    !$isOwn                                    => 'You’re signed in as an expert. Log in with a customer account to request this repair.',
    $service['approval_status'] === 'pending'  => 'Only you can see this. Customers will see it once your profile is approved.',
    $service['approval_status'] !== 'approved' => 'Only you can see this. Your services stay hidden from customers.',
    (bool) $service['is_hidden']               => 'Only you can see this. It’s hidden from customers.',
    !$service['accepting_requests']            => 'This is your service. Customers can see it, but you’re not taking new requests.',
    default                                    => 'This is your service. Customers can request a repair or chat with you here.',
};

// Where to go instead while the expert takes no new requests
$similar = $service['accepting_requests'] || $expertId ? '' : similarExperts($conn, (int) $service['expert_id'], [$service]);

// The heart: beside the way back or the category, and again above the enlarged photos
$heart = fn(string $words, string $class): string => '<button type="button" class="favorite-btn ' . $class . ($service['is_favorite'] ? ' active' : '')
    . '" data-service-id="' . $serviceId . '" data-login="' . $loginThen('save') . '" aria-pressed="' . ($service['is_favorite'] ? 'true' : 'false') . '"'
    . ($words === '' ? ' aria-label="' . ($service['is_favorite'] ? 'Remove from Saved' : 'Save') . '"' : '') . '>' . icon('heart') . $words . '</button>';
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
    <link rel="stylesheet" href="<?php echo asset('assets/css/details-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/lightbox.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/reviews.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/service-details.css'); ?>">
    <?php if ($chat): ?>
        <link rel="stylesheet" href="<?php echo asset('assets/css/conversation.css'); ?>">
        <link rel="stylesheet" href="<?php echo asset('assets/css/service-chat.css'); ?>">
    <?php endif; ?>
    <?php if ($photoOfExpert): ?>
        <style>.expert-photo { background: url("<?php echo $photoOfExpert; ?>") center / cover; }</style>
    <?php endif; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details"<?php echo $chat ? ' data-owner="customer-' . $customerId . '" data-chat="' . e(json_encode($chat, JSON_INVALID_UTF8_SUBSTITUTE)) . '"' : ''; ?>>

    <!-- The photos on the left; name, expert and price on the right. On a small screen one
         is below the other, and the price and the buttons are a bar at the bottom of the
         window (.details-buy). -->
    <div class="details-top">

        <?php if ($isFromExpert): ?>
            <a href="<?php echo e(profileUrl($ofExpert, $cameFrom)); ?>" class="details-link details-back"><?php echo icon('arrow-left'); ?> <span>Back to <?php echo e($firstName); ?></span></a>
        <?php elseif ($isOwn): ?>
            <a href="pages/my-services.php" class="details-link details-back"><?php echo icon('arrow-left'); ?> <span>Back to My services</span></a>
        <?php elseif ($toSaved !== ''): ?>
            <a href="<?php echo $toSaved; ?>" class="details-link details-back"><?php echo icon('arrow-left'); ?> <span>Back to saved</span></a>
        <?php else: ?>
            <a href="<?php echo e(browseReturnUrl($conn)); ?>" class="details-link details-back" id="backToResults"><?php echo icon('arrow-left'); ?> <span>Back to results</span></a>
        <?php endif; ?>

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
                    <?php echo icon('star', 'icon-fill'); ?> <span><span class="visually-hidden">Rated </span><?php echo number_format($service['average_rating'], 1); ?><span class="visually-hidden"> out of 5</span> (<?php echo reviewCount($rating['count']); ?>)</span>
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
                        <?php if ($similar === ''): ?>
                            <a href="pages/submit-request.php?service=<?php echo $serviceId; ?>" class="btn btn-main">Request a repair <?php echo icon('arrow-right'); ?></a>
                        <?php else: ?>
                            <a href="<?php echo e($similar); ?>" class="btn btn-main">Find similar experts <?php echo icon('arrow-right'); ?></a>
                        <?php endif; ?>
                        <a href="<?php echo $customerId ? "pages/messages.php?service=$serviceId" : $loginThen('chat'); ?>" class="btn btn-quiet"<?php echo $chat ? ' id="chatWithExpert"' : ''; ?>><?php echo icon('message'); ?> <span>Chat with <?php echo e($firstName); ?></span></a>
                    </div>
                <?php endif; ?>
            </div>
            <p class="details-note">Final price may vary after inspection.</p>
            <?php if ($role === 'expert'): ?>
                <p class="details-signed-in"><?php echo $expertNote; ?></p>
            <?php elseif ($similar !== ''): ?>
                <p class="details-signed-in"><?php echo e($firstName); ?> isn’t taking new requests right now.</p>
            <?php endif; ?>
        </div>

        <?php
        // The chat, beside the service or, on a small screen, over it (assets/js/service-chat.js)
        if ($chat) {
            $leaveWords = 'Back to the service';
            $headLinks  = '<a href="pages/messages.php?service=' . $serviceId . '" aria-label="Open in Messages">' . icon('expand') . '</a>
                <button type="button" data-leave aria-label="Close chat">' . icon('close') . '</button>';
            include __DIR__ . '/../includes/conversation.php';
        }
        ?>
    </div>

    <div class="details-more">
        <!-- A thread, tied into a heart. On a phone it lies between the service and the expert. -->
        <?php echo heartThread(); ?>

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
            <p class="reviews-average"><?php echo icon('star', 'icon-fill'); ?> <b><?php echo number_format($rating['average'], 1); ?></b><span class="visually-hidden"> out of 5</span> (<?php echo reviewCount($rating['count']); ?>)</p>
            <?php if ($rating['count'] >= MANY_REVIEWS) { include __DIR__ . '/../includes/rating-bars.php'; } ?>

            <div class="review-list">
                <?php foreach ($reviews as $review) { include __DIR__ . '/../includes/public-review.php'; } ?>
            </div>
            <a href="pages/expert-review.php?service=<?php echo $serviceId; ?>" class="details-link"><span>View all reviews <?php echo icon('arrow-right'); ?></span></a>
        <?php else: ?>
            <img src="assets/images/browse/teddy-help.webp" alt="" width="360" height="230" loading="lazy">
            <p>No reviews for this service yet.</p>
            <?php if ($service['expert_has_reviews']): ?>
                <a href="pages/expert-review.php?expert_id=<?php echo (int) $service['expert_id']; ?>&amp;from=<?php echo $serviceId; ?>" class="details-link"><span>See all reviews for <?php echo e($name); ?> <?php echo icon('arrow-right'); ?></span></a>
            <?php endif; ?>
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
    <?php
    $lightbox = ['name' => $service['title'], 'photos' => $photos, 'more' => $role !== 'expert' ? $heart('', '') : ''];
    include __DIR__ . '/../includes/lightbox.php';
    ?>
<?php endif; ?>

<?php if ($reviews): ?>
    <?php echo iconTemplate(['close', 'chevron-left', 'chevron-right']); // for the photos of the reviews ?>
<?php endif; ?>

<!-- "Saved to favourites" (assets/js/favorites.js) -->
<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
<script src="<?php echo asset('assets/js/favorites.js'); ?>"></script>
<script src="<?php echo asset('assets/js/lightbox.js'); ?>"></script>
<script src="<?php echo asset('assets/js/gallery.js'); ?>"></script>
<?php if ($chat): ?>
    <script src="<?php echo asset('assets/js/conversation.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/service-chat.js'); ?>"></script>
<?php endif; ?>

</body>
</html>
