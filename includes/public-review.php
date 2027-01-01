<?php
// One review as everybody sees it, on Service Details and among the reviews of an expert
// (assets/css/reviews.css). The page sets $review, one of those from reviewsToShow(), and on
// the page of the reviews $canAct: there somebody can reply to it or report it
// (assets/js/expert-reviews.js). The profile of an expert names the service and not the item
// ($reviewShows). The page goes on with its own variables after this, so all of these begin with
// $review.
$reviewId     = $review['review_id'];
$reviewWriter = publicName($review['customer_name']);
$reviewActs   = $canAct ?? false;
?>
<article class="review" id="review-<?php echo $reviewId; ?>" aria-labelledby="reviewer-<?php echo $reviewId; ?>"<?php echo $reviewActs && $review['about'] ? ' data-about="' . e(json_encode($review['about'], JSON_INVALID_UTF8_SUBSTITUTE)) . '"' : ''; ?>>
    <div class="review-head">
        <h3 id="reviewer-<?php echo $reviewId; ?>"><?php echo $review['mine'] ? 'Your review' : e($reviewWriter); ?></h3>
        <p><?php echo shortDay((int) $review['reviewed_time']); ?></p>
        <?php if ($review['edited_time']): ?>
            <p>Edited</p>
        <?php endif; ?>
        <?php if ($review['mine']): ?>
            <!-- On the page of the reviews the editor opens there -->
            <a class="review-edit" id="edit-<?php echo $reviewId; ?>" href="pages/my-requests.php?review=<?php echo (int) $review['request_id']; ?>&amp;edit=1">Edit<span class="visually-hidden"> your review of <?php echo e($review['item']); ?></span></a>
        <?php elseif ($reviewActs && $review['reports']): ?>
            <div class="review-more">
                <button type="button" id="more-<?php echo $reviewId; ?>" aria-expanded="false" aria-controls="menu-<?php echo $reviewId; ?>" aria-label="More about the review of <?php echo e($reviewWriter); ?>"><?php echo icon('ellipsis'); ?></button>
                <ul id="menu-<?php echo $reviewId; ?>" role="list" hidden>
                    <li><button type="button" data-report="<?php echo $reviewId; ?>" data-given-name="<?php echo e(givenName($review['customer_name'])); ?>" aria-haspopup="dialog"<?php echo $review['reported'] ? ' disabled' : ''; ?>><?php echo $review['reported'] ? 'You’ve reported this' : 'Report review'; ?></button></li>
                </ul>
            </div>
        <?php endif; ?>
    </div>
    <div class="review-about">
        <?php echo starRating($review['rating']); ?>
        <p class="review-item"><?php echo e($review[$reviewShows ?? 'item']); ?></p>
    </div>
    <?php include __DIR__ . '/review-body.php'; ?>

    <?php if ($review['reply']): ?>
        <div class="review-reply">
            <div class="review-head">
                <h4>Reply from <?php echo e(firstName($review['expert_name'])); ?></h4>
                <p><?php echo shortDay($review['reply']['time']); ?></p>
                <?php if ($review['reply']['edited']): ?>
                    <p>Edited</p>
                <?php endif; ?>
            </div>
            <p class="reply-text"><?php echo e($review['reply']['text']); ?></p>
        </div>
    <?php endif; ?>
    <?php if ($reviewActs && $review['replies']): ?>
        <button type="button" class="review-edit" id="reply-<?php echo $reviewId; ?>" data-reply="<?php echo $reviewId; ?>"><?php echo $review['reply'] ? 'Edit reply' : 'Reply'; ?><span class="visually-hidden"> to <?php echo e($reviewWriter); ?></span></button>
    <?php endif; ?>
</article>
