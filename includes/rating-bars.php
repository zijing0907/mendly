<?php
// How many reviews have 5, 4, 3, 2 and 1 stars, for Service Details and the reviews of an
// expert (assets/css/reviews.css). The page sets $rating, from ratingSummary(), and can set
// $ratingUrl, which says where a number of stars leads to, and $ratingChosen. It goes on with
// its own variables after this, so all of these begin with $rating.
?>
<ul class="rating-bars" role="list">
    <?php foreach ($rating['stars'] as $ratingStars => $ratingCount): ?>
        <?php
        $ratingWords = $ratingStars === 1 ? '1 star' : "$ratingStars stars";
        $ratingLink  = isset($ratingUrl) && $ratingCount ? ' href="' . e($ratingUrl($ratingStars)) . '" id="stars-' . $ratingStars . '" data-filter'
            . ($ratingStars === $ratingChosen ? ' aria-current="true"' : '') : '';
        ?>
        <li><<?php echo $ratingLink ? "a$ratingLink" : 'div'; ?>>
            <span class="visually-hidden"><?php echo "$ratingWords: " . reviewCount($ratingCount); ?></span>
            <span aria-hidden="true"><?php echo $ratingWords; ?></span>
            <span class="rating-bar" aria-hidden="true"><span style="width: <?php echo round(100 * $ratingCount / $rating['count'], 1); ?>%"></span></span>
            <b aria-hidden="true"><?php echo $ratingCount; ?></b>
        </<?php echo $ratingLink ? 'a' : 'div'; ?>></li>
    <?php endforeach; ?>
</ul>
