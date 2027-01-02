<?php
// What a review says: what the customer picked out, their words, and their photos. If they
// share one from before the repair, it comes first, and each says which it is. For Service
// Details, the reviews of an expert and My requests (assets/css/reviews.css, and lightbox.js
// for the photos in full screen). The page sets $review, one of those from reviewsWith(). Only
// its customer has one with photos that an admin has hidden. The page goes on with its own
// variables after this, so all of these begin with $review.
$reviewIsLow  = $review['rating'] < 3;
$reviewPhotos = $review['media'];
if ($review['before'] !== null) {
    array_unshift($reviewPhotos, ['file' => $review['before'], 'video' => false]);
}
?>
<?php if ($review['tags']): ?>
    <div class="review-tags<?php echo $reviewIsLow ? ' is-low' : ''; ?>">
        <?php if ($reviewIsLow): ?>
            <p>Needs improvement</p>
        <?php endif; ?>
        <ul role="list">
            <?php foreach ($review['tags'] as $reviewTag): ?>
                <li><?php echo e($reviewTag); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<?php if ($review['comment'] !== ''): ?>
    <p class="review-text"><?php echo nl2br(e($review['comment'])); ?></p>
<?php endif; ?>
<?php if ($reviewPhotos): ?>
    <ul class="review-photos" role="list">
        <?php foreach ($reviewPhotos as $reviewAt => $reviewPhoto): ?>
            <?php $reviewCaption = $review['before'] === null ? '' : ($reviewAt ? 'After' : 'Before'); ?>
            <li>
                <?php if ($reviewPhoto['video']): ?>
                    <video src="<?php echo e($reviewPhoto['file']); ?>#t=0.1" controls playsinline preload="metadata" aria-label="Video of the repair"></video>
                <?php else: ?>
                    <a href="<?php echo e($reviewPhoto['file']); ?>" target="_blank" rel="noopener"<?php echo $reviewCaption === '' ? '' : " data-caption=\"$reviewCaption\""; ?>><img src="<?php echo e($reviewPhoto['file']); ?>" alt="Enlarge photo <?php echo $reviewAt + 1; ?> of <?php echo count($reviewPhotos); ?>" loading="lazy"></a>
                <?php endif; ?>
                <?php if ($reviewCaption !== ''): ?>
                    <p><?php echo $reviewCaption; ?></p>
                <?php endif; ?>
                <?php if (in_array($reviewPhoto['file'], $review['hidden'], true)): ?>
                    <p class="review-hidden">Mendly has hidden this photo. Nobody else sees it in your review.</p>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
