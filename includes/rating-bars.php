<?php
// How many reviews have 5, 4, 3, 2 and 1 stars, for Service Details and the reviews of an
// expert (assets/css/reviews.css). The page sets $rating, from ratingSummary(). It goes on
// with its own variables after this, so all of these begin with $rating.
?>
<ul class="rating-bars" role="list">
    <?php foreach ($rating['stars'] as $ratingStars => $ratingCount): ?>
        <li>
            <span class="visually-hidden"><?php echo $ratingStars === 1 ? '1 star' : "$ratingStars stars"; ?>: <?php echo reviewCount($ratingCount); ?></span>
            <span aria-hidden="true"><?php echo $ratingStars; ?> <?php echo icon('star', 'icon-fill'); ?></span>
            <span class="rating-bar" aria-hidden="true"><span style="width: <?php echo round(100 * $ratingCount / $rating['count'], 1); ?>%"></span></span>
            <span aria-hidden="true"><?php echo $ratingCount; ?></span>
        </li>
    <?php endforeach; ?>
</ul>
