<?php
// A review as its expert sees it, with what they can do about it (assets/css/my-reviews.css and
// assets/js/my-reviews.js). ownReviewCard() sets $review, one of those from reviewsToShow().
$id     = $review['review_id'];
$writer = publicName($review['customer_name']);
$reply  = $review['reply'];
$photos = $review['media'];
if ($review['before'] !== null) {
    // The customer agreed to show this one of the request
    array_unshift($photos, ['file' => $review['before'], 'video' => false]);
}
$of = '<span class="visually-hidden"> ' . e("{$writer}’s review of {$review['item']}") . '</span>';
?>
<article class="review own-review" id="review-<?php echo $id; ?>" aria-labelledby="item-<?php echo $id; ?>" data-review="<?php echo $id; ?>" data-given="<?php echo e(givenName($review['customer_name'])); ?>" data-writer="<?php echo e($writer); ?>" data-stamp="<?php echo $reply['stamp'] ?? ''; ?>">
    <div class="own-review-head">
        <h3 id="item-<?php echo $id; ?>"><?php echo e($review['item']); ?></h3>
        <?php if (!$review['reported']): ?>
            <button type="button" class="review-edit" data-report aria-haspopup="dialog">Report<?php echo $of; ?></button>
        <?php endif; ?>
    </div>
    <p class="own-review-by"><?php echo e($writer) . ', ' . shortDay((int) $review['reviewed_time']) . ($review['edited_time'] ? ', edited' : ''); ?></p>
    <?php echo starRating($review['rating']); ?>
    <?php if ($review['comment'] !== ''): ?>
        <p class="review-text"><?php echo nl2br(e($review['comment'])); ?></p>
    <?php endif; ?>
    <?php if ($review['tags']): ?>
        <p class="own-review-picked"><?php echo e(pickedWords($review)); ?></p>
    <?php endif; ?>
    <?php if ($photos): ?>
        <ul class="own-photos" role="list">
            <?php foreach ($photos as $at => $photo): ?>
                <?php $caption = $review['before'] === null ? '' : ($at ? 'After' : 'Before'); ?>
                <li>
                    <?php if ($photo['video']): ?>
                        <video src="<?php echo e($photo['file']); ?>#t=0.1" controls playsinline preload="metadata" aria-label="Video of the repair"></video>
                    <?php else: ?>
                        <a href="<?php echo e($photo['file']); ?>" target="_blank" rel="noopener"<?php echo $caption === '' ? '' : " data-caption=\"$caption\""; ?>><img src="<?php echo e($photo['file']); ?>" alt="Enlarge photo <?php echo $at + 1; ?> of <?php echo count($photos); ?>" loading="lazy"></a>
                    <?php endif; ?>
                    <?php if ($caption !== ''): ?>
                        <p><?php echo $caption; ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($reply): ?>
        <div class="own-note own-reply">
            <div>
                <h4>Your reply<?php if ($reply['edited']): ?> <small>Edited</small><?php endif; ?></h4>
                <p class="reply-text"><?php echo e($reply['text']); ?></p>
            </div>
            <div class="own-reply-actions">
                <button type="button" class="review-edit" data-reply>Edit<span class="visually-hidden"> your reply to <?php echo e($writer); ?></span></button>
                <button type="button" class="review-edit" data-delete aria-haspopup="dialog">Delete<span class="visually-hidden"> your reply to <?php echo e($writer); ?></span></button>
            </div>
        </div>
    <?php else: ?>
        <button type="button" class="btn btn-quiet" data-reply><span>Reply<span class="visually-hidden"> to <?php echo e($writer); ?></span></span></button>
    <?php endif; ?>
    <?php if ($review['reported']): ?>
        <!-- As long as nobody at Mendly has decided about it -->
        <div class="own-note">
            <h4>You reported this review</h4>
            <p>Mendly is checking it. It stays up for now.</p>
        </div>
    <?php endif; ?>
</article>
