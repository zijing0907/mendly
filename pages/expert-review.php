<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), currentRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/public-reviews.php';
require_once __DIR__ . '/../includes/expert-profile.php';   // similarExperts(), when this one takes no requests

// Customer reviews: of all services of an expert (?expert_id=1) or of one service (?service=3).
// Everybody can read them. Customers can edit their own here, and the expert can reply. The
// address keeps the filters, the order and how many are shown (reviewChoices), and review=12
// leads to one of them.
$scope = reviewScope($conn, $_GET);
if (!$scope) {
    redirect('index.php');
}
$results = reviewResults($conn, $scope, reviewChoices($_GET), is_numeric($_GET['review'] ?? null) ? (int) $_GET['review'] : 0);
['rating' => $rating, 'reviews' => $reviews] = $results;

['expert' => $expert, 'first' => $firstName, 'services' => $services, 'back' => $back] = $scope;
$role        = currentRole();
$currentPage = $role === 'expert' && $expert['expert_id'] === $_SESSION['user_id'] ? 'reviews' : 'experts';
$isOwn       = $currentPage === 'reviews';

// What customers and visitors can do: ask for a repair, or write to the expert first. Both are
// about a service, so with several of them they choose one (the dialog below).
$canAsk   = $role !== 'expert' && $services;
$isPaused = $canAsk && !$expert['accepting_requests'];
$leadsTo  = fn(array $service): array => [
    'request' => "pages/submit-request.php?service={$service['service_id']}",
    'message' => $role === 'customer' ? "pages/messages.php?service={$service['service_id']}" : "pages/login.php?service={$service['service_id']}&then=chat",
];
$askWith  = fn(string $what): string => count($services) === 1
    ? 'href="' . e($leadsTo($services[0])[$what]) . '"'
    : 'href="pages/browse-services.php?expert=' . (int) $expert['expert_id'] . '" data-choose="' . $what . '" aria-haspopup="dialog"';
