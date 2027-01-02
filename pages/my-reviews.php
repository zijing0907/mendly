<?php
require_once __DIR__ . '/../includes/helpers.php';       // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/own-reviews.php';   // the list, and what an address asks for
/** @var mysqli $conn */

// What customers say about an expert, for that expert: they can reply, and report what doesn't
// belong there. Everybody else reads the same on pages/expert-review.php.
$expertId    = requireRole('expert');
$currentPage = 'reviews';

// The address keeps the tab, the order and how many are shown: ?show=unanswered&sort=lowest.
// my-reviews.js changes them without loading the page again, and takes #reviewsBody from it.
// ?review=12 leads to that one, from a link in Messages.
$choices = ownReviewChoices($_GET);

try {
    $results = ownReviews($conn, $expertId, $choices, is_numeric($_GET['review'] ?? null) ? (int) $_GET['review'] : 0);
    ['choices' => $choices, 'rating' => $rating, 'waiting' => $waiting, 'reviews' => $reviews, 'hasMore' => $hasMore] = $results;
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $results = null;   // never an empty list, because that would say there are none
}
$link    = fn(array $changes): string => e(ownReviewsUrl($choices, $changes));
$here    = $link(['page' => $choices['page']]);
$isAll   = $choices['show'] === 'all';
$current = fn(bool $isIt): string => $isIt ? ' aria-current="true"' : '';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: a sheet at the bottom of a phone reaches around its home line -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Customer reviews | Mendly</title>
    <meta name="description" content="What customers say about your repairs, and your replies.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'home-shared', 'details-shared', 'request-fields', 'lightbox', 'request-dialogs', 'reviews', 'expert-reviews', 'expert-shared', 'my-reviews'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details expert-page">
    <div class="my-reviews-head">
        <h1 id="reviewsTitle" tabindex="-1">Customer reviews</h1>
        <a class="details-link" href="<?php echo e(profileUrl($expertId)); ?>"><span>See my page as a customer</span></a>
    </div>

    <!-- They didn't load, or not again -->
    <div class="work-note" id="loadError" role="alert"<?php echo $results ? ' hidden' : ''; ?>>
        <h2>The reviews didn’t load</h2>
        <p>Check your connection, then try again.</p>
        <div class="note-buttons">
            <a class="btn btn-main" href="<?php echo $here; ?>">Try again</a>
        </div>
    </div>
    <p class="visually-hidden" role="status" id="reviewsSaid"></p>

    <?php if ($results && !$rating['count']): ?>
        <div class="work-note" id="reviewsBody">
            <h2>No reviews yet</h2>
            <p>Customers can leave one once you’ve finished their repair.</p>
        </div>
    <?php elseif ($results): ?>
        <div class="my-reviews" id="reviewsBody" data-address="<?php echo $here; ?>">
            <!-- Of all reviews, whatever is chosen beside it. The stars show the nearest half. -->
            <section class="rating-card" aria-labelledby="ratingTitle">
                <h2 class="visually-hidden" id="ratingTitle">Your rating</h2>
                <div class="rating-score">
                    <strong><?php echo number_format($rating['average'], 1); ?></strong>
                    <div>
                        <span class="stars" role="img" aria-label="<?php echo number_format($rating['average'], 1); ?> out of 5" style="--rating: <?php echo round($rating['average'] * 2) / 2; ?>"></span>
                        <p><?php echo reviewCount($rating['count']); ?></p>
                    </div>
                </div>
                <!-- On small screens it opens the rest -->
                <button type="button" id="ratingMore" aria-expanded="false" aria-controls="ratingDetails">Details <?php echo icon('chevron-down'); ?></button>
                <div id="ratingDetails">
                    <?php include __DIR__ . '/../includes/rating-bars.php'; ?>
                    <p class="reviews-note">Only customers with a completed repair can review.</p>
                </div>
            </section>

            <section aria-labelledby="reviewsHead">
                <h2 class="visually-hidden" id="reviewsHead">Reviews</h2>
                <div class="reviews-tools">
                    <nav class="tabs review-tabs" aria-label="Which reviews">
                        <a href="<?php echo $link(['show' => 'all']); ?>" id="allReviews" data-filter<?php echo $current($isAll); ?>>All <?php echo number_format($rating['count']); ?></a>
                        <a href="<?php echo $link(['show' => 'unanswered']); ?>" id="waitingReviews" data-filter<?php echo $current(!$isAll); ?>><?php echo $waiting; ?></a>
                    </nav>
                    <?php if ($rating['count'] > 1): ?>
                        <!-- The list lies over the words (assets/js/pick-list.js opens it) -->
                        <form class="review-order" action="pages/my-reviews.php">
                            <?php if (!$isAll): ?>
                                <input type="hidden" name="show" value="<?php echo $choices['show']; ?>">
                            <?php endif; ?>
                            <?php echo icon('arrow-up-down'); ?>
                            <span aria-hidden="true"><?php echo OWN_REVIEW_ORDERS[$choices['sort']]; ?></span><?php echo icon('chevron-down'); ?>
                            <select name="sort" id="reviewOrder" aria-label="Order of the reviews" autocomplete="off" data-pick="all">
                                <?php foreach (OWN_REVIEW_ORDERS as $value => $name): ?>
                                    <option value="<?php echo $value; ?>"<?php echo $value === $choices['sort'] ? ' selected' : ''; ?>><?php echo $name; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <noscript><button>Sort</button></noscript>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if ($reviews): ?>
                    <div class="own-reviews" id="reviewList">
                        <?php foreach ($reviews as $review) { echo ownReviewCard($review); } ?>
                    </div>
                    <?php if ($hasMore): ?>
                        <a class="btn btn-quiet" id="moreReviews" href="<?php echo $link(['page' => $choices['page'] + 1]) . '#review-' . end($reviews)['review_id']; ?>">Load more reviews</a>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="work-note">
                        <h3>You’ve replied to everyone</h3>
                        <p>New reviews will show here first.</p>
                        <div class="note-buttons">
                            <a class="btn btn-quiet" href="<?php echo $link(['show' => 'all']); ?>" data-filter>See all reviews</a>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <!-- 1. A reply: below its review, or in a sheet on a phone -->
        <template id="replyEditor">
            <form class="reply-form soft-fields" action="api/reply-review.php" method="post" novalidate>
                <h4></h4>
                <div class="reply-failed" role="alert" hidden>
                    <?php echo icon('alert-circle'); ?>
                    <div><strong></strong><p></p></div>
                </div>
                <div class="form-field">
                    <label class="visually-hidden" for="replyText">Your reply</label>
                    <p class="reply-note" id="replyNote"></p>
                    <textarea class="field" id="replyText" name="reply" rows="3" maxlength="<?php echo REPLY_LENGTH; ?>" required aria-describedby="replyNote reply_error"></textarea>
                    <p class="field-error" id="reply_error" aria-live="polite"></p>
                </div>
                <div class="sheet-actions">
                    <button type="button" class="review-edit" data-cancel>Cancel</button>
                    <button type="submit" class="btn btn-main"></button>
                </div>
            </form>
        </template>
        <dialog class="sheet work-sheet" id="replyDialog" aria-labelledby="replyTitle">
            <div class="sheet-head">
                <h2 id="replyTitle">Reply</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <div class="sheet-body"></div>
        </dialog>

        <!-- 2. Before something that was typed gets lost -->
        <dialog class="sheet work-sheet" id="discardDialog" aria-labelledby="discardTitle" aria-describedby="discardText">
            <div class="sheet-head">
                <h2 id="discardTitle">Discard your reply?</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <div class="sheet-body">
                <p id="discardText">You haven’t posted it yet.</p>
                <div class="sheet-actions">
                    <button type="button" class="btn btn-main" data-close>Keep writing</button>
                    <button type="button" class="btn btn-quiet" id="discardNow">Discard reply</button>
                </div>
            </div>
        </dialog>

        <!-- 3. Before a reply is deleted -->
        <dialog class="sheet work-sheet" id="deleteDialog" aria-labelledby="deleteTitle" aria-describedby="deleteText">
            <div class="sheet-head">
                <h2 id="deleteTitle">Delete your reply?</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <div class="sheet-body">
                <p id="deleteText"></p>
                <p class="message message-error" role="alert" hidden></p>
                <div class="sheet-actions">
                    <button type="button" class="btn btn-danger" id="deleteNow">Delete reply</button>
                    <button type="button" class="btn btn-quiet" data-close>Keep reply</button>
                </div>
            </div>
        </dialog>

        <!-- 4. What is wrong with a review. Nobody but an admin hears of it. -->
        <dialog class="sheet work-sheet report-sheet" id="reportDialog" aria-labelledby="reportTitle">
            <div class="sheet-head">
                <h2 id="reportTitle">Report this review</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <div class="sheet-body">
                <p id="reportNote">A low score alone isn’t a reason to remove it.</p>
                <form class="soft-fields" id="reportForm" action="api/report-review.php" method="post" novalidate>
                    <?php include __DIR__ . '/../includes/report-photos.php'; ?>
                    <fieldset role="radiogroup" aria-labelledby="reportTitle" aria-describedby="reportNote reason_error" aria-required="true">
                        <?php foreach (OWN_REPORT_REASONS as $value => $name): ?>
                            <label><span><?php echo $name; ?></span> <input type="radio" class="radio" name="reason" value="<?php echo $value; ?>"></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="field-error" id="reason_error" aria-live="polite"></p>
                    <p class="message message-error" role="alert" hidden></p>
                    <div class="sheet-actions"><button type="submit" class="btn btn-main">Send report</button></div>
                </form>
            </div>
        </dialog>
    <?php endif; ?>
</main>

<div class="toasts"><div role="status"></div></div>
<?php echo iconTemplate(['close', 'chevron-left', 'chevron-right']); // for the photos ?>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<?php foreach (['tools', 'pick-list', 'sheet', 'lightbox', 'report-photos', 'my-reviews'] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>

</body>

</html>