$canWrite = $role === 'customer' && $reviews;   // one of them could be theirs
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
    <title>Customer reviews of <?php echo e($scope['services'] && isset($scope['address']['service']) ? $services[0]['title'] : $expert['full_name']); ?> | Mendly</title>
    <meta name="description" content="What customers say about repairs by <?php echo e($expert['full_name']); ?> on Mendly.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', ...($role === 'guest' ? [] : ['forms']), 'home-shared', 'details-shared', ...($role === 'guest' ? [] : ['request-fields']),
        'lightbox', 'request-dialogs', ...($canWrite ? ['photo-picker'] : []), 'reviews', ...($canWrite ? ['review-dialogs'] : []), 'expert-reviews'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details reviews-page">
    <a href="<?php echo e($back[1]); ?>" class="details-link"><?php echo icon('arrow-left'); ?> <span><?php echo e($back[0]); ?></span></a>
    <h1 id="reviewsTitle" tabindex="-1">Customer reviews</h1>
    <p class="reviews-of"><?php echo e($scope['title']); ?></p>

    <?php ob_start(); // below the rating, and on a phone a bar at the bottom of the window ?>
    <?php if ($canAsk): ?>
        <div class="reviews-ask">
            <?php if ($isPaused): ?>
                <a class="btn btn-main" href="<?php echo e(similarExperts($conn, (int) $expert['expert_id'], $services)); ?>">Find similar experts</a>
            <?php else: ?>
                <a class="btn btn-main" <?php echo $askWith('request'); ?>>Request a repair</a>
            <?php endif; ?>
            <?php if (!$rating['count']): ?>
                <a class="btn btn-quiet" <?php echo $askWith('message'); ?>><?php echo icon('message'); ?> <span>Message <?php echo e($firstName); ?></span></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php $buttons = ob_get_clean(); ?>

    <?php if (!$rating['count']): ?>
        <div class="reviews-empty">
            <h2>No reviews yet</h2>
            <p>Reviews show here after <?php echo $isOwn ? 'you complete' : e($firstName) . ' completes'; ?> a repair.<?php echo match (true) {
                $isPaused      => ' They aren’t taking new requests right now.',
                (bool) $canAsk => ' You can message ' . e($firstName) . ' before you send a request.',
                default        => '',
            }; ?></p>
        </div>
        <?php echo $buttons; ?>
    <?php else: ?>
        <div class="reviews-columns">
            <div class="reviews-side">
                <h2 class="visually-hidden">Rating</h2>
                <!-- The parts with an id come again from api/reviews.php -->
                <div id="reviewSummary"><?php echo reviewPart('summary', $results); ?></div>
                <p class="reviews-note">Only customers with a completed repair can review.</p>
                <?php if ($isPaused): ?>
                    <p class="reviews-note"><?php echo e($firstName); ?> isn’t taking new requests right now.</p>
                <?php endif; ?>
                <?php echo $buttons; ?>
            </div>
            <section aria-labelledby="reviewsHead">
                <h2 class="visually-hidden" id="reviewsHead">Reviews</h2>
                <div id="reviewResults"><?php echo reviewPart('results', $results); ?></div>
                <div class="message message-error" id="reviewsFailed" role="alert" hidden><p>We couldn’t load the reviews.</p> <button type="button" class="text-button">Try again</button></div>
                <p class="visually-hidden" role="status" id="reviewsSaid"></p>
            </section>
        </div>
    <?php endif; ?>

    <?php if ($canAsk && count($services) > 1): ?>
        <!-- Which service it is about -->
        <dialog class="sheet slim-sheet" id="serviceDialog" aria-labelledby="serviceTitle">
            <div class="sheet-head">
                <h2 id="serviceTitle">Choose a service</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <ul class="sheet-body service-choices" role="list">
                <?php foreach ($services as $service): ?>
                    <?php ['request' => $request, 'message' => $message] = $leadsTo($service); ?>
                    <li><a href="<?php echo $request; ?>" data-request="<?php echo $request; ?>" data-message="<?php echo e($message); ?>">
                        <span><?php echo e($service['title']); ?></span>
                        <small><?php echo $service['starting_price'] > 0 ? 'From ' . ringgit((float) $service['starting_price']) : 'Price on request'; ?></small>
                        <?php echo icon('chevron-right'); ?>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </dialog>
    <?php endif; ?>

    <?php if ($role !== 'guest' && $reviews): ?>
        <!-- Nobody but an admin hears who it was -->
        <dialog class="sheet slim-sheet report-sheet" id="reportDialog" aria-labelledby="reportTitle">
            <div class="sheet-head">
                <h2 id="reportTitle">Report review</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <form class="sheet-body soft-fields" id="reportForm" action="api/report-review.php" method="post" novalidate>
                <p>Mendly will check it. <span data-given></span> won’t know who reported it.</p>
                <fieldset role="radiogroup" aria-labelledby="reportTitle" aria-describedby="reason_error" aria-required="true">
                    <?php foreach (REPORT_REASONS as $value => $name): ?>
                        <label><span><?php echo $name; ?></span> <input type="radio" name="reason" value="<?php echo $value; ?>"></label>
                    <?php endforeach; ?>
                </fieldset>
                <p class="field-error" id="reason_error" aria-live="polite"></p>
                <div class="form-field">
                    <label class="field-label" for="reportDetails">What should we know? <span class="field-optional">(optional)</span></label>
                    <textarea class="field" id="reportDetails" name="details" rows="1" maxlength="<?php echo REPORT_LENGTH; ?>" aria-describedby="details_error"></textarea>
                    <p class="field-error" id="details_error" aria-live="polite"></p>
                </div>
                <p class="message message-error" role="alert" hidden></p>
                <div class="sheet-actions"><button type="submit" class="btn btn-main">Send report</button></div>
            </form>
        </dialog>
    <?php endif; ?>

    <?php if ($isOwn && $reviews): ?>
        <!-- Below the review, or in a sheet on a phone -->
        <template id="replyEditor">
            <form class="reply-form soft-fields" action="api/reply-review.php" method="post" novalidate>
                <div class="form-field">
                    <label class="field-label" for="replyText">Your reply</label>
                    <textarea class="field" id="replyText" name="reply" rows="3" maxlength="<?php echo REPLY_LENGTH; ?>" required aria-describedby="replyNote reply_error"></textarea>
                    <p class="field-note" id="replyNote">Everybody can read it.</p>
                    <p class="field-error" id="reply_error" aria-live="polite"></p>
                </div>
                <p class="message message-error" role="alert" hidden></p>
                <div class="reply-actions">
                    <button type="submit" class="btn btn-main">Save reply</button>
                    <button type="button" class="btn btn-quiet" data-cancel>Cancel</button>
                </div>
            </form>
        </template>
        <dialog class="sheet slim-sheet" id="replyDialog" aria-labelledby="replyTitle">
            <div class="sheet-head">
                <h2 id="replyTitle">Reply</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <div class="sheet-body"></div>
        </dialog>
    <?php endif; ?>

    <?php if ($canWrite) { include __DIR__ . '/../includes/review-dialogs.php'; } ?>
</main>

<div class="toasts"><div role="status"></div></div>
<?php echo iconTemplate(['close', 'chevron-left', 'chevron-right']); // for the photos ?>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<?php foreach (['tools', ...($role === 'guest' ? [] : ['forms']), 'sheet', 'lightbox', ...($canWrite ? ['photo-picker', 'request-dialogs', 'review-dialogs'] : []), 'expert-reviews'] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>

</body>

</html>
